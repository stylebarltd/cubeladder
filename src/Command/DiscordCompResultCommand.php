<?php
declare(strict_types=1);

namespace App\Command;

use App\Service\CompetitiveResultPost;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;

/**
 * An Inter Game's match card in the Discord results channel, by hand
 * (CompetitiveResultPost; the tracker posts every counted game itself when
 * it ends):
 *
 *   bin/cake discord_comp_result --game=<id>            post it
 *   bin/cake discord_comp_result --game=<id> --dry-run  write tmp/discord_comp_result.jpg, print the payload
 */
class DiscordCompResultCommand extends Command
{
    public static function defaultName(): string
    {
        return 'discord_comp_result';
    }

    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription('Post an Inter Game\'s match card to the Discord results channel')
            ->addOption('game', ['help' => 'The comp_games id', 'required' => true])
            ->addOption('dry-run', ['help' => 'Only render and print, send nothing', 'boolean' => true]);
    }

    public function execute(Arguments $args, ConsoleIo $io): ?int
    {
        $id = (string)$args->getOption('game');
        $post = new CompetitiveResultPost();
        if ($args->getOption('dry-run')) {
            $built = $post->build($id);
            if (!$built) {
                $io->err('No such game');

                return self::CODE_ERROR;
            }
            file_put_contents(TMP . 'discord_comp_result.jpg', $built[2]);
            $io->out((string)json_encode($built[0], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $io->out('picture: tmp/discord_comp_result.jpg · webhook ' . (CompetitiveResultPost::webhook() ? 'configured' : 'NOT configured'));

            return self::CODE_SUCCESS;
        }
        $result = $post->post($id);
        $io->out($result);

        return $result === 'posted' ? self::CODE_SUCCESS : self::CODE_ERROR;
    }
}
