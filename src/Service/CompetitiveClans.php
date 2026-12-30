<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Core\Configure;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;

/**
 * The clans of the Inter Games (/competitive/clans): the clan matches and each
 * clan's record against the others, worked out from the stored games (comp_games,
 * comp_player_stats). Nothing is stored: the clans are the tags in
 * Ladder.competitive.clans.
 *
 * - Member: a player (player_key, so players without a ladder profile count
 *   too) belongs to a clan from the first game they wear its tag, until they
 *   wear another clan's tag. Members often play without the tag; they stay
 *   members.
 * - A protected tag (ClanTags, e.g. ZZ) only counts for a player whose ladder
 *   profile an admin ticked as a member (players.clan_tag).
 * - Clan match: a game of two teams of 2 or more where every player of a team
 *   (CompetitiveTracker::MIN_SHARE of the game or more) is a member of the
 *   same clan, and the two clans differ, and the game ran MIN_MINUTES or longer.
 * - Record: wins, losses and draws of the counted clan matches, and of the
 *   full-length ones the players' ratings do not count because no final
 *   scoreboard was seen or a player left.
 */
class CompetitiveClans
{
    /** A clan match ran at least this long (first to last look); shorter games are left out */
    public const MIN_MINUTES = 14;

    private Connection $conn;

    public function __construct(?Connection $conn = null)
    {
        $this->conn = $conn ?? ConnectionManager::get('default');
    }

    /** The clan's anchor on /competitive/clans: "clan-hrc", "clan-o" for "O*" */
    public static function anchor(string $tag): string
    {
        return 'clan-' . strtolower((string)preg_replace('~[^a-z0-9]~i', '', $tag));
    }

    /** @return list<string> the clan tags, as written in the config */
    public static function tags(): array
    {
        return array_values(array_filter(array_map('strval', (array)Configure::read('Ladder.competitive.clans'))));
    }

    /**
     * The clan whose tag this name carries, or null. As for the protected
     * tags (ClanTags): at the start or the end of the name, apart from one
     * symbol on each side: "HrC|x", "SoF.x", ".vM|x", "x|ZZ", "x|oNe|".
     */
    public static function tagOf(string $name): ?string
    {
        foreach (self::tags() as $tag) {
            $t = preg_quote($tag, '~');
            // a tag that ends in a symbol of its own ("O*") needs none after it: "O*Ainz"
            $after = ctype_alnum(substr($tag, -1)) ? '(?![a-z0-9])' : '';
            $before = ctype_alnum($tag[0]) ? '(?<![a-z0-9])' : '';
            if (preg_match('~^[^a-z0-9]?' . $t . $after . '~i', $name)
                || preg_match('~' . $before . $t . '[^a-z0-9]?$~i', $name)) {
                return $tag;
            }
        }

        return null;
    }

