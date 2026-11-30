<?php
declare(strict_types=1);

namespace App\Command;

use App\Service\ClanTags;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;

/**
 * Protected clan tags (App\Service\ClanTags): lists the profiles that carry a
 * protected tag (members) or had it taken off, and puts every profile under
 * the rule again. The import does that on each login; run this after changing
 * Ladder.protectedTags.
 *
 *   bin/cake clan_tags            # list + rename
 *   bin/cake clan_tags --dry-run  # list only
 */
class ClanTagsCommand extends Command
{
    public static function defaultName(): string
    {
        return 'clan_tags';
    }

    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser->addOption('dry-run', ['boolean' => true, 'help' => 'Show what would be renamed, change nothing']);
    }

    public function execute(Arguments $args, ConsoleIo $io): ?int
    {
        $tags = new ClanTags();
        $dry = (bool)$args->getOption('dry-run');
        foreach ($tags->apply($dry) as $c) {
            $io->out(sprintf('%s %s -> %s (%s)', $dry ? 'Would rename' : 'Renamed', $c['from'], $c['to'], $c['id']));
        }
        $io->out('Protected tags: ' . (implode(', ', ClanTags::tags()) ?: 'none'));
        foreach ($tags->profiles() as $p) {
            $io->out(sprintf('  %-8s %-20s %-20s %5d games  %s',
                $p['clan_tag'] !== null ? 'member' : 'no tag', $p['name'], $p['game_name'] !== null ? '(plays as ' . $p['game_name'] . ')' : '', $p['games'], $p['id']));
        }

        return static::CODE_SUCCESS;
    }
}
