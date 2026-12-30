<?php
declare(strict_types=1);

namespace App\Service;

/**
 * Link preview pictures of the Inter Games (1200 x 630), drawn with the
 * helpers of HallOfFameImage:
 *
 *   game()    one game like a fight result: the map as background, the two
 *             line-ups left and right with flags, frags and each player's
 *             Elo change, the score big in the middle, what happened as
 *             headline and the man of the match at the bottom
 *   ladder()  the Elo ladder: the top 3 as a podium with their pictures,
 *             #4 - #10 as a list and the latest game
 *   player()  one player's Inter Games profile: picture, rank, Elo and its
 *             course game by game, the record, five numbers and the form
 *
 * The data comes from CompetitiveCards.
 */
class CompetitiveCardImage extends HallOfFameImage
{
    public const WIDTH = 1200;
    public const HEIGHT = 630;

    public const ICONS = parent::ICONS + ['crown' => 0xf521, 'star' => 0xf005, 'arrow-up' => 0xf062, 'user' => 0xf007, 'snowflake' => 0xf2dc];

    private const RED = [248, 113, 113];
    private const BLUE = [96, 165, 250];
    private const GREEN = [74, 222, 128];
    private const SKY = [125, 211, 252];
    private const LIGHT = [212, 212, 216];
    private const TEAM = ['CLA' => [220, 38, 38], 'RVSF' => [37, 99, 235]];