    /**
     * @return array{clans: array<string, array>, matches: list<array>}
     *   clans that played a clan match, by tag, most wins first: tag, wins, losses, draws (counted clan matches), matches (all of them),
     *   versus (opponent tag => wins, losses, draws, counted games only);
     *   matches, latest first: game (comp_games row), clans [CLA => tag, RVSF => tag], winner (tag or null),
     *   score [CLA, RVSF] in `what` (flags / frags), teams [CLA => players, RVSF => players]: name as played in that game, flags, frags, deaths
     */
    public function build(): array
    {
        $tags = self::tags();
        if (!$tags) {
            return ['clans' => [], 'matches' => []];
        }
        $rows = $this->conn->execute(
            'SELECT s.comp_game_id, s.player_key, s.player_id, s.name, s.team, s.share, s.flags, s.frags, s.deaths,
                    p.track, p.cheater, p.clan_tag
             FROM comp_player_stats s
             INNER JOIN comp_games g ON g.id = s.comp_game_id
             LEFT JOIN players p ON p.id = s.player_id
             ORDER BY g.started_at, s.id')->fetchAll('assoc');
        $protected = array_map('strtolower', ClanTags::tags());

        $clanOf = [];   // player_key => their clan as of the row being read
        $games = [];    // game id => team => list of [clan at that game, the player's line of that game]
        foreach ($rows as $r) {
            $key = (string)$r['player_key'];
            $tag = self::tagOf((string)$r['name']);
            if ($tag !== null && in_array(strtolower($tag), $protected, true)
                && strcasecmp((string)$r['clan_tag'], $tag) !== 0) {
                $tag = null; // a protected tag without the admin's tick
            }
            if ($tag !== null) {
                $clanOf[$key] = $tag;
            }
            if (in_array($r['team'], ['CLA', 'RVSF'], true) && (float)$r['share'] >= CompetitiveTracker::MIN_SHARE) {
                // the name as played in that game; opted out of the ladder or banned: "Anonymous", as on the game pages
                $closed = $r['player_id'] !== null && ((int)$r['track'] !== 1 || (int)$r['cheater'] !== 0);
                $games[$r['comp_game_id']][$r['team']][] = [$clanOf[$key] ?? null, [
                    'name' => $closed ? 'Anonymous' : (string)$r['name'],
                    'flags' => (int)$r['flags'], 'frags' => (int)$r['frags'], 'deaths' => (int)$r['deaths'],
                ]];
            }
        }

        // clan matches: both teams of 2 or more, each of one clan, two different clans
        $found = [];
        foreach ($games as $id => $teams) {
            $side = [];
            foreach (['CLA', 'RVSF'] as $team) {
                $clans = array_values(array_unique(array_map(fn($p) => (string)$p[0], $teams[$team] ?? [])));
                if (count($teams[$team] ?? []) < 2 || count($clans) !== 1 || $clans[0] === '') {
                    continue 2;
                }
                $side[$team] = $clans[0];
            }
            if ($side['CLA'] !== $side['RVSF']) {
                $found[$id] = $side;
            }
        }
        $clans = [];
        foreach ($tags as $tag) {
            $clans[$tag] = ['tag' => $tag, 'wins' => 0, 'losses' => 0, 'draws' => 0, 'matches' => 0, 'versus' => []];
        }
        $matches = [];
        if ($found) {
            $ids = array_keys($found);
            $gameRows = $this->conn->execute(
                'SELECT * FROM comp_games WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')
                 ORDER BY started_at DESC', $ids)->fetchAll('assoc');
            foreach ($gameRows as $g) {
                // a restart or a game given up is no clan match: not listed at all (none of them counted)
                if (strtotime((string)$g['ended_at']) - strtotime((string)$g['started_at']) < self::MIN_MINUTES * 60) {
                    continue;
                }
                $side = $found[$g['id']];
                $sc = json_decode((string)$g['team_scores'], true) ?: [];
                $what = in_array($g['mode'], ['ctf', 'htf', 'tktf'], true) ? 'flags' : 'frags';
                $winner = $g['winner'] ? ($side[$g['winner']] ?? null) : null;
                $score = ['CLA' => (int)($sc['CLA'][$what] ?? 0), 'RVSF' => (int)($sc['RVSF'][$what] ?? 0)];
                // A level score is a tie: 5:5 flags is 5:5, whoever has more frags (Pola, 2026-12-24). Since 2026-12-30
                // that is the Inter Games' own result too (CompetitiveTracker, comp_games.winner); kept for uncounted games.
                $tie = $score['CLA'] === $score['RVSF'];
                if ($tie) {
                    $winner = null;
                }
                // The clan record takes every full-length clan match (MIN_MINUTES, above) as it ended, also when
                // the players' ratings do not count it: no final scoreboard seen (whatever the lead: HrC - O*
                // 7:6 of 30 Nov 2026 counts) or a player left (Pola, 2026-12-24)
                $clanCounted = !$g['counted'] && ($winner !== null || $tie)
                    && (str_starts_with((string)$g['reason'], 'ended early') || str_starts_with((string)$g['reason'], 'a player left')
                        || $g['reason'] === CompetitiveTracker::UNSEEN_REASON);
                foreach (['CLA' => 'RVSF', 'RVSF' => 'CLA'] as $team => $other) {
                    $clan = $side[$team];
                    $clans[$clan]['matches']++;
                    if ($g['counted'] || $clanCounted) {
                        $result = $winner === null ? 'draws' : ($winner === $clan ? 'wins' : 'losses');
                        $clans[$clan][$result]++;
                        $clans[$clan]['versus'][$side[$other]] ??= ['wins' => 0, 'losses' => 0, 'draws' => 0];
                        $clans[$clan]['versus'][$side[$other]][$result]++;
                    }
                }
                $matches[] = [
                    'game' => $g,
                    'clans' => $side,
                    'winner' => $winner,
                    'tie' => $tie,
                    'score' => $score,
                    // in the clan record although the game does not count for the players' ratings
                    'clan_counted' => $clanCounted,
                    'what' => $what,
                    'teams' => array_map(function (array $team): array {
                        $lines = array_column($team, 1);
                        usort($lines, fn($a, $b) => [$b['flags'], $b['frags']] <=> [$a['flags'], $a['frags']]);

                        return $lines;
                    }, ['CLA' => $games[$g['id']]['CLA'], 'RVSF' => $games[$g['id']]['RVSF']]),
                ];
            }
        }
        // only the clans that played a clan match
        $clans = array_filter($clans, fn($c) => $c['matches'] > 0);
        // most clan matches played first; then more wins, fewer losses
        uasort($clans, fn($a, $b) => [$b['matches'], $b['wins'], $a['losses']]
            <=> [$a['matches'], $a['wins'], $b['losses']]);

        return ['clans' => $clans, 'matches' => $matches];
    }
}
