<?php
declare(strict_types=1);

namespace App\Service;

use App\Controller\CompetitiveController;
use Cake\Core\Configure;
use App\View\Helper\LayoutHelper;
use Cake\Datasource\ConnectionManager;
use Cake\View\View;

/**
 * What the Inter Games link preview pictures show (CompetitiveCardImage),
 * and the words of the previews:
 *
 *   game(id)  one game: line-ups with flags, frags and Elo changes, the
 *             score, a headline for what happened (an upset, decided by one
 *             flag, domination, ...), the man of the match (best individual
 *             rating of the game) and a player who passed a round Elo (from 1,100)
 *   ladder()  the ranking as on /competitive: the active, ranked players
 *
 * Players who opted out of tracking are "Anonymous" without a picture, as
 * on the pages.
 */
class CompetitiveCards
{
    /** A win with at most this chance is an upset */
    public const UPSET = 0.35;
    /** Flags ahead from which a game is a domination */
    public const DOMINATION = 6;
    /** The first round Elo worth a line: above the start, not on the way back to it */
    public const MILESTONE = 1100;
    /** Players of a team shown on the card */
    public const ROWS = 5;

    /** @return array|null the card, null when there is no such game */
    public static function game(string $id): ?array
    {
        $conn = ConnectionManager::get('default');
        $game = $conn->execute('SELECT * FROM comp_games WHERE id = ?', [$id])->fetch('assoc');
        if (!$game) {
            return null;
        }
        $rows = $conn->execute(
            'SELECT s.*, p.track, p.picture FROM comp_player_stats s LEFT JOIN players p ON p.id = s.player_id
             WHERE s.comp_game_id = ? ORDER BY s.flags DESC, s.frags DESC, s.id', [$id])->fetchAll('assoc');
        foreach ($rows as &$r) {
            if ($r['player_id'] && (int)$r['track'] !== 1) {
                $r['name'] = 'Anonymous';
                $r['picture'] = null;
            }
        }
        unset($r);

        $flagMode = in_array($game['mode'], ['ctf', 'htf', 'tktf'], true);
        $scores = json_decode((string)$game['team_scores'], true) ?: [];
        $what = $flagMode ? 'flags' : 'frags';
        $score = ['CLA' => (int)($scores['CLA'][$what] ?? 0), 'RVSF' => (int)($scores['RVSF'][$what] ?? 0)];
        $counted = (bool)$game['counted'];
        // a game that did not count has no winner on the card
        $winner = $counted ? ($game['winner'] ?: null) : null;

        // the man of the match: the best individual rating of the game
        $mvp = null;
        foreach ($rows as $r) {
            if ($r['ind_rating'] !== null && ($mvp === null || (float)$r['ind_rating'] > (float)$mvp['ind_rating'])) {
                $mvp = $r;
            }
        }
        $teams = [];
        foreach (['CLA', 'RVSF'] as $t) {
            // the line-up: who played a real part of it or finished it (not a visitor of a minute)
            $members = array_values(array_filter($rows, fn($r) => $r['team'] === $t
                && ((float)$r['share'] >= CompetitiveTracker::LEFT_SHARE * 2 || (int)$r['at_end'])));
            $rated = array_values(array_filter($members, fn($r) => $r['expected'] !== null));
            $teams[$t] = [
                'elo' => $rated ? (int)round((float)$rated[0]['team_rating']) : null,
                'chance' => $rated ? (int)round((float)$rated[0]['expected'] * 100) : null,
                'players' => array_map(fn($r) => [
                    'name' => (string)$r['name'],
                    'picture' => self::picture($r['picture']),
                    'flags' => (int)$r['flags'],
                    'frags' => (int)$r['frags'],
                    'delta' => $r['rating_after'] !== null ? (float)$r['rating_after'] - (float)$r['rating_before'] : null,
                    'mvp' => $mvp !== null && $r['id'] === $mvp['id'],
                ], array_slice($members, 0, self::ROWS)),
            ];
        }

        // what happened
        $hot = true;
        $diff = abs($score['CLA'] - $score['RVSF']);
        $chance = $winner ? $teams[$winner]['chance'] : null;
        if (!$counted) {
            $headline = 'NOT COUNTED · ' . (string)$game['reason'];
            $hot = false;
        } elseif ($winner === null) {
            $headline = 'A DRAW · ' . $score['CLA'] . ' : ' . $score['RVSF'];
        } elseif ($chance !== null && $chance <= self::UPSET * 100) {
            $headline = sprintf('UPSET · %s wins with a %d%% chance', $winner, $chance);
        } elseif ($flagMode && $diff === 1) {
            $headline = sprintf('DECIDED BY ONE FLAG · %s wins', $winner);
        } elseif ($flagMode && ($diff >= self::DOMINATION || min($score) === 0)) {
            $headline = sprintf('DOMINATION · %s wins by %d flags', $winner, $diff);
        } else {
            $headline = sprintf('%s WINS · %d : %d', $winner, $score['CLA'], $score['RVSF']);
        }

        // a player who passed a round Elo (1000, 1100, ...) with this game: the highest one
        $note = null;
        $passed = 0;
        foreach ($rows as $r) {
            if ($r['rating_after'] === null) {
                continue;
            }
            $step = (int)floor((float)$r['rating_after'] / 100) * 100;
            if ($step >= self::MILESTONE && (float)$r['rating_before'] < $step && $step > $passed) {
                $passed = $step;
                $note = sprintf('%s passes %s Elo', $r['name'], number_format($step));
            }
        }

        $other = $flagMode ? 'frags' : 'flags';
        $map = (string)$game['map'];
        $file = WWW_ROOT . 'img/maps/' . basename($map) . '.jpg';
        $server = ($game['source'] ?? 'live') === 'actionfps' ? 'ActionFPS'
            : (string)(Configure::read('Ladder.servers.' . $game['server_name'] . '.name') ?: $game['server_name']);

        return [
            'id' => $id,
            'map' => $map,
            'meta' => implode('  ·  ', [$game['team_size'] . ' ' . strtoupper((string)$game['mode']), $server,
                date('j M Y', strtotime((string)$game['started_at']))]),
            'background' => is_file($file) ? $file : null,
            'headline' => $headline,
            'hot' => $hot,
            'flagMode' => $flagMode,
            'score' => [$score['CLA'], $score['RVSF']],
            'sub' => $flagMode ? sprintf('%d : %d frags', $scores['CLA'][$other] ?? 0, $scores['RVSF'][$other] ?? 0) : '',
            'chances' => $teams['CLA']['chance'] !== null && $teams['RVSF']['chance'] !== null
                ? sprintf('%d%% : %d%% win chance', $teams['CLA']['chance'], $teams['RVSF']['chance']) : '',
            'winner' => $winner,
            'teams' => $teams,
            'mvp' => $mvp ? [(string)$mvp['name'], implode(' · ', array_filter([
                $flagMode ? (int)$mvp['flags'] . ((int)$mvp['flags'] === 1 ? ' flag' : ' flags') : null,
                (int)$mvp['frags'] . ' frags',
                'rating ' . number_format((float)$mvp['ind_rating'], 1),
            ])), implode(' · ', array_filter([
                $flagMode ? (int)$mvp['flags'] . ((int)$mvp['flags'] === 1 ? ' flag' : ' flags') : null,
                (int)$mvp['frags'] . ' frags',
            ]))] : null,
            'note' => $note,
            'footer' => 'cubeladder.ovh/competitive',
            // a game played at Christmas keeps its snow
            'season' => Season::at((string)$game['started_at']) ? Season::label((string)$game['started_at']) : null,
        ];
    }

    /** The words of a game's preview: [title, description] */
    public static function gameText(array $card): array
    {
        $names = fn(string $t) => implode(', ', array_column($card['teams'][$t]['players'], 'name'));
        $title = sprintf('%s · %d : %d · Inter Games', $card['map'], $card['score'][0], $card['score'][1]);
        $text = sprintf('%s. CLA (%s) %d : %d RVSF (%s)%s', $card['headline'], $names('CLA'),
            $card['score'][0], $card['score'][1], $names('RVSF'), $card['mvp'] ? '. Man of the match: ' . $card['mvp'][0] : '');

        return [$title, $text];
    }

    /**
     * The ladder's card: the ranked players with a game in the last $days
     * days, best first (the same list as /competitive).
     */
    public static function ladder(?int $days = null): array
    {
        $conn = ConnectionManager::get('default');
        $days ??= CompetitiveController::ACTIVE_DAYS;
        $ranked = $conn->execute(
            'SELECT r.name, r.rating, r.wins, r.losses, r.draws, r.player_id, p.name profile_name, p.picture FROM comp_ratings r
             LEFT JOIN players p ON p.id = r.player_id
             WHERE r.last_game_at >= ? AND r.games >= ? AND COALESCE(p.cheater, 0) = 0 AND COALESCE(p.track, 1) = 1
               AND NOT EXISTS (SELECT 1 FROM comp_hidden h WHERE h.player_key = r.player_key)
             ORDER BY r.rating DESC', [date('Y-m-d H:i:s', strtotime('-' . $days . ' days')), CompetitiveController::MIN_GAMES])->fetchAll('assoc');
        $games = (int)$conn->execute('SELECT COUNT(*) FROM comp_games WHERE counted = 1')->fetchColumn(0);
        $last = $conn->execute('SELECT map, team_size, team_scores, mode, winner, ended_at FROM comp_games WHERE counted = 1 ORDER BY ended_at DESC LIMIT 1')->fetch('assoc');
        $latest = null;
        if ($last) {
            $s = json_decode((string)$last['team_scores'], true) ?: [];
            $what = in_array($last['mode'], ['ctf', 'htf', 'tktf'], true) ? 'flags' : 'frags';
            $latest = sprintf('%s  ·  %s  ·  CLA %d : %d RVSF  ·  %s', $last['map'], $last['team_size'],
                $s['CLA'][$what] ?? 0, $s['RVSF'][$what] ?? 0, date('j M', strtotime((string)$last['ended_at'])));
        }
        $rows = array_map(fn($r, $i) => [
            $i + 1,
            (string)($r['profile_name'] ?? $r['name']),
            self::picture($r['picture']),
            (int)round((float)$r['rating']),
            (int)$r['wins'] . ' - ' . (int)$r['losses'],
        ], array_slice($ranked, 0, 10), array_keys(array_slice($ranked, 0, 10)));

        return [
            'subtitle' => sprintf('Elo ladder of the clan match servers  ·  %d ranked players  ·  %s games', count($ranked), number_format($games)),
            // the photo of the best player who has one
            'background' => array_values(array_filter(array_column($rows, 2)))[0] ?? null,
            'rows' => $rows,
            'latest' => $latest,
            'footer' => 'cubeladder.ovh/competitive',
            'season' => Season::at() ? Season::label() : null,
        ];
    }

    /** The words of the ladder's preview: [title, description] */
    public static function ladderText(array $card): array
    {
        $top = array_map(fn($r) => sprintf('#%d %s (%s)', $r[0], $r[1], number_format($r[3])), array_slice($card['rows'], 0, 3));

        return ['Inter Games · cubeLadder',
            ($top ? implode(', ', $top) . '. ' : '') . 'The Elo ladder of AssaultCube clan matches: every game, line-up and rating change.'];
    }

    /**
     * A player's card, from their Inter Games profile (CompetitiveProfile::build):
     * who, where they stand, the Elo and its course, the record, five numbers, the form.
     */
    public static function player(array $profile): array
    {
        $p = $profile['player'];
        $st = $profile['standing'];
        $t = $profile['totals'];
        $games = max(1, (int)$p['games']);
        $status = match ($st['status']) {
            'ranked' => 'RANK #' . $st['rank'] . ' OF ' . $st['of'],
            'provisional' => 'PROVISIONAL · ' . (int)$p['games'] . ' OF ' . CompetitiveController::MIN_GAMES . ' GAMES',
            'hidden' => 'OFF THE RANKING',
            default => 'INACTIVE',
        };
        // the Elo after each rated game, from the start value; a long course thinned out to 160 points
        $course = array_merge([CompetitiveRatings::START], array_column($profile['history'], 'rating'));
        if (count($course) > 160) {
            $last = count($course) - 1;
            $course = array_map(fn($i) => $course[(int)round($i * $last / 159)], range(0, 159));
        }
        // home ground: the best map by wins, from the same number of games as on the profile page
        $need = CompetitiveProfile::need((int)$p['games']);
        $home = null;
        foreach ($profile['maps'] as $m) {
            if ($m['games'] >= $need && ($home === null || $m['win_pct'] > $home['win_pct'])) {
                $home = $m;
            }
        }
        $layout = new LayoutHelper(new View());
        // behind the card: the home ground, else the map they played most
        $mapFile = null;
        foreach (array_filter([$home['key'] ?? null, $profile['maps'][0]['key'] ?? null]) as $map) {
            $file = LayoutHelper::mapPicture((string)$map);
            if ($file !== null) {
                $mapFile = WWW_ROOT . 'img/maps/' . $file;
                break;
            }
        }
        $vs = round($profile['odds']['score'] - $profile['odds']['expected'], 1) + 0.0;

        return [
            'name' => (string)$p['display'],
            'picture' => self::picture($p['picture'] ?? null),
            'clan' => $profile['clan'],
            'status' => $status,
            'top' => $st['top_pct'] !== null && $st['of'] >= 10 ? 'TOP ' . $st['top_pct'] . '%' : null,
            'elo' => (int)round((float)$p['rating']),
            'peak' => (int)round((float)$p['peak']),
            'record' => [(int)$p['wins'], (int)$p['draws'], (int)$p['losses']],
            'wins_pct' => (int)round((int)$p['wins'] / $games * 100),
            'games' => (int)$p['games'],
            'course' => array_map(fn($v) => (int)round((float)$v), $course),
            'tiles' => [
                ['K/D', number_format($t['kd'], 2), null],
                ['FLAGS A GAME', $t['flags_per_game'] !== null ? number_format($t['flags_per_game'], 1) : '–', null],
                ['DAMAGE RATE', $t['dmg'] !== null ? round($t['dmg']) . '%' : '–', null],
                ['INDIVIDUAL', $p['ind_rating'] !== null ? number_format((float)$p['ind_rating'], 1) : '–',
                    $p['ind_rating'] === null ? null : ((float)$p['ind_rating'] >= 6 ? 'up' : ((float)$p['ind_rating'] < 4 ? 'down' : null))],
                ['AGAINST THE ODDS', ($vs >= 0 ? '+' : '−') . number_format(abs($vs), 1), $vs > 0 ? 'up' : ($vs < 0 ? 'down' : null)],
            ],
            'form' => array_column($profile['form']['last'], 'result'),
            'home' => $home ? [$layout->cleanMapName((string)$home['key']) ?: (string)$home['key'], (int)round($home['win_pct'])] : null,
            'background' => $mapFile,
            'footer' => 'cubeladder.ovh/competitive',
            'season' => Season::at() ? Season::label() : null,
        ];
    }

    /** The words of a player's preview: [title, description] */
    public static function playerText(array $card): array
    {
        return [$card['name'] . ' · Inter Games',
            sprintf('Elo %d · %s · %d W %d D %d L in %d Inter Games · peak %d', $card['elo'], ucfirst(strtolower($card['status'])),
                $card['record'][0], $card['record'][1], $card['record'][2], $card['games'], $card['peak'])];
    }

    /** A player's picture file (webroot/img/players), or null */
    private static function picture(?string $picture): ?string
    {
        $file = $picture ? WWW_ROOT . 'img/players/' . basename($picture) : null;

        return $file && is_file($file) ? $file : null;
    }
}