    /**
     * @param array $c map, meta, background (file|null), headline, hot (bool: a gold headline),
     *   flagMode, score [CLA, RVSF], sub (the other number, "132 : 123 frags"), chances ("44% : 56% win chance"),
     *   winner (CLA|RVSF|null),
     *   teams: CLA / RVSF => [elo (int|null), players: list of
     *   [name, picture (file|null), flags, frags, delta (float|null), mvp (bool)]],
     *   mvp: [name, text, short text]|null, note (string|null), footer,
     *   season (string|null: "CHRISTMAS 2026" = snow on the card)
     * @return string JPEG bytes
     */
    public function game(array $c): string
    {
        $w = self::WIDTH;
        $pad = 44;
        $this->start($c['background'] ?? null, 'INTER GAMES', $c['season'] ?? null);

        // the map and where / when
        $meta = (string)$c['meta'];
        $mw = $this->width($meta, 17, $this->regular);
        $this->text($this->fit(strtoupper((string)$c['map']), 36, $w - 2 * $pad - $mw - 30), $pad, 120, 36, $this->bold, self::WHITE);
        $this->text($meta, $w - $pad - $mw, 116, 17, $this->regular, self::LIGHT);

        // what happened
        $hot = !empty($c['hot']);
        $this->rect($pad, 140, $w - 2 * $pad, 54, $hot ? [234, 179, 8] : [0, 0, 0], $hot ? 84 : 60);
        $this->rect($pad, 140, 6, 54, $hot ? self::GOLD : self::MUTED, 0);
        $size = 24;
        while ($size > 16 && $this->width((string)$c['headline'], $size, $this->bold) > $w - 2 * $pad - 44) {
            $size--;
        }
        $this->text($this->fit((string)$c['headline'], $size, $w - 2 * $pad - 44), $pad + 24, 176, $size, $this->bold, self::WHITE);

        // the line-ups
        $pw = 456;
        $most = max(1, count($c['teams']['CLA']['players']), count($c['teams']['RVSF']['players']));
        // the rows fill the space down to the strip: big for a 2v2, tight for five
        $rh = min(76, intdiv(230, $most));
        $ph = 44 + $most * $rh + 6;
        $top = 212 + intdiv(280 - $ph, 2);
        $big = $rh >= 56;
        foreach (['CLA' => $pad, 'RVSF' => $w - $pad - $pw] as $team => $x) {
            $t = $c['teams'][$team];
            $this->rect($x, $top, $pw, $ph, [0, 0, 0], 42);
            $this->rect($x, $top, $pw, 44, self::TEAM[$team], 46);
            $this->text($team, $x + 16, $top + 31, 21, $this->bold, self::WHITE);
            $tx = $x + 16 + $this->width($team, 21, $this->bold) + 12;
            if (($c['winner'] ?? null) === $team) {
                $this->rect($tx, $top + 10, 62, 25, self::GOLD, 0);
                $this->text('WINS', $tx + 8, $top + 29, 13, $this->bold, [0, 0, 0], false);
                $tx += 74;
            }
            if ($t['elo'] !== null) {
                $this->text('Ø ' . number_format($t['elo']), $tx, $top + 29, 14, $this->regular, [228, 228, 231], false);
            }
            // the columns: flags, frags, Elo
            if (!empty($c['flagMode'])) {
                $this->icon('flag', $x + $pw - 170, $top + 29, 14, [228, 228, 231]);
            }
            $this->icon('skull', $x + $pw - 113, $top + 29, 14, [228, 228, 231]);
            $this->text('Elo', $x + $pw - 14 - $this->width('Elo', 13, $this->bold), $top + 29, 13, $this->bold, [228, 228, 231], false);

            foreach ($t['players'] as $i => $p) {
                $y = $top + 44 + 3 + $i * $rh;
                if (!empty($p['mvp'])) {
                    $this->rect($x, $y, $pw, $rh - 2, [234, 179, 8], 100);
                    $this->rect($x, $y, 4, $rh - 2, self::GOLD, 0);
                }
                $av = min(52, $rh - 14);
                $this->avatar($p['picture'] ?? null, (string)$p['name'], $x + 12, $y + intdiv($rh - 2 - $av, 2), $av);
                $ns = $big ? 21 : 19;
                $base = $y + (int)($rh / 2) + ($big ? 10 : 8);
                $nx = $x + 12 + $av + 14;
                if (!empty($p['mvp'])) {
                    $this->icon('star', $nx, $base - 1, $big ? 18 : 15, self::GOLD);
                    $nx += $big ? 32 : 28;
                }
                $delta = $p['delta'] === null ? '–' : (abs($p['delta']) < 0.5 ? '±0' : ($p['delta'] > 0 ? '+' : '−') . round(abs($p['delta'])));
                $dc = $p['delta'] === null || abs($p['delta']) < 0.5 ? self::MUTED : ($p['delta'] > 0 ? self::GREEN : self::RED);
                $vs = $big ? 22 : 18;
                $this->text($delta, $x + $pw - 14 - $this->width($delta, $vs, $this->bold), $base, $vs, $this->bold, $dc);
                $frags = (string)$p['frags'];
                $this->text($frags, $x + $pw - 92 - $this->width($frags, $vs, $this->regular), $base, $vs, $this->regular, self::LIGHT);
                if (!empty($c['flagMode'])) {
                    $flags = (string)$p['flags'];
                    $this->text($flags, $x + $pw - 152 - $this->width($flags, $vs + 2, $this->bold), $base, $vs + 2, $this->bold, self::WHITE);
                }
                $this->text($this->fit((string)$p['name'], $ns, $x + $pw - 198 - $nx), $nx, $base, $ns, $this->bold, self::WHITE);
            }
        }

        // the score, between the line-ups
        [$a, $b] = [(string)$c['score'][0], (string)$c['score'][1]];
        $cx = (int)($w / 2);
        $size = 88;
        while ($size > 44 && $this->width($a . ' : ' . $b, $size, $this->bold) > 196) {
            $size -= 4;
        }
        $mid = $top + (int)($ph / 2);
        $colon = $this->width(':', $size, $this->bold);
        $gap = (int)($size / 5);
        $base = $mid + (int)($size / 2) - 14;
        $this->text(':', $cx - (int)($colon / 2), $base - (int)($size / 12), $size, $this->bold, self::WHITE);
        $this->text($a, $cx - (int)($colon / 2) - $gap - $this->width($a, $size, $this->bold), $base, $size, $this->bold,
            ($c['winner'] ?? null) === 'RVSF' ? self::LIGHT : self::WHITE);
        $this->text($b, $cx + (int)($colon / 2) + $gap, $base, $size, $this->bold, ($c['winner'] ?? null) === 'CLA' ? self::LIGHT : self::WHITE);
        $label = !empty($c['flagMode']) ? 'FLAGS' : 'FRAGS';
        $this->text($label, $cx - (int)($this->width($label, 14, $this->bold) / 2), $base + 30, 14, $this->bold, self::GOLD);
        foreach (array_values(array_filter([(string)($c['sub'] ?? ''), (string)($c['chances'] ?? '')])) as $i => $sub) {
            $this->text($sub, $cx - (int)($this->width($sub, 14, $this->regular) / 2), $base + 56 + $i * 22, 14, $this->regular, self::LIGHT);
        }

        // the man of the match, and a piece of news (nothing to say about a game that did not count)
        empty($c['mvp']) && empty($c['note']) or $this->strip(504, function (int $y, int $left, int $right) use ($c): void {
            $note = (string)($c['note'] ?? '');
            if ($note !== '') {
                $nw = $this->width($note, 16, $this->bold);
                $this->icon('arrow-up', $right - $nw - 26, $y + 33, 15, self::GREEN);
                $this->text($note, $right - $nw, $y + 33, 16, $this->bold, self::WHITE);
                $right -= $nw + 50;
            }
            if (empty($c['mvp'])) {
                return;
            }
            $this->icon('star', $left, $y + 34, 20, self::GOLD);
            $x = $left + 34;
            $this->text('MAN OF THE MATCH', $x, $y + 32, 13, $this->bold, self::GOLD, false);
            $x += $this->width('MAN OF THE MATCH', 13, $this->bold) + 18;
            $name = $this->fit((string)$c['mvp'][0], 22, 300);
            $this->text($name, $x, $y + 35, 22, $this->bold, self::WHITE);
            $x += $this->width($name, 22, $this->bold) + 18;
            // the long text, or the short one next to a piece of news
            $text = $this->width((string)$c['mvp'][1], 16, $this->regular) <= $right - $x ? (string)$c['mvp'][1] : (string)($c['mvp'][2] ?? $c['mvp'][1]);
            $this->text($this->fit($text, 16, max(0, $right - $x), $this->regular), $x, $y + 33, 16, $this->regular, self::LIGHT);
        });

        return $this->finish((string)($c['footer'] ?? 'cubeladder.ovh/competitive'));
    }

