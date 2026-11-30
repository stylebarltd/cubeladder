<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\Database\Connection;

/**
 * Protected clan tags (Ladder.protectedTags, e.g. 'ZZ'): only the profiles an
 * admin marked as a member (players.clan_tag) are shown with the tag. Everyone
 * else keeps playing and keeps every game, but the site shows the name without
 * it: "ZZ|Ducky" is "Ducky" on the ladder.
 *
 * - players.name is the name the site shows; players.game_name the name as
 *   played, set only while the two differ (the parser, live pages and Inter
 *   Games find the profile under it).
 * - Import (AcLogParser): shown() on every login. A new profile whose name is
 *   exactly that of a member profile is a member too (same player, new
 *   AssaultCube key).
 * - Live names come from the game servers without a key: a tagged name stays
 *   only when a member profile has exactly that name (live()).
 * - The admin's tick box on a player's page: setMember(), at once.
 *
 * A name carries the tag when it starts or ends with it, apart from one
 * symbol on each side: "ZZ|x", "x|ZZ", "[ZZ]x", "x.zz"; not "jazz" or "ZZtop".
 */
class ClanTags
{
    /** A name that was nothing but the tag */
    public const NO_NAME = 'noname';

    private Connection $conn;

    public function __construct(?Connection $conn = null)
    {
        $this->conn = $conn ?? ConnectionManager::get('default');
    }

    /** @return list<string> */
    public static function tags(): array
    {
        return array_values(array_filter(array_map('strval', (array)Configure::read('Ladder.protectedTags'))));
    }

    /** The protected tag in this name, or null */
    public static function tagOf(string $name): ?string
    {
        foreach (self::tags() as $tag) {
            [$start, $end] = self::patterns($tag);
            if (preg_match($start, $name) || preg_match($end, $name)) {
                return $tag;
            }
        }

        return null;
    }

    /**
     * The name the site shows: without any protected tag, except the one this
     * profile is a member of ($memberTag = players.clan_tag).
     */
    public static function shown(string $name, ?string $memberTag = null): string
    {
        $out = $name;
        foreach (self::tags() as $tag) {
            if ($memberTag !== null && strcasecmp($tag, $memberTag) === 0) {
                continue;
            }
            [$start, $end] = self::patterns($tag);
            $out = preg_replace([$start, $end], '', $out) ?? $out;
        }
        if ($out === $name) {
            return $name;
        }
        $out = trim($out, " |");

        return preg_match('~[a-z0-9]~i', $out) ? $out : self::NO_NAME;
    }

    /** @return array{0: string, 1: string} the tag at the start / at the end of a name */
    private static function patterns(string $tag): array
    {
        $t = preg_quote($tag, '~');

        return [
            '~^[^a-z0-9]?' . $t . '(?![a-z0-9])[^a-z0-9\[({<]?~i',
            '~[^a-z0-9\])}>]?(?<![a-z0-9])' . $t . '[^a-z0-9]?$~i',
        ];
    }

    /**
     * Is a profile that is new under this name a member? Only when a member
     * profile has exactly this name.
     */
    public function memberTagFor(string $name): ?string
    {
        $tag = self::tagOf($name);
        if ($tag === null) {
            return null;
        }
        $is = $this->conn->execute('SELECT 1 FROM players WHERE name = ? AND clan_tag = ? LIMIT 1', [$name, $tag])->fetchColumn(0);

        return $is ? $tag : null;
    }

    /**
     * The players of a server query (AcExtInfoService): tagged names of
     * non-members lose the tag, in place.
     *
     * @param array $servers key => ['players' => [['name' => ..], ..], ..]
     */
    public function live(array &$servers): void
    {
        $tagged = [];
        foreach ($servers as $srv) {
            foreach ($srv['players'] ?? [] as $p) {
                if (self::tagOf((string)($p['name'] ?? '')) !== null) {
                    $tagged[(string)$p['name']] = true;
                }
            }
        }
        if (!$tagged) {
            return;
        }
        $shown = [];
        foreach (array_keys($tagged) as $name) {
            $shown[$name] = self::shown($name, $this->memberTagFor($name));
        }
        foreach ($servers as &$srv) {
            if (empty($srv['players'])) {
                continue;
            }
            foreach ($srv['players'] as &$p) {
                $name = (string)($p['name'] ?? '');
                if (isset($shown[$name])) {
                    $p['name'] = $shown[$name];
                }
            }
            unset($p);
        }
        unset($srv);
    }

    /**
     * The admin's tick box: $tag = the tag this profile may carry, null = none.
     * The shown name follows at once.
     *
     * @return string the name the profile is shown under now
     */
    public function setMember(string $playerId, ?string $tag): string
    {
        $p = $this->conn->execute('SELECT name, game_name FROM players WHERE id = ?', [$playerId])->fetch('assoc');
        if (!$p) {
            return '';
        }
        $played = (string)($p['game_name'] ?? $p['name']);
        $shown = self::shown($played, $tag);
        $this->conn->execute('UPDATE players SET clan_tag = ?, name = ?, game_name = ? WHERE id = ?',
            [$tag, $shown, $shown === $played ? null : $played, $playerId]);
        Cache::clear('rankings');
        Cache::clear();

        return $shown;
    }

    /**
     * Every profile under the rule again (bin/cake clan_tags): after a change
     * of Ladder.protectedTags, or as a check.
     *
     * @return list<array{id: string, from: string, to: string}> the renamed profiles
     */
    public function apply(bool $dryRun = false): array
    {
        $changed = [];
        foreach ($this->conn->execute('SELECT id, name, game_name, clan_tag FROM players')->fetchAll('assoc') as $p) {
            $played = (string)($p['game_name'] ?? $p['name']);
            $shown = self::shown($played, $p['clan_tag']);
            $gameName = $shown === $played ? null : $played;
            if ($shown === (string)$p['name'] && $gameName === $p['game_name']) {
                continue;
            }
            $changed[] = ['id' => (string)$p['id'], 'from' => (string)$p['name'], 'to' => $shown];
            if (!$dryRun) {
                $this->conn->execute('UPDATE players SET name = ?, game_name = ? WHERE id = ?', [$shown, $gameName, $p['id']]);
            }
        }
        if ($changed && !$dryRun) {
            Cache::clear('rankings');
            Cache::clear();
        }

        return $changed;
    }

    /**
     * The profiles that carry a protected tag or had it taken off.
     *
     * @return list<array<string, mixed>>
     */
    public function profiles(): array
    {
        $out = [];
        foreach ($this->conn->execute(
            'SELECT p.id, p.name, p.game_name, p.clan_tag, p.country, p.last_seen,
                    (SELECT COUNT(*) FROM player_stats_per_game s WHERE s.player_id = p.id) AS games
             FROM players p ORDER BY p.clan_tag IS NULL, p.name')->fetchAll('assoc') as $p) {
            if ($p['clan_tag'] !== null || self::tagOf((string)($p['game_name'] ?? $p['name'])) !== null) {
                $out[] = $p;
            }
        }

        return $out;
    }
}
