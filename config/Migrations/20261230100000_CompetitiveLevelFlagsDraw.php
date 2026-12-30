<?php
declare(strict_types=1);

use App\Service\CompetitiveRatings;
use Migrations\BaseMigration;

/**
 * Inter Games: a flag game that ended level on flags is a draw (Pola,
 * 2026-12-30). Until now the frags decided it (CompetitiveTracker::finish).
 * The games played so far lose their winner, and the Elo is rebuilt.
 */
class CompetitiveLevelFlagsDraw extends BaseMigration
{
    public function up(): void
    {
        $changed = 0;
        foreach ($this->fetchAll("SELECT id, team_scores FROM comp_games WHERE winner IS NOT NULL AND mode IN ('ctf', 'htf', 'tktf')") as $g) {
            $sc = json_decode((string)$g['team_scores'], true) ?: [];
            if (isset($sc['CLA']['flags'], $sc['RVSF']['flags']) && (int)$sc['CLA']['flags'] === (int)$sc['RVSF']['flags']) {
                $this->execute("UPDATE comp_games SET winner = NULL WHERE id = '" . $g['id'] . "'");
                $changed++;
            }
        }
        if ($changed > 0) {
            (new CompetitiveRatings())->recalculate();
        }
    }

    public function down(): void
    {
        // the frag winner is not restored
    }
}
