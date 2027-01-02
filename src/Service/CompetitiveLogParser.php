<?php
declare(strict_types=1);

namespace App\Service;

/**
 * Reads the log of a clan match server for the Inter Games (CompetitiveLogImport):
 * the games in it with what the live view cannot see - every kill with its
 * weapon, streaks, who killed whom, the flag events, the login keys and the
 * scoreboard of every minute.
 *
 * It only reads: nothing is written here, and nothing of it ever reaches the
 * public ladder (that is AcLogParser's job, for the public servers). Chat lines
 * are skipped; no chat text is kept.
 *
 * Times: lines carry "Jan 01 23:16:57" when the server runs with -T; without
 * it the minute "Status at DD-MM-YYYY HH:MM:SS" lines are the clock. The year
 * comes from the file name and the status lines.
 */
class CompetitiveLogParser
{
    private const MODES = ['capture the flag' => 'ctf', 'team deathmatch' => 'tdm', 'hunt the flag' => 'htf',
        'team keep the flag' => 'tktf', 'team survivor' => 'tsurv', 'team one shot, one kill' => 'tosok'];
    private const FLAG_EVENTS = ['stole the flag' => 'stolen', 'scored with the flag' => 'scored',
        'returned the flag' => 'returned', 'lost the flag' => 'lost', 'dropped the flag' => 'dropped',
        'picked up the flag' => 'picked'];
    private const MONTHS = ['Jan' => 1, 'Feb' => 2, 'Mar' => 3, 'Apr' => 4, 'May' => 5, 'Jun' => 6,
        'Jul' => 7, 'Aug' => 8, 'Sep' => 9, 'Oct' => 10, 'Nov' => 11, 'Dec' => 12];

    private \DateTimeZone $tz;
    private ?int $now = null;
    /** name => ['ip' => ?, 'pubkey' => ?] of everybody who logged in, kept over the games of a file */
    private array $clients = [];
    private ?array $game = null;
    /** the status block being read: ['final' => bool, 'cols' => list, 'snap' => array] */
    private ?array $block = null;
    private array $games = [];
    private string $file = '';

    /**
     * @param string $text the log file
     * @param string $file its name (serverlog_YYYYMMDD_HH.MM.SS_...): the first clock
     * @param \DateTimeZone $tz the time zone the server logs in
     * @return list<array> the games that were played to their final scoreboard, in order
     */
    public function parse(string $text, string $file, \DateTimeZone $tz): array
    {
        $this->tz = $tz;
        $this->file = $file;
        $this->now = null;
        $this->clients = [];
        $this->game = $this->block = null;
        $this->games = [];
        if (preg_match('~serverlog_(\d{4})(\d{2})(\d{2})_(\d{2})\.(\d{2})\.(\d{2})~', $file, $m)) {
            $this->now = $this->stamp((int)$m[1], (int)$m[2], (int)$m[3], "$m[4]:$m[5]:$m[6]");
        }
        foreach (preg_split('~\r?\n~', $text) as $line) {
            $this->line($line);
        }

        return $this->games;
    }

    private function stamp(int $y, int $mo, int $d, string $time): int
    {
        return (new \DateTimeImmutable(sprintf('%04d-%02d-%02d %s', $y, $mo, $d, $time), $this->tz))->getTimestamp();
    }

