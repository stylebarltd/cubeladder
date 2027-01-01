<?php
declare(strict_types=1);

namespace App\Controller;


use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\Http\Cookie\Cookie;
use Cake\Http\Exception\BadRequestException;
use Cake\Log\Log;
use Cake\Utility\Security;

class PlayersController extends AppController
{
    private function getAllRanks(array $gameIds): array
    {
        $players = $this->Players->find()
            ->select([
                'Players.id',
                'total_score' => 'SUM(PlayerStatsPerGame.total_score)'
            ])
            ->innerJoinWith('PlayerStatsPerGame', function ($q) use ($gameIds) {
                return $q->where([
                    'PlayerStatsPerGame.game_id IN' => $gameIds
                ]);
            })
            ->where(['Players.cheater' => false])
            ->group(['Players.id'])
            ->order(['total_score' => 'DESC'])
            ->all()
            ->where(['Players.track'=>1])
            ->toArray();

        $rank = 1;
        $rankMap = [];

        foreach ($players as $player) {
            $rankMap[$player->id] = $rank++;
        }

        return $rankMap;
    }
    /**
     * The Hall of Fame; /players/hall_of_fame/<slug> opens that category
     * (HallOfFameService::CATEGORIES) and shares its card as link preview.
     */
    public function hallOfFame(?string $slug = null)
    {
        // Radar's list left the Hall of Fame: old links open it without a category
        if ($slug !== null && in_array($slug, \App\Service\HallOfFameService::RETIRED_SLUGS, true)) {
            return $this->redirect('/players/hall_of_fame');
        }
        $category = $slug !== null ? \App\Service\HallOfFameService::keyOf($slug) : null;
        if ($slug !== null && $category === null) {
            throw new \Cake\Http\Exception\NotFoundException();
        }
        $this->set('category', $category);
        $top = (new \App\Service\HallOfFameService())->topLists();
        $topHeadshots = $top['headshot'];
        $topSlashes   = $top['slashed'];
        $topGibbed    = $top['gibbed'];
        $topKills     = $top['kills'];
        $topFlags     = $top['flags'];
        $topStreaks   = $top['streak'];

//        $topSteals    = $this->getTopPlayers('stole_the_flag');
//        $topReturned    = $this->getTopPlayers('returned_the_flag');

        $bestFlagHelpers = $top['helper'];
        $topAim       = $top['aim'] ?? [];   // the aim trainer's best rounds (no game, no map)

        // Weekly achievement medals, keyed by player (same source as Players::index)
        $achievePlayers = $this->Players->Achievements->find()
            ->contain(['Players'])
            ->where([
                'week_end' => date('Y-m-d', strtotime('last week sunday')),
                'event_type IS NOT' => 'best_on_map'
            ]);
        $achievementPlayers = [];
        foreach ($achievePlayers as $player) {
            $achievementPlayers[$player->player_id][$player->event_type] = $player->count;
        }

        // CTF rating, rank and type of everyone on the lists
        $ids = [];
        foreach ($top as $list) {
            foreach ($list as $row) {
                $ids[(string)$row->player_id] = true;
            }
        }
        $playerRatings = [];
        if ($ids) {
            foreach ($this->fetchTable('PlayerRatings')->find()->where(['player_id IN' => array_keys($ids)])->disableHydration() as $r) {
                $r['label'] = \App\Command\CalculateRatingsCommand::typeLabel($r['type'], (int)$r['attack_pct'], (int)$r['defense_pct'], (int)$r['combat_pct']);
                $playerRatings[$r['player_id']] = $r;
            }
        }

        // players without a game in the last Activity::ACTIVE_DAYS: their records stay, marked inactive
        $inactivePlayers = [];
        if ($ids) {
            $active = $this->Players->PlayerStatsPerGame->find()
                ->select(['player_id' => 'PlayerStatsPerGame.player_id'])
                ->innerJoinWith('Games')
                ->where(['PlayerStatsPerGame.player_id IN' => array_keys($ids), 'Games.started_at >=' => \App\Utility\Activity::since()])
                ->distinct(['PlayerStatsPerGame.player_id'])
                ->disableHydration()->all()->extract('player_id')->toList();
            $inactivePlayers = array_fill_keys(array_diff(array_keys($ids), array_map('strval', $active)), true);
        }

        $this->set(compact(
            'topHeadshots',
            'topSlashes',
            'topGibbed',
            'topKills',
            'topFlags',
            'topStreaks',
            'bestFlagHelpers',
            'topAim',
            'achievementPlayers',
            'playerRatings',
            'inactivePlayers'
        ));
    }
    /**
     * Hall of Fame categories: template key => field expression over
     * player_stats_per_game. Single source for the HoF page and the
     * personal-records card on the player view.
     */
    /** Hall of Fame: only games since this date count (start of the current ladder rules) */
    public const HOF_SINCE = '2026-03-01';
    /**
     * Hall of Fame: only games of at most this many minutes count (the normal game
     * length) - a 60-minute game beat every record at a normal pace (2026-12-16).
     * Longer games still count for the rankings and stats.
     */
    public const HOF_MAX_MINUTES = 15;

    /**
     * SQL of a Hall of Fame category's value in one game (PlayerStatsPerGame,
     * joined with Games): the sum of its fields, NULL in games of other modes
     * when it is limited to some ('modes'), and NULL on maps that are too small
     * for a flag category ('flagMaps', MapSizes).
     */
    public static function hofExpr(array $cat): string
    {
        $expr = implode(' + ', array_map(fn($f) => "PlayerStatsPerGame.$f", $cat['fields']));
        if (!empty($cat['modes'])) {
            $modes = implode(', ', array_map(fn($m) => "'" . preg_replace('~\W~', '', $m) . "'", $cat['modes']));
            $expr = "CASE WHEN Games.mode IN ($modes) THEN $expr END";
        }
        if (!empty($cat['flagMaps']) && ($small = (new \App\Service\MapSizes())->smallMapIds())) {
            $expr = "CASE WHEN Games.map_id NOT IN ('" . implode("', '", $small) . "') THEN $expr END";
        }

        return $expr;
    }

    public const HOF_CATEGORIES = [
        'kills' => ['title' => 'Most Kills', 'fields' => ['kills']],
        'headshot' => ['title' => 'Most Headshots', 'fields' => ['headshot']],
        // CTF only: a hunt (HTF) or 15 s of carrying (KTF) isn't a capture
        // 'flagMaps': not on maps whose flags stand too close (App\Service\MapSizes)
        'scored_with_the_flag' => ['title' => 'Most Flags scored', 'fields' => ['scored_with_the_flag'], 'modes' => ['ctf'], 'flagMaps' => true],
        'longest_streak' => ['title' => 'Longest Streak', 'fields' => ['longest_streak']],
        'slashed' => ['title' => 'Most Slashes', 'fields' => ['slashed']],
        'gibbed' => ['title' => 'Most Gibbed', 'fields' => ['gibbed']],
        'flag_helper' => ['title' => 'Flag Helper', 'fields' => ['stole_the_flag', 'returned_the_flag'], 'flagMaps' => true],
    ];

    /**
     * One player's best single-game value per Hall of Fame category, with the
     * game it happened in and the player's rank among all tracked players
     * (same game window and tie rules as the Hall of Fame page).
     */
    private function getPlayerRecords(string $playerId): array
    {
        return Cache::remember('player_records_' . $playerId, function () use ($playerId) {
            $psg = $this->Players->PlayerStatsPerGame;
            $since = self::HOF_SINCE;

            // Every tracked player's per-category maximum in one grouped query.
            $select = ['player_id' => 'PlayerStatsPerGame.player_id'];
            foreach (self::HOF_CATEGORIES as $key => $cat) {
                $select[$key] = 'MAX(' . self::hofExpr($cat) . ')';
            }
            $maxima = $psg->find()
                ->select($select)
                ->innerJoinWith('Players')
                ->innerJoinWith('Games')
                ->where(['Games.started_at >=' => $since, 'Games.duration_minutes <=' => self::HOF_MAX_MINUTES, 'Players.track' => 1, 'Players.cheater' => false])
                ->groupBy(['PlayerStatsPerGame.player_id'])
                ->enableHydration(false)
                ->all()
                ->toArray();

            $own = null;
            foreach ($maxima as $row) {
                if ((string)$row['player_id'] === $playerId) {
                    $own = $row;
                    break;
                }
            }
            if (!$own) {
                return [];
            }

            $records = [];
            foreach (self::HOF_CATEGORIES as $key => $cat) {
                $value = (int)$own[$key];
                if ($value <= 0) {
                    continue;
                }
                $expr = self::hofExpr($cat);

                $game = $psg->find()
                    ->select([
                        'game_id' => 'Games.id',
                        'played_at' => 'Games.started_at',
                        'map_name' => 'Maps.name',
                    ])
                    ->innerJoinWith('Games.Maps')
                    ->where(['PlayerStatsPerGame.player_id' => $playerId, 'Games.started_at >=' => $since, 'Games.duration_minutes <=' => self::HOF_MAX_MINUTES, "$expr = " . $value])
                    ->orderDesc('Games.started_at')
                    ->enableHydration(false)
                    ->first();

                $rank = 1;
                foreach ($maxima as $row) {
                    if ((int)$row[$key] > $value) {
                        $rank++;
                    }
                }

                $records[$key] = [
                    'title' => $cat['title'],
                    'value' => $value,
                    'rank' => $rank,
                    'players' => count($maxima),
                    'game_id' => $game['game_id'] ?? null,
                    'map_name' => $game['map_name'] ?? null,
                    'played_at' => $game['played_at'] ?? null,
                ];
            }

            return $records;
        }, 'rankings');
    }

