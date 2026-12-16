<?php
use Migrations\BaseMigration;

class CompetitiveRemoved extends BaseMigration
{
    /**
     * Competitive players an admin took out of the merge list because nobody
     * can tell who they are (Admin -> Competitive). Only that list leaves them
     * out: their games, Elo and place on the ranking stay as they are.
     */
    public function change(): void
    {
        $this->table('comp_removed', ['id' => false, 'primary_key' => ['player_key'], 'collation' => 'utf8mb4_general_ci'])
            ->addColumn('player_key', 'string', ['limit' => 80, 'null' => false])
            ->addColumn('created', 'datetime', ['null' => false])
            ->create();
    }
}
