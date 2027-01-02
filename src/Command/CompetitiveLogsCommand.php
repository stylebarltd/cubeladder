<?php
declare(strict_types=1);

namespace App\Command;

use App\Service\CompetitiveLogImport;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;

/**
 * Inter Games: fetches the logs of the clan match servers that give us theirs
 * (Ladder.competitive.logs) and adds what they say to the games
 * (App\Service\CompetitiveLogImport). Only comp_* tables are written, never
 * the public ladder. Run by process_logs.sh; safe to run by hand.
 */
class CompetitiveLogsCommand extends Command
{
    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser->setDescription('Inter Games: import the clan match servers\' logs')
            ->addArgument('server', ['help' => 'Only this server key (default: all of Ladder.competitive.logs)'])
            ->addOption('all', ['boolean' => true, 'help' => 'Read every file again, not only new and grown ones'])
            ->addOption('no-fetch', ['boolean' => true, 'help' => 'Do not download, read the files in tmp/comp_logs']);
    }

    public function execute(Arguments $args, ConsoleIo $io): ?int
    {
        $only = $args->getArgument('server');
        $import = new CompetitiveLogImport();
        foreach (array_keys(CompetitiveLogImport::sources()) as $server) {
            if ($only && $only !== $server) {
                continue;
            }
            if (!$args->getOption('no-fetch')) {
                $f = $import->fetch($server);
                $io->out(sprintf('%s: %d log files, %d fetched%s', $server, $f['files'], $f['fetched'], $f['error'] ? ' - ' . $f['error'] : ''));
            }
            $r = $import->import($server, (bool)$args->getOption('all'));
            $io->out(sprintf('%s: %d finished games read, %d added to saved games, %d saved from the log (%d counted), %d waiting for the live tracker',
                $server, $r['games'], $r['attached'], $r['created'], $r['counted'], $r['waiting']));
            foreach (array_unique($r['notes']) as $note) {
                $io->out('  note: ' . $note);
            }
        }

        return self::CODE_SUCCESS;
    }
}
