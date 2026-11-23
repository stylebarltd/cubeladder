<?php
use Migrations\BaseMigration;

class AddCountryToPlayerStatsPerGame extends BaseMigration
{
    /**
     * The country of the IP a player had in that game (GeoLite2, from the
     * status table of the log). bin/cake update_countries moves the flag of a
     * player to the country with most of his games in the last 30 days.
     * Empty for games before 2026-11-20 (only the latest IP was kept).
     */
    public function change(): void
    {
        $this->table('player_stats_per_game')
            ->addColumn('country', 'char', ['limit' => 2, 'null' => true, 'default' => null])
            ->update();
    }
}