    /**
     * @param array $c subtitle, background (file|null), rows: list of [pos, name, picture (file|null),
     *   rating (int), record ("22 - 20")], latest (string|null), footer, season (string|null)
     * @return string JPEG bytes
     */
    public function ladder(array $c): string
    {
        $w = self::WIDTH;
        $pad = 44;
        $this->start($c['background'] ?? null, 'ELO LADDER', $c['season'] ?? null);

        $this->icon('crown', $pad, 140, 44, self::GOLD);
        $this->text('INTER GAMES', $pad + 76, 140, 50, $this->bold, self::WHITE);
        $this->text($this->fit((string)($c['subtitle'] ?? ''), 18, $w - 2 * $pad, $this->regular), $pad, 176, 18, $this->regular, self::LIGHT);

        // the podium: #2, #1, #3 - the pictures stand on one line
        $rows = array_values($c['rows']);
        $tile = 188;
        $x0 = $pad;
        $line = 372;
        foreach ([1, 0, 2] as $slot => $i) {
            if (!isset($rows[$i])) {
                continue;
            }
            [$pos, $name, $picture, $rating, $record] = $rows[$i];
            $size = $i === 0 ? 160 : 124;
            $x = $x0 + $slot * ($tile + 14);
            $ax = $x + (int)(($tile - $size) / 2);
            $color = [self::GOLD, [226, 232, 240], [251, 146, 60]][$i];
            $this->rect($ax - 4, $line - $size - 4, $size + 8, $size + 8, $color, $i === 0 ? 0 : 30);
            $this->avatar($picture, (string)$name, $ax, $line - $size, $size);
            $this->rect($ax - 4, $line - $size - 4, 46, 32, $color, 0);
            $this->text('#' . $pos, $ax + 4, $line - $size + 19, 15, $this->bold, [0, 0, 0], false);
            $shown = $this->fit((string)$name, 19, $tile - 4);
            $this->text($shown, $x + (int)(($tile - $this->width($shown, 19, $this->bold)) / 2), $line + 36, 19, $this->bold, self::WHITE);
            $elo = number_format((int)$rating);
            $this->text($elo, $x + (int)(($tile - $this->width($elo, 28, $this->bold)) / 2), $line + 76, 28, $this->bold, $i === 0 ? self::GOLD : self::SKY);
            $this->text((string)$record, $x + (int)(($tile - $this->width((string)$record, 14, $this->regular)) / 2), $line + 100, 14, $this->regular, self::MUTED);
        }

        // #4 - #10
        $lx = $pad + 3 * ($tile + 14) + 14;
        $lw = $w - $pad - $lx;
        foreach (array_slice($rows, 3, 7) as $i => [$pos, $name, $picture, $rating, $record]) {
            $y = 200 + $i * 41;
            $this->rect($lx, $y, $lw, 37, [0, 0, 0], 46);
            $this->text('#' . $pos, $lx + 14, $y + 26, 17, $this->bold, self::MUTED);
            $this->avatar($picture, (string)$name, $lx + 62, $y + 4, 29);
            $elo = number_format((int)$rating);
            $ew = $this->width($elo, 19, $this->bold);
            $this->text($elo, $lx + $lw - 14 - $ew, $y + 27, 19, $this->bold, self::SKY);
            $rw = $this->width((string)$record, 13, $this->regular);
            $this->text((string)$record, $lx + $lw - 100 - $rw, $y + 25, 13, $this->regular, self::MUTED, false);
            $this->text($this->fit((string)$name, 18, $lw - 104 - 108 - $rw), $lx + 104, $y + 26, 18, $this->bold, self::WHITE);
        }

        $this->strip(504, function (int $y, int $left, int $right) use ($c): void {
            if (empty($c['latest'])) {
                return;
            }
            $this->text('LATEST GAME', $left, $y + 32, 13, $this->bold, self::GOLD, false);
            $x = $left + $this->width('LATEST GAME', 13, $this->bold) + 18;
            $this->text($this->fit((string)$c['latest'], 19, $right - $x), $x, $y + 34, 19, $this->bold, self::WHITE);
        });

        return $this->finish((string)($c['footer'] ?? 'cubeladder.ovh/competitive'));
    }