    public function index()
    {

        $sort = $this->request->getQuery('sort', 'rating');

        switch ($sort) {
            case 'points':
                $order = ['total_score' => 'DESC'];
                break;
            case 'kills':
                $order = ['kills' => 'DESC'];
                break;

            case 'headshot':
                $order = ['headshot' => 'DESC'];
                break;

            case 'slashed':
                $order = ['slashed' => 'DESC'];
                break;

            case 'gibbed':
                $order = ['gibbed' => 'DESC'];
                break;

            case 'teamkills':
                $order = ['teamkills' => 'DESC'];
                break;

            case 'kd':
                $order = ['kd_ratio' => 'DESC'];
                break;

            case 'scored_with_the_flag':
                $order = ['scored_with_the_flag' => 'DESC'];
                break;

            default:
                $order = ['total_score' => 'DESC'];
        }

        // The ranking only changes when new games are imported, so the whole
        // (fairly expensive) aggregate is cached per sort and rebuilt on
        // demand. ProcessLogsCommand clears the 'rankings' cache after ingest.
        // region filter: ?continent=europe or ?country=th (the best of a smaller pool:
        // from REGION_MIN_POINTS in the last 12 months instead of MIN_POINTS)
        $continentSlugs = array_combine(array_map(fn($n) => strtolower(str_replace(' ', '-', $n)), \App\Utility\Continents::NAMES), array_keys(\App\Utility\Continents::NAMES));
        $continent = $continentSlugs[strtolower((string)$this->request->getQuery('continent', ''))] ?? null;
        $country = preg_match('/^[a-z]{2}$/i', (string)$this->request->getQuery('country', '')) ? strtoupper((string)$this->request->getQuery('country')) : null;
        $minPoints = $continent || $country ? self::REGION_MIN_POINTS : self::MIN_POINTS;

        // only active players (a game in the last Activity::ACTIVE_DAYS)
        $players = array_values(array_filter($this->rankedPlayers($sort, $order, $minPoints),
            fn($p) => \App\Utility\Activity::isActive($p->last_seen)));

        // the filter menu: continents and countries of everyone from REGION_MIN_POINTS, with counts
        $regionCounts = ['continents' => [], 'countries' => []];
        foreach ($this->rankedPlayers('points', ['total_score' => 'DESC'], self::REGION_MIN_POINTS) as $p) {
            if (!$p->country || !\App\Utility\Activity::isActive($p->last_seen)) {
                continue;
            }
            $code = strtoupper($p->country);
            $regionCounts['countries'][$code] = ($regionCounts['countries'][$code] ?? 0) + 1;
            if ($c = \App\Utility\Continents::of($code)) {
                $regionCounts['continents'][$c] = ($regionCounts['continents'][$c] ?? 0) + 1;
            }
        }
        arsort($regionCounts['continents']);
        arsort($regionCounts['countries']);

        if ($continent || $country) {
            $players = array_values(array_filter($players, fn($p) => $country
                ? strtoupper((string)$p->country) === $country
                : \App\Utility\Continents::of($p->country) === $continent));
        }

        // CTF rating (bin/cake CalculateRatings) - looked up per request, as
        // it is recalculated after the import that clears the cache above
        $this->attachRatings($players, $sort);

        // Rates (default) or the plain totals of the last 12 months (?view=totals)
        $totals = $this->request->getQuery('view') === 'totals';
        if (!$totals) {
            $players = $this->rateRanking($players, $sort);
        }

        $achievePlayers = $this->Players->Achievements->find()
            ->contain(['Players'])
            ->where([
                'week_end'=>date('Y-m-d', strtotime('last week sunday')),
                'event_type IS NOT' => 'best_on_map'
            ]);
        $achievementPlayers=[];
        foreach($achievePlayers as $player){
            $achievementPlayers[$player->player_id][$player->event_type]=$player->count;
        }

        $this->set(compact('players', 'sort', 'achievementPlayers', 'continent', 'country', 'minPoints', 'regionCounts', 'totals'));
    }

    /** Playing time in the last 12 months to be ranked by a rate (per 10 min, % of kills, ...) */
    public const RATE_MIN_MINUTES = 300;

    /**
     * The All Time Ranking by rates instead of totals: totals mostly rank who
     * played the most. Kills per 10 minutes, headshot / gib / slash kills as
     * % of the kills, flags per hour, teamkills per 100 kills (fewest first)
     * and points per game. Sorting by a rate needs RATE_MIN_MINUTES played.
     */
    private function rateRanking(array $players, string $sort): array
    {
        $rate = fn($n, $per) => $per > 0 ? $n / $per : 0.0;
        foreach ($players as $p) {
            $mins = (int)$p->minutes;
            $kills = (int)$p->stats['kills'];
            $p->rates = [
                'points' => $rate((float)$p->total_score, (int)$p->games),
                'kills' => $rate($kills * 10, $mins),
                'headshot' => $rate($p->stats['headshot'] * 100, $kills),
                'gibbed' => $rate($p->stats['gibbed'] * 100, $kills),
                'slashed' => $rate($p->stats['slashed'] * 100, $kills),
                'scored_with_the_flag' => $rate($p->stats['scored_with_the_flag'] * 60, $mins),
                'teamkills' => $rate($p->stats['teamkills'] * 100, $kills),
            ];
        }
        if (!isset(self::RATE_SORTS[$sort])) {
            return $players;
        }
        $players = array_values(array_filter($players, fn($p) => (int)$p->minutes >= self::RATE_MIN_MINUTES));
        $dir = self::RATE_SORTS[$sort];
        usort($players, fn($a, $b) => $dir * ($b->rates[$sort] <=> $a->rates[$sort]) ?: (int)$b->total_score <=> (int)$a->total_score);

        return $players;
    }

    /** The rate sorts: 1 = highest first, -1 = lowest first */
    private const RATE_SORTS = ['points' => 1, 'kills' => 1, 'headshot' => 1, 'gibbed' => 1, 'slashed' => 1, 'scored_with_the_flag' => 1, 'teamkills' => -1];

    /** Points in the last 12 months (RankingPeriod) to be in the All Time Ranking, and in a continent / country filter of it */
    public const MIN_POINTS = 5000;
    public const REGION_MIN_POINTS = 1000;

    /**
     * Everyone with $minPoints in the last 12 months and their summed stats, sorted.
     */
    private function rankedPlayers(string $sort, array $order, int $minPoints): array
    {
        return Cache::remember('players_index_' . $sort . '_' . $minPoints, function () use ($order, $sort, $minPoints) {
            // players who participated in the games of the last 12 months + aggregated stats.
            //
            // All sums are computed in SQL. We used to eager-load every
            // PlayerStatsPerGame row (~44k entities) just to re-sum them in PHP,
            // which was the main bottleneck on this page. Filtering on
            // Games.started_at directly (instead of a multi-thousand-id IN list
            // built by getThisYearGameIds()) keeps the query index-friendly.
            $players = $this->Players->find()
                ->select([
                    'Players.id',
                    'Players.name',
                    'Players.country',
                    'Players.picture',
                    'total_score' => 'SUM(PlayerStatsPerGame.total_score)',
                    'avg_score' => 'ROUND(AVG(PlayerStatsPerGame.total_score))',
                    'headshot' => 'SUM(PlayerStatsPerGame.headshot)',
                    'kills' => 'SUM(PlayerStatsPerGame.kills)',
                    'deaths' => 'SUM(PlayerStatsPerGame.deaths)',
                    'slashed' => 'SUM(PlayerStatsPerGame.slashed)',
                    'gibbed' => 'SUM(PlayerStatsPerGame.gibbed)',
                    'teamkills' => 'SUM(PlayerStatsPerGame.teamkills)',
                    'scored_with_the_flag' => 'SUM(PlayerStatsPerGame.scored_with_the_flag)',
                    // Weapon breakdown fields consumed by LayoutHelper::weapon()
                    'shredded' => 'SUM(PlayerStatsPerGame.shredded)',
                    'sprayed' => 'SUM(PlayerStatsPerGame.sprayed)',
                    'punctured' => 'SUM(PlayerStatsPerGame.punctured)',
                    'splattered' => 'SUM(PlayerStatsPerGame.splattered)',
                    'peppered' => 'SUM(PlayerStatsPerGame.peppered)',
                    'picked_off' => 'SUM(PlayerStatsPerGame.picked_off)',
                    'busted' => 'SUM(PlayerStatsPerGame.busted)',
                    'games' => \App\Model\Table\PlayerStatsPerGameTable::countedGamesSql(),
                    // time on a team (older games without it: the game length) for the per-minute rates
                    'minutes' => 'SUM(COALESCE(PlayerStatsPerGame.minutes_played, Games.duration_minutes, 0))',
                    'last_seen' => 'MAX(Games.started_at)',
                    // Game id of that most-recent game, so the date can link to it
                    'last_game_id' => '(SELECT ps2.game_id FROM player_stats_per_game ps2 '
                        . 'INNER JOIN games g2 ON g2.id = ps2.game_id '
                        . 'WHERE ps2.player_id = Players.id AND g2.inaccurate = 0 '
                        . 'ORDER BY g2.started_at DESC LIMIT 1)',
                ])
                ->innerJoinWith('PlayerStatsPerGame.Games', function ($q) {
                    return $q->where(['Games.started_at >=' => \App\Service\RankingPeriod::since()]);
                })
                ->where(['Players.track' => 1, 'Players.cheater' => false])
                ->group(['Players.id'])
                ->having([
                    'SUM(PlayerStatsPerGame.total_score) >=' => $minPoints
                ])
                ->order($order)
                ->all();

            $players->each(function ($player) {
                $kills  = (int)$player->kills;
                $deaths = (int)$player->deaths;

                $player->stats = [
                    'kills'                => $kills,
                    'deaths'               => $deaths,
                    'kd_ratio'             => $deaths > 0 ? round($kills / $deaths, 2) : $kills,
                    'headshot'             => (int)$player->headshot,
                    'teamkills'            => (int)$player->teamkills,
                    'gibbed'               => (int)$player->gibbed,
                    'slashed'              => (int)$player->slashed,
                    'scored_with_the_flag' => (int)$player->scored_with_the_flag,
                    'shredded'             => (int)$player->shredded,
                    'sprayed'              => (int)$player->sprayed,
                    'punctured'            => (int)$player->punctured,
                    'splattered'           => (int)$player->splattered,
                    'peppered'             => (int)$player->peppered,
                    'picked_off'           => (int)$player->picked_off,
                    'busted'               => (int)$player->busted,
                ];
            });

            // kd_ratio is derived in PHP, so it can't be ordered in SQL.
            if ($sort === 'kd') {
                return $players
                    ->sortBy(fn($p) => $p->stats['kd_ratio'], SORT_DESC, SORT_NUMERIC)
                    ->toList();
            }

            return $players->toList();
        }, 'rankings');
    }
    /**
     * CTF rating and type (bin/cake CalculateRatings) for the ranking boards -
     * looked up per request, as they are recalculated after the import that
     * clears the cached rankings. Sorting by rating (or skill) puts unrated
     * players (fewer than 20 CTF games) last, by points.
     */
    /**
     * The players before and after this one in the All Time Ranking (by CTF
     * rating, active players only), for the arrows on the player page.
     * Empty when the player is not in the ranking.
     *
     * @return array{rank?: int, prev?: ?\App\Model\Entity\Player, next?: ?\App\Model\Entity\Player}
     */
    private function rankingNeighbours(string $playerId): array
    {
        $players = array_values(array_filter($this->rankedPlayers('rating', ['total_score' => 'DESC'], self::MIN_POINTS),
            fn($p) => \App\Utility\Activity::isActive($p->last_seen)));
        $this->attachRatings($players, 'rating');
        foreach ($players as $i => $p) {
            if ((string)$p->id === $playerId) {
                return ['rank' => $i + 1, 'prev' => $players[$i - 1] ?? null, 'next' => $players[$i + 1] ?? null];
            }
        }

        return [];
    }

