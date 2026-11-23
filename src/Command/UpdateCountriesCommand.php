<?php
declare(strict_types=1);

namespace App\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Datasource\ConnectionManager;

/**
 * A player's flag follows a move (after every import, process_logs.sh, before
 * GeoPlayers): his country is the one with most of his games in the last
 * DAYS days (player_stats_per_game.country, the country of each game's IP),
 * with at least MIN_GAMES games there. A trip with fewer games abroad than at
 * home keeps the flag; a tie keeps it too. A changed flag clears the map
 * position, so GeoPlayers places him again from his current IP.
 *
 *   bin/cake update_countries            change the flags
 *   bin/cake update_countries --dry-run  only list what would change
 */
class UpdateCountriesCommand extends Command
{
    public const DAYS = 30;
    public const MIN_GAMES = 2;

    public static function defaultName(): string
    {
        return 'update_countries';
    }

    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser->setDescription('Move player flags to the country of most of their games in the last 30 days')
            ->addOption('dry-run', ['help' => 'List the changes, change nothing', 'boolean' => true]);
    }

    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $conn = ConnectionManager::get('default');
        // games per player and country in the window
        $rows = $conn->execute(
            'SELECT s.player_id, s.country, COUNT(*) AS games
               FROM player_stats_per_game s
               JOIN games g ON g.id = s.game_id
              WHERE s.country IS NOT NULL AND g.started_at >= ?
              GROUP BY s.player_id, s.country',
            [date('Y-m-d H:i:s', strtotime('-' . self::DAYS . ' days'))]
        )->fetchAll('assoc');

        $byPlayer = [];
        foreach ($rows as $r) {
            $byPlayer[$r['player_id']][$r['country']] = (int)$r['games'];
        }
        if (!$byPlayer) {
            $io->out('No games with a country in the last ' . self::DAYS . ' days');

            return static::CODE_SUCCESS;
        }

        $current = [];
        foreach (array_chunk(array_keys($byPlayer), 500) as $ids) {
            $in = implode(',', array_fill(0, count($ids), '?'));
            foreach ($conn->execute("SELECT id, name, country FROM players WHERE id IN ($in)", $ids)->fetchAll('assoc') as $p) {
                $current[$p['id']] = $p;
            }
        }

        $changed = 0;
        foreach ($byPlayer as $playerId => $countries) {
            $player = $current[$playerId] ?? null;
            if (!$player) {
                continue;
            }
            arsort($countries);
            $top = (string)array_key_first($countries);
            $topGames = $countries[$top];
            $now = $player['country'] ? strtoupper((string)$player['country']) : null;
            if ($top === $now || $topGames < self::MIN_GAMES) {
                continue;
            }
            // the current country as many games as the top one: stays
            if ($now !== null && ($countries[$now] ?? 0) >= $topGames) {
                continue;
            }
            $io->out(sprintf('%s (%s): %s -> %s (%d of %d games in %d days)',
                $player['name'], $playerId, $now ?? '-', $top, $topGames, array_sum($countries), self::DAYS));
            if (!$args->getOption('dry-run')) {
                $conn->execute(
                    'UPDATE players SET country = ?, latitude = NULL, longitude = NULL, geo_accuracy = NULL WHERE id = ?',
                    [$top, $playerId]
                );
            }
            $changed++;
        }
        $io->out(sprintf('%d flag(s) %s', $changed, $args->getOption('dry-run') ? 'would change' : 'changed'));

        return static::CODE_SUCCESS;
    }
}
