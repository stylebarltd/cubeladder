<?php
/**
 * The awards of a game on its page, always shown: the MVP (most points) and
 * the best of the game's own numbers - best ratio, most kills, longest
 * streak, most flags (flag modes), most headshots. A tile is left out when
 * nobody has the number (no flag scored, no headshot; streaks are only stored
 * for games since Oct 2026).
 * A tie goes to the player with more points.
 *
 * @var \App\View\AppView $this
 * @var array $board GamesTable::scoreboard()
 */
$rows = $board['rows'] ?? [];
if (!$rows) {
    return;
}
// rows come sorted by points, so the first of equals has more points
$best = function (callable $value, ?callable $among = null) use ($rows): ?array {
    $top = null;
    foreach ($rows as $r) {
        if ($among && !$among($r)) {
            continue;
        }
        $v = $value($r);
        if ($v > 0 && ($top === null || $v > $top[1])) {
            $top = [$r, $v];
        }
    }

    return $top;
};
// the ratio of somebody who really played: 5 kills or more, when anybody has that many
$played = fn(array $r) => $r['kills'] >= 5;
$ratio = $best(fn($r) => $r['kd_ratio'], array_filter($rows, $played) ? $played : null);
$awards = array_filter([
    ['MVP', 'fa-solid fa-trophy', 'text-yellow-300', 'border-yellow-400/50', [$rows[0], $rows[0]['score']], fn($v) => number_format($v), 'points'],
    ['Best ratio', 'fa-solid fa-scale-balanced', 'text-green-400', 'border-white/15', $ratio, fn($v) => number_format($v, 2), 'K/D'],
    ['Most kills', 'fa-solid fa-crosshairs', 'text-red-400', 'border-white/15', $best(fn($r) => $r['kills']), fn($v) => (string)$v, 'kills'],
    ['Longest streak', 'fa-solid fa-fire', 'text-orange-400', 'border-white/15', $best(fn($r) => $r['streak'] ?? 0), fn($v) => (string)$v, 'kills in a row'],
    ['Most flags', 'fa-solid fa-flag', 'text-sky-300', 'border-white/15', !empty($board['flagMode']) ? $best(fn($r) => $r['flags']) : null, fn($v) => (string)$v, 'flags'],
    ['Most headshots', 'fa-solid fa-skull', 'text-fuchsia-300', 'border-white/15', $best(fn($r) => $r['headshots'] ?? 0), fn($v) => (string)$v, 'headshots'],
], fn($a) => $a[4] !== null);
$who = function (array $row): string {
    $p = $row['player'];
    if (!$p->id) {
        return '<span class="italic text-zinc-400">' . h($p->name) . '</span>';
    }

    return $this->Html->link(h($p->name), ['controller' => 'Players', 'action' => 'view', $p->id],
            ['escape' => false, 'class' => 'truncate font-bold text-white hover:text-blue-300', 'data-hover-card' => '/players/hover-card/' . $p->id])
        . ' <span class="shrink-0">' . $this->Layout->flag($p->country) . '</span>';
};
?>
<?php // one row on a desktop whatever the number of tiles; literal class names so Tailwind keeps them
$cols = [1 => 'lg:grid-cols-1', 2 => 'lg:grid-cols-2', 3 => 'lg:grid-cols-3', 4 => 'lg:grid-cols-4', 5 => 'lg:grid-cols-5', 6 => 'lg:grid-cols-6'][count($awards)]; ?>
<section aria-label="Awards of this game" class="grid grid-cols-2 gap-2 sm:grid-cols-3 <?= $cols ?>">
    <?php foreach ($awards as [$title, $icon, $color, $border, [$row, $value], $fmt, $unit]): ?>
        <div class="flex min-w-0 flex-col gap-1 rounded-xl border <?= $border ?> bg-black/60 px-3 py-2.5 backdrop-blur-[2px]">
            <span class="truncate text-[10px] font-bold uppercase tracking-widest text-zinc-300"><i class="<?= $icon ?> mr-1.5 <?= $color ?>" aria-hidden="true"></i><?= h($title) ?></span>
            <div class="flex flex-wrap items-baseline gap-x-1.5">
                <span class="text-2xl font-extrabold leading-none tabular-nums <?= $color ?>"><?= $fmt($value) ?></span>
                <span class="text-[11px] text-zinc-400"><?= h($unit) ?></span>
            </div>
            <div class="flex min-w-0 items-center gap-1.5 text-sm"><?= $who($row) ?></div>
        </div>
    <?php endforeach; ?>
</section>