    private function line(string $line): void
    {
        // -T: "Jan 01 23:16:57 " in front of every line
        if (preg_match('~^([A-Z][a-z]{2}) (\d{2}) (\d{2}:\d{2}:\d{2}) ?(.*)$~', $line, $m) && isset(self::MONTHS[$m[1]])) {
            $year = (int)(new \DateTimeImmutable('@' . ($this->now ?? time())))->setTimezone($this->tz)->format('Y');
            $ts = $this->stamp($year, self::MONTHS[$m[1]], (int)$m[2], $m[3]);
            // the log has no year: December -> January is the next one
            if ($this->now !== null && $ts < $this->now - 200 * 86400) {
                $ts = $this->stamp($year + 1, self::MONTHS[$m[1]], (int)$m[2], $m[3]);
            }
            $this->now = $ts;
            $line = $m[4];
        }
        if (preg_match('~^Status at (\d{2})-(\d{2})-(\d{4}) (\d{2}:\d{2}:\d{2})~', $line, $m)) {
            $this->now = $this->stamp((int)$m[3], (int)$m[2], (int)$m[1], $m[4]);

            return;
        }
        if ($this->block !== null && $this->blockLine($line)) {
            return;
        }
        if (preg_match('~^Game start:\s*(.+?)\s+on\s+([^,]*),\s*(\d+)\s+players,\s*(\d+)\s+minutes,\s*mastermode\s+(\d+)~', $line, $m)) {
            $this->game = [
                'file' => $this->file, 'mode' => self::MODES[strtolower($m[1])] ?? strtolower($m[1]), 'map' => trim($m[2]),
                'minutes' => (int)$m[4], 'match' => (int)$m[5] === 2, 'started' => $this->now, 'ended' => null,
                'snapshots' => [], 'final' => null, 'stats' => [], 'kills' => [], 'renamed' => [], 'streak' => [],
            ];

            return;
        }
        if (preg_match('~^Game status:\s*(.+?)\s+on\s+([^,]*),\s*(?:(\d+) minutes remaining|(game finished))~', $line, $m)) {
            if ($this->game !== null) {
                $final = !empty($m[4]);
                $this->block = ['final' => $final, 'cols' => [], 'snap' => [
                    's' => max(0, (int)$this->now - (int)$this->game['started']),
                    'min' => $final ? 0 : (int)$m[3], 't' => [], 'p' => []]];
            }

            return;
        }
        if (!preg_match('~^\[([0-9a-f:.]+)\]\s+(.*)$~i', $line, $m)) {
            return;
        }
        [$ip, $rest] = [$m[1], $m[2]];
        if (preg_match('~^(\S+) logged in \([^)]*\),.*pubkey:\s*([0-9a-f]{64})~i', $rest, $l)) {
            $this->clients[$l[1]] = ['ip' => $ip, 'pubkey' => strtolower($l[2])];

            return;
        }
        if (preg_match('~^(\S+) changed name to (\S+)$~', $rest, $l)) {
            $this->clients[$l[2]] = $this->clients[$l[1]] ?? ['ip' => $ip, 'pubkey' => null];
            if ($this->game !== null) {
                $this->game['renamed'][$l[1]] = $l[2];
            }

            return;
        }
        // chat is never read (no chat text is kept)
        if ($this->game === null || preg_match('~^\S+ says~', $rest)) {
            return;
        }
        $verbs = implode('|', array_map('preg_quote', array_keys(AcLogParser::KILL_WEAPONS)));
        if (preg_match('~^(\S+) (' . $verbs . ') (their teammate )?(\S+)$~', $rest, $k)) {
            $this->kill($k[1], $k[2], $k[3] !== '', $k[4], $ip);

            return;
        }
        if (preg_match('~^(\S+) suicided~', $rest, $k)) {
            $this->stat($k[1], $ip)['suicides']++;
            $this->game['streak'][$k[1]] = 0;

            return;
        }
        if (preg_match('~^(\S+) (' . implode('|', array_keys(self::FLAG_EVENTS)) . ')~', $rest, $k)) {
            $this->stat($k[1], $ip)[self::FLAG_EVENTS[$k[2]]]++;
        }
    }

    /** One player's numbers of the running game (made on first use) */
    private function &stat(string $name, ?string $ip = null): array
    {
        if (!isset($this->game['stats'][$name])) {
            $this->game['stats'][$name] = ['headshots' => 0, 'gibs' => 0, 'knife' => 0, 'suicides' => 0, 'streak' => 0,
                'teamkills' => 0, 'kills' => 0, 'weapons' => [],
                'stolen' => 0, 'scored' => 0, 'returned' => 0, 'lost' => 0, 'dropped' => 0, 'picked' => 0,
                'ip' => $ip ?? ($this->clients[$name]['ip'] ?? null), 'mins' => 0, 'team' => null];
        }
        if ($ip !== null) {
            $this->game['stats'][$name]['ip'] = $ip;
        }

        return $this->game['stats'][$name];
    }

    private function kill(string $killer, string $verb, bool $teamkill, string $victim, string $ip): void
    {
        $weapon = AcLogParser::KILL_WEAPONS[$verb];
        $s = &$this->stat($killer, $ip);
        $this->stat($victim);
        $key = $killer . "\t" . $victim . "\t" . $weapon . "\t" . (int)$teamkill;
        $this->game['kills'][$key] = ($this->game['kills'][$key] ?? 0) + 1;
        $this->game['streak'][$victim] = 0;
        if ($teamkill) {
            $s['teamkills']++;

            return;
        }
        $s['kills']++;
        $s['weapons'][$weapon] = ($s['weapons'][$weapon] ?? 0) + 1;
        if ($verb === 'headshot') {
            $s['headshots']++;
        } elseif ($verb === 'gibbed' || $verb === 'splattered') {
            $s['gibs']++;
        } elseif ($verb === 'slashed') {
            $s['knife']++;
        }
        $run = $this->game['streak'][$killer] = ($this->game['streak'][$killer] ?? 0) + 1;
        $s['streak'] = max($s['streak'], $run);
    }