    private function attachRatings(array &$players, string $sort): void
    {
        $ratings = $this->fetchTable('PlayerRatings')->find()
            ->select(['player_id', 'rating', 'trend', 'skill', 'skill_trend', 'type', 'attack_pct', 'defense_pct', 'combat_pct', 'archetype', 'archetype_pct', 'archetype_rank'])
            ->disableHydration()->all()->indexBy('player_id')->toArray();
        foreach ($players as $player) {
            $r = $ratings[$player->id] ?? null;
            $player->rating = $r ? (float)$r['rating'] : null;
            $player->rating_trend = isset($r['trend']) ? (float)$r['trend'] : null;
            $player->skill = isset($r['skill']) ? (float)$r['skill'] : null;
            $player->skill_trend = isset($r['skill_trend']) ? (float)$r['skill_trend'] : null;
            $player->player_type = $r['type'] ?? null;
            $player->player_type_label = $r
                ? \App\Command\CalculateRatingsCommand::typeLabel($r['type'], (int)$r['attack_pct'], (int)$r['defense_pct'], (int)$r['combat_pct'])
                : null;
            $player->archetype = $r['archetype'] ?? null;
            $player->archetype_pct = isset($r['archetype_pct']) ? (int)$r['archetype_pct'] : null;
            $player->archetype_rank = isset($r['archetype_rank']) ? (int)$r['archetype_rank'] : null;
        }
        if ($sort === 'rating') {
            usort($players, fn($a, $b) => [$b->rating ?? -1, (int)$b->total_score] <=> [$a->rating ?? -1, (int)$a->total_score]);
        } elseif ($sort === 'skill') {
            usort($players, fn($a, $b) => [$b->skill ?? -1, (int)$b->total_score] <=> [$a->skill ?? -1, (int)$a->total_score]);
        }
    }

    private function getPlayerRank(string $playerId, array $gameIds): int
    {
        $ranking = $this->getPlayerRanking($gameIds);

        $rank = 1;

        foreach ($ranking as $player) {
            if ($player->id === $playerId) {
                return $rank;
            }
            $rank++;
        }

        return 0; // not found
    }


    private function getPlayerRanking(array $gameIds)
    {
        $query = $this->Players->find();

        $query
            ->select([
                'Players.id',
                'Players.name',
                'total_score' => $query->func()->sum('PlayerStatsPerGame.total_score')
            ])
            ->innerJoinWith('PlayerStatsPerGame', function ($q) use ($gameIds) {
                return $q->where([
                    'PlayerStatsPerGame.game_id IN' => $gameIds
                ]);
            })
            ->where(['Players.cheater' => false])
            ->groupBy(['Players.id'])
            ->orderDesc('total_score');

        return $query->all();
    }
    public function select()
    {
        $this->request->allowMethod(['post']);

        $playerId = (string)$this->request->getData('player_id');

        if (!$playerId) {
            throw new BadRequestException('Missing player_id');
        }

        // Optional: verify player actually exists
        $Players = $this->fetchTable('Players');

        $player = $Players->find()
            ->where(['id' => $playerId])
            ->first();

        // Only players that played from this IP can be picked
        if (!$player || $player->ip !== $this->request->clientIp()) {
            throw new BadRequestException('Invalid player');
        }

        // Write encrypted cookie (middleware will encrypt it)
        $this->writePlayerCookie($player->id);

        return $this->redirect($this->referer());
    }


    public function thelast100()
    {

        $sort = $this->request->getQuery('sort', 'rating');

        switch ($sort) {
            case 'points':
                $order = ['total_score' => 'DESC'];
                break;

            case 'headshot':
                $order = ['headshot' => 'DESC'];
                break;

            case 'kills':
                $order = ['kills' => 'DESC'];
                break;

            case 'slashed':
                $order = ['slashed' => 'DESC'];
                break;

            case 'gibbed':
                $order = ['gibbed' => 'DESC'];
                break;

            case 'teamkills':
                $order = ['teamkills' => 'DESC'];
                break;

            case 'kd':
                $order = ['kd_ratio' => 'DESC'];
                break;

            case 'scored_with_the_flag':
                $order = ['scored_with_the_flag' => 'DESC'];
                break;

            default:
                $order = ['total_score' => 'DESC'];
        }

        $theLast100GameIds = $this->getLastGameIds();

        // players who participated in those games + stats from those games
        $players = $this->Players->find()
            ->select([
                'Players.id',
                'Players.name',
                'Players.country',
                'Players.picture',
                'total_score' => 'SUM(PlayerStatsPerGame.total_score)',
                'avg_score' => 'ROUND(AVG(PlayerStatsPerGame.total_score))',
                'headshot' => 'SUM(PlayerStatsPerGame.headshot)',
                'kills' => 'SUM(PlayerStatsPerGame.kills)',
                'slashed' => 'SUM(PlayerStatsPerGame.slashed)',
                'gibbed' => 'SUM(PlayerStatsPerGame.gibbed)',
                'teamkills' => 'SUM(PlayerStatsPerGame.teamkills)',
                'gibbed' => 'SUM(PlayerStatsPerGame.gibbed)',
                'scored_with_the_flag' => 'SUM(PlayerStatsPerGame.scored_with_the_flag)',
                'games' => \App\Model\Table\PlayerStatsPerGameTable::countedGamesSql(),
                // last seen anywhere (as on the All Time Ranking), linking to that game
                'last_seen' => '(SELECT MAX(g2.started_at) FROM player_stats_per_game ps2 '
                    . 'INNER JOIN games g2 ON g2.id = ps2.game_id '
                    . 'WHERE ps2.player_id = Players.id AND g2.inaccurate = 0)',
                'last_game_id' => '(SELECT ps2.game_id FROM player_stats_per_game ps2 '
                    . 'INNER JOIN games g2 ON g2.id = ps2.game_id '
                    . 'WHERE ps2.player_id = Players.id AND g2.inaccurate = 0 '
                    . 'ORDER BY g2.started_at DESC LIMIT 1)',
            ])
            ->innerJoinWith('PlayerStatsPerGame', function ($q) use ($theLast100GameIds) {
                return $q->where([
                    'PlayerStatsPerGame.game_id IN' => $theLast100GameIds
                ]);
            })
            ->where(['track'=>1, 'cheater' => false])
            ->group(['Players.id'])
            ->order($order)
            ->contain([
                'PlayerStatsPerGame' => function ($q) use ($theLast100GameIds) {
                    return $q->where([
                        'PlayerStatsPerGame.game_id IN' => $theLast100GameIds
                    ]);
                }
            ])
            ->all();

        $players->map(function ($player) {

                $stats = [
                    'kills' => 0,
                    'deaths' => 0,
                    'kd_ratio' => 0,
                    'tk_ratio' => 0,
                    'headshot' => 0,
                    'teamkills' => 0,
                    'gibbed' => 0,
                    'slashed' => 0,
                    'peppered' => 0, //shotgun
                    'shredded' => 0, //rifle
                    'sprayed' => 0, //smg
                    'punctured' => 0, //sniper
                    'splattered' => 0, //shotgun
                    'picked_off' => 0, //carabine
                    'busted' => 0, //pistol
                    'suicided' => 0,
                    'stole_the_flag' => 0,
                    'scored_with_the_flag' => 0
                ];

                foreach ($player->player_stats_per_game as $ps) {
                    $stats['teamkills'] += $ps->teamkills;
                    $stats['kills'] += $ps->kills;
                    $stats['deaths'] += $ps->deaths;
                    $stats['headshot'] += $ps->headshot;
                    $stats['gibbed'] += $ps->gibbed;
                    $stats['slashed'] += $ps->slashed;
                    $stats['shredded'] += $ps->shredded;
                    $stats['peppered'] += $ps->peppered;
                    $stats['sprayed'] += $ps->sprayed;
                    $stats['punctured'] += $ps->punctured;
                    $stats['splattered'] += $ps->splattered;
                    $stats['picked_off'] += $ps->picked_off;
                    $stats['busted'] += $ps->busted;
                    $stats['suicided'] += $ps->suicided;
                    $stats['stole_the_flag'] += $ps->stole_the_flag;
                    $stats['scored_with_the_flag'] += $ps->scored_with_the_flag;
                }

            $stats['kd_ratio'] = $stats['deaths'] > 0
                ? round($stats['kills'] / $stats['deaths'], 2)
                : $stats['kills'];


                $player->stats = $stats;

                return $player;
            })
            ->toArray();


        $players = is_array($players) ? array_values($players) : $players->toList();
        // kd_ratio is worked out in PHP, so it is sorted here
        if ($sort === 'kd') {
            usort($players, fn($a, $b) => $b->stats['kd_ratio'] <=> $a->stats['kd_ratio']);
        }
        $this->attachRatings($players, $sort);

        $lastGameDateRange = $this->getGameDateRange();

        $achievePlayers = $this->Players->Achievements->find()
            ->contain(['Players'])
            ->where([
                'week_end'=>date('Y-m-d', strtotime('last week sunday')),
                'event_type IS NOT' => 'best_on_map'
                ]);
        $achievementPlayers=[];
        foreach($achievePlayers as $player){
            $achievementPlayers[$player->player_id][$player->event_type]=$player->count;
        }

        $this->set(compact('players', 'sort', 'lastGameDateRange', 'achievementPlayers'));
    }
    /**
     * "This was my profile": the visitor's own player (identity + IP) asks
     * the admin to merge $oldId into it. GET shows both, POST sends the
     * request (merge_requests + a message to the admin).
     */
    public function claim(string $oldId)
    {
        $me = $this->request->getAttribute('identity');
        if (!$this->ownsPlayer($me)) {
            $this->Flash->error($this->ownershipHint('merge an old profile into yours'));

            return $this->redirect(['action' => 'view', $oldId]);
        }
        $old = $this->Players->find()->where(['id' => $oldId])->first();
        if ($old === null || $old->id === $me->id) {
            $this->Flash->error($old === null ? 'That profile no longer exists - maybe it is merged already.' : 'That is your current profile.');

            return $this->redirect(['action' => 'view', $me->id]);
        }

        $Requests = $this->fetchTable('MergeRequests');
        $open = $Requests->find()->where(['from_id' => $old->id, 'to_id' => $me->id, 'status IN' => ['pending', 'asked']])->first();
        $merger = new \App\Service\PlayerMerger();

        if ($this->request->is('post')) {
            if ($open && $open->status === 'pending') {
                $this->Flash->success('Already sent - the admin merges it soon.');

                return $this->redirect(['action' => 'view', $me->id]);
            }
            $request = $open ?? $Requests->newEmptyEntity();
            $Requests->patchEntity($request, [
                'from_id' => $old->id, 'to_id' => $me->id, 'requested_by' => $me->id, 'status' => 'pending',
                'note' => mb_substr(trim((string)$this->request->getData('note')), 0, 1000) ?: null,
            ], ['accessibleFields' => ['*' => true]]);
            $Requests->saveOrFail($request);

            $adminId = ((array)Configure::read('Ladder.admins'))[0] ?? null;
            if ($adminId) {
                $Messages = $this->fetchTable('Messages');
                $Messages->save($Messages->newEntity([
                    'sender_id' => $me->id, 'receiver_id' => $adminId, 'is_read' => 0,
                    'body' => sprintf("**Merge request**
%s says %s was their old profile.%s
%s",
                        $me->name, $old->name, $request->note ? "
" . $request->note : '',
                        \Cake\Routing\Router::url(['controller' => 'Admin', 'action' => 'index'], true)),
                ], ['accessibleFields' => ['*' => true]]));
            }
            $this->Flash->success(sprintf('Sent! The admin merges %s into your profile soon - you get a message when it is done.', $old->name));

            return $this->redirect(['action' => 'view', $me->id]);
        }

        $this->set([
            'old' => $merger->profile($old->id),
            'me' => $merger->profile($me->id),
            'pending' => $open && $open->status === 'pending',
        ]);
    }

