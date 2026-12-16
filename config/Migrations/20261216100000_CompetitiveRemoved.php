<?php
use Migrations\BaseMigration;

class CompetitiveRemoved extends BaseMigration
{
    /**
     * Competitive players an admin deleted because nobody can tell who they
     * are (Admin -> Competitive). Their lines stay in the games they played,
     * but they are nobody's rating any more: no Elo, not on the ranking, like
     * "unarmed". The name stays known (comp_aliases), so a new game under it
     * does not bring the player back. Its own table: comp_ratings is rebuilt
     * with every recalculation.
     */
    public function change(): void
    {
        $this->table('comp_removed', ['id' => false, 'primary_key' => ['player_key'], 'collation' => 'utf8mb4_general_ci'])
            ->addColumn('player_key', 'string', ['limit' => 80, 'null' => false])
            ->addColumn('created', 'datetime', ['null' => false])
            ->create();
    }
}