    /**
     * @param array $c name, picture (file|null), clan (string|null), status, top (string|null), elo, peak,
     *   record [W, D, L], wins_pct, games, course (list of Elo values, oldest first), tiles: five of
     *   [label, value, 'up'|'down'|null], form (list of W / D / L, oldest first), home ([map, win %]|null),
     *   background (file|null), footer, season (string|null)
     * @return string JPEG bytes
     */
    public function player(array $c): string
    {
        $w = self::WIDTH;
        $pad = 44;
        $this->start($c['background'] ?? null, 'PLAYER FILE', $c['season'] ?? null);

        // the picture in a gold frame, the clan under it
        $av = 168;
        $this->rect($pad, 92, $av + 8, $av + 8, self::GOLD, 0);
        $this->avatar($c['picture'] ?? null, (string)$c['name'], $pad + 4, 96, $av);
        if (!empty($c['clan'])) {
            $cw = $this->width((string)$c['clan'], 15, $this->bold) + 20;
            $this->rect($pad + 4, 96 + $av - 30, $cw, 30, self::GOLD, 0);
            $this->text((string)$c['clan'], $pad + 14, 96 + $av - 9, 15, $this->bold, [0, 0, 0], false);
        }

        // the Elo, right
        $elo = (string)$c['elo'];
        $ew = $this->width($elo, 100, $this->bold);
        $this->text($elo, $w - $pad - $ew, 206, 100, $this->bold, self::GOLD);
        $this->text('ELO', $w - $pad - $ew + 6, 94, 14, $this->bold, self::LIGHT, false);
        $peak = 'peak ' . $c['peak'];
        $this->text($peak, $w - $pad - $this->width($peak, 17, $this->regular), 242, 17, $this->regular, self::LIGHT);

        // name, where they stand, the record
        $nx = $pad + $av + 36;
        $nw = $w - $pad - $ew - 40 - $nx;
        $size = 50;
        while ($size > 30 && $this->width((string)$c['name'], $size, $this->bold) > $nw) {
            $size -= 2;
        }
        $this->text($this->fit((string)$c['name'], $size, $nw), $nx, 148, $size, $this->bold, self::WHITE);
        $sw = $this->width((string)$c['status'], 15, $this->bold) + 24;
        $this->rect($nx, 168, $sw, 32, self::GOLD, 0);
        $this->text((string)$c['status'], $nx + 12, 190, 15, $this->bold, [0, 0, 0], false);
        if (!empty($c['top'])) {
            $this->rect($nx + $sw + 10, 168, $this->width((string)$c['top'], 15, $this->bold) + 24, 32, [0, 0, 0], 50);
            $this->text((string)$c['top'], $nx + $sw + 22, 190, 15, $this->bold, self::WHITE, false);
        }
        [$won, $drawn, $lost] = $c['record'];
        $x = $nx;
        foreach ([[$won . ' W', self::GREEN], ['  ·  ' . $drawn . ' D  ·  ', self::LIGHT], [$lost . ' L', self::RED],
                  ['     ' . $c['wins_pct'] . '% wins  ·  ' . $c['games'] . ' games', self::LIGHT]] as [$part, $color]) {
            $this->text($part, $x, 240, 20, $this->bold, $color);
            $x += $this->width($part, 20, $this->bold);
        }
        // won / drawn / lost as one bar
        $bw = min($nw, 520);
        $total = max(1, $won + $drawn + $lost);
        $a = (int)round($bw * $won / $total);
        $b = (int)round($bw * $drawn / $total);
        $this->rect($nx, 254, $a, 8, self::GREEN, 0);
        $this->rect($nx + $a, 254, $b, 8, self::MUTED, 0);
        $this->rect($nx + $a + $b, 254, $bw - $a - $b, 8, [185, 28, 28], 0);

        // the Elo, game by game
        [$cx, $cy, $cw, $ch] = [$pad, 286, $w - 2 * $pad, 138];
        $this->rect($cx, $cy, $cw, $ch, [0, 0, 0], 46);
        $course = array_values($c['course']);
        $n = count($course);
        if ($n > 1) {
            $lo = min($course) - 12;
            $hi = max($course) + 12;
            $px = fn(int $i) => $cx + 18 + (int)round($i / ($n - 1) * ($cw - 36));
            $py = fn(float $v) => $cy + 14 + (int)round((1 - ($v - $lo) / max(1, $hi - $lo)) * ($ch - 28));
            // the starting line
            $sy = $py(CompetitiveRatings::START);
            for ($dx = $cx + 18; $dx < $cx + $cw - 18; $dx += 18) {
                $this->rect($dx, $sy, 10, 2, self::GOLD, 70);
            }
            $this->text((string)(int)CompetitiveRatings::START, $cx + 22, $sy - 6, 12, $this->regular, self::GOLD, false);
            // the area under the line, then the line
            $poly = [$px(0), $cy + $ch - 2];
            foreach ($course as $i => $v) {
                $poly[] = $px($i);
                $poly[] = $py($v);
            }
            array_push($poly, $px($n - 1), $cy + $ch - 2);
            imagefilledpolygon($this->im, $poly, imagecolorallocatealpha($this->im, 245, 158, 11, 100));
            imageantialias($this->im, false);
            imagesetthickness($this->im, 3);
            $gold = imagecolorallocate($this->im, ...self::GOLD);
            for ($i = 1; $i < $n; $i++) {
                imageline($this->im, $px($i - 1), $py($course[$i - 1]), $px($i), $py($course[$i]), $gold);
            }
            imagesetthickness($this->im, 1);
            imagefilledellipse($this->im, $px($n - 1), $py($course[$n - 1]), 14, 14, $gold);
        }

        // five numbers
        $gap = 10;
        $tw = (int)(($w - 2 * $pad - 4 * $gap) / 5);
        foreach (array_values($c['tiles']) as $i => [$label, $value, $dir]) {
            $tx = $pad + $i * ($tw + $gap);
            $this->rect($tx, 434, $tw, 60, [0, 0, 0], 46);
            $this->text((string)$label, $tx + 14, 456, 12, $this->bold, self::LIGHT, false);
            $this->text((string)$value, $tx + 14, 486, 24, $this->bold, $dir === 'up' ? self::GREEN : ($dir === 'down' ? self::RED : self::WHITE));
        }

        // the form and the home ground
        $this->strip(504, function (int $y, int $left, int $right) use ($c): void {
            $this->text('FORM', $left, $y + 32, 13, $this->bold, self::GOLD, false);
            $x = $left + $this->width('FORM', 13, $this->bold) + 16;
            foreach ($c['form'] as $res) {
                $this->rect($x, $y + 12, 28, 28, $res === 'W' ? [34, 197, 94] : ($res === 'L' ? [220, 38, 38] : [113, 113, 122]), 0);
                $this->text((string)$res, $x + (int)((28 - $this->width((string)$res, 14, $this->bold)) / 2), $y + 32, 14, $this->bold,
                    $res === 'L' ? self::WHITE : [0, 0, 0], false);
                $x += 33;
            }
            if (!empty($c['home'])) {
                $text = $c['home'][0] . '  ' . $c['home'][1] . '% wins';
                $tw = $this->width($text, 19, $this->bold);
                $lw = $this->width('HOME GROUND', 13, $this->bold);
                if ($right - $tw - $lw - 18 > $x + 20) {
                    $this->text('HOME GROUND', $right - $tw - $lw - 18, $y + 32, 13, $this->bold, self::GOLD, false);
                    $this->text($text, $right - $tw, $y + 34, 19, $this->bold, self::WHITE);
                }
            }
        });

        return $this->finish((string)($c['footer'] ?? 'cubeladder.ovh/competitive'));
    }

