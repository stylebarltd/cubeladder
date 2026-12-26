<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Cache\Cache;
use Cake\Datasource\ConnectionManager;
use DateTimeImmutable;

/**
 * Aim trainer (/play), 3D since 2026-12-26: ROUND_SECONDS on cl_aim, a small
 * shooting range of its own (ac-maps gen_aim.py), in first person with the crosshair in the middle, as in AssaultCube.
 * You stand still and look around; players (AC's models) come up at different
 * distances, some standing, some strafing, each for LIFE_MS. Weapon: the
 * pistol or the sniper rifle, with AC's numbers (server.h guns[]: rate and
 * damage), one shot a click; a headshot kills with both (Pola, 2026-12-26:
 * the pistol too, and no magazine or reload - it is an aim trainer), and
 * GRENADES grenades. The page is templates/Play/index.php with webroot/map3d/trainer.js.
 *
 * The targets are a fixed timeline (spawnTimes(): the same moments for
 * everyone, faster towards the end); where a target stands and how it moves
 * comes from the round's seed in the page. The page sends every shot as
 * [t ms of game time, target index or -1, head 0/1] and every grenade as
 * [t, [targets it gibbed]]. The server replays the round: a hit counts only on
 * a target that is up and alive, shots keep the weapon's rate, reactions are human, the game clock fits the server's. The score is
 * computed here, never taken from the page.
 *
 * Rounds of the 2D trainer before (40 s and earlier lengths) stay in the
 * table but are not compared: the boards count rounds of ROUND_SECONDS only
 * (Pola, 2026-12-26: the 3D trainer starts with empty boards). It stays a game
 * in the browser: "just for fun", apart from the ladder's numbers, and only
 * recognised players (identity) are on the boards. The week's best round is a
 * weekly achievement (CalculateAchievementsCommand, event_type aim_trainer)
 * and the all-time top 10 is a Hall of Fame category (HallOfFameService 'aim').
 *
 * Fair play: mouse only (a touch screen taps the targets directly). The size
 * of the window no longer matters - aiming is by angle; it is still recorded,
 * with the look settings (cm per full turn, field of view, raw mouse input).
 */
class AimTrainer
{
    public const ROUND_SECONDS = 45;
    public const ROUND_MS = self::ROUND_SECONDS * 1000;
    public const COUNTDOWN_MS = 3000;
    public const MAP = 'cl_aim';
    /** Weapons, server.h guns[]: ms between shots, damage of a body hit (a headshot kills). Ammunition is endless. */
    public const WEAPONS = [
        'pistol' => ['title' => 'Pistol', 'delay' => 160, 'damage' => 18],
        'sniper' => ['title' => 'Sniper rifle', 'delay' => 1500, 'damage' => 82],
        'track' => ['title' => 'Tracking', 'delay' => 80, 'damage' => 0],
    ];
    /**
     * Two games with a board each (aim_rounds.weapon tells them apart): 'aim' = the pistol and the rifle on
     * targets that come and go; 'track' = tracking (KillerRay's idea, 2026-12-26): the submachine gun on
     * automatic and one player who never dies and never stands still - sidesteps, strafe runs, circles -,
     * faster every TRACK_PHASE_MS. A hit scores the number of its phase (1, 2 ..): the faster, the more.
     */
    public const MODES = ['aim' => ['pistol', 'sniper'], 'track' => ['track']];
    public const TRACK_PHASE_MS = 5000;
    public const HEALTH = 100;
    /** Targets: the first gaps between two spawns, how much shorter each next gap is, the shortest; how long a target stays */
    public const SPAWN_FIRST_MS = 1150;
    public const SPAWN_STEP_MS = 14;
    public const SPAWN_MIN_MS = 620;
    public const LIFE_MS = 3200;
    /** Points: a pistol body hit and headshot, a sniper body hit and headshot, every kill, every STREAK kills without a target getting away */
    public const POINTS_PISTOL_BODY = 4;
    public const POINTS_PISTOL_HEAD = 20;
    public const POINTS_SNIPER_BODY = 12;
    public const POINTS_SNIPER_HEAD = 30;
    public const POINTS_KILL = 10;
    public const POINTS_STREAK = 10;
    public const STREAK = 5;
    /** Grenades per round (AC: three in the pocket), ms from throw to bang, a gib and the bonus for every further gib of the same grenade */
    public const GRENADES = 3;
    public const NADE_FUSE_MS = 1000;
    public const POINTS_GIB = 15;
    public const POINTS_MULTI_GIB = 10;
    /** Reaction (ms from a target coming up to the first hit on it): a few lucky ones under
     *  MIN_REACTION happen (firing where a target pops up): up to LUCKY_HITS + 10 % of the targets hit */
    public const MIN_REACTION = 100;
    public const LUCKY_HITS = 3;
    /** Average reaction faster than this is not a human */
    public const MIN_AVG_REACTION = 180;
    /** ms of slack for the page's clock (rate, reload, a target's last moment) */
    private const SLACK_MS = 25;
    /** A started round can be finished this long */
    private const TOKEN_TTL = 900;

