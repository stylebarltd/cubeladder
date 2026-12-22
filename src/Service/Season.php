<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Core\Configure;

/**
 * The time of the year the site dresses up for. Today only Christmas:
 * 20 December - 1 January the logo wears a hat, snow falls in the header and
 * the Inter Games cards get a snow edge; who plays a ladder game on 24, 25 or
 * 26 December earns the "Christmas frag" special (MilestoneService).
 *
 * It switches itself on and off by date. Ladder.season: 'auto' (default),
 * 'christmas' to force it (to look at it in summer), false for never.
 */
class Season
{
    public const CHRISTMAS = 'christmas';

    /** first and last day (month-day) of the Christmas look */
    private const FROM = '12-20';
    private const TO = '01-01';

    /** the days a game earns the Christmas special */
    private const BADGE_DAYS = ['12-24', '12-25', '12-26'];

    /** The season on a date ("2026-12-24 ..."; default today), or null */
    public static function at(?string $date = null): ?string
    {
        $forced = Configure::read('Ladder.season');
        if ($forced === false) {
            return null;
        }
        if ($forced === self::CHRISTMAS && $date === null) {
            return self::CHRISTMAS;
        }
        $day = substr($date ?? date('Y-m-d'), 5, 5);

        return $day >= self::FROM || $day <= self::TO ? self::CHRISTMAS : null;
    }

    /** "CHRISTMAS 2026" - the first of January still belongs to the year before */
    public static function label(?string $date = null): string
    {
        $date ??= date('Y-m-d');
        $year = (int)substr($date, 0, 4) - (substr($date, 5, 5) <= self::TO ? 1 : 0);

        return 'CHRISTMAS ' . $year;
    }

    /** Does a game that started then earn the Christmas special? */
    public static function isBadgeDay(string $date): bool
    {
        return in_array(substr($date, 5, 5), self::BADGE_DAYS, true);
    }
}