    /** The canvas: background (darker than the Hall of Fame's - panels lie on it), brand and the tag with the crown */
    private function start(?string $background, string $tag, ?string $season = null): void
    {
        $this->im = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        imagealphablending($this->im, true);
        $this->background($background);
        $this->rect(0, 0, self::WIDTH, self::HEIGHT, [9, 9, 11], 74);
        if ($season) {
            $this->snow($season);
        }

        $pad = 44;
        $this->text('cube', $pad, 62, 25, $this->bold, [59, 130, 246]);
        $this->text('Ladder', $pad + $this->width('cube', 25, $this->bold), 62, 25, $this->bold, self::WHITE);
        $tw = $this->width($tag, 19, $this->bold);
        $this->icon('crown', self::WIDTH - $pad - $tw - 36, 60, 19, self::GOLD);
        $this->text($tag, self::WIDTH - $pad - $tw, 60, 19, $this->bold, self::GOLD);
    }

    /**
     * Christmas: falling snow behind the panels, a snow edge along the top
     * and the season's name between the brand and the tag. The same snow on
     * every card (no random numbers: a card is drawn once and cached).
     */
    private function snow(string $label): void
    {
        imageantialias($this->im, true);
        // a number 0..1 from a counter
        $n = fn(int $i): float => (crc32('snow' . $i) % 100003) / 100003;
        for ($i = 0; $i < 110; $i++) {
            $r = 2 + (int)($n($i) * 5);
            imagefilledellipse($this->im, (int)($n($i + 500) * self::WIDTH), (int)($n($i + 900) * self::HEIGHT), $r, $r,
                imagecolorallocatealpha($this->im, 255, 255, 255, 40 + (int)($n($i + 1300) * 60)));
        }
        // the edge: overlapping heaps, some with a drip
        $white = imagecolorallocate($this->im, 248, 250, 252);
        for ($x = -20, $i = 0; $x < self::WIDTH + 20; $i++) {
            $bw = 46 + (int)($n($i + 2000) * 60);
            $bh = 18 + (int)($n($i + 2400) * 22);
            imagefilledellipse($this->im, $x + intdiv($bw, 2), 0, $bw, $bh, $white);
            $x += (int)($bw * 0.72);
        }
        $this->rect(0, 0, self::WIDTH, 5, [248, 250, 252], 0);

        $ice = [186, 230, 253];
        $lw = $this->width($label, 15, $this->bold);
        $x = (int)((self::WIDTH - $lw - 28) / 2);
        $this->icon('snowflake', $x, 60, 16, $ice);
        $this->text($label, $x + 28, 60, 15, $this->bold, $ice);
    }

