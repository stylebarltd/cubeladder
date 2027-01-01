<?php
declare(strict_types=1);

namespace App\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Core\Configure;

/**
 * A new token for a server that pushes its logs (App\Service\LogUpload).
 * Prints the token once (for the server's admin) and the line for
 * config/app_local.php, which holds only its SHA-256. Stores nothing.
 */
class UploadTokenCommand extends Command
{
    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser->setDescription('A new upload token for a game server that pushes its logs')
            ->addArgument('server', ['help' => 'Server key from Ladder.servers', 'required' => true]);
    }

    public function execute(Arguments $args, ConsoleIo $io): ?int
    {
        $server = (string)$args->getArgument('server');
        if (!isset(Configure::read('Ladder.servers')[$server])) {
            $io->err("No server '{$server}' in Ladder.servers (config/app.php).");

            return self::CODE_ERROR;
        }
        $token = 'cl_' . bin2hex(random_bytes(24));
        $io->out('Token for the admin of ' . $server . ' (shown once, give it to them by DM):');
        $io->out($token);
        $io->out('');
        $io->out("Line for 'Ladder' => ['upload' => [...]] in config/app_local.php:");
        $io->out("'{$server}' => '" . hash('sha256', $token) . "',");

        return self::CODE_SUCCESS;
    }
}
