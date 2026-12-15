<?php
use Migrations\BaseMigration;

class CompetitiveHidden extends BaseMigration
{
    /**
     * Players an admin took off the competitive ranking (Admin -> Competitive).
     * Their games count and show as before; only the ranking lists leave them
     * out. Its own table: comp_ratings is rebuilt with every recalculation.
     */
    public function change(): void
    {
        $this->table('comp_hidden', ['id' => false, 'primary_key' => ['player_key'], 'collation' => 'utf8mb4_general_ci'])
            ->addColumn('player_key', 'string', ['limit' => 80, 'null' => false])
            ->addColumn('note', 'string', ['limit' => 255, 'null' => true, 'default' => null])
            ->addColumn('created', 'datetime', ['null' => false])
            ->create();
    }
}