    /** The gold strip at the bottom; $draw(y, left, right) fills it */
    private function strip(int $y, callable $draw): void
    {
        $pad = 44;
        $this->rect($pad, $y, self::WIDTH - 2 * $pad, 52, [234, 179, 8], 96);
        $this->rect($pad, $y, 6, 52, self::GOLD, 0);
        $draw($y, $pad + 24, self::WIDTH - $pad - 20);
    }

    private function finish(string $footer): string
    {
        $this->text($footer, self::WIDTH - 44 - $this->width($footer, 14, $this->regular), self::HEIGHT - 16, 14, $this->regular, self::MUTED);
        ob_start();
        imagejpeg($this->im, null, 88);
        imagedestroy($this->im);

        return (string)ob_get_clean();
    }

    /** A player's picture as a square (centre crop), or a tile with the first letter of the name */
    private function avatar(?string $file, string $name, int $x, int $y, int $size): void
    {
        $src = $file && is_file($file) ? @imagecreatefromstring((string)file_get_contents($file)) : false;
        if (!$src) {
            $this->rect($x, $y, $size, $size, [39, 39, 42], 0);
            $letter = mb_strtoupper(mb_substr(ltrim($name, " |.[]()<>*=-_~+"), 0, 1)) ?: '?';
            $fs = (int)($size * 0.46);
            $box = imagettfbbox($fs, 0, $this->bold, $letter);
            $lw = $box ? abs($box[2] - $box[0]) : 0;
            $this->text($letter, $x + (int)(($size - $lw) / 2), $y + (int)(($size + $fs) / 2), $fs, $this->bold, self::MUTED, false);

            return;
        }
        $sw = imagesx($src);
        $sh = imagesy($src);
        $side = min($sw, $sh);
        imagecopyresampled($this->im, $src, $x, $y, (int)(($sw - $side) / 2), (int)(($sh - $side) / 2), $size, $size, $side, $side);
        imagedestroy($src);
    }
}
