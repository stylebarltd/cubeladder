<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\CompetitiveClans;
use App\Service\CompetitiveDisputes;
use App\Service\CompetitiveProfile;
use App\Service\CompetitiveRatings;
use App\Service\CompetitiveTracker;
use Cake\Core\Configure;
use Cake\Event\EventInterface;
use Cake\Http\Exception\NotFoundException;

/**
 * The competitive ladder (CompetitiveTracker): Elo of the clan match
 * servers' games, apart from the normal ladder. Admins only until
 * Ladder.competitive.public is switched on.
 */
class CompetitiveController extends AppController
{
    /** Games a player needs to be ranked: the Elo moves fast for the first ones (CompetitiveRatings::NEW_GAMES) */
    public const MIN_GAMES = 10;
    /** Ranked and provisional players: a game in the last ACTIVE_DAYS days */
    public const ACTIVE_DAYS = 30;

    public function beforeFilter(EventInterface $event)
    {
        parent::beforeFilter($event);
        if (!self::isPublic() && !$this->isAdmin()) {
            throw new NotFoundException();
        }
    }

    public static function isPublic(): bool
    {
        return (bool)Configure::read('Ladder.competitive.public');
    }

    /** The Elo ranking and the latest games */
    public function index()
    {
        $conn = $this->fetchTable('Games')->getConnection();
        // active players: ranked from MIN_GAMES on, the others provisional; not the ones an admin took
        // off the ranking (comp_hidden: their games still count and show)
        $active = $conn->execute(
            'SELECT r.*, p.name profile_name, p.country, p.track, p.picture FROM comp_ratings r
             LEFT JOIN players p ON p.id = r.player_id
             WHERE r.last_game_at >= ? AND COALESCE(p.cheater, 0) = 0 AND COALESCE(p.track, 1) = 1
               AND NOT EXISTS (SELECT 1 FROM comp_hidden h WHERE h.player_key = r.player_key)
             ORDER BY r.rating DESC', [date('Y-m-d H:i:s', strtotime('-' . self::ACTIVE_DAYS . ' days'))])->fetchAll('assoc');
        // K/D and accuracy over their counted games (accuracy only from games without match mode), and the parts
        // of the Elo (CompetitiveRatings): points gained and lost, the expected score (sum of the win chances)
        // and the average strength of the teams they played against
        $totals = [];
        foreach ($conn->execute(
            'SELECT s.player_key, SUM(s.frags) frags, SUM(s.deaths) deaths, SUM(s.damage) damage, SUM(s.shot_damage) shot,
                    SUM(s.flags) flags, COUNT(*) counted_games,
                    SUM(GREATEST(s.rating_after - s.rating_before, 0)) gained,
                    SUM(GREATEST(s.rating_before - s.rating_after, 0)) lost,
                    SUM(s.expected) expected, AVG(s.opp_rating) opp
             FROM comp_player_stats s INNER JOIN comp_games g ON g.id = s.comp_game_id AND g.counted = 1
             GROUP BY s.player_key')->fetchAll('assoc') as $t) {
            $totals[$t['player_key']] = $t;
        }
        // games left: not there at the end of a game that was played to its end (counted, or not counted
        // because somebody left), after playing a real part of it
        $left = [];
        foreach ($conn->execute(
            'SELECT s.player_key, SUM(s.at_end = 0) left_games, COUNT(*) joined
             FROM comp_player_stats s INNER JOIN comp_games g ON g.id = s.comp_game_id
             WHERE (g.counted = 1 OR g.reason LIKE ?) AND s.share >= ?
             GROUP BY s.player_key', [CompetitiveTracker::LEFT_REASON . '%', CompetitiveTracker::LEFT_SHARE])->fetchAll('assoc') as $t) {
            $left[$t['player_key']] = $t;
        }
        foreach ($active as &$r) {
            $r['left_games'] = (int)($left[$r['player_key']]['left_games'] ?? 0);
            $r['joined'] = (int)($left[$r['player_key']]['joined'] ?? 0);
            $t = $totals[$r['player_key']] ?? null;
            $r['kd'] = $t ? (int)$t['frags'] / max(1, (int)$t['deaths']) : null;
            $r['acc'] = $t && (int)$t['shot'] > 0 ? (int)$t['damage'] / (int)$t['shot'] * 100 : null;
            // flags scored per counted game
            $r['flags_per_game'] = $t && (int)$t['counted_games'] > 0 ? (int)$t['flags'] / (int)$t['counted_games'] : null;
            $r['gained'] = $t ? (float)$t['gained'] : 0.0;
            $r['lost'] = $t ? (float)$t['lost'] : 0.0;
            $r['expected'] = $t && $t['expected'] !== null ? (float)$t['expected'] : null;
            $r['score'] = (int)$r['wins'] + (int)$r['draws'] / 2;
            $r['opp'] = $t && $t['opp'] !== null ? (float)$t['opp'] : null;
        }
        unset($r);
        // a worked example for "How the Elo works": a rated player of the latest counted game
        $example = $conn->execute(
            'SELECT s.name, s.team, s.rating_before, s.rating_after, s.team_rating, s.opp_rating, s.expected, s.k_factor,
                    g.id game_id, g.map, g.winner, g.team_size, p.track
             FROM comp_player_stats s INNER JOIN comp_games g ON g.id = s.comp_game_id AND g.counted = 1
             LEFT JOIN players p ON p.id = s.player_id
             WHERE s.expected IS NOT NULL ORDER BY g.ended_at DESC, s.team, s.flags DESC, s.frags DESC LIMIT 1')->fetch('assoc') ?: null;
        if ($example && $example['track'] !== null && (int)$example['track'] !== 1) {
            $example['name'] = 'Anonymous';
        }
        $ratings = array_values(array_filter($active, fn($r) => (int)$r['games'] >= self::MIN_GAMES));
        $provisional = array_values(array_filter($active, fn($r) => (int)$r['games'] < self::MIN_GAMES));
        $inactive = (int)$conn->execute('SELECT COUNT(*) FROM comp_ratings r WHERE games >= ? AND last_game_at < ?
             AND NOT EXISTS (SELECT 1 FROM comp_hidden h WHERE h.player_key = r.player_key)',
            [self::MIN_GAMES, date('Y-m-d H:i:s', strtotime('-' . self::ACTIVE_DAYS . ' days'))])->fetchColumn(0);
        $games = $conn->execute(
            'SELECT * FROM comp_games ORDER BY ended_at DESC LIMIT 30')->fetchAll('assoc');
        $players = $this->gamePlayers(array_column($games, 'id'));
        $profiles = $this->profileBadges(array_values(array_filter(array_column($active, 'player_id'))));
        $viewer = $this->request->getAttribute('identity')?->id;

        $this->set(compact('ratings', 'provisional', 'inactive', 'games', 'players', 'example', 'profiles', 'viewer'));
        $this->set('k', ['new' => CompetitiveRatings::K_NEW, 'normal' => CompetitiveRatings::K, 'newGames' => CompetitiveRatings::NEW_GAMES,
            'returnDays' => CompetitiveRatings::RETURN_DAYS, 'returnGames' => CompetitiveRatings::RETURN_GAMES]);
        $this->set('minShare', CompetitiveTracker::MIN_SHARE);
        $this->set('activeDays', self::ACTIVE_DAYS);
        $this->set('servers', CompetitiveTracker::servers());
        $this->set('minGames', self::MIN_GAMES);
        $this->set('public', self::isPublic());
        // the clans' records, a strip that leads to /competitive/clans
        $this->set('clans', (new CompetitiveClans())->build()['clans']);
    }

    /** One competitive game: teams, numbers and Elo changes */
    public function game(string $id)
    {
        $game = $this->fetchTable('Games')->getConnection()
            ->execute('SELECT * FROM comp_games WHERE id = ?', [$id])->fetch('assoc');
        if (!$game) {
            throw new NotFoundException();
        }
        $players = $this->gamePlayers([$id])[$id] ?? [];
        // a clan match (CompetitiveClans): the two clans, for the badge that leads to /competitive/clans
        $clanMatch = null;
        foreach ((new CompetitiveClans())->build()['matches'] as $m) {
            if ($m['game']['id'] === $id) {
                $clanMatch = $m['clans'];
                break;
            }
        }
        // a result without the final scoreboard: its players may report it (CompetitiveDisputes)
        $identity = $this->request->getAttribute('identity');
        $dispute = (new CompetitiveDisputes())->state($game, $identity && $this->ownsPlayer($identity) ? (string)$identity->id : null);
        $this->set(compact('game', 'players', 'clanMatch', 'dispute'));
        // the server's log of this game (CompetitiveLogImport): who killed whom, and the scoreboard of every minute
        $kills = $timeline = [];
        if (!empty($game['log_file'])) {
            $conn = $this->fetchTable('Games')->getConnection();
            $kills = $conn->execute('SELECT killer_key, victim_key, SUM(kills) n FROM comp_kills WHERE comp_game_id = ? AND teamkill = 0
                 GROUP BY killer_key, victim_key', [$id])->fetchAll('assoc');
            $json = $conn->execute('SELECT timeline FROM comp_timelines WHERE comp_game_id = ?', [$id])->fetchColumn(0);
            // names as this page shows them (the profile's name, Anonymous for opted-out players); no links
            $shown = [];
            $anonymous = 0;
            foreach ($players as $p) {
                $shown[$p['player_key']] = $p['name'] === 'Anonymous' ? 'Anonymous ' . ++$anonymous
                    : (string)($p['player_id'] ? ($p['profile_name'] ?? $p['name']) : $p['name']);
            }
            foreach ($json ? (json_decode((string)$json, true) ?: []) : [] as $snap) {
                $rows = [];
                foreach ($snap['p'] as $r) {
                    if (isset($shown[$r['k']])) {
                        $rows[] = ['id' => null, 'n' => $shown[$r['k']], 'c' => null] + $r;
                    }
                }
                $timeline[] = ['p' => $rows] + $snap;
            }
        }
        $this->set(compact('kills', 'timeline'));
    }

    /** A player of the game reports its result as wrong (only results without the final scoreboard); an admin decides */
    public function dispute(string $id)
    {
        $this->request->allowMethod('post');
        $game = $this->fetchTable('Games')->getConnection()
            ->execute('SELECT * FROM comp_games WHERE id = ?', [$id])->fetch('assoc');
        if (!$game) {
            throw new NotFoundException();
        }
        $identity = $this->request->getAttribute('identity');
        if ($identity && $this->ownsPlayer($identity)
            && (new CompetitiveDisputes())->add($game, (string)$identity->id, (string)$this->request->getData('text'))) {
            $this->Flash->success('Reported. An admin looks at this result and decides.');
        } else {
            $this->Flash->error('This result cannot be reported from here.');
        }

        return $this->redirect(['action' => 'game', $id]);
    }

    /** The clans: record in clan matches, against each other, and the clan matches (CompetitiveClans) */
    public function clans()
    {
        $data = (new CompetitiveClans())->build();
        $this->set('clans', $data['clans']);
        $this->set('matches', $data['matches']);
    }

    /**
     * One player's Inter Games profile (CompetitiveProfile): Elo history, form, maps, team mates, opponents, games.
     * $token = the ladder id, or "n-..." for a player without a ladder profile (CompetitiveProfile::token).
     */
    public function player(string $token)
    {
        $key = CompetitiveProfile::keyOf($token);
        $profile = $key !== null ? (new CompetitiveProfile())->build($key, $this->isAdmin()) : null;
        if ($profile === null) {
            throw new NotFoundException();
        }
        $this->set('profile', $profile);
        $this->set('minGames', self::MIN_GAMES);
        $this->set('activeDays', self::ACTIVE_DAYS);
        $this->set('viewer', $this->request->getAttribute('identity')?->id);
    }

    /** comp_player_stats of these games with the profiles (Anonymous for opted-out players), by game id */
    private function gamePlayers(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $rows = $this->fetchTable('Games')->getConnection()->execute(
            'SELECT s.*, p.name profile_name, p.country, p.track, p.picture FROM comp_player_stats s
             LEFT JOIN players p ON p.id = s.player_id
             WHERE s.comp_game_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')
             ORDER BY s.flags DESC, s.frags DESC', $ids)->fetchAll('assoc');
        // who has an Inter Games profile (CompetitiveProfile): a rated game, and not taken off the ranking
        $rated = array_flip(array_column($this->fetchTable('Games')->getConnection()->execute(
            'SELECT r.player_key FROM comp_ratings r WHERE NOT EXISTS (SELECT 1 FROM comp_hidden h WHERE h.player_key = r.player_key)')->fetchAll('assoc'), 'player_key'));
        $out = [];
        foreach ($rows as $r) {
            $r['profile_url'] = isset($rated[$r['player_key']]) ? CompetitiveProfile::url((string)$r['player_key']) : null;
            if ($r['player_id'] && (int)$r['track'] !== 1) {
                $r['player_id'] = null;
                $r['name'] = 'Anonymous';
                $r['picture'] = null;
                $r['profile_url'] = null;
            }
            $out[$r['comp_game_id']][] = $r;
        }

        return $out;
    }

    /**
     * What the All Time Ranking (/players) shows next to a name, for these
     * players, one query each: player type and archetype (PlayerRatings),
     * last week's achievements, name frame / gold badge (QR hunt).
     *
     * @return array{ratings: array, achievements: array, styles: array}
     */
    private function profileBadges(array $ids): array
    {
        if (!$ids) {
            return ['ratings' => [], 'achievements' => [], 'styles' => []];
        }
        $ratings = [];
        foreach ($this->fetchTable('PlayerRatings')->find()
            ->select(['player_id', 'type', 'attack_pct', 'defense_pct', 'combat_pct', 'archetype', 'archetype_pct', 'archetype_rank'])
            ->where(['player_id IN' => $ids])->disableHydration()->all() as $r) {
            $ratings[$r['player_id']] = [
                'type' => $r['type'],
                'type_label' => \App\Command\CalculateRatingsCommand::typeLabel($r['type'], (int)$r['attack_pct'], (int)$r['defense_pct'], (int)$r['combat_pct']),
                'archetype' => $r['archetype'],
                'archetype_pct' => $r['archetype_pct'] !== null ? (int)$r['archetype_pct'] : null,
                'archetype_rank' => $r['archetype_rank'] !== null ? (int)$r['archetype_rank'] : null,
            ];
        }
        $achievements = [];
        foreach ($this->fetchTable('Achievements')->find()
            ->select(['player_id', 'event_type', 'count'])
            ->where(['player_id IN' => $ids, 'week_end' => date('Y-m-d', strtotime('last week sunday')), 'event_type IS NOT' => 'best_on_map'])
            ->disableHydration()->all() as $a) {
            $achievements[$a['player_id']][$a['event_type']] = $a['count'];
        }

        return ['ratings' => $ratings, 'achievements' => $achievements, 'styles' => \App\Service\QrHunt::nameStyles($ids)];
    }

    /** Elo start value, for the templates */
    public static function start(): float
    {
        return CompetitiveRatings::START;
    }
}
