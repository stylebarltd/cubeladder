<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Inter Games: what the log of a clan match server adds to a game
 * (CompetitiveLogImport). comp_games.log_file = the log game a row was read
 * from ("<file>#<n>"); the log numbers of a player are NULL when the game has
 * no log (live view only). comp_kills = who killed whom with what;
 * comp_timelines = the scoreboard of every minute.
 */
class CompetitiveLogs extends BaseMigration
{
    public function change(): void
    {
        $this->table('comp_games')
            ->addColumn('log_file', 'string', ['limit' => 160, 'null' => true, 'default' => null])
            ->addIndex(['log_file'])
            ->update();

        $t = $this->table('comp_player_stats')
            ->addColumn('pubkey', 'char', ['limit' => 64, 'null' => true, 'default' => null]);
        foreach (['headshots', 'gibs', 'knife', 'suicides', 'streak', 'stolen', 'returned', 'flag_lost'] as $c) {
            $t->addColumn($c, 'integer', ['null' => true, 'default' => null]);
        }
        $t->addColumn('weapons', 'text', ['null' => true, 'default' => null])->update();

        // general_ci as the existing tables: production would make new tables unicode_ci (joins then fail)
        $this->table('comp_kills', ['collation' => 'utf8mb4_general_ci'])
            ->addColumn('comp_game_id', 'char', ['limit' => 36])
            ->addColumn('killer_key', 'string', ['limit' => 80])
            ->addColumn('victim_key', 'string', ['limit' => 80])
            ->addColumn('weapon', 'string', ['limit' => 10])
            ->addColumn('teamkill', 'boolean', ['default' => false])
            ->addColumn('kills', 'integer', ['default' => 0])
            ->addIndex(['comp_game_id'])
            ->addIndex(['killer_key'])
            ->addIndex(['victim_key'])
            ->create();

        $this->table('comp_timelines', ['id' => false, 'primary_key' => ['comp_game_id'], 'collation' => 'utf8mb4_general_ci'])
            ->addColumn('comp_game_id', 'char', ['limit' => 36])
            ->addColumn('timeline', 'text', ['limit' => \Phinx\Db\Adapter\MysqlAdapter::TEXT_LONG])
            ->create();
    }
}
