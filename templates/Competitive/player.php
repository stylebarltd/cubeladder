<?php
/**
 * One player's Inter Games profile (CompetitiveProfile). Its own look, apart from the ladder profile
 * (/players/view): warm black, amber, square picture, a tape across the top that says where you are.
 *
 * @var \App\View\AppView $this
 * @var array $profile CompetitiveProfile::build()
 * @var int $minGames games to be ranked
 * @var int $activeDays
 * @var string|null $viewer the logged-in player's id
 */
use App\Service\CompetitiveClans;
use App\Service\CompetitiveProfile;
use App\Service\CompetitiveRatings;

$p = $profile['player'];
$st = $profile['standing'];
$t = $profile['totals'];
$odds = $profile['odds'];
$form = $profile['form'];
$start = (int)CompetitiveRatings::START;
$elo = (int)round((float)$p['rating']);
$you = $viewer && $p['player_id'] === $viewer;
// best / worst map, partner and opponent are named from this many games: 3, more for a player with many games (10 from 250 on)
$need = CompetitiveProfile::need((int)$p['games']);

$this->assign('title', $p['display'] . ' · Inter Games · cubeLadder');
$ogSite = rtrim((string)\Cake\Core\Configure::read('Ladder.discord.site') ?: 'https://cubeladder.ovh', '/');
// link preview: the player's card (CompetitiveCardImage); a new picture URL when anything on it changes
$ogCard = \App\Service\CompetitiveCards::player($profile);
[$ogTitle, $ogText] = \App\Service\CompetitiveCards::playerText($ogCard);
$ogVersion = substr(md5((string)json_encode($ogCard)), 0, 8);
$ogUrl = $ogSite . CompetitiveProfile::url($profile['key']);
$cardUrl = '/previews/competitive_player/' . CompetitiveProfile::token($profile['key']) . '?v=' . $ogVersion;
$this->start('meta'); ?>
    <meta property="og:type" content="profile">
    <meta property="og:site_name" content="cubeLadder">
    <meta property="og:title" content="<?= h($ogTitle) ?>">
    <meta property="og:description" content="<?= h($ogText) ?>">
    <meta property="og:url" content="<?= h($ogUrl) ?>">
    <meta property="og:image" content="<?= h($ogSite . $cardUrl) ?>">
    <meta property="og:image:width" content="<?= \App\Service\CompetitiveCardImage::WIDTH ?>">
    <meta property="og:image:height" content="<?= \App\Service\CompetitiveCardImage::HEIGHT ?>">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="description" content="<?= h($ogText) ?>">
<?php $this->end();

$signed = fn(float $v, int $d = 0) => ($v >= 0 ? '+' : '&minus;') . number_format(abs($v), $d);
$deltaClass = fn(?float $v) => $v === null ? 'text-zinc-500' : ($v > 0 ? 'text-green-400' : ($v < 0 ? 'text-red-400' : 'text-zinc-300'));
$pctClass = fn(float $v) => $v >= 55 ? 'text-green-400' : ($v >= 45 ? 'text-zinc-200' : 'text-red-400');
$day = fn(string $at) => date('j M Y', strtotime($at));
$gameUrl = fn(string $id) => $this->Url->build(['action' => 'game', $id]);
$mapName = fn(string $m) => $this->Layout->cleanMapName($m);
$resultStyle = ['W' => 'bg-green-500 text-black', 'D' => 'bg-zinc-500 text-black', 'L' => 'bg-red-600 text-white'];
$resultWord = ['W' => 'Win', 'D' => 'Draw', 'L' => 'Loss'];
$rec = fn(array $r) => '<span class="text-green-400">' . $r['W'] . '</span>-' . $r['D'] . '-<span class="text-red-400">' . $r['L'] . '</span>';
// win / draw / loss bar (decorative, the numbers stand next to it)
$bar = function (array $r, string $h = 'h-1.5'): string {
    $g = max(1, (int)$r['games']);

    return '<span aria-hidden="true" class="flex ' . $h . ' gap-0.5 overflow-hidden rounded-sm">'
        . '<span class="bg-green-500" style="width:' . round($r['W'] / $g * 100, 2) . '%"></span>'
        . '<span class="bg-zinc-500" style="width:' . round($r['D'] / $g * 100, 2) . '%"></span>'
        . '<span class="flex-1 bg-red-700"></span></span>';
};
$panel = 'border border-amber-400/15 bg-black/55';
$label = 'font-mono text-[11px] uppercase tracking-[0.16em] text-amber-200/70';
$h2 = fn(string $text, string $sub = '') => '<h2 class="flex flex-wrap items-baseline gap-x-3 text-xl font-extrabold uppercase tracking-wide">'
    . '<span aria-hidden="true" class="inline-block h-3 w-3 self-center bg-amber-400"></span>' . h($text)
    . ($sub !== '' ? '<span class="text-xs font-normal normal-case tracking-normal text-zinc-400">' . $sub . '</span>' : '') . '</h2>';
// another player of the Inter Games: to their Inter Games profile
$person = function (array $o, string $class = '') {
    return '<a href="' . h(CompetitiveProfile::url($o['key'])) . '" class="truncate font-semibold hover:text-amber-300 ' . $class . '">' . h($o['name']) . '</a>'
        . ($o['country'] ? '<span class="shrink-0">' . $this->Layout->flag($o['country']) . '</span>' : '');
};
$pic = fn(array $o) => $this->Layout->playerPicture((object)['picture' => $o['picture'] ?? null]);

$statusChip = match ($st['status']) {
    'ranked' => ['bg-amber-400 text-black', 'Rank #' . $st['rank'] . ' of ' . $st['of']],
    'provisional' => ['border border-amber-400/60 text-amber-200', 'Provisional · ' . (int)$p['games'] . ' of ' . $minGames . ' games'],
    'hidden' => ['border border-red-400/60 text-red-300', 'Off the ranking (admins see this page)'],
    default => ['border border-white/25 text-zinc-300', 'Inactive · no game in ' . $activeDays . ' days'],
};
?>
<div class="relative min-h-[calc(100svh-4rem)] bg-[#0b0906] text-white"
     style="background-image: radial-gradient(ellipse 90% 420px at 50% 0, rgba(245,158,11,.16), transparent 70%), repeating-linear-gradient(135deg, rgba(255,255,255,.018) 0 2px, transparent 2px 14px);">

    <!-- The tape: this is the Inter Games profile, not the ladder profile -->
    <div class="bg-amber-400 text-black">
        <div class="mx-auto flex w-full max-w-6xl flex-wrap items-center justify-between gap-x-6 gap-y-1 px-4 py-1.5 text-xs font-bold uppercase tracking-[0.14em] md:px-10">
            <a href="<?= $this->Url->build(['action' => 'index']) ?>" class="hover:underline"><i class="fa-solid fa-chevron-left text-[10px]" aria-hidden="true"></i> Inter Games ladder</a>
            <span class="hidden sm:inline"><i class="fa-solid fa-crown" aria-hidden="true"></i> Inter Games &middot; player file &middot; clan match servers only</span>
            <?php if ($p['player_id']): ?>
                <a href="<?= $this->Url->build(['controller' => 'Players', 'action' => 'view', $p['player_id']]) ?>" class="hover:underline">Ladder profile <i class="fa-solid fa-chevron-right text-[10px]" aria-hidden="true"></i></a>
            <?php else: ?>
                <span class="font-normal normal-case tracking-normal" title="This name is not linked to a ladder profile">no ladder profile</span>
            <?php endif; ?>
        </div>
    </div>

