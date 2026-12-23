<?php
use Migrations\BaseMigration;

class CompetitiveUnseenEnd extends BaseMigration
{
    /**
     * Inter Games whose final scoreboard was not seen (CompetitiveTracker):
     * - comp_games.note: what the game page says about such a result, also
     *   when the game counts (reason is only for games that do not count)
     * - comp_disputes: a player of such a game reported its result as wrong;
     *   an admin decides (CompetitiveDisputes): decision 'kept' or 'uncounted'
     */
    public function change(): void
    {
        $this->table('comp_games')
            ->addColumn('note', 'string', ['limit' => 255, 'null' => true, 'default' => null])
            ->update();
        $this->table('comp_disputes', ['collation' => 'utf8mb4_general_ci'])
            ->addColumn('comp_game_id', 'char', ['limit' => 36, 'null' => false])
            ->addColumn('player_id', 'char', ['limit' => 36, 'null' => false])
            ->addColumn('text', 'string', ['limit' => 255, 'null' => true, 'default' => null])
            ->addColumn('created', 'datetime', ['null' => false])
            ->addColumn('decision', 'string', ['limit' => 16, 'null' => true, 'default' => null])
            ->addColumn('decided_at', 'datetime', ['null' => true, 'default' => null])
            ->addIndex(['comp_game_id', 'player_id'], ['unique' => true])
            ->create();
    }
}