    /** Days of games the average ping is taken over (connections change) */
    public const PING_DAYS = 90;

    /**
     * The player's average ping over the last PING_DAYS, per server and over
     * all (weighted by minutes played): avg_ping is the mean of a game's minute
     * scoreboards, filled since Oct 2026. Null without such games.
     */
    private function averagePing(string $playerId): ?array
    {
        $rows = $this->Players->getConnection()->execute(
            'SELECT g.server_name, SUM(s.avg_ping * s.minutes_played) / SUM(s.minutes_played) ping, SUM(s.minutes_played) minutes
             FROM player_stats_per_game s
             INNER JOIN games g ON g.id = s.game_id
             WHERE s.player_id = ? AND s.avg_ping IS NOT NULL AND s.minutes_played > 0
               AND g.started_at > NOW() - INTERVAL ' . self::PING_DAYS . ' DAY
             GROUP BY g.server_name ORDER BY minutes DESC',
            [$playerId])->fetchAll('assoc');
        $minutes = array_sum(array_column($rows, 'minutes'));
        if (!$minutes) {
            return null;
        }

        return [
            'all' => (int)round(array_sum(array_map(fn($r) => $r['ping'] * $r['minutes'], $rows)) / $minutes),
            'servers' => array_map(fn($r) => ['server' => $r['server_name'], 'ping' => (int)round((float)$r['ping'])], $rows),
        ];
    }