    /** New round: token + seed (the seed places and moves the targets in the page) */
    public function start(?string $playerId, string $weapon = 'pistol'): array
    {
        if (!isset(self::WEAPONS[$weapon])) {
            $weapon = 'pistol';
        }
        $token = bin2hex(random_bytes(16));
        $seed = random_int(1, 0x7fffffff);
        $conn = ConnectionManager::get('default');
        $conn->execute('INSERT INTO aim_rounds (token, seed, seconds, weapon, player_id, started_at) VALUES (?, ?, ?, ?, ?, ?)',
            [$token, $seed, self::ROUND_SECONDS, $weapon, $playerId, gmdate('Y-m-d H:i:s')]);
        // rounds never finished are of no use after a day
        $conn->execute('DELETE FROM aim_rounds WHERE finished_at IS NULL AND started_at < ?', [gmdate('Y-m-d H:i:s', time() - 86400)]);

        return ['token' => $token, 'seed' => $seed, 'seconds' => self::ROUND_SECONDS, 'weapon' => $weapon];
    }

    /**
     * When the targets come up, in ms of game time: target k at $times[k].
     * The same for every round (webroot/map3d/trainer.js spawnTimes() is the copy).
     *
     * @return list<int>
     */
    public static function spawnTimes(): array
    {
        $times = [];
        for ($t = 0, $k = 0; $t < self::ROUND_MS; $k++) {
            $times[] = $t;
            $t += max(self::SPAWN_MIN_MS, self::SPAWN_FIRST_MS - self::SPAWN_STEP_MS * $k);
        }

        return $times;
    }