    /** A line inside a status block; false = the block is over and the line is something else */
    private function blockLine(string $line): bool
    {
        if (trim($line) === '') {
            return true;
        }
        if (preg_match('~^cn\s+name\s+(.*)$~', $line, $m)) {
            $this->block['cols'] = preg_split('~\s+~', trim($m[1]));

            return true;
        }
        if (preg_match('~^Team\s+(CLA|RVSF):\s*(\d+) players,\s*(-?\d+) frags(?:,\s*(-?\d+) flags)?~', $line, $m)) {
            $this->block['snap']['t'][$m[1]] = [(int)$m[2], (int)$m[3], isset($m[4]) ? (int)$m[4] : null];
            if ($m[1] === 'RVSF') {
                $this->closeBlock();
            }

            return true;
        }
        if ($this->block['cols'] && preg_match('~^\s*\d+\s+\S+\s+~', $line)) {
            $tok = preg_split('~\s+~', trim($line));
            $v = [];
            foreach ($this->block['cols'] as $i => $col) {
                $v[$col] = $tok[$i + 2] ?? null;
            }
            $this->block['snap']['p'][] = ['n' => $tok[1], 'team' => (string)($v['team'] ?? ''),
                'fl' => isset($v['flag']) ? (int)$v['flag'] : null, 'fr' => (int)($v['frag'] ?? 0), 'd' => (int)($v['death'] ?? 0),
                'tk' => (int)($v['tk'] ?? 0), 'ping' => (int)($v['ping'] ?? 0), 'host' => $v['host'] ?? null];

            return true;
        }
        // not a team mode (no "Team" lines), or the block broke off
        $this->closeBlock();

        return false;
    }

    private function closeBlock(): void
    {
        $block = $this->block;
        $this->block = null;
        if ($this->game === null) {
            return;
        }
        foreach ($block['snap']['p'] as $row) {
            if ($row['team'] === 'CLA' || $row['team'] === 'RVSF') {
                $s = &$this->stat($row['n'], $row['host']);
                $s['mins']++;
                $s['team'] = $row['team'];
                unset($s);
            }
        }
        $this->game['snapshots'][] = $block['snap'];
        if ($block['final']) {
            $this->game['final'] = $block['snap']['p'];
            $this->game['ended'] = $this->now;
            $this->finish();
        }
    }

    /** The game reached its final scoreboard: names of one player joined, and kept */
    private function finish(): void
    {
        $g = $this->game;
        $this->game = null;
        // a rename in the game: the numbers of both names are one player's, under the last name
        $last = function (string $name) use ($g): string {
            for ($i = 0; $i < 10 && isset($g['renamed'][$name]); $i++) {
                $name = $g['renamed'][$name];
            }

            return $name;
        };
        $players = [];
        foreach ($g['stats'] as $name => $s) {
            $to = $last((string)$name);
            $s['names'] = [(string)$name];
            $s['pubkey'] = $this->clients[$name]['pubkey'] ?? null;
            if (!isset($players[$to])) {
                $players[$to] = $s;
                continue;
            }
            $p = &$players[$to];
            foreach (['headshots', 'gibs', 'knife', 'suicides', 'teamkills', 'kills', 'stolen', 'scored', 'returned', 'lost', 'dropped', 'picked', 'mins'] as $c) {
                $p[$c] += $s[$c];
            }
            foreach ($s['weapons'] as $w => $n) {
                $p['weapons'][$w] = ($p['weapons'][$w] ?? 0) + $n;
            }
            $p['streak'] = max($p['streak'], $s['streak']);
            $p['names'][] = (string)$name;
            $p['pubkey'] ??= $s['pubkey'];
            $p['ip'] ??= $s['ip'];
            $p['team'] ??= $s['team'];
            unset($p);
        }
        $kills = [];
        foreach ($g['kills'] as $key => $n) {
            [$killer, $victim, $weapon, $tk] = explode("\t", (string)$key);
            $k = $last($killer) . "\t" . $last($victim) . "\t" . $weapon . "\t" . $tk;
            $kills[$k] = ($kills[$k] ?? 0) + $n;
        }
        $g['players'] = $players;
        $g['kills'] = [];
        foreach ($kills as $key => $n) {
            [$killer, $victim, $weapon, $tk] = explode("\t", (string)$key);
            $g['kills'][] = ['killer' => $killer, 'victim' => $victim, 'weapon' => $weapon, 'teamkill' => (bool)$tk, 'kills' => $n];
        }
        $g['seq'] = count($this->games) + 1;
        unset($g['stats'], $g['streak'], $g['renamed']);
        $this->games[] = $g;
    }
}
