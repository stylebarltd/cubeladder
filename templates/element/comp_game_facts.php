<?php
/**
 * The facts row of an Inter Game: top fragger, most flags, best aim, longest
 * streak and most headshots (games with a server log), biggest Elo gain, an upset. All from the stored numbers (comp_player_stats); ties
 * name everyone. On the slider of /competitive and on the game's page.
 *
 * @var \App\View\AppView $this
 * @var array $game comp_games row
 * @var array $players the game's comp_player_stats rows (+ profile_name)
 */
$flagMode = in_array($game['mode'], ['ctf', 'htf', 'tktf'], true);
$teamText = ['CLA' => 'text-red-400', 'RVSF' => 'text-blue-400'];
$gameFacts = function (array $g, array $list, bool $flagMode): array {
    $best = function (callable $value) use ($list): ?array {
        $top = null;
        $who = [];
        foreach ($list as $p) {
            $v = $value($p);
            if ($v === null) {
                continue;
            }
            if ($top === null || $v > $top) {
                [$top, $who] = [$v, [$p]];
            } elseif ($v == $top) {
                $who[] = $p;
            }
        }

        return $top !== null ? [$who, $top] : null;
    };
    $facts = [];
    if ($f = $best(fn($p) => (int)$p['frags'] > 0 ? (int)$p['frags'] : null)) {
        $facts[] = ['fa-solid fa-crosshairs', 'Top fragger', $f[0], $f[1] . ' frags'];
    }
    if ($flagMode && ($f = $best(fn($p) => (int)$p['flags'] > 0 ? (int)$p['flags'] : null))) {
        $facts[] = ['fa-solid fa-flag', 'Most flags', $f[0], $f[1] . ($f[1] === 1 ? ' flag' : ' flags')];
    }
    if ($f = $best(fn($p) => (int)$p['shot_damage'] > 0 ? round((int)$p['damage'] / (int)$p['shot_damage'] * 100) : null)) {
        $facts[] = ['fa-solid fa-bullseye', 'Best aim', $f[0], $f[1] . '% damage rate'];
    }
    // from the server's log, when the game has one (CompetitiveLogImport)
    if ($f = $best(fn($p) => (int)($p['streak'] ?? 0) > 1 ? (int)$p['streak'] : null)) {
        $facts[] = ['fa-solid fa-fire', 'Longest streak', $f[0], $f[1] . ' kills in a row'];
    }
    if ($f = $best(fn($p) => (int)($p['headshots'] ?? 0) > 0 ? (int)$p['headshots'] : null)) {
        $facts[] = ['fa-solid fa-skull', 'Most headshots', $f[0], $f[1] . ($f[1] === 1 ? ' headshot' : ' headshots')];
    }
    if ($f = $best(fn($p) => $p['rating_after'] !== null && (float)$p['rating_after'] > (float)$p['rating_before'] ? round((float)$p['rating_after'] - (float)$p['rating_before'], 1) : null)) {
        $facts[] = ['fa-solid fa-arrow-trend-up', 'Biggest Elo gain', $f[0], '+' . number_format($f[1], 1)];
    }
    // upset: the team with the lower win chance won (the win chance is the same for every rated player of a team)
    if ($g['counted'] && $g['winner']) {
        foreach ($list as $p) {
            if ($p['team'] === $g['winner'] && $p['expected'] !== null) {
                if ((float)$p['expected'] < 0.5) {
                    $facts[] = ['fa-solid fa-bolt', 'Upset', null, $g['winner'] . ' won at ' . round((float)$p['expected'] * 100) . '% win chance'];
                }
                break;
            }
        }
    }

    return $facts;
};
$facts = $gameFacts($game, $players, $flagMode);
if (!$facts) {
    return;
}
?>
<ul class="flex flex-wrap gap-2 font-mono text-xs">
    <?php foreach ($facts as [$icon, $label, $who, $value]): ?>
        <li class="flex items-center gap-2 rounded-lg border border-white/15 bg-black/60 px-3 py-1.5 backdrop-blur-[2px]">
            <i class="<?= $icon ?> text-amber-300" aria-hidden="true"></i>
            <span class="text-zinc-400"><?= h($label) ?></span>
            <?php if ($who): ?>
                <span class="font-bold"><?= implode(', ', array_map(fn($p) => '<span class="' . ($teamText[$p['team']] ?? '') . '">' . h((string)($p['player_id'] ? ($p['profile_name'] ?? $p['name']) : $p['name'])) . '</span>', $who)) ?></span>
            <?php endif; ?>
            <span class="text-zinc-200"><?= h($value) ?></span>
        </li>
    <?php endforeach; ?>
</ul>
