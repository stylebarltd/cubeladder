<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Core\Configure;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * The Hall of Fame's minimum map size (Pola, 2026-12-26): on a map whose two
 * flags stand closer than Ladder.hallOfFame.minFlagDistance cubes (ac_toilet:
 * 38) flags are scored, stolen and returned far faster than anywhere else, so
 * its games do not count for "Most Flags scored" and "Flag Helper". They count
 * for everything else as before.
 *
 * The distances are in config/flag_distance.json (map => cubes between the
 * flags, straight line), written by `node tools/hof/flag_distance.mjs` from
 * the map files. A map that is not in the file counts as big enough.
 */
class MapSizes
{
    use LocatorAwareTrait;

    /** @var list<string>|null */
    private static ?array $smallIds = null;

    /** @return array<string, int> lower-case map name => cubes between its flags */
    public static function flagDistances(): array
    {
        $file = CONFIG . 'flag_distance.json';
        $data = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;

        return is_array($data) ? array_change_key_case(array_map('intval', $data)) : [];
    }

    /** @return list<string> lower-case names of the measured maps that are too small */
    public static function smallMaps(): array
    {
        $min = (int)Configure::read('Ladder.hallOfFame.minFlagDistance');

        return $min > 0 ? array_keys(array_filter(self::flagDistances(), fn(int $d) => $d < $min)) : [];
    }

    /** @return list<string> ids (maps.id) of the maps that are too small, safe to put into SQL */
    public function smallMapIds(): array
    {
        if (self::$smallIds === null) {
            $names = self::smallMaps();
            self::$smallIds = [];
            if ($names) {
                $rows = $this->fetchTable('Maps')->find()->select(['id'])
                    ->where(['LOWER(Maps.name) IN' => $names])->disableHydration()->all();
                foreach ($rows as $row) {
                    if (preg_match('~^[0-9a-f-]{36}$~i', (string)$row['id'])) {
                        self::$smallIds[] = (string)$row['id'];
                    }
                }
            }
        }

        return self::$smallIds;
    }
}
