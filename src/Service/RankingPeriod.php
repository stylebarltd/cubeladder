<?php
declare(strict_types=1);

namespace App\Service;

/**
 * The games the rankings count: those of the last 12 months.
 * (Until 2026 it was the calendar year, which left every ranking empty on 1 January.)
 */
class RankingPeriod
{
    /** First day that counts, as Y-m-d. */
    public static function since(): string
    {
        return date('Y-m-d', strtotime('-12 months'));
    }
}