    public function view(string $id)
    {
        // a merged profile: on to the one it is part of now
        if (!$this->Players->exists(['id' => $id])) {
            $merged = $this->fetchTable('PlayerMerges')->find()->where(['from_id' => $id])->first();
            if ($merged) {
                return $this->redirect(['action' => 'view', $merged->to_id], 301);
            }
        }

        $theLast100GameIds = $this->getLastGameIds();

        $player = $this->Players->get($id, [
            'contain' => [
                'Achievements' => ['Maps'],
                'PlayerStatsPerGame' => function ($q) use ($theLast100GameIds) {
                    return $q
                        // listed (marked inaccurate), but kept out of charts and sums
                        ->applyOptions(['includeInaccurate' => true])
//                        ->where([
//                            'PlayerStatsPerGame.game_id IN' => $theLast100GameIds
//                        ])
                        ->contain([
                            'Games' => ['Maps']
                        ])
                        ->limit(100)
                        ->where(['Games.ended_at IS NOT NULL'])
                        ->orderDesc('Games.started_at');
                },
            ]
        ]);
        // Owner (identity + same IP) gets the edit button and still sees
        // their page when they opted out of tracking; so does the admin
        $canEdit = $this->ownsPlayer($player);
        $this->set('canEdit', $canEdit);
        if ($player->track == 0 && !$canEdit && !$this->isAdmin()) {
            $this->Flash->error('No profile found!');
            return $this->redirect(['action' => 'index']);
        }
        $authPlayer = $this->request->getAttribute('identity');
        if ($authPlayer && $player->id!=$authPlayer->id){
            $player->views++;
            $this->Players->save($player);
        }

        // -----------------------------
        // Aggregate basic totals
        // -----------------------------
        $totalKills  = 0;
        $totalDeaths = 0;
        $totalScore  = 0;
        $gamesData   = [];

        // -----------------------------
        // Aggregate ALL stat fields
        // -----------------------------
        $excludedStatFields = [
            'id',
            'game_id',
            'player_id',
            'kd_ratio',
            'total_score',
            'game',
        ];

        $statSums = [];
        $gamesDataGlobal=[];

        if (!empty($player->player_stats_per_game)) {
            // Detect stat columns dynamically
            $statFields = array_diff(
                array_keys($player->player_stats_per_game[0]->toArray()),
                $excludedStatFields
            );

            // Init sums
            foreach ($statFields as $field) {
                $statSums[$field] = 0;
            }
            $gamesData = [];              // all games
$gamesDataGlobal = [];        // games inside lastGameIds
            $lastGameLookup = array_flip($theLast100GameIds);

            //debug($player->player_stats_per_game);
            foreach ($player->player_stats_per_game as $stat) {


                $gameData = [
                    'game_id'   => $stat->game->id,
                    'map_name'  => $stat->game->map->name,
                    'played_at' => $stat->game->started_at->format('D, dS M'),
                    'map_image' => ($picture = \App\View\Helper\LayoutHelper::mapPicture($stat->game->map->name, (string)$stat->game->id)) !== null
                        ? \App\View\Helper\LayoutHelper::mapUrl($picture)
                        : '/img/bullet.jpg',
                    'score'     => $stat->total_score,
                    'kills'     => $stat->kills,
                    'deaths'    => $stat->deaths,
                    'kd_ratio'  => $stat->kd_ratio,
                    'flags'     => (int)$stat->scored_with_the_flag,
                ];

                // charts: no inaccurate games and no short appearances
                // (under PlayerStatsPerGameTable::MIN_MINUTES on a team)
                $short = $stat->minutes_played !== null
                    && $stat->minutes_played < \App\Model\Table\PlayerStatsPerGameTable::MIN_MINUTES;
                if (!$stat->game->inaccurate && !$short) {
                    $gamesData[] = $gameData;
                }

                // if game is inside global 100 → push to second list
//                if (in_array($stat->game_id, $theLast100GameIds, true)) {
//                    $gamesDataGlobal[] = $gameData;
//                }

                if (isset($lastGameLookup[$stat->game_id])) {

//                // Basic totals
                    $totalKills  += $stat->kills;
                    $totalDeaths += $stat->deaths;
                    $totalScore  += $stat->total_score;

                    $gamesDataGlobal[$stat->game_id] = $gameData;
                                    // Dynamic stat sums
                    foreach ($statFields as $field) {
                        $statSums[$field] += (int)($stat->{$field} ?? 0);
                    }
                }

            }

        }

        // per-game CTF rating (player_game_ratings, only counted CTF games) for the form chart
        if ($gamesData) {
            $gameRatings = array_column(\Cake\Datasource\ConnectionManager::get('default')->selectQuery(['game_id', 'rating'], 'player_game_ratings')
                ->where(['player_id' => $player->id, 'game_id IN' => array_column($gamesData, 'game_id')])
                ->execute()->fetchAll('assoc'), 'rating', 'game_id');
            foreach ($gamesData as &$gameData) {
                $gameData['rating'] = isset($gameRatings[$gameData['game_id']]) ? round((float)$gameRatings[$gameData['game_id']], 1) : null;
            }
            unset($gameData);
        }

        // Derived stat
        $kdRatio = $totalDeaths ? $totalKills / $totalDeaths : $totalKills;

        // Optional: sort stats by highest value
        arsort($statSums);

        $lastGameDateRange = $this->getGameDateRange();

        $gameIds = $this->getThisYearGameIds();

        $player->rankTheLast100 = $this->getPlayerRank($player->id, $theLast100GameIds);
        // place in the All Time Ranking by points (active players with MIN_POINTS in the last 12 months), 0 = not in it
        $player->rankAllTime = 0;
        $place = 0;
        foreach ($this->rankedPlayers('points', ['total_score' => 'DESC'], self::MIN_POINTS) as $p) {
            if (\App\Utility\Activity::isActive($p->last_seen)) {
                $place++;
                if ($p->id === $player->id) {
                    $player->rankAllTime = $place;
                    break;
                }
            }
        }

        // Nemesis stats (kill_pairs is only filled since Sep 2026, no backfill)
        $conn = \Cake\Datasource\ConnectionManager::get('default');
        $nemeses = $conn->execute(
            'SELECT p.id, p.name, p.country, p.picture, SUM(kp.kills) n FROM kill_pairs kp
             JOIN players p ON p.id = kp.killer_id
             JOIN games g ON g.id = kp.game_id AND g.inaccurate = 0 WHERE kp.victim_id = ?
             GROUP BY p.id, p.name, p.country, p.picture HAVING n > 0 ORDER BY n DESC LIMIT 10',
            [$player->id]
        )->fetchAll('assoc');
        $victims = $conn->execute(
            'SELECT p.id, p.name, p.country, p.picture, SUM(kp.kills) n FROM kill_pairs kp
             JOIN players p ON p.id = kp.victim_id
             JOIN games g ON g.id = kp.game_id AND g.inaccurate = 0 WHERE kp.killer_id = ?
             GROUP BY p.id, p.name, p.country, p.picture HAVING n > 0 ORDER BY n DESC LIMIT 10',
            [$player->id]
        )->fetchAll('assoc');
        $records = $this->getPlayerRecords((string)$player->id);
        // the aim trainer's best round next to the game records (Hall of Fame category 'aim')
        if ($aimRecord = (new \App\Service\AimTrainer())->personalRecord((string)$player->id)) {
            $records['aim'] = $aimRecord;
        }
        // and Radar's
        if ($radarRecord = (new \App\Service\Radar())->personalRecord((string)$player->id)) {
            $records['radar'] = $radarRecord;
        }

        // Most played map (counted games) - the page background
        $favoriteMap = $this->Players->PlayerStatsPerGame->find()
            ->select(['name' => 'Maps.name', 'n' => \App\Model\Table\PlayerStatsPerGameTable::countedGamesSql()])
            ->innerJoinWith('Games.Maps')
            ->where(['PlayerStatsPerGame.player_id' => $player->id])
            ->groupBy(['Maps.id', 'Maps.name'])
            ->orderByDesc('n')
            ->disableHydration()
            ->first();

        // Time played: minutes on a team, summed over all counted games and
        // over the last 100 (games without a known time are left out)
        $minutes = fn(array $where) => (int)($this->Players->PlayerStatsPerGame->find()
            ->select(['m' => 'SUM(PlayerStatsPerGame.minutes_played)'])
            ->where(['PlayerStatsPerGame.player_id' => $player->id] + $where)
            ->disableHydration()
            ->first()['m'] ?? 0);
        $timePlayed = [
            'all' => $minutes([]),
            'last100' => $theLast100GameIds ? $minutes(['PlayerStatsPerGame.game_id IN' => $theLast100GameIds]) : 0,
        ];

        // CTF rating and player type (bin/cake CalculateRatings)
        $PlayerRatings = $this->fetchTable('PlayerRatings');
        $rating = $PlayerRatings->find()->where(['player_id' => $player->id])->first();
        $ratedPlayers = $rating ? $PlayerRatings->find()->count() : 0;

        // Last seen: the player's latest game (inaccurate ones too - they were there)
        $lastSeen = $conn->execute(
            'SELECT g.id, g.started_at FROM player_stats_per_game p
             INNER JOIN games g ON g.id = p.game_id
             WHERE p.player_id = ? ORDER BY g.started_at DESC LIMIT 1',
            [$player->id]
        )->fetch('assoc') ?: null;

        // Milestones (bin/cake CalculateMilestones) and fun facts
        $milestones = $this->fetchTable('PlayerMilestones')->find()
            ->where(['player_id' => $player->id])
            ->orderBy(['reached_at' => 'ASC'])
            ->all()->toList();
        $progressRow = $this->fetchTable('PlayerMilestoneProgress')->find()->where(['player_id' => $player->id])->first();
        $milestoneProgress = $progressRow ? (json_decode($progressRow->progress, true) ?: []) : [];
        $funFacts = $milestoneProgress ? $this->funFacts((string)$player->id) : [];
        $weapons = $this->weaponsOfChoice((string)$player->id);

        // duels won against much stronger players (UpsetService)
        $upsets = (new \App\Service\UpsetService())->forPlayer($player->id);
        $this->set('upsets', $upsets);
        $this->set('rankingNav', $this->rankingNeighbours((string)$player->id));

        $ping = $this->averagePing((string)$player->id);

        // accuracy and damage per minute over the games the live loop saw (since Oct 2026)
        $live = $this->Players->getConnection()->execute(
            'SELECT COUNT(*) games, SUM(s.damage) damage, SUM(s.shot_damage) shot, SUM(s.minutes_played) mins
             FROM player_stats_per_game s INNER JOIN games g ON g.id = s.game_id
             WHERE s.player_id = ? AND s.shot_damage > 0 AND g.inaccurate = 0',
            [$player->id])->fetch('assoc');
        $accuracy = !empty($live['shot']) ? [
            'pct' => (int)round($live['damage'] / $live['shot'] * 100),
            'games' => (int)$live['games'],
            'dpm' => $live['mins'] > 0 ? (int)round($live['damage'] / $live['mins']) : null,
        ] : null;

        $qrLevel = (new \App\Service\QrHunt())->level((string)$player->id);   // QR hunt badge
        $qrProfile = (new \App\Service\QrHunt())->profile((string)$player->id);   // QR hunt unlocks: card style, text
        $weaponTint = \App\Service\QrHunt::unlocked($qrLevel, 'weapons') ? (\App\Service\QrHunt::WEAPON_COLORS[$qrProfile['weapon_color'] ?? ''][1] ?? null) : null;
        $nameStyle = \App\Service\QrHunt::nameStyles([(string)$player->id])[(string)$player->id] ?? null;   // QR hunt: name frame, gold badge
        // QR hunt: the map behind the profile header (unlock 'banner'), only while its screenshot exists
        $banner = \App\Service\QrHunt::unlocked($qrLevel, 'banner') && !empty($qrProfile['banner_map'])
            && is_file(WWW_ROOT . 'img/maps/' . basename((string)$qrProfile['banner_map']) . '.jpg')
            ? \App\View\Helper\LayoutHelper::mapUrl(basename((string)$qrProfile['banner_map']) . '.jpg') : null;
        $this->set(compact('qrLevel', 'qrProfile', 'weaponTint', 'nameStyle', 'banner', 'nemeses', 'victims', 'records', 'favoriteMap', 'timePlayed', 'rating', 'ratedPlayers',
            'milestones', 'milestoneProgress', 'funFacts', 'lastSeen', 'weapons', 'ping', 'accuracy'));
        $this->set(compact(
            'player',
            'totalKills',
            'totalDeaths',
            'totalScore',
            'kdRatio',
            'gamesData',
            'statSums',
            'gamesDataGlobal',
            'lastGameDateRange'
        ));
    }
    public function profile()
    {
        $player = $this->request->getAttribute('identity');
        if (!$this->ownsPlayer($player)) {
            // not proven yet: the chat code (PlayerLink) right here, the page waits and reloads once it matched
            $link = new \App\Service\PlayerLink();
            $linkCode = $this->request->getCookie('link_code');
            if (!$link->open($linkCode)) {
                $linkCode = $link->issue();
                $this->response = $this->response->withCookie((new \Cake\Http\Cookie\Cookie('link_code', $linkCode))
                    ->withExpiry(new \DateTime('+' . \App\Service\PlayerLink::VALID_HOURS . ' hours'))->withPath('/')
                    ->withSecure($this->request->is('https'))->withHttpOnly(true)->withSameSite(\Cake\Http\Cookie\SameSiteEnum::LAX));
            }
            $this->set(['player' => $player, 'linkCode' => $linkCode, 'needsProof' => true]);

            return $this->render('profile_proof');
        }
        // QR hunt unlocks (QrHunt::UNLOCKS) and what the player set up with them
        $hunt = new \App\Service\QrHunt();
        $qrLevel = $hunt->level((string)$player->id);
        $profile = $hunt->profile((string)$player->id);
        $this->set(compact('qrLevel', 'profile'));
        // all avatar files
        $avatars = glob(WWW_ROOT . 'img/players/*.jpg');
        $avatars = array_map('basename', $avatars);

        // avatars already used by OTHER players
        $usedAvatars = $this->Players
            ->find()
            ->select(['picture'])
            ->where([
                'picture IS NOT' => null,
                'id !=' => $player->id
            ])
            ->enableHydration(false)
            ->all()
            ->extract('picture')
            ->toList();

        // every avatar nobody else uses, current one first
        $avatars = array_values(array_diff($avatars, $usedAvatars));
        natsort($avatars);
        $avatars = array_values($avatars);
        if ($player->picture && in_array($player->picture, $avatars, true)) {
            $avatars = array_values(array_unique([$player->picture, ...$avatars]));
        }
        // the explorer avatars (QR hunt, unlock 'avatars1') and the last avatars ('avatars2') are groups of their own,
        // only from that level on; uploaded pictures ('upload') are never offered to anyone
        $explorerAvatars = array_values(array_filter($avatars, [\App\Service\QrHunt::class, 'isExplorerAvatar']));
        $legendAvatars = array_values(array_filter($avatars, [\App\Service\QrHunt::class, 'isLegendAvatar']));
        $avatars = array_values(array_filter($avatars, fn($a) => !\App\Service\QrHunt::isHuntAvatar($a)));
        if (!\App\Service\QrHunt::unlocked($qrLevel, 'avatars1')) {
            $explorerAvatars = [];
        }
        if (!\App\Service\QrHunt::unlocked($qrLevel, 'avatars2')) {
            $legendAvatars = [];
        }
        $bannerMaps = \App\Service\QrHunt::unlocked($qrLevel, 'banner') ? \App\Service\QrHunt::bannerMaps() : [];

        $this->set(compact('player', 'avatars', 'explorerAvatars', 'legendAvatars', 'bannerMaps'));
    }