    /**
     * Replays a round and scores it (the same rules as the page).
     *
     * @param list<array{0:int,1:int,2:int}> $shots [t, target or -1, head]
     * @param list<array{0:int,1:list<int>}> $nades [t thrown, targets gibbed]
     * @return array{error?:string, score?:int, shots?:int, hits?:int, headshots?:int, kills?:int, gibs?:int, grenades?:int, escaped?:int, reactions?:list<int>}
     */
    public static function replay(string $weapon, array $shots, array $nades): array
    {
        $w = self::WEAPONS[$weapon] ?? null;
        $spawn = self::spawnTimes();
        $n = count($spawn);
        if (!$w || count($shots) > intdiv(self::ROUND_MS, $w['delay']) + 2 || count($nades) > self::GRENADES) {
            return ['error' => 'This round makes no sense.'];
        }
        if ($weapon === 'track') {
            return $nades ? ['error' => 'This round makes no sense.'] : self::replayTrack($shots);
        }
        // one timeline: shots (0), grenade bangs (1), targets leaving (2); at the same ms a hit comes before the target leaves
        $events = [];
        foreach ($shots as $s) {
            if (!is_array($s) || count($s) !== 3) {
                return ['error' => 'This round makes no sense.'];
            }
            $events[] = [(int)$s[0], 0, (int)$s[1], (int)$s[2] ? 1 : 0];
        }
        foreach ($nades as $g) {
            if (!is_array($g) || count($g) !== 2 || !is_array($g[1]) || (int)$g[0] < 0 || (int)$g[0] > self::ROUND_MS) {
                return ['error' => 'This round makes no sense.'];
            }
            $events[] = [(int)$g[0] + self::NADE_FUSE_MS, 1, array_values(array_unique(array_map('intval', $g[1]))), 0];
        }
        foreach ($spawn as $k => $t) {
            $events[] = [$t + self::LIFE_MS, 2, $k, 0];
        }
        usort($events, fn($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        $hp = array_fill(0, $n, self::HEALTH);
        $firstHit = [];
        $score = $streak = $hits = $heads = $kills = $gibs = $escaped = $nShots = 0;
        $last = -100000;
        $prevShotT = -1;
        $kill = function () use (&$score, &$streak, &$kills) {
            $kills++;
            $score += self::POINTS_KILL;
            if (++$streak % self::STREAK === 0) {
                $score += self::POINTS_STREAK;
            }
        };
        foreach ($events as [$t, $type, $k, $head]) {
            if ($type === 2) {   // a target's time is up
                if ($t <= self::ROUND_MS && $hp[$k] > 0) {
                    $escaped++;
                    $streak = 0;
                }
                $hp[$k] = 0;
                continue;
            }
            if ($type === 1) {   // a grenade goes off
                if ($t > self::ROUND_MS + self::NADE_FUSE_MS) {
                    return ['error' => 'This round makes no sense.'];
                }
                $multi = 0;
                foreach ($k as $target) {
                    if ($target < 0 || $target >= $n || $t < $spawn[$target] || $hp[$target] <= 0) {
                        return ['error' => 'A grenade hit a target that was not there.'];
                    }
                    $hp[$target] = 0;
                    $gibs++;
                    $score += self::POINTS_GIB + ($multi++ > 0 ? self::POINTS_MULTI_GIB : 0);
                    if (++$streak % self::STREAK === 0) {   // a gib counts for the row, not as a kill
                        $score += self::POINTS_STREAK;
                    }
                }
                continue;
            }
            // a shot
            if ($t < 0 || $t > self::ROUND_MS || $t < $prevShotT) {
                return ['error' => 'This round makes no sense.'];
            }
            $prevShotT = $t;
            if ($t - $last < $w['delay'] - self::SLACK_MS) {
                return ['error' => 'This weapon does not shoot that fast.'];
            }
            $last = $t;
            $nShots++;
            if ($k === -1) {
                continue;
            }
            if ($k < 0 || $k >= $n || $t < $spawn[$k] || $t > $spawn[$k] + self::LIFE_MS + self::SLACK_MS || $hp[$k] <= 0) {
                return ['error' => 'A shot hit a target that was not there.'];
            }
            $firstHit[$k] ??= $t - $spawn[$k];
            $hits++;
            $heads += $head;
            if ($weapon === 'sniper') {
                $score += $head ? self::POINTS_SNIPER_HEAD : self::POINTS_SNIPER_BODY;
            } else {
                $score += $head ? self::POINTS_PISTOL_HEAD : self::POINTS_PISTOL_BODY;
            }
            $hp[$k] = $head ? 0 : $hp[$k] - $w['damage'];
            if ($hp[$k] <= 0) {
                $hp[$k] = 0;
                $kill();
            }
        }

        return ['score' => $score, 'shots' => $nShots, 'hits' => $hits, 'headshots' => $heads, 'kills' => $kills, 'gibs' => $gibs,
            'grenades' => count($nades), 'escaped' => $escaped, 'reactions' => array_values($firstHit)];
    }

    /**
     * Tracking: every shot is [t, 0 = on the player or -1, 0]; a hit scores its phase's number.
     *
     * @param array $shots
     */
    private static function replayTrack(array $shots): array
    {
        $delay = self::WEAPONS['track']['delay'];
        $last = -100000;
        $score = $hits = 0;
        foreach ($shots as $s) {
            if (!is_array($s) || count($s) !== 3) {
                return ['error' => 'This round makes no sense.'];
            }
            [$t, $k] = [(int)$s[0], (int)$s[1]];
            if ($t < 0 || $t > self::ROUND_MS || ($k !== 0 && $k !== -1)) {
                return ['error' => 'This round makes no sense.'];
            }
            if ($t - $last < $delay - self::SLACK_MS) {
                return ['error' => 'This weapon does not shoot that fast.'];
            }
            $last = $t;
            if ($k === 0) {
                $hits++;
                $score += 1 + intdiv(min($t, self::ROUND_MS - 1), self::TRACK_PHASE_MS);
            }
        }

        return ['score' => $score, 'shots' => count($shots), 'hits' => $hits, 'headshots' => 0, 'kills' => 0, 'gibs' => 0,
            'grenades' => 0, 'escaped' => 0, 'reactions' => []];
    }

    /** The game a weapon belongs to: 'aim' or 'track' */
    public static function modeOf(string $weapon): string
    {
        return in_array($weapon, self::MODES['track'], true) ? 'track' : 'aim';
    }

    /** SQL: the rounds of one game (older rounds with a weapon no game has any more match neither) */
    private static function modeSql(string $mode, string $alias = 'r.'): string
    {
        return $alias . "weapon IN ('" . implode("', '", self::MODES[$mode] ?? self::MODES['aim']) . "')";
    }

    /**
     * Finishes a round. Returns the result, or an error text when the round
     * is unknown, already finished, too short or not humanly possible.
     *
     * @param array $shots [[t, target or -1, head], ...]
     * @param array $nades [[t, [targets]], ...]
     * @param array $setup how it was played: input (mouse / touch), width, height, dpr, zoom, cm360, fov, raw
     * @return array{error?: string, score?: int, ...}
     */
    public function finish(string $token, array $shots, array $nades, array $setup = []): array
    {
        $conn = ConnectionManager::get('default');
        $round = $conn->execute('SELECT id, player_id, seconds, weapon, started_at, finished_at FROM aim_rounds WHERE token = ?', [$token])->fetch('assoc');
        if (!$round || $round['finished_at'] !== null || (int)$round['seconds'] !== self::ROUND_SECONDS || !isset(self::WEAPONS[(string)$round['weapon']])) {
            return ['error' => 'This round is unknown or already over.'];
        }
        $elapsed = time() - strtotime($round['started_at'] . ' UTC');
        if ($elapsed < self::ROUND_SECONDS + intdiv(self::COUNTDOWN_MS, 1000) - 2 || $elapsed > self::TOKEN_TTL) {
            return ['error' => 'This round took too short or too long.'];
        }
        // fair play: only with a mouse
        if (($setup['input'] ?? null) !== 'mouse') {
            return ['error' => 'Only rounds played with a mouse count.'];
        }
        $r = self::replay((string)$round['weapon'], $shots, $nades);
        if (isset($r['error'])) {
            return $r;
        }
        $reactions = $r['reactions'];
        if ($reactions && (count(array_filter($reactions, fn($ms) => $ms < self::MIN_REACTION)) > self::LUCKY_HITS + 0.1 * count($reactions)
            || array_sum($reactions) / count($reactions) < self::MIN_AVG_REACTION)) {
            return ['error' => 'This round is not humanly possible.'];
        }
        unset($r['reactions']);
        $avg = $reactions ? (int)round(array_sum($reactions) / count($reactions)) : null;
        $conn->execute(
            'UPDATE aim_rounds SET finished_at = ?, score = ?, shots = ?, hits = ?, headshots = ?, gibs = ?, escapes = ?, avg_reaction_ms = ?,
                    input = ?, width = ?, height = ?, dpr = ?, zoom = ?, cm360 = ?, fov = ?, raw_mouse = ?
             WHERE id = ? AND finished_at IS NULL',
            [gmdate('Y-m-d H:i:s'), $r['score'], $r['shots'], $r['hits'], $r['headshots'], $r['gibs'], $r['escaped'], $avg,
             'mouse', (int)$this->number($setup['width'] ?? null, 1, 20000), (int)$this->number($setup['height'] ?? null, 1, 20000),
             $this->number($setup['dpr'] ?? null, 0.25, 8), $this->number($setup['zoom'] ?? null, 0.1, 5),
             $this->number($setup['cm360'] ?? null, 0.1, 10000), $this->number($setup['fov'] ?? null, 50, 130) !== null ? (int)$setup['fov'] : null,
             isset($setup['raw']) ? (int)(bool)$setup['raw'] : null,
             $round['id']]);

        $mode = self::modeOf((string)$round['weapon']);
        $out = $r + ['avg_reaction_ms' => $avg, 'weapon' => (string)$round['weapon'], 'mode' => $mode, 'player' => $round['player_id'] !== null];
        if ($round['player_id'] !== null) {
            $out['rank'] = $this->rank($round['player_id'], self::weekStart(), $mode);
            $out['allTimeRank'] = $this->rank($round['player_id'], '1970-01-01', $mode);
            $out['best'] = (int)$conn->execute(
                'SELECT MAX(score) FROM aim_rounds WHERE player_id = ? AND seconds = ? AND finished_at IS NOT NULL AND ' . self::modeSql($mode, ''),
                [$round['player_id'], self::ROUND_SECONDS])->fetchColumn(0);
            // a new personal best may change the Hall of Fame list (cached with the rankings; the list is the aim game's)
            if ($mode === 'aim' && $out['best'] === $r['score']) {
                Cache::delete('hall_of_fame', 'rankings');
            }
        }

        return $out;
    }

    /**
     * The best round finished between two days (inclusive, UTC) - the weekly
     * achievement -, or null when nobody played: player_id, name, score.
     */
    public function bestBetween(string $firstDay, string $lastDay): ?array
    {
        $row = $this->board($firstDay . ' 00:00:00', 1, $lastDay . ' 23:59:59')[0] ?? null;

        return $row ? ['player_id' => $row['player_id'], 'name' => $row['name'], 'score' => $row['score']] : null;
    }

    /**
     * The all-time top 10 as a Hall of Fame list (HallOfFameService
     * topLists 'aim'): the same shape as the game categories' rows - a game
     * record has game_id and map_name, a round has neither (empty) - plus
     * accuracy, headshots, gibs and avg_reaction_ms of the record round.
     *
     * @return list<object>
     */
    public function hallOfFame(int $limit = 10): array
    {
        return array_map(fn($r) => (object)[
            'player_id' => $r['player_id'], 'name' => $r['name'], 'country' => $r['country'], 'picture' => $r['picture'],
            'value' => $r['score'], 'game_id' => '', 'map_name' => '',
            'played_at' => new DateTimeImmutable($r['finished_at'] . ' UTC'),
            'accuracy' => $r['accuracy'], 'headshots' => $r['headshots'], 'gibs' => $r['gibs'], 'avg_reaction_ms' => $r['avg_reaction_ms'],
            'steals' => 0, 'returns' => 0,
        ], $this->board(null, $limit));
    }

    /** Monday 00:00 UTC of this week */
    public static function weekStart(): string
    {
        return gmdate('Y-m-d 00:00:00', strtotime('monday this week 00:00 UTC'));
    }

    /**
     * Top players of one game ('aim' or 'track') since a date (until a date): each player's best round with
     * its accuracy. The earlier of two equal scores ranks first.
     *
     * @return list<array{player_id:string, name:string, country:?string, picture:?string, score:int, accuracy:int, headshots:int, gibs:int, avg_reaction_ms:?int, finished_at:string}>
     */
    public function board(?string $since, int $limit = 10, ?string $until = null, string $mode = 'aim'): array
    {
        $rows = ConnectionManager::get('default')->execute("
            SELECT player_id, name, country, picture, score, shots, hits, headshots, gibs, avg_reaction_ms, weapon, finished_at FROM (
                SELECT r.player_id, p.name, p.country, p.picture, r.score, r.shots, r.hits, r.headshots, r.gibs, r.avg_reaction_ms, r.weapon,
                       ROW_NUMBER() OVER (PARTITION BY r.player_id ORDER BY r.score DESC, r.finished_at ASC) AS rn,
                       r.finished_at
                FROM aim_rounds r INNER JOIN players p ON p.id = r.player_id
                WHERE r.finished_at IS NOT NULL AND r.finished_at >= ? AND r.finished_at <= ? AND r.seconds = ? AND p.track = 1 AND p.cheater = 0
                  AND " . self::modeSql($mode) . "
            ) best WHERE rn = 1
            ORDER BY score DESC, finished_at ASC LIMIT " . (int)$limit,
            [$since ?? '1970-01-01', $until ?? '9999-12-31', self::ROUND_SECONDS])->fetchAll('assoc');

        return array_map(fn($r) => [
            'player_id' => $r['player_id'], 'name' => $r['name'], 'country' => $r['country'], 'picture' => $r['picture'],
            'score' => (int)$r['score'], 'headshots' => (int)$r['headshots'], 'gibs' => (int)$r['gibs'],
            'accuracy' => (int)$r['shots'] ? (int)round(100 * $r['hits'] / $r['shots']) : 0,
            'avg_reaction_ms' => $r['avg_reaction_ms'] !== null ? (int)$r['avg_reaction_ms'] : null,
            'weapon' => (string)$r['weapon'],
            'finished_at' => (string)$r['finished_at'],
        ], $rows);
    }

    /**
     * The link preview of /play (PreviewsController::play, drawn by
     * HallOfFameImage): the all-time top 10 on a map screenshot that changes
     * every week, this week's leader as the challenge;
     * a short board shows open places up to five.
     */
    public function card(): array
    {
        $week = $this->board(self::weekStart(), 1);
        $allTime = $this->board(null);
        $maps = glob(WWW_ROOT . 'img/maps/*.jpg') ?: [];
        sort($maps);
        $rows = array_map(fn($r, $i) => [$i + 1, $r['name'], number_format($r['score']), ''], $allTime, array_keys($allTime));
        // a short board shows open places, up to five
        for ($i = count($rows); $i < 5; $i++) {
            $rows[] = [$i + 1, 'your name here?', '-', ''];
        }

        return [
            'tag' => 'PLAY IN YOUR BROWSER',
            'tagIcon' => 'play',
            'icon' => 'crosshairs',
            'title' => 'Aim trainer',
            'subtitle' => sprintf('%d seconds in 3D on %s  ·  pistol or sniper  ·  %d grenades  ·  your AssaultCube sensitivity',
                self::ROUND_SECONDS, self::MAP, self::GRENADES),
            'headline' => $week
                ? sprintf('This week: %s leads with %s points  ·  can you beat it?', $week[0]['name'], number_format($week[0]['score']))
                : 'Nobody on this week\'s board yet  ·  your round could top it',
            'rows' => $rows,
            'background' => $maps ? $maps[crc32(self::weekStart()) % count($maps)] : null,
            'footer' => 'cubeladder.ovh/play',
        ];
    }

    /**
     * A player's all-time best round for the personal records on their page
     * (next to the Hall of Fame game records): value, rank, players (on the
     * board), played_at, url; null without a finished round.
     */
    public function personalRecord(string $playerId): ?array
    {
        $conn = ConnectionManager::get('default');
        $best = $conn->execute('SELECT score, finished_at FROM aim_rounds WHERE player_id = ? AND seconds = ? AND finished_at IS NOT NULL
            AND ' . self::modeSql('aim', '') . '
            ORDER BY score DESC, finished_at ASC LIMIT 1', [$playerId, self::ROUND_SECONDS])->fetch('assoc');
        if (!$best) {
            return null;
        }
        $players = (int)$conn->execute('SELECT COUNT(DISTINCT r.player_id) FROM aim_rounds r INNER JOIN players p ON p.id = r.player_id
            WHERE r.finished_at IS NOT NULL AND r.seconds = ? AND p.track = 1 AND p.cheater = 0 AND ' . self::modeSql('aim'), [self::ROUND_SECONDS])->fetchColumn(0);

        return [
            'title' => 'Aim Trainer',
            'value' => (int)$best['score'],
            'rank' => $this->rank($playerId, '1970-01-01'),
            'players' => $players,
            'game_id' => null,
            'map_name' => 'aim trainer',
            'played_at' => new DateTimeImmutable($best['finished_at'] . ' UTC'),
            'url' => '/play',
        ];
    }

    /** A player's place by best score since a date (1 = best) */
    private function rank(string $playerId, string $since, string $mode = 'aim'): int
    {
        $conn = ConnectionManager::get('default');
        $mine = (int)$conn->execute('SELECT MAX(score) FROM aim_rounds WHERE player_id = ? AND seconds = ? AND finished_at >= ? AND ' . self::modeSql($mode, ''),
            [$playerId, self::ROUND_SECONDS, $since])->fetchColumn(0);

        return 1 + (int)$conn->execute(
            'SELECT COUNT(*) FROM (SELECT r.player_id FROM aim_rounds r INNER JOIN players p ON p.id = r.player_id
              WHERE r.finished_at >= ? AND r.seconds = ? AND p.track = 1 AND p.cheater = 0 AND r.player_id <> ? AND ' . self::modeSql($mode) . '
              GROUP BY r.player_id HAVING MAX(r.score) > ?) better', [$since, self::ROUND_SECONDS, $playerId, $mine])->fetchColumn(0);
    }

    /** A number the page sent, if it is one within [min, max] (rounded to 0.01), else null */
    private function number(mixed $v, float $min, float $max): ?float
    {
        return is_numeric($v) && (float)$v >= $min && (float)$v <= $max ? round((float)$v, 2) : null;
    }
}