<div class="mx-auto flex w-full max-w-6xl flex-col gap-8 px-4 py-6 md:px-10 md:py-8">

    <!-- Who, where they stand, the Elo -->
    <?php /* no overflow-hidden on the header: the share menu hangs out of it; the big rank behind is clipped by its own box */ ?>
    <header class="<?= $panel ?> relative z-20 border-l-4 border-l-amber-400">
        <div aria-hidden="true" class="pointer-events-none absolute inset-0 overflow-hidden"><div class="absolute -right-4 -top-10 select-none text-[220px] font-extrabold leading-none text-amber-400/[0.06]"><?= $st['rank'] ? '#' . $st['rank'] : 'ELO' ?></div></div>
        <div class="relative flex flex-col gap-6 p-5 md:p-7 lg:flex-row lg:items-end lg:justify-between">
            <div class="flex min-w-0 items-center gap-5">
                <div class="relative shrink-0">
                    <img src="<?= $pic($p) ?>" alt="" class="h-24 w-24 object-cover ring-2 ring-amber-400 ring-offset-4 ring-offset-[#0b0906] md:h-32 md:w-32">
                    <?php if ($profile['clan']): ?>
                        <a href="<?= $this->Url->build(['action' => 'clans', '#' => CompetitiveClans::anchor($profile['clan'])]) ?>"
                           class="absolute -bottom-3 left-1/2 -translate-x-1/2 whitespace-nowrap bg-amber-400 px-2 py-0.5 text-xs font-extrabold text-black hover:bg-amber-300" title="Clan: <?= h($profile['clan']) ?>">
                            <i class="fa-solid fa-shield-halved" aria-hidden="true"></i> <?= h($profile['clan']) ?></a>
                    <?php endif; ?>
                </div>
                <div class="flex min-w-0 flex-col gap-3">
                    <h1 class="flex min-w-0 items-center gap-3 text-3xl font-extrabold uppercase leading-none tracking-tight md:text-5xl">
                        <span class="truncate"><?= h($p['display']) ?></span><span class="shrink-0"><?= $this->Layout->flag($p['country']) ?></span>
                        <?php if ($you): ?><span class="shrink-0 bg-blue-500 px-1.5 py-0.5 text-xs tracking-normal">You</span><?php endif; ?>
                    </h1>
                    <div class="flex flex-wrap items-center gap-2 text-xs font-bold uppercase tracking-wider">
                        <span class="px-2.5 py-1 <?= $statusChip[0] ?>"><?= h($statusChip[1]) ?></span>
                        <?php if ($st['top_pct'] !== null && $st['of'] >= 10): ?>
                            <span class="border border-white/20 px-2.5 py-1 text-zinc-200">Top <?= $st['top_pct'] ?>%</span>
                        <?php endif; ?>
                        <?php if ($st['above']): ?>
                            <span class="font-normal normal-case tracking-normal text-zinc-400"><?= $st['above']['gap'] ?> Elo to pass
                                <a href="<?= h(CompetitiveProfile::url($st['above']['key'])) ?>" class="font-semibold text-zinc-200 hover:text-amber-300"><?= h($st['above']['name']) ?></a></span>
                        <?php endif; ?>
                    </div>
                    <div class="text-sm text-zinc-400">
                        First game <?= h($day($profile['first_game_at'])) ?> &middot; last game <?= h($day((string)$p['last_game_at'])) ?>
                    </div>
                    <?php /* share: the link shows the player's card as its preview (not for a player off the ranking) */ ?>
                    <?php if (!$profile['hidden']): ?>
                        <div>
                            <?= $this->element('comp_share', [
                                'url' => $ogUrl . '?v=' . $ogVersion,
                                'card' => $cardUrl,
                                'text' => $p['display'] . ' on the Inter Games ladder: Elo ' . $elo . ($st['rank'] ? ', rank #' . $st['rank'] : ''),
                                'file' => 'cubeladder-inter-games-' . (preg_replace('/[^A-Za-z0-9_-]+/', '_', (string)$p['display']) ?: 'player') . '.jpg',
                                'label' => 'Share this profile',
                            ]) ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="flex shrink-0 items-end gap-6 lg:gap-8">
                <div>
                    <div class="<?= $label ?>">Elo</div>
                    <div class="bg-gradient-to-b from-yellow-200 via-amber-300 to-orange-500 bg-clip-text font-mono text-7xl font-extrabold leading-none tracking-tighter text-transparent md:text-8xl"><?= $elo ?></div>
                </div>
                <dl class="flex flex-col gap-1.5 pb-1 font-mono text-sm tabular-nums">
                    <div class="flex justify-between gap-5"><dt class="text-zinc-400">peak</dt>
                        <dd class="font-bold text-amber-300" <?= $profile['peak_at'] ? 'title="reached on ' . h($day($profile['peak_at']['at'])) . '"' : '' ?>><?= (int)round((float)$p['peak']) ?></dd></div>
                    <div class="flex justify-between gap-5"><dt class="text-zinc-400">30 days</dt>
                        <dd class="font-bold <?= $profile['month']['games'] ? $deltaClass(round($profile['month']['delta'])) : 'text-zinc-500' ?>"><?= $profile['month']['games'] ? $signed($profile['month']['delta']) : '–' ?></dd></div>
                    <div class="flex justify-between gap-5" title="individual rating 0.1 - 9.9 (5.0 = average): own play against the others in the same games, average of the last <?= CompetitiveRatings::IND_WINDOW ?> games - does not change the Elo"><dt class="text-zinc-400">individual</dt>
                        <dd class="font-bold <?= $p['ind_rating'] === null ? 'text-zinc-500' : ((float)$p['ind_rating'] >= 6 ? 'text-green-400' : ((float)$p['ind_rating'] >= 4 ? 'text-zinc-200' : 'text-red-400')) ?>"><?= $p['ind_rating'] !== null ? number_format((float)$p['ind_rating'], 1) : '–' ?></dd></div>
                </dl>
            </div>
        </div>
        <!-- record and form -->
        <div class="relative grid gap-x-8 gap-y-4 border-t border-amber-400/15 px-5 py-4 md:grid-cols-2 md:px-7">
            <div class="flex flex-col gap-1.5">
                <div class="flex justify-between gap-2 text-sm">
                    <span><b class="text-green-400"><?= (int)$p['wins'] ?> W</b> &middot; <?= (int)$p['draws'] ?> D &middot; <b class="text-red-400"><?= (int)$p['losses'] ?> L</b></span>
                    <span class="text-zinc-400"><b class="text-white"><?= round((int)$p['wins'] / max(1, (int)$p['games']) * 100) ?>%</b> wins &middot; <?= (int)$p['games'] ?> rated games</span>
                </div>
                <?= $bar(['games' => (int)$p['games'], 'W' => (int)$p['wins'], 'D' => (int)$p['draws']], 'h-2') ?>
            </div>
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                <span class="<?= $label ?>">Form</span>
                <span class="flex gap-1">
                    <?php foreach ($form['last'] as $g): ?>
                        <a href="<?= $gameUrl($g['id']) ?>" class="flex h-6 w-6 items-center justify-center text-[11px] font-extrabold <?= $resultStyle[$g['result']] ?> hover:ring-2 hover:ring-white"
                           title="<?= h($resultWord[$g['result']] . ' ' . $g['own'] . ':' . $g['opp'] . ' on ' . $mapName($g['map']) . ', ' . $day($g['ended_at'])) ?>"><?= $g['result'] ?></a>
                    <?php endforeach; ?>
                </span>
                <?php if ($form['streak'][1] >= 2): ?>
                    <span class="text-sm <?= $form['streak'][0] === 'W' ? 'text-green-400' : ($form['streak'][0] === 'L' ? 'text-red-400' : 'text-zinc-300') ?>">
                        <?= $form['streak'][1] ?> <?= ['W' => 'wins', 'D' => 'draws', 'L' => 'losses'][$form['streak'][0]] ?> in a row</span>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <!-- Elo, game by game -->
    <?php
    $hist = $profile['history'];
    $pts = array_merge([(float)$start], array_column($hist, 'rating'));
    $n = count($pts);
    $lo = floor((min($pts) - 15) / 25) * 25;
    $hi = ceil((max($pts) + 15) / 25) * 25;
    [$W, $H, $pl, $pr, $pt, $pb] = [1000, 250, 46, 14, 12, 24];
    $x = fn(int $i) => $pl + ($n > 1 ? $i / ($n - 1) : 0) * ($W - $pl - $pr);
    $y = fn(float $v) => $pt + (1 - ($v - $lo) / max(1, $hi - $lo)) * ($H - $pt - $pb);
    $line = implode(' ', array_map(fn($i) => round($x($i), 1) . ',' . round($y($pts[$i]), 1), array_keys($pts)));
    $peakI = array_search(max($pts), $pts, true);
    $step = ($hi - $lo) > 300 ? 100 : (($hi - $lo) > 120 ? 50 : 25);
    ?>
    <section class="flex flex-col gap-3">
        <?= $h2('Elo, game by game', 'everyone starts at ' . $start . ' &middot; ' . count($hist) . ' rated games') ?>
        <div class="<?= $panel ?> p-3 md:p-4">
            <svg viewBox="0 0 <?= $W ?> <?= $H ?>" class="h-auto w-full" role="img" aria-label="Elo after each rated game: from <?= $start ?> to <?= $elo ?>, peak <?= (int)round((float)$p['peak']) ?>">
                <defs><linearGradient id="eloFill" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#f59e0b" stop-opacity=".35"/><stop offset="1" stop-color="#f59e0b" stop-opacity="0"/></linearGradient></defs>
                <?php for ($v = ceil($lo / $step) * $step; $v <= $hi; $v += $step): ?>
                    <line x1="<?= $pl ?>" x2="<?= $W - $pr ?>" y1="<?= round($y($v), 1) ?>" y2="<?= round($y($v), 1) ?>" stroke="<?= (int)$v === $start ? '#fbbf24' : '#ffffff' ?>" stroke-opacity="<?= (int)$v === $start ? '.55' : '.08' ?>" <?= (int)$v === $start ? 'stroke-dasharray="6 5"' : '' ?>/>
                    <text x="<?= $pl - 8 ?>" y="<?= round($y($v) + 4, 1) ?>" text-anchor="end" font-size="12" font-family="ui-monospace, monospace" fill="<?= (int)$v === $start ? '#fbbf24' : '#a1a1aa' ?>"><?= (int)$v ?></text>
                <?php endfor; ?>
                <polygon points="<?= round($x(0), 1) ?>,<?= $H - $pb ?> <?= $line ?> <?= round($x($n - 1), 1) ?>,<?= $H - $pb ?>" fill="url(#eloFill)"/>
                <polyline points="<?= $line ?>" fill="none" stroke="#fbbf24" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>
                <?php if ($peakI > 0 && $peakI < $n - 1): ?>
                    <circle cx="<?= round($x($peakI), 1) ?>" cy="<?= round($y($pts[$peakI]), 1) ?>" r="5" fill="#0b0906" stroke="#fde68a" stroke-width="2"/>
                    <text x="<?= round(min($W - 60, max($pl + 40, $x($peakI))), 1) ?>" y="<?= round(max(11, $y($pts[$peakI]) - 9), 1) ?>" text-anchor="middle" font-size="12" font-weight="700" fill="#fde68a">peak <?= (int)round($pts[$peakI]) ?></text>
                <?php endif; ?>
                <circle cx="<?= round($x($n - 1), 1) ?>" cy="<?= round($y($pts[$n - 1]), 1) ?>" r="5.5" fill="#fbbf24"/>
                <?php /* one hover target a game: a link to it */ ?>
                <?php foreach ($hist as $i => $g): ?>
                    <a href="<?= $gameUrl($g['id']) ?>"><rect x="<?= round($x($i + 1) - max(1.5, ($W - $pl - $pr) / $n / 2), 1) ?>" y="<?= $pt ?>" width="<?= round(max(3, ($W - $pl - $pr) / $n), 1) ?>" height="<?= $H - $pt - $pb ?>" fill="transparent"><title><?= h($day($g['at']) . ' · ' . $mapName($g['map']) . ' · ' . $resultWord[$g['result']] . ' · ' . html_entity_decode($signed($g['delta'], 1)) . ' → ' . (int)round($g['rating'])) ?></title></rect></a>
                <?php endforeach; ?>
                <text x="<?= $pl ?>" y="<?= $H - 6 ?>" font-size="12" font-family="ui-monospace, monospace" fill="#a1a1aa"><?= h($day($profile['first_game_at'])) ?></text>
                <text x="<?= $W - $pr ?>" y="<?= $H - 6 ?>" text-anchor="end" font-size="12" font-family="ui-monospace, monospace" fill="#a1a1aa"><?= h($day((string)$p['last_game_at'])) ?></text>
            </svg>
        </div>
    </section>

    <!-- The numbers -->
    <?php
    $vsExp = round($odds['score'] - $odds['expected'], 1) + 0.0;
    $tiles = [
        ['K/D', number_format($t['kd'], 2), $t['frags'] . ' frags · ' . $t['deaths'] . ' deaths', ''],
        ['Frags a game', number_format($t['frags_per_game'], 1), 'over ' . $t['games'] . ' rated games', ''],
        ['Flags a game', $t['flags_per_game'] !== null ? number_format($t['flags_per_game'], 1) : '–', $t['flags'] . ' flags scored', ''],
        ['Damage rate', $t['dmg'] !== null ? round($t['dmg']) . '%' : '–', 'damage done of what the shots could do', ''],
        ['Against the odds', $signed($vsExp, 1), 'scored ' . rtrim(rtrim(number_format($odds['score'], 1), '0'), '.') . ', expected ' . number_format($odds['expected'], 1), $deltaClass($vsExp)],
        ['Opposition', $t['opp'] !== null ? (string)(int)round($t['opp']) : '–', 'average Elo of the other team', ''],
        ['Games left', $t['left'] . ' / ' . $t['joined'], 'left before the end · no penalty', $t['left'] > 0 ? 'text-zinc-200' : ''],
        ['Teamkills', (string)$t['teamkills'], $t['games'] ? number_format($t['teamkills'] / $t['games'], 2) . ' a game' : '', ''],
    ];
    ?>
    <section class="flex flex-col gap-3">
        <?= $h2('The numbers', 'rated games only') ?>
        <dl class="grid grid-cols-2 gap-px overflow-hidden border border-amber-400/15 bg-amber-400/15 md:grid-cols-4">
            <?php foreach ($tiles as [$name, $value, $note, $color]): ?>
                <div class="flex flex-col gap-1 bg-[#0b0906] px-4 py-3.5">
                    <dt class="<?= $label ?>"><?= h($name) ?></dt>
                    <dd class="font-mono text-3xl font-extrabold leading-none tabular-nums <?= $color ?>"><?= $value ?></dd>
                    <dd class="text-xs text-zinc-400"><?= h($note) ?></dd>
                </div>
            <?php endforeach; ?>
        </dl>
    </section>

    <!-- From the servers' logs: weapons, headshots, streaks, flag work, duels -->
    <?php if ($lg = $profile['log']):
        $weaponInfo = \App\Service\CompetitiveLogImport::WEAPONS;
        $mainGun = (string)array_key_first($lg['weapons']);
        $perGame = fn(int $n) => number_format($n / $lg['games'], 1) . ' a game';
        $logTiles = [
            ['Headshots', (string)$lg['headshots'], $perGame($lg['headshots'])],
            ['Gibs', (string)$lg['gibs'], 'grenade and close shotgun kills'],
            ['Knife kills', (string)$lg['knife'], $perGame($lg['knife'])],
            ['Flags stolen', (string)$lg['stolen'], $lg['stolen'] ? round($lg['flags'] / $lg['stolen'] * 100) . '% brought home' : ''],
            ['Flags returned', (string)$lg['returned'], $perGame($lg['returned'])],
            ['Flags lost', (string)$lg['lost'], 'died or dropped while carrying'],
        ];
        $duels = array_slice($lg['duels'], 0, 8);
        ?>
    <section class="flex flex-col gap-3">
        <?= $h2('From the server logs', $lg['games'] . ' of ' . $lg['of'] . ' rated games have a server log: every kill with its weapon') ?>
        <div class="grid gap-3 md:grid-cols-3">
            <div class="<?= $panel ?> flex flex-col gap-3 p-4">
                <span class="<?= $label ?>">Weapons</span>
                <?php if ($mainGun !== ''): ?>
                    <div class="flex items-center gap-3">
                        <?= $this->element('weapon_icon', ['key' => $weaponInfo[$mainGun][0] ?? 'crosshair', 'class' => 'h-10 w-10 shrink-0', 'alt' => '']) ?>
                        <div>
                            <div class="text-lg font-extrabold leading-tight"><?= h($weaponInfo[$mainGun][1] ?? $mainGun) ?></div>
                            <div class="font-mono text-xs tabular-nums text-zinc-400"><?= round($lg['weapons'][$mainGun] / max(1, $lg['kills']) * 100) ?>% of <?= $lg['kills'] ?> kills</div>
                        </div>
                    </div>
                <?php endif; ?>
                <ul class="flex flex-col gap-1.5">
                    <?php foreach ($lg['weapons'] as $w => $n): ?>
                        <li class="flex items-center gap-2 text-sm">
                            <?= $this->element('weapon_icon', ['key' => $weaponInfo[$w][0] ?? 'crosshair', 'class' => 'h-4 w-4 shrink-0', 'alt' => '']) ?>
                            <span class="w-28 shrink-0 truncate text-zinc-300"><?= h($weaponInfo[$w][1] ?? $w) ?></span>
                            <span aria-hidden="true" class="h-1.5 flex-1 bg-white/10"><span class="block h-full bg-amber-400" style="width:<?= round($n / max(1, $lg['kills']) * 100, 1) ?>%"></span></span>
                            <span class="w-10 shrink-0 text-right font-mono tabular-nums"><?= $n ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <div class="flex flex-col gap-3 md:col-span-2">
                <?php if ($lg['streak']): [$best, $bg] = $lg['streak']; ?>
                    <a href="<?= $gameUrl($bg['id']) ?>" class="<?= $panel ?> flex items-center gap-4 p-4 hover:border-amber-400/50">
                        <i class="fa-solid fa-fire text-3xl text-orange-400" aria-hidden="true"></i>
                        <div class="min-w-0 flex-1">
                            <div class="<?= $label ?>">Longest kill streak</div>
                            <div class="truncate text-xs text-zinc-400"><?= h($mapName($bg['map'])) ?> &middot; <?= h($bg['size']) ?> &middot; <?= h($day($bg['ended_at'])) ?></div>
                        </div>
                        <div class="text-right"><span class="font-mono text-4xl font-extrabold leading-none tabular-nums text-amber-300"><?= $best ?></span>
                            <span class="text-xs text-zinc-400">kills without dying</span></div>
                    </a>
                <?php endif; ?>
                <dl class="grid grid-cols-2 gap-px overflow-hidden border border-amber-400/15 bg-amber-400/15 sm:grid-cols-3">
                    <?php foreach ($logTiles as [$name, $value, $note]): ?>
                        <div class="flex flex-col gap-1 bg-[#0b0906] px-4 py-3.5">
                            <dt class="<?= $label ?>"><?= h($name) ?></dt>
                            <dd class="font-mono text-3xl font-extrabold leading-none tabular-nums"><?= h($value) ?></dd>
                            <dd class="text-xs text-zinc-400"><?= h($note) ?></dd>
                        </div>
                    <?php endforeach; ?>
                </dl>
            </div>
        </div>
        <?php if ($duels): ?>
            <div class="<?= $panel ?> overflow-x-auto">
                <table class="w-full text-sm">
                    <caption class="px-4 pb-1 pt-3 text-left <?= $label ?>">Duels: kills against each opponent, teamkills left out</caption>
                    <thead class="font-mono text-[11px] uppercase tracking-wide text-zinc-400">
                    <tr>
                        <th class="px-4 py-1 text-left">Opponent</th>
                        <th class="px-2 py-1 text-right">Killed</th>
                        <th class="px-2 py-1 text-right">Killed by</th>
                        <th class="w-2/5 px-4 py-1 text-left">Share of the duels</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($duels as $d): $all = max(1, $d['kills'] + $d['deaths']); $share = $d['kills'] / $all * 100; ?>
                        <tr class="border-t border-amber-400/10">
                            <td class="px-4 py-1.5"><span class="flex min-w-0 items-center gap-1.5"><?= $d['profile']
                                ? $person($d)
                                : '<span class="truncate font-semibold">' . h($d['name']) . '</span>' ?></span></td>
                            <td class="px-2 py-1.5 text-right font-mono tabular-nums text-green-400"><?= $d['kills'] ?></td>
                            <td class="px-2 py-1.5 text-right font-mono tabular-nums text-red-400"><?= $d['deaths'] ?></td>
                            <td class="px-4 py-1.5">
                                <span class="flex items-center gap-2">
                                    <span aria-hidden="true" class="flex h-1.5 flex-1 overflow-hidden bg-red-700"><span class="bg-green-500" style="width:<?= round($share, 1) ?>%"></span></span>
                                    <span class="w-10 text-right font-mono text-xs tabular-nums text-zinc-300"><?= round($share) ?>%</span>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <!-- Favourite, underdog, close games -->
    <section class="flex flex-col gap-3">
        <?= $h2('Under pressure', 'the win chance comes from both teams\' Elo before the game') ?>
        <div class="grid gap-3 md:grid-cols-3">
            <?php foreach ([
                ['As favourite', 'win chance 50% or more', $odds['favourite']],
                ['As underdog', 'win chance under 50%', $odds['underdog']],
                ['Close games', 'flag games decided by ' . CompetitiveProfile::CLOSE_FLAGS . ' flag or level', $odds['close']],
            ] as [$name, $note, $r]): ?>
                <div class="<?= $panel ?> flex flex-col gap-2 p-4">
                    <div class="<?= $label ?>"><?= h($name) ?></div>
                    <?php if ($r['games']): ?>
                        <div class="flex items-baseline justify-between gap-3 font-mono tabular-nums">
                            <span class="text-3xl font-extrabold leading-none <?= $pctClass($r['W'] / $r['games'] * 100) ?>"><?= round($r['W'] / $r['games'] * 100) ?>%</span>
                            <span class="text-sm"><?= $rec($r) ?> <span class="text-zinc-400">in <?= $r['games'] ?></span></span>
                        </div>
                        <?= $bar($r) ?>
                    <?php else: ?>
                        <div class="font-mono text-3xl font-extrabold leading-none text-zinc-500">–</div>
                    <?php endif; ?>
                    <div class="text-xs text-zinc-400"><?= h($note) ?></div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if ($odds['upset'] || $odds['shock']): ?>
            <div class="grid gap-3 md:grid-cols-2">
                <?php foreach ([['upset', 'Biggest upset', 'fa-bolt', 'text-green-400', 'won at'], ['shock', 'Hardest fall', 'fa-cloud-showers-heavy', 'text-red-400', 'lost at']] as [$k, $name, $icon, $color, $verb]):
                    if (!($g = $odds[$k])) { continue; } ?>
                    <a href="<?= $gameUrl($g['id']) ?>" class="<?= $panel ?> flex items-center gap-4 p-4 hover:border-amber-400/50">
                        <i class="fa-solid <?= $icon ?> text-2xl <?= $color ?>" aria-hidden="true"></i>
                        <span class="min-w-0">
                            <span class="block <?= $label ?>"><?= h($name) ?></span>
                            <span class="block truncate font-semibold"><?= h($verb) ?> <?= round($g['expected'] * 100) ?>% win chance &middot; <?= $g['own'] ?>:<?= $g['opp'] ?> on <?= h($mapName($g['map'])) ?></span>
                            <span class="block text-xs text-zinc-400"><?= h($g['size']) ?> &middot; <?= h($day($g['ended_at'])) ?> &middot; <span class="<?= $deltaClass($g['delta']) ?>"><?= $signed($g['delta'], 1) ?> Elo</span></span>
                        </span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- Maps -->
    <?php
    $maps = $profile['maps'];
    $known = array_values(array_filter($maps, fn($m) => $m['games'] >= $need));
    $bestMap = $worstMap = null;
    foreach ($known as $m) {
        $bestMap = $bestMap === null || $m['win_pct'] > $bestMap['win_pct'] ? $m : $bestMap;
        $worstMap = $worstMap === null || $m['win_pct'] < $worstMap['win_pct'] ? $m : $worstMap;
    }
    if ($bestMap && $worstMap && $bestMap['key'] === $worstMap['key']) {
        $worstMap = null;
    }
    ?>
    <section class="flex flex-col gap-3">
        <?= $h2('Maps', count($maps) . ' played &middot; best and worst from ' . $need . ' games') ?>
        <?php if ($bestMap): ?>
            <div class="grid gap-3 sm:grid-cols-2">
                <?php foreach ([[$bestMap, 'Home ground', 'text-green-400'], [$worstMap, 'Bogey map', 'text-red-400']] as [$m, $name, $color]):
                    if (!$m) { continue; } ?>
                    <div class="relative overflow-hidden border border-amber-400/15">
                        <img src="<?= h($this->Layout->mapImage($m['key'])) ?>" alt="" loading="lazy" class="absolute inset-0 h-full w-full object-cover">
                        <div class="absolute inset-0 bg-gradient-to-r from-black/90 via-black/70 to-black/30"></div>
                        <div class="relative flex items-end justify-between gap-4 p-4">
                            <div class="min-w-0"><div class="<?= $label ?>"><?= h($name) ?></div>
                                <div class="truncate text-2xl font-extrabold"><?= h($mapName($m['key'])) ?></div>
                                <div class="font-mono text-sm tabular-nums"><?= $rec($m) ?> <span class="text-zinc-300">in <?= $m['games'] ?> games</span></div></div>
                            <div class="font-mono text-4xl font-extrabold leading-none tabular-nums <?= $color ?>"><?= round($m['win_pct']) ?>%</div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <div class="<?= $panel ?> overflow-x-auto font-mono text-xs md:text-sm">
            <table class="w-full tabular-nums">
                <thead class="text-zinc-400"><tr class="border-b border-white/10 lowercase">
                    <th class="px-3 py-2 text-left font-normal">map</th>
                    <th class="px-2 py-2 text-right font-normal">games</th>
                    <th class="px-2 py-2 text-right font-normal" title="wins - draws - losses">W-D-L</th>
                    <th class="px-2 py-2 text-right font-normal">wins</th>
                    <th class="hidden px-2 py-2 text-right font-normal sm:table-cell" title="frags per death">K/D</th>
                    <th class="hidden px-2 py-2 text-right font-normal sm:table-cell">flags</th>
                    <th class="px-3 py-2 text-right font-normal" title="Elo won and lost on this map, added up">Elo</th>
                </tr></thead>
                <tbody>
                <?php foreach ($maps as $i => $m): ?>
                    <tr class="border-b border-white/5 hover:bg-white/5 <?= $i >= 10 ? 'hidden' : '' ?>" <?= $i >= 10 ? 'data-more="maps"' : '' ?>>
                        <td class="px-3 py-1.5"><span class="flex items-center gap-2.5"><img src="<?= h($this->Layout->mapThumb($m['key'])) ?>" alt="" loading="lazy" class="hidden h-7 w-12 shrink-0 object-cover sm:block"><span class="truncate font-sans font-semibold"><?= h($mapName($m['key'])) ?></span></span></td>
                        <td class="px-2 py-1.5 text-right"><?= $m['games'] ?></td>
                        <td class="px-2 py-1.5 text-right"><span class="whitespace-nowrap"><?= $rec($m) ?></span><span class="ml-auto mt-1 block w-16"><?= $bar($m, 'h-1') ?></span></td>
                        <td class="px-2 py-1.5 text-right font-bold <?= $m['games'] >= CompetitiveProfile::MIN_TOGETHER ? $pctClass($m['win_pct']) : 'text-zinc-400' ?>"><?= round($m['win_pct']) ?>%</td>
                        <td class="hidden px-2 py-1.5 text-right sm:table-cell"><?= number_format($m['kd'], 2) ?></td>
                        <td class="hidden px-2 py-1.5 text-right sm:table-cell"><?= $m['flags'] ?></td>
                        <td class="px-3 py-1.5 text-right font-bold <?= $deltaClass(round($m['elo'])) ?>"><?= $signed($m['elo']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php if (count($maps) > 10): ?>
                <button type="button" data-show="maps" class="w-full border-t border-white/10 px-3 py-2 text-left font-sans text-sm text-amber-300 hover:bg-white/5">Show all <?= count($maps) ?> maps</button>
            <?php endif; ?>
        </div>
    </section>

    <!-- Team size, side, server -->
    <section class="flex flex-col gap-3">
        <?= $h2('Formats') ?>
        <div class="grid gap-3 md:grid-cols-3">
            <?php foreach ([
                ['Team size', $profile['sizes'], fn($k) => h($k)],
                ['Side', $profile['sides'], fn($k) => '<span class="' . ($k === 'CLA' ? 'text-red-400' : 'text-blue-400') . '">' . h($k) . '</span>'],
                ['Server', $profile['servers'], fn($k) => ($this->Layout->serverIcon($k) ?: '') . h($this->Layout->serverName($k))],
            ] as [$name, $list, $show]): ?>
                <div class="<?= $panel ?> flex flex-col gap-2.5 p-4">
                    <div class="<?= $label ?>"><?= h($name) ?></div>
                    <?php foreach ($list as $r): ?>
                        <div class="flex flex-col gap-1">
                            <div class="flex items-baseline justify-between gap-3 text-sm">
                                <span class="truncate font-semibold"><?= $show($r['key']) ?></span>
                                <span class="shrink-0 font-mono text-xs tabular-nums"><?= $rec($r) ?> &middot; <b class="<?= $r['games'] >= CompetitiveProfile::MIN_TOGETHER ? $pctClass($r['win_pct']) : 'text-zinc-400' ?>"><?= round($r['win_pct']) ?>%</b></span>
                            </div>
                            <?= $bar($r) ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- Team mates and opponents -->
    <?php
    $pick = function (array $list, bool $high) use ($need): ?array {
        $best = null;
        foreach ($list as $o) {
            if ($o['games'] >= $need
                && ($best === null || ($high ? $o['win_pct'] > $best['win_pct'] : $o['win_pct'] < $best['win_pct']))) {
                $best = $o;
            }
        }

        return $best;
    };
    $mates = $profile['people']['mates'];
    $rivals = $profile['people']['rivals'];
    $calls = array_filter([
        ['Best partner', 'fa-handshake', $pick($mates, true), 'wins together', 'text-green-400'],
        ['Favourite opponent', 'fa-bullseye', $pick($rivals, true), 'wins against', 'text-green-400'],
        ['Nemesis', 'fa-skull', $pick($rivals, false), 'wins against', 'text-red-400'],
    ], fn($c) => $c[2] !== null);
    ?>
    <?php if ($mates || $rivals): ?>
    <section class="flex flex-col gap-3">
        <?= $h2('Team mates and opponents', 'best and worst named from ' . $need . ' games together') ?>
        <?php if ($calls): ?>
            <div class="grid gap-3 md:grid-cols-3">
                <?php foreach ($calls as [$name, $icon, $o, $unit, $color]): ?>
                    <div class="<?= $panel ?> flex items-center gap-3.5 p-4">
                        <img src="<?= $pic($o) ?>" alt="" loading="lazy" class="h-14 w-14 shrink-0 object-cover ring-1 ring-amber-400/50">
                        <div class="min-w-0 flex-1">
                            <div class="<?= $label ?>"><i class="fa-solid <?= $icon ?>" aria-hidden="true"></i> <?= h($name) ?></div>
                            <div class="flex min-w-0 items-center gap-1.5 text-lg"><?= $person($o) ?></div>
                            <div class="font-mono text-xs tabular-nums text-zinc-400"><?= $rec($o) ?> in <?= $o['games'] ?> games</div>
                        </div>
                        <div class="text-right"><div class="font-mono text-3xl font-extrabold leading-none tabular-nums <?= $color ?>"><?= round($o['win_pct']) ?>%</div>
                            <div class="text-[11px] text-zinc-400"><?= h($unit) ?></div></div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <div class="grid gap-3 lg:grid-cols-2">
            <?php foreach ([['Played with', $mates, 'mates', 'Elo won and lost in the games together'], ['Played against', $rivals, 'rivals', 'Elo won and lost in the games against them']] as [$name, $list, $id, $eloTitle]):
                if (!$list) { continue; } ?>
                <div class="<?= $panel ?> overflow-x-auto font-mono text-xs md:text-sm">
                    <table class="w-full tabular-nums">
                        <thead class="text-zinc-400"><tr class="border-b border-white/10 lowercase">
                            <th class="px-3 py-2 text-left font-sans font-bold uppercase tracking-wider text-amber-200/80"><?= h($name) ?></th>
                            <th class="px-2 py-2 text-right font-normal">games</th>
                            <th class="px-2 py-2 text-right font-normal">W-D-L</th>
                            <th class="px-2 py-2 text-right font-normal">wins</th>
                            <th class="px-3 py-2 text-right font-normal" title="<?= h($eloTitle) ?>">Elo</th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($list as $i => $o): ?>
                            <tr class="border-b border-white/5 hover:bg-white/5 <?= $i >= 8 ? 'hidden' : '' ?>" <?= $i >= 8 ? 'data-more="' . $id . '"' : '' ?>>
                                <td class="px-3 py-1.5"><span class="flex min-w-0 items-center gap-2 font-sans"><img src="<?= $pic($o) ?>" alt="" loading="lazy" class="h-6 w-6 shrink-0 object-cover"><?= $person($o) ?></span></td>
                                <td class="px-2 py-1.5 text-right"><?= $o['games'] ?></td>
                                <td class="px-2 py-1.5 text-right whitespace-nowrap"><?= $rec($o) ?></td>
                                <td class="px-2 py-1.5 text-right font-bold <?= $o['games'] >= CompetitiveProfile::MIN_TOGETHER ? $pctClass($o['win_pct']) : 'text-zinc-400' ?>"><?= round($o['win_pct']) ?>%</td>
                                <td class="px-3 py-1.5 text-right font-bold <?= $deltaClass(round($o['elo'])) ?>"><?= $signed($o['elo']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php if (count($list) > 8): ?>
                        <button type="button" data-show="<?= $id ?>" class="w-full border-t border-white/10 px-3 py-2 text-left font-sans text-sm text-amber-300 hover:bg-white/5">Show all <?= count($list) ?></button>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

    <!-- Best games and streaks -->
    <?php
    $rc = $profile['records'];
    $recs = array_filter([
        isset($rc['frags']) ? ['Most frags', (string)$rc['frags'][0], $rc['frags'][1]] : null,
        isset($rc['flags']) ? ['Most flags', (string)$rc['flags'][0], $rc['flags'][1]] : null,
        isset($rc['kd']) ? ['Best K/D', number_format($rc['kd'][0], 2), $rc['kd'][1]] : null,
        isset($rc['dmg']) ? ['Best damage rate', round($rc['dmg'][0]) . '%', $rc['dmg'][1]] : null,
        isset($rc['ind']) ? ['Best individual game', number_format($rc['ind'][0], 1), $rc['ind'][1]] : null,
        isset($rc['gain']) ? ['Biggest Elo gain', '+' . number_format($rc['gain'][0], 1), $rc['gain'][1]] : null,
        isset($rc['margin']) && $rc['margin'][0] > 0 ? ['Biggest win', $rc['margin'][1]['own'] . ':' . $rc['margin'][1]['opp'], $rc['margin'][1]] : null,
    ]);
    ?>
    <section class="flex flex-col gap-3">
        <?= $h2('Personal bests', 'in one rated game') ?>
        <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
            <?php foreach ($recs as [$name, $value, $g]): ?>
                <a href="<?= $gameUrl($g['id']) ?>" class="<?= $panel ?> flex flex-col gap-1 p-4 hover:border-amber-400/50">
                    <span class="<?= $label ?>"><?= h($name) ?></span>
                    <span class="font-mono text-3xl font-extrabold leading-none tabular-nums text-amber-300"><?= h($value) ?></span>
                    <span class="truncate text-xs text-zinc-400"><?= h($mapName($g['map'])) ?> &middot; <?= h($g['size']) ?> &middot; <?= h($day($g['ended_at'])) ?></span>
                </a>
            <?php endforeach; ?>
            <div class="<?= $panel ?> flex flex-col gap-1 p-4">
                <span class="<?= $label ?>">Longest runs</span>
                <span class="font-mono text-3xl font-extrabold leading-none tabular-nums text-green-400"><?= $form['longest']['W'] ?> <span class="text-sm font-normal text-zinc-400">wins in a row</span></span>
                <span class="text-xs text-zinc-400"><?= $form['longest']['unbeaten'] ?> games unbeaten &middot; <?= $form['longest']['L'] ?> losses in a row</span>
            </div>
        </div>
    </section>

    <!-- Games a week -->
    <?php $weeks = $profile['weeks'];
    $maxWeek = max(1, max(array_column($weeks, 'games'))); ?>
    <section class="flex flex-col gap-3">
        <?= $h2('Activity', 'rated games a week, the last ' . count($weeks) . ' weeks') ?>
        <div class="<?= $panel ?> p-4">
            <div class="flex h-28 items-end gap-1.5" role="img" aria-label="Rated games a week: <?= h(implode(', ', array_column($weeks, 'games'))) ?>">
                <?php foreach ($weeks as $monday => $w): ?>
                    <div class="flex h-full flex-1 flex-col justify-end gap-px" title="Week of <?= h(date('j M', strtotime($monday))) ?>: <?= $w['games'] ?> games (<?= $w['W'] ?> W, <?= $w['D'] ?> D, <?= $w['L'] ?> L)">
                        <?php if ($w['games']): ?>
                            <span class="text-center font-mono text-[10px] text-zinc-400"><?= $w['games'] ?></span>
                            <span class="bg-red-700" style="height:<?= round($w['L'] / $maxWeek * 80, 1) ?>%"></span>
                            <span class="bg-zinc-500" style="height:<?= round($w['D'] / $maxWeek * 80, 1) ?>%"></span>
                            <span class="bg-green-500" style="height:<?= round($w['W'] / $maxWeek * 80, 1) ?>%"></span>
                        <?php else: ?>
                            <span class="h-px bg-white/15"></span>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="mt-2 flex justify-between font-mono text-[11px] text-zinc-400">
                <span><?= h(date('j M', strtotime((string)array_key_first($weeks)))) ?></span>
                <span><span class="text-green-400">■</span> won <span class="ml-2 text-zinc-400">■</span> drawn <span class="ml-2 text-red-500">■</span> lost</span>
                <span>this week</span>
            </div>
        </div>
    </section>

    <!-- Every game -->
    <?php $log = $profile['games']; ?>
    <section class="flex flex-col gap-3">
        <?= $h2('Match log', count($log) . ' games &middot; ' . $t['games'] . ' rated') ?>
        <div class="<?= $panel ?> overflow-x-auto font-mono text-xs md:text-sm">
            <table class="w-full tabular-nums">
                <thead class="text-zinc-400"><tr class="border-b border-white/10 lowercase">
                    <th class="px-3 py-2 text-left font-normal">result</th>
                    <th class="px-2 py-2 text-left font-normal">map</th>
                    <th class="hidden px-2 py-2 text-left font-normal md:table-cell">played as</th>
                    <th class="px-2 py-2 text-right font-normal" title="flags (in flag modes), frags, deaths">F / K / D</th>
                    <th class="hidden px-2 py-2 text-right font-normal sm:table-cell" title="win chance before the game">chance</th>
                    <th class="hidden px-2 py-2 text-right font-normal sm:table-cell" title="individual rating of this game, 0.1 - 9.9 (5.0 = average)">rtg</th>
                    <th class="px-2 py-2 text-right font-normal">Elo</th>
                    <th class="px-3 py-2 text-right font-normal">date</th>
                </tr></thead>
                <tbody>
                <?php foreach ($log as $i => $g): ?>
                    <tr class="border-b border-white/5 hover:bg-white/5 <?= $g['rated'] ? '' : 'text-zinc-500' ?> <?= $i >= 25 ? 'hidden' : '' ?>" <?= $i >= 25 ? 'data-more="log"' : '' ?>>
                        <td class="px-3 py-1.5">
                            <a href="<?= $gameUrl($g['id']) ?>" class="flex items-center gap-2 hover:text-amber-300">
                                <?php if ($g['rated']): ?>
                                    <span class="flex h-5 w-5 shrink-0 items-center justify-center text-[11px] font-extrabold <?= $resultStyle[$g['result']] ?>"><?= $g['result'] ?><span class="sr-only"> <?= $resultWord[$g['result']] ?></span></span>
                                <?php else: ?>
                                    <span class="flex h-5 w-5 shrink-0 items-center justify-center border border-white/20 text-[11px]" title="<?= h($g['counted'] ? 'not rated: played under half of the game' : 'game not counted: ' . $g['reason']) ?>">–</span>
                                <?php endif; ?>
                                <span class="font-bold"><?= $g['own'] ?>:<?= $g['opp'] ?></span>
                            </a>
                        </td>
                        <td class="px-2 py-1.5"><span class="font-sans font-semibold"><?= h($mapName($g['map'])) ?></span> <span class="text-zinc-400"><?= h($g['size']) ?></span></td>
                        <td class="hidden max-w-40 truncate px-2 py-1.5 font-sans md:table-cell"><span class="<?= $g['team'] === 'CLA' ? 'text-red-400' : 'text-blue-400' ?>" title="<?= h($g['team']) ?>">■</span> <?= h($g['name']) ?><?php if (!$g['at_end']): ?> <span class="text-[10px] text-zinc-400" title="played <?= round($g['share'] * 100) ?>% of the game">left</span><?php endif; ?></td>
                        <td class="px-2 py-1.5 text-right whitespace-nowrap"><?= $g['flag_mode'] ? $g['flags'] . ' / ' : '' ?><?= $g['frags'] ?> / <?= $g['deaths'] ?></td>
                        <td class="hidden px-2 py-1.5 text-right sm:table-cell"><?= $g['expected'] !== null ? round($g['expected'] * 100) . '%' : '–' ?></td>
                        <td class="hidden px-2 py-1.5 text-right sm:table-cell <?= $g['ind'] === null ? '' : ($g['ind'] >= 6 ? 'text-green-400' : ($g['ind'] >= 4 ? 'text-zinc-200' : 'text-red-400')) ?>"><?= $g['ind'] !== null ? number_format($g['ind'], 1) : '–' ?></td>
                        <td class="px-2 py-1.5 text-right font-bold <?= $g['rated'] ? $deltaClass($g['delta']) : '' ?>" <?= $g['rated'] ? 'title="' . (int)round($g['before']) . ' → ' . (int)round($g['after']) . '"' : '' ?>><?= $g['rated'] ? $signed($g['delta'], 1) : '–' ?></td>
                        <td class="px-3 py-1.5 text-right whitespace-nowrap text-zinc-400"><?= h(date('j M', strtotime($g['ended_at']))) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php if (count($log) > 25): ?>
                <button type="button" data-show="log" class="w-full border-t border-white/10 px-3 py-2 text-left font-sans text-sm text-amber-300 hover:bg-white/5">Show all <?= count($log) ?> games</button>
            <?php endif; ?>
        </div>
        <p class="text-xs text-zinc-400">Grey games did not move the Elo: the game was not counted, or the player was there for under half of it.
            <a href="<?= $this->Url->build(['action' => 'index', '#' => 'how']) ?>" class="text-amber-300 hover:underline">How the Elo works</a></p>
    </section>
</div>
</div>
<script>
    // "Show all": the rows that were folded away
    document.querySelectorAll('button[data-show]').forEach(function (b) {
        b.addEventListener('click', function () {
            document.querySelectorAll('[data-more="' + b.dataset.show + '"]').forEach(function (r) { r.classList.remove('hidden'); });
            b.remove();
        });
    });
</script>