    public function avatar(?string $picture = null)
    {
        $this->request->allowMethod(['post']);
        $player = $this->request->getAttribute('identity');
        if (!$this->ownsPlayer($player)) {
            $this->Flash->error($this->ownershipHint('edit your profile'));
            return $this->redirect(['action' => 'index']);
        }

        $used = $this->Players->exists([
            'picture' => $picture,
            'id !=' => $player->id
        ]);

        if ($used) {
            $this->Flash->error('Avatar already taken');
            return $this->redirect(['action' => 'profile']);
        }


        // Reset avatar
        if ($picture === 'none') {
            $old = $player->picture;
            $player->picture = null;
            $this->Players->saveOrFail($player);
            \App\Service\AvatarUpload::delete($old);   // an uploaded picture is not kept for later
            $this->Flash->success('Avatar removed');
            return $this->redirect(['action' => 'profile']);
        }

        // Normal avatar selection: only a file from img/players itself
        $picture = basename((string)$picture);
        if (!preg_match('/^[\w.-]+\.jpg$/i', $picture) || !is_file(WWW_ROOT . 'img/players/' . $picture)) {
            $this->Flash->error('Invalid avatar');
            return $this->redirect(['action' => 'profile']);
        }
        if (\App\Service\QrHunt::isExplorerAvatar($picture)
            && !\App\Service\QrHunt::unlocked((new \App\Service\QrHunt())->level((string)$player->id), 'avatars1')) {
            $this->Flash->error('The explorer avatars unlock at ' . \App\Service\QrHunt::UNLOCKS['avatars1'][0] . ' points: find more hidden QR codes in our maps.');
            return $this->redirect(['action' => 'profile']);
        }
        if (\App\Service\QrHunt::isLegendAvatar($picture)
            && !\App\Service\QrHunt::unlocked((new \App\Service\QrHunt())->level((string)$player->id), 'avatars2')) {
            $this->Flash->error('The last avatars unlock at ' . \App\Service\QrHunt::UNLOCKS['avatars2'][0] . ' points: find every hidden QR code in our maps.');
            return $this->redirect(['action' => 'profile']);
        }
        // uploaded pictures only through uploadAvatar(), never picked by name
        if (\App\Service\QrHunt::isUploadedAvatar($picture) && $picture !== $player->picture) {
            $this->Flash->error('Invalid avatar');
            return $this->redirect(['action' => 'profile']);
        }

        $old = $player->picture;
        $player->picture = $picture;
        $this->Players->saveOrFail($player);
        if ($old !== $picture) {
            \App\Service\AvatarUpload::delete($old);   // an uploaded picture is not kept for later
        }

        $this->Flash->success('Avatar updated');
        return $this->redirect(['action' => 'profile']);
    }

    /**
     * "Don't track me": players.track = 0 hides the player from every
     * ranking, the Hall of Fame and their public profile page.
     */
    public function privacy()
    {
        $this->request->allowMethod(['post']);
        $player = $this->request->getAttribute('identity');
        if (!$this->ownsPlayer($player)) {
            $this->Flash->error($this->ownershipHint('edit your profile'));
            return $this->redirect(['action' => 'index']);
        }

        // an admin's decision (App\Service\Blacklist) is not the player's to undo
        if (!empty($player->admin_status)) {
            $this->Flash->error('An admin has taken this profile off the ladder - write to the admin if you think that is wrong.');
            return $this->redirect(['action' => 'profile']);
        }
        $player->track = $this->request->getData('dont_track') ? 0 : 1;
        $this->Players->saveOrFail($player);
        \Cake\Cache\Cache::clear('rankings');

        $this->Flash->success($player->track
            ? 'You are tracked again and show up in the rankings.'
            : 'You are hidden from the rankings, the Hall of Fame and your public profile.');

        return $this->redirect(['action' => 'profile']);
    }






    /**
     * POST /players/card-style: the share card's colour and tagline (QR hunt, 1 point).
     */
    public function cardStyle()
    {
        $this->request->allowMethod(['post']);
        $player = $this->request->getAttribute('identity');
        if (!$this->ownsPlayer($player)) {
            $this->Flash->error($this->ownershipHint('edit your profile'));
            return $this->redirect(['action' => 'profile']);
        }
        $hunt = new \App\Service\QrHunt();
        if (!\App\Service\QrHunt::unlocked($hunt->level((string)$player->id), 'card')) {
            $this->Flash->error('Find a hidden QR code in one of our maps first.');
            return $this->redirect(['action' => 'profile']);
        }
        $color = (string)$this->request->getData('card_color');
        [$tagline, $err] = \App\Service\QrHunt::cleanText((string)$this->request->getData('card_tagline'), \App\Service\QrHunt::TAGLINE_MAX);
        if ($err) {
            $this->Flash->error($err);
            return $this->redirect(['action' => 'profile']);
        }
        $hunt->saveProfile((string)$player->id, [
            'card_color' => isset(\App\Service\QrHunt::CARD_COLORS[$color]) ? $color : null,
            'card_tagline' => $tagline,
        ]);
        $this->Flash->success('Your share card is updated - post your player page anywhere to show it.');

        return $this->redirect(['action' => 'profile']);
    }

    /**
     * POST /players/bio: a short text about yourself (QR hunt, 2 points).
     */
    public function bio()
    {
        $this->request->allowMethod(['post']);
        $player = $this->request->getAttribute('identity');
        if (!$this->ownsPlayer($player)) {
            $this->Flash->error($this->ownershipHint('edit your profile'));
            return $this->redirect(['action' => 'profile']);
        }
        $hunt = new \App\Service\QrHunt();
        if (!\App\Service\QrHunt::unlocked($hunt->level((string)$player->id), 'bio')) {
            $this->Flash->error('This unlocks at 2 points: find more hidden QR codes in our maps.');
            return $this->redirect(['action' => 'profile']);
        }
        [$bio, $err] = \App\Service\QrHunt::cleanText((string)$this->request->getData('bio'), \App\Service\QrHunt::BIO_MAX);
        if ($err) {
            $this->Flash->error($err);
            return $this->redirect(['action' => 'profile']);
        }
        $hunt->saveProfile((string)$player->id, ['bio' => $bio]);
        $this->Flash->success($bio ? 'Your text is on your player page.' : 'Your text is removed.');

        return $this->redirect(['action' => 'profile']);
    }

    /**
     * POST /players/weapon-color: the tint of the player's weapon icons (QR hunt, 6 points).
     */
    public function weaponColor()
    {
        $this->request->allowMethod(['post']);
        $player = $this->request->getAttribute('identity');
        if (!$this->ownsPlayer($player)) {
            $this->Flash->error($this->ownershipHint('edit your profile'));
            return $this->redirect(['action' => 'profile']);
        }
        $hunt = new \App\Service\QrHunt();
        if (!\App\Service\QrHunt::unlocked($hunt->level((string)$player->id), 'weapons')) {
            $this->Flash->error('This unlocks at ' . \App\Service\QrHunt::UNLOCKS['weapons'][0] . ' points: find more hidden QR codes in our maps.');
            return $this->redirect(['action' => 'profile']);
        }
        $color = (string)$this->request->getData('weapon_color');
        $color = isset(\App\Service\QrHunt::WEAPON_COLORS[$color]) ? $color : null;
        $hunt->saveProfile((string)$player->id, ['weapon_color' => $color]);
        $this->Flash->success($color ? 'Your weapon icons are tinted now.' : 'Your weapon icons are white again.');

        return $this->redirect(['action' => 'profile', '#' => 'unlocks']);
    }

    /**
     * POST /players/upload-avatar: the player's own picture (QR hunt, 7 points).
     * AvatarUpload checks and re-encodes it; the previous upload is deleted.
     */
    public function uploadAvatar()
    {
        $this->request->allowMethod(['post']);
        $player = $this->request->getAttribute('identity');
        if (!$this->ownsPlayer($player)) {
            $this->Flash->error($this->ownershipHint('edit your profile'));
            return $this->redirect(['action' => 'profile']);
        }
        if (!\App\Service\QrHunt::unlocked((new \App\Service\QrHunt())->level((string)$player->id), 'upload')) {
            $this->Flash->error('This unlocks at ' . \App\Service\QrHunt::UNLOCKS['upload'][0] . ' points: find more hidden QR codes in our maps.');
            return $this->redirect(['action' => 'profile']);
        }
        [$file, $err] = (new \App\Service\AvatarUpload())->store($this->request->getUploadedFile('avatar'));
        if ($err) {
            $this->Flash->error($err);
            return $this->redirect(['action' => 'profile', '#' => 'unlocks']);
        }
        $old = $player->picture;
        $player->picture = $file;
        if (!$this->Players->save($player)) {
            \App\Service\AvatarUpload::delete($file);
            $this->Flash->error('Your picture could not be saved, please try again.');
            return $this->redirect(['action' => 'profile', '#' => 'unlocks']);
        }
        \App\Service\AvatarUpload::delete($old);
        $this->Flash->success('Your own picture is your avatar now.');

        return $this->redirect(['action' => 'profile', '#' => 'unlocks']);
    }

    /**
     * POST /players/name-color: the colour behind the player's name (QR hunt, 8 points).
     */
    public function nameColor()
    {
        $this->request->allowMethod(['post']);
        $player = $this->request->getAttribute('identity');
        if (!$this->ownsPlayer($player)) {
            $this->Flash->error($this->ownershipHint('edit your profile'));
            return $this->redirect(['action' => 'profile']);
        }
        $hunt = new \App\Service\QrHunt();
        if (!\App\Service\QrHunt::unlocked($hunt->level((string)$player->id), 'name')) {
            $this->Flash->error('This unlocks at ' . \App\Service\QrHunt::UNLOCKS['name'][0] . ' points: find more hidden QR codes in our maps.');
            return $this->redirect(['action' => 'profile']);
        }
        $color = (string)$this->request->getData('name_color');
        $color = isset(\App\Service\QrHunt::NAME_COLORS[$color]) ? $color : null;
        $hunt->saveProfile((string)$player->id, ['name_color' => $color]);
        $this->Flash->success($color ? 'Your name has its colour now.' : 'Your name colour is removed.');

        return $this->redirect(['action' => 'profile', '#' => 'unlocks']);
    }

    /**
     * POST /players/banner: the map behind the player's profile header (QR hunt, 9 points),
     * one of QrHunt::bannerMaps().
     */
    public function banner()
    {
        $this->request->allowMethod(['post']);
        $player = $this->request->getAttribute('identity');
        if (!$this->ownsPlayer($player)) {
            $this->Flash->error($this->ownershipHint('edit your profile'));
            return $this->redirect(['action' => 'profile']);
        }
        $hunt = new \App\Service\QrHunt();
        if (!\App\Service\QrHunt::unlocked($hunt->level((string)$player->id), 'banner')) {
            $this->Flash->error('This unlocks at ' . \App\Service\QrHunt::UNLOCKS['banner'][0] . ' points: find more hidden QR codes in our maps.');
            return $this->redirect(['action' => 'profile']);
        }
        $map = (string)$this->request->getData('banner_map');
        if ($map !== '' && !isset(\App\Service\QrHunt::bannerMaps()[$map])) {
            $this->Flash->error('Pick one of the maps in the list.');
            return $this->redirect(['action' => 'profile', '#' => 'unlocks']);
        }
        $hunt->saveProfile((string)$player->id, ['banner_map' => $map !== '' ? $map : null]);
        $this->Flash->success($map !== '' ? $map . ' is behind your profile header now.' : 'Your profile banner is removed.');

        return $this->redirect(['action' => 'profile', '#' => 'unlocks']);
    }

    /**
     * POST /players/remove-upload/<id>: an admin removes a player's uploaded
     * picture (abuse). The file is deleted; the player has no avatar then.
     */
    public function removeUpload(string $id)
    {
        $this->request->allowMethod(['post']);
        if (!$this->isAdmin()) {
            throw new \Cake\Http\Exception\ForbiddenException();
        }
        $player = $this->Players->get($id);
        if (\App\Service\QrHunt::isUploadedAvatar($player->picture)) {
            $old = $player->picture;
            $player->picture = null;
            $this->Players->saveOrFail($player);
            \App\Service\AvatarUpload::delete($old);
            $this->Flash->success('Uploaded picture removed.');
        }

        return $this->redirect(['action' => 'view', $id]);
    }

    /**
     * POST /players/clear-texts/<id>: an admin removes a player's tagline and
     * text (abuse). The colour stays.
     */
    public function clearTexts(string $id)
    {
        $this->request->allowMethod(['post']);
        if (!$this->isAdmin()) {
            throw new \Cake\Http\Exception\ForbiddenException();
        }
        (new \App\Service\QrHunt())->saveProfile($id, ['card_tagline' => null, 'bio' => null]);
        $this->Flash->success('Tagline and text removed.');

        return $this->redirect(['action' => 'view', $id]);
    }

    public function search()
    {
        $this->request->allowMethod(['get']);

        $query = $this->request->getQuery('q');
        $this->autoRender = false;

        if (!$query || strlen($query) < 2) {
            return $this->response->withType('application/json')
                ->withStringBody(json_encode([]));
        }

        $players = $this->Players->find()
            ->select(['id', 'name', 'country'])
            ->where(['track'=>1, ['OR'=>[['name LIKE' => '%' . $query . '%',],['country' => $query,] ] ] ])
            ->orderAsc('name')
            ->limit(30)
            ->all()
            ->toList();


        return $this->response->withType('application/json')
            ->withStringBody(json_encode($players));
    }


    public function mapData()
    {
        $this->request->allowMethod(['get']);

        $players = $this->Players->find()
            ->select(['id', 'name', 'latitude', 'longitude', 'country', 'picture'])
            ->where([
                'latitude IS NOT' => null,
                'longitude IS NOT' => null,
                'track' => 1,
                'name IS NOT' => 'unarmed',
            ])
            ->enableHydration(false)
            ->toArray();

        return $this->response
            ->withType('application/json')
            ->withStringBody(json_encode($players));
    }


    /**
     * Nemesis advanced stats: GET /players/duels/{id}[?vs={rival id}]. Public, like
     * the profile, once the player has unlocked it in the QR hunt (level 3); before
     * that a locked page tells how. NemesisStats has the numbers.
     */
    public function duels(string $id)
    {
        $this->request->allowMethod(['get']);
        $player = $this->Players->find()->select(['id', 'name', 'country', 'picture'])->where(['id' => $id, 'track' => 1])->first();
        if (!$player) {
            throw new \Cake\Http\Exception\NotFoundException();
        }
        $qrLevel = (new \App\Service\QrHunt())->level((string)$player->id);
        $unlocked = \App\Service\QrHunt::unlocked($qrLevel, 'nemesis');
        $vs = $this->request->getQuery('vs');
        $stats = $unlocked ? (new \App\Service\NemesisStats())->player((string)$player->id, is_string($vs) && $vs !== '' ? $vs : null) : null;
        $this->set(compact('player', 'qrLevel', 'unlocked', 'stats'));
    }

    /**
     * Special stats: GET /players/stats/{id}. Public, like the profile, once the
     * player has unlocked it in the QR hunt (level 4); before that a locked page
     * tells how. SpecialStats has the numbers.
     */
    public function stats(string $id)
    {
        $this->request->allowMethod(['get']);
        $player = $this->Players->find()->select(['id', 'name', 'country', 'picture'])->where(['id' => $id, 'track' => 1])->first();
        if (!$player) {
            throw new \Cake\Http\Exception\NotFoundException();
        }
        $qrLevel = (new \App\Service\QrHunt())->level((string)$player->id);
        $unlocked = \App\Service\QrHunt::unlocked($qrLevel, 'stats');
        $stats = $unlocked ? (new \App\Service\SpecialStats())->player((string)$player->id) : null;
        $this->set(compact('player', 'qrLevel', 'unlocked', 'stats'));
    }

    public function map()
    {

    }

    /**
     * Small player card for the hover on the rankings: GET /players/hover-card/{id}.
     * HTML fragment; nothing for players who opted out of tracking.
     */
    public function hoverCard(string $id)
    {
        $this->request->allowMethod(['get']);
        $player = $this->Players->find()
            ->select(['id', 'name', 'country', 'picture'])
            ->where(['id' => $id, 'track' => 1])
            ->first();
        if (!$player) {
            throw new \Cake\Http\Exception\NotFoundException();
        }
        $PlayerRatings = $this->fetchTable('PlayerRatings');
        $rating = $PlayerRatings->find()->where(['player_id' => $id])->first();
        $progressRow = $this->fetchTable('PlayerMilestoneProgress')->find()->where(['player_id' => $id])->first();
        $progress = $progressRow ? (json_decode($progressRow->progress, true) ?: []) : [];
        $lastSeen = $this->Players->PlayerStatsPerGame->find()
            ->innerJoinWith('Games')
            ->select(['started_at' => 'MAX(Games.started_at)'])
            ->where(['PlayerStatsPerGame.player_id' => $id])
            ->disableHydration()->first()['started_at'] ?? null;
        $badges = $this->Players->Achievements->find()
            ->where(['player_id' => $id, 'week_end' => date('Y-m-d', strtotime('last week sunday')), 'event_type IS NOT' => 'best_on_map'])
            ->all()->extract('event_type')->toList();

        $this->set([
            'player' => $player,
            'rating' => $rating,
            'ratedPlayers' => $rating ? $PlayerRatings->find()->count() : 0,
            'progress' => $progress,
            'lastSeen' => $lastSeen,
            'badges' => $badges,
            'qrLevel' => (new \App\Service\QrHunt())->level((string)$id),   // QR hunt badge
            'weaponTint' => \App\Service\QrHunt::weaponColors([(string)$id])[(string)$id] ?? null,   // QR hunt: weapon colours
            'nameStyle' => \App\Service\QrHunt::nameStyles([(string)$id])[(string)$id] ?? null,   // QR hunt: name frame, gold badge
            'weapons' => $this->weaponsOfChoice($id),
            'map' => $this->mostPlayedMap($id),
        ]);
        $this->viewBuilder()->disableAutoLayout();
        $this->response = $this->response->withHeader('Cache-Control', 'private, max-age=300');
    }

    /** The player's most played map: ['name', 'n' (counted games)] or null */
    private function mostPlayedMap(string $playerId): ?array
    {
        return $this->Players->PlayerStatsPerGame->find()
            ->select(['name' => 'Maps.name', 'n' => \App\Model\Table\PlayerStatsPerGameTable::countedGamesSql()])
            ->innerJoinWith('Games.Maps')
            ->where(['PlayerStatsPerGame.player_id' => $playerId])
            ->groupBy(['Maps.id', 'Maps.name'])
            ->orderByDesc('n')
            ->disableHydration()
            ->first();
    }

    /** Weapon names for the weapon icons (webroot/img/weapons/<key>.svg) */
    public const WEAPON_NAMES = [
        'rifle' => 'Assault Rifle', 'smg' => 'Submachine Gun', 'sniper' => 'Sniper Rifle', 'shotgun' => 'Shotgun',
        'carabine' => 'Carbine', 'pistol' => 'Pistol', 'knife' => 'Knife', 'grenade' => 'Grenade',
    ];

    /**
     * The player's weapons of choice over all counted games, picked like the
     * icons in the rankings (LayoutHelper::weapon): 'choice' => [[key, name,
     * kills, pct]], 'all' => [key => kills] (most first), 'kills' => total.
     */
    private function weaponsOfChoice(string $playerId): array
    {
        $cols = ['shredded', 'sprayed', 'punctured', 'headshot', 'splattered', 'peppered', 'picked_off', 'busted', 'slashed', 'gibbed'];
        $sums = $this->Players->PlayerStatsPerGame->find()
            ->select(array_combine($cols, array_map(fn($c) => $this->Players->PlayerStatsPerGame->find()->func()->sum('PlayerStatsPerGame.' . $c), $cols)))
            ->where(['PlayerStatsPerGame.player_id' => $playerId])
            ->disableHydration()
            ->first() ?: [];
        $sums = array_map('intval', $sums);
        $all = [
            'rifle' => $sums['shredded'] ?? 0, 'smg' => $sums['sprayed'] ?? 0,
            'sniper' => ($sums['punctured'] ?? 0) + ($sums['headshot'] ?? 0),
            'shotgun' => ($sums['splattered'] ?? 0) + ($sums['peppered'] ?? 0),
            'carabine' => $sums['picked_off'] ?? 0, 'pistol' => $sums['busted'] ?? 0,
            'knife' => $sums['slashed'] ?? 0, 'grenade' => $sums['gibbed'] ?? 0,
        ];
        $kills = array_sum($all);
        if ($kills === 0) {
            return ['choice' => [], 'all' => [], 'kills' => 0];
        }
        arsort($all);
        $choice = [];
        foreach ((new \App\View\Helper\LayoutHelper(new \Cake\View\View()))->weapon($sums)['weapons'] as $key) {
            $choice[] = ['key' => $key, 'name' => self::WEAPON_NAMES[$key], 'kills' => $all[$key], 'pct' => (int)round($all[$key] * 100 / $kills)];
        }

        return ['choice' => $choice, 'all' => array_filter($all), 'kills' => $kills];
    }

    /**
     * Fun facts for the player page (inaccurate games left out), cached
     * until the next import clears 'rankings'.
     */
    private function funFacts(string $playerId): array
    {
        return Cache::remember('fun_facts_' . $playerId, function () use ($playerId) {
            $conn = \Cake\Datasource\ConnectionManager::get('default');
            $min = \App\Model\Table\PlayerStatsPerGameTable::MIN_MINUTES;
            $counted = "(p.minutes_played IS NULL OR p.minutes_played >= $min)";

            $people = $conn->execute(
                "SELECT COUNT(DISTINCT p2.player_id) AS players, COUNT(DISTINCT NULLIF(pl.country, '')) AS countries
                 FROM player_stats_per_game p
                 INNER JOIN games g ON g.id = p.game_id AND g.inaccurate = 0
                 INNER JOIN player_stats_per_game p2 ON p2.game_id = p.game_id AND p2.player_id <> p.player_id
                 INNER JOIN players pl ON pl.id = p2.player_id
                 WHERE p.player_id = ? AND $counted",
                [$playerId]
            )->fetch('assoc');

            $teammate = $conn->execute(
                "SELECT pl.id, pl.name, COUNT(*) AS n
                 FROM player_stats_per_game p
                 INNER JOIN games g ON g.id = p.game_id AND g.inaccurate = 0
                 INNER JOIN player_stats_per_game p2 ON p2.game_id = p.game_id AND p2.player_id <> p.player_id AND p2.team = p.team
                 INNER JOIN players pl ON pl.id = p2.player_id AND pl.track = 1
                 WHERE p.player_id = ? AND p.team IN ('CLA', 'RVSF') AND $counted
                 GROUP BY pl.id, pl.name ORDER BY n DESC LIMIT 1",
                [$playerId]
            )->fetch('assoc') ?: null;

            $server = $conn->execute(
                "SELECT g.server_name, COUNT(*) AS n FROM player_stats_per_game p
                 INNER JOIN games g ON g.id = p.game_id AND g.inaccurate = 0
                 WHERE p.player_id = ? AND $counted GROUP BY g.server_name ORDER BY n DESC LIMIT 1",
                [$playerId]
            )->fetch('assoc') ?: null;

            $weekday = $conn->execute(
                "SELECT DAYNAME(g.started_at) AS day, COUNT(*) AS n FROM player_stats_per_game p
                 INNER JOIN games g ON g.id = p.game_id AND g.inaccurate = 0
                 WHERE p.player_id = ? AND $counted GROUP BY day ORDER BY n DESC LIMIT 1",
                [$playerId]
            )->fetch('assoc') ?: null;

            $since = $conn->execute(
                'SELECT MIN(g.started_at) FROM player_stats_per_game p
                 INNER JOIN games g ON g.id = p.game_id AND g.inaccurate = 0 WHERE p.player_id = ?',
                [$playerId]
            )->fetchColumn(0);

            $names = (int)$conn->execute('SELECT COUNT(DISTINCT alias) FROM player_aliases WHERE player_id = ?', [$playerId])->fetchColumn(0);

            return [
                'players' => (int)($people['players'] ?? 0),
                'countries' => (int)($people['countries'] ?? 0),
                'teammate' => $teammate,
                'server' => $server ? [
                    'name' => Configure::read('Ladder.servers.' . $server['server_name'] . '.name') ?: $server['server_name'],
                    'n' => (int)$server['n'],
                ] : null,
                'weekday' => $weekday,
                'since' => $since ?: null,
                'names' => $names,
            ];
        }, 'rankings');
    }

    /**
     * Link preview picture of a player page (og:image): GET /players/card/{id}.
     * Drawn by PlayerCardImage and cached on disk until something on it changes.
     */
    public function card(string $id)
    {
        $player = $this->Players->find()->where(['id' => $id, 'track' => 1])->first();
        if (!$player) {
            throw new \Cake\Http\Exception\NotFoundException();
        }

        $PlayerRatings = $this->fetchTable('PlayerRatings');
        $rating = $PlayerRatings->find()->where(['player_id' => $id])->first();
        $progressRow = $this->fetchTable('PlayerMilestoneProgress')->find()->where(['player_id' => $id])->first();
        $progress = $progressRow ? (json_decode($progressRow->progress, true) ?: []) : [];
        $map = $this->mostPlayedMap($id);

        // QR hunt (1 point): the player's colour and tagline on the card
        $hunt = new \App\Service\QrHunt();
        $style = \App\Service\QrHunt::unlocked($hunt->level($id), 'card') ? $hunt->profile($id) : [];
        $card = [
            'accent' => \App\Service\QrHunt::CARD_COLORS[$style['card_color'] ?? '']['1'] ?? null,
            'tagline' => $style['card_tagline'] ?? null,
            'name' => (string)$player->name,
            'country' => (string)$player->country,
            'hours' => (float)($progress['hours'] ?? 0),
            'games' => (int)($progress['games'] ?? 0),
            'played' => $progress ? sprintf('%d h %d min', (int)$progress['hours'], (int)round(fmod((float)$progress['hours'], 1) * 60)) : '',
            'inactive' => !\App\Utility\Activity::isActive($this->Players->PlayerStatsPerGame->find()
                ->innerJoinWith('Games')->select(['at' => 'MAX(Games.started_at)'])
                ->where(['PlayerStatsPerGame.player_id' => $id])->disableHydration()->first()['at'] ?? null),
            'background' => !empty($map['name']) && is_file(WWW_ROOT . 'img/maps/' . $map['name'] . '.jpg')
                ? WWW_ROOT . 'img/maps/' . $map['name'] . '.jpg'
                : WWW_ROOT . 'img/bullet.jpg',
            'avatar' => !empty($player->picture) && is_file(WWW_ROOT . 'img/players/' . $player->picture)
                ? WWW_ROOT . 'img/players/' . $player->picture
                : WWW_ROOT . 'img/acl.png',
            'rating' => $rating ? [
                'rating' => (float)$rating->rating, 'type' => $rating->type, 'weapon' => $rating->weapon,
                'type_label' => \App\Command\CalculateRatingsCommand::typeLabel($rating->type, (int)$rating->attack_pct, (int)$rating->defense_pct, (int)$rating->combat_pct),
                // trend arrow from +-TREND_ARROW (last 10 CTF games vs the last 100)
                'trend' => $rating->trend !== null && abs((float)$rating->trend) >= \App\Command\CalculateRatingsCommand::TREND_ARROW
                    ? ((float)$rating->trend > 0 ? 'up' : 'down') : null,
                'rank' => (int)$rating->rank, 'rated' => $PlayerRatings->find()->count(),
                'skill' => $rating->skill !== null ? (float)$rating->skill : null,
                'skill_rank' => $rating->skill_rank !== null ? (int)$rating->skill_rank : null,
                'skill_trend' => $rating->skill_trend !== null && abs((float)$rating->skill_trend) >= \App\Command\CalculateRatingsCommand::TREND_ARROW
                    ? ((float)$rating->skill_trend > 0 ? 'up' : 'down') : null,
                'win_rate' => $rating->win_rate !== null ? (float)$rating->win_rate : null,
                'attack_pct' => (int)$rating->attack_pct, 'defense_pct' => (int)$rating->defense_pct, 'combat_pct' => (int)$rating->combat_pct,
                'archetype' => $rating->archetype, 'archetype_pct' => $rating->archetype_pct !== null ? (int)$rating->archetype_pct : null,
                'archetype_rank' => $rating->archetype_rank !== null ? (int)$rating->archetype_rank : null,
            ] : null,
            'totals' => [
                'kills' => (int)($progress['kills'] ?? 0), 'flags' => (int)($progress['flags'] ?? 0),
                'wins' => (int)($progress['wins'] ?? 0), 'mvp' => (int)($progress['mvp'] ?? 0),
            ],
            'weapons' => array_map(fn($w) => [$w['key'], $w['name'], $w['pct']], $this->weaponsOfChoice($id)['choice']),
        ];

        $dir = CACHE . 'cards' . DS;
        // avatar and drawing code dates too, so a new picture or layout redraws the card
        $file = $dir . $id . '-' . md5(json_encode($card) . filemtime($card['avatar']) . filemtime(ROOT . '/src/Service/PlayerCardImage.php') . 'v2') . '.jpg';
        if (!is_file($file)) {
            if (!is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            foreach (glob($dir . $id . '-*.jpg') ?: [] as $old) {
                @unlink($old);
            }
            file_put_contents($file, (new \App\Service\PlayerCardImage())->render($card));
        }

        return $this->response
            ->withType('jpg')
            ->withHeader('Cache-Control', 'public, max-age=3600')
            ->withFile($file);
    }
}
