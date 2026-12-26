<?php
/**
 * The clans of the Inter Games (CompetitiveClans): each clan's record in clan
 * matches, against each clan it met, and every clan match with its line-ups.
 *
 * @var \App\View\AppView $this
 * @var array<string, array> $clans by tag: tag, wins, losses, draws, matches, versus (opponent => wins, losses, draws)
 * @var list<array> $matches clan matches, latest first: game, clans, winner, score, what, teams
 */
$this->assign('title', 'Clans · Inter Games · cubeLadder');
$this->start('meta'); ?>
    <meta name="description" content="The clans of the cubeLadder Inter Games: who beat whom, and every clan match with its line-ups.">
<?php $this->end();
$banner = $matches ? $this->Layout->mapImage((string)$matches[0]['game']['map']) : '/img/bullet.jpg';
?>
<div class="min-h-[calc(100svh-4rem)] bg-zinc-950 text-white">
<div class="mx-auto flex w-full max-w-6xl flex-col gap-7 px-4 py-6 md:px-10 md:py-8">

    <header class="relative overflow-hidden rounded-xl border border-white/10">
        <img src="<?= h($banner) ?>" alt="" class="absolute inset-0 h-full w-full object-cover">
        <div class="absolute inset-0 bg-gradient-to-r from-black/95 via-black/70 to-black/30"></div>
        <div class="relative flex flex-col gap-3 px-5 py-8 drop-shadow-lg md:px-10 md:py-12">
            <a href="<?= $this->Url->build(['action' => 'index']) ?>" class="text-sm text-zinc-300 hover:text-white"><i class="fa-solid fa-chevron-left mr-1" aria-hidden="true"></i>Inter Games</a>
            <div class="text-xs font-bold uppercase tracking-[0.14em] text-blue-400">
                <?= count($clans) ?> clans &middot; <?= count($matches) ?> clan matches
            </div>
            <h1 class="bg-gradient-to-r from-yellow-200 via-amber-300 to-orange-500 bg-clip-text text-5xl font-extrabold uppercase leading-none tracking-tight text-transparent sm:text-6xl md:text-7xl">Clans</h1>
            <div aria-hidden="true" class="h-1 w-24 rounded-full bg-gradient-to-r from-amber-300 to-orange-500"></div>
            <p class="max-w-3xl text-sm text-zinc-300">
                A clan match is an Inter Game where every player of a team plays for the same clan, clan against clan.
                You play for a clan from the first game you wear its tag, with or without the tag after that.
                Each match shows the players as they were named in that game.
            </p>
        </div>
    </header>

    <?php if (!$clans): ?>
        <p class="rounded-xl border border-white/10 bg-black/50 p-4 text-sm text-zinc-400">No clan match yet &ndash; the first one shows up here as soon as it ends.</p>
    <?php else: ?>

    <!-- The clans: record in counted clan matches, and against each clan they met -->
    <section class="grid gap-4 [grid-template-columns:repeat(auto-fit,minmax(min(300px,100%),1fr))]" aria-label="Clans">
        <?php foreach ($clans as $c):
            $counted = $c['wins'] + $c['losses'] + $c['draws']; ?>
            <article id="<?= h(\App\Service\CompetitiveClans::anchor($c['tag'])) ?>" class="flex scroll-mt-20 flex-col gap-4 rounded-xl border border-white/10 border-t-[3px] <?= $counted ? 'border-t-amber-400' : 'border-t-zinc-600' ?> bg-black/50 p-5">
                <div class="flex items-end justify-between gap-4">
                    <?php // a clan's logo: webroot/img/clans/<anchor>.jpg, if there is one
                    $logo = 'img/clans/' . \App\Service\CompetitiveClans::anchor($c['tag']) . '.jpg'; ?>
                    <div class="flex min-w-0 items-center gap-3">
                        <?php if (is_file(WWW_ROOT . $logo)): ?>
                            <img src="<?= $this->Url->webroot($logo) ?>" alt="<?= h($c['tag']) ?> logo" width="64" height="64" loading="lazy" class="h-16 w-16 shrink-0 rounded-lg border border-white/10 object-cover">
                        <?php endif; ?>
                        <h2 class="text-4xl font-extrabold leading-none tracking-tight"><?= h($c['tag']) ?></h2>
                    </div>
                    <?php if ($counted): ?>
                        <div class="text-right">
                            <div class="text-2xl font-extrabold leading-none tabular-nums">
                                <span class="text-green-400"><?= $c['wins'] ?></span><span class="text-zinc-500"> &ndash; </span><span class="text-red-400"><?= $c['losses'] ?></span><span class="text-zinc-500"> &ndash; </span><span class="text-zinc-300"><?= $c['draws'] ?></span>
                            </div>
                            <div class="mt-1 text-[11px] uppercase tracking-widest text-zinc-400">won &ndash; lost &ndash; tied</div>
                            <?php // wins per loss, like a k/d ratio (no loss: the wins)
                            $wl = $c['losses'] > 0 ? $c['wins'] / $c['losses'] : (float)$c['wins']; ?>
                            <div class="mt-2 text-sm tabular-nums" title="Wins per loss"><span class="font-extrabold <?= $wl >= 1.5 ? 'text-green-400' : ($wl >= 1 ? 'text-blue-300' : 'text-red-400') ?>"><?= number_format($wl, 2) ?></span> <span class="text-[11px] uppercase tracking-widest text-zinc-400">W/L ratio</span></div>
                        </div>
                    <?php endif; ?>
                </div>
                <?php if ($c['versus']): ?>
                    <ul class="flex flex-col text-sm tabular-nums">
                        <?php foreach ($c['versus'] as $opp => $v): ?>
                            <li class="flex items-baseline justify-between gap-3 border-t border-white/5 py-1.5">
                                <span class="whitespace-nowrap text-zinc-400">against <a href="#<?= h(\App\Service\CompetitiveClans::anchor((string)$opp)) ?>" class="font-bold text-white hover:text-blue-300"><?= h((string)$opp) ?></a></span>
                                <span class="whitespace-nowrap">
                                    <span class="font-bold text-green-400"><?= $v['wins'] ?></span> won
                                    <span class="px-1 text-zinc-600">&middot;</span><span class="font-bold text-red-400"><?= $v['losses'] ?></span> lost
                                    <span class="px-1 text-zinc-600">&middot;</span><span class="font-bold text-zinc-300"><?= $v['draws'] ?></span> tied
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p class="text-sm text-zinc-400">No clan match that counted yet.</p>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </section>

    <!-- Clan matches, latest first -->
    <section class="flex flex-col gap-3.5">
        <div class="flex flex-wrap items-baseline gap-x-3">
            <h2 class="text-2xl font-extrabold tracking-wide">Clan matches</h2>
            <span class="text-sm text-zinc-400">every clan match of 14 minutes or more counts for the clans, also when it did not count for the Elo</span>
        </div>
        <?php if (!$matches): ?>
            <p class="rounded-xl border border-white/10 bg-black/50 p-4 text-sm text-zinc-400">No clan match yet &ndash; the first one shows up here as soon as it ends.</p>
        <?php else: ?>
            <?php /* each match like the live view: the map behind, a red and a blue team box with the clan, its score
                     and the players' lines as played in that game; the map name leads to the game */
            $teamStyle = ['CLA' => 'bg-gradient-to-r from-red-900 to-red-700', 'RVSF' => 'bg-gradient-to-r from-blue-950 to-blue-700']; ?>
            <div class="flex flex-col gap-4">
                <?php foreach ($matches as $m):
                    $g = $m['game'];
                    $url = $this->Url->build(['action' => 'game', $g['id']]);
                    $flagMode = $m['what'] === 'flags'; ?>
                    <article class="relative overflow-hidden rounded-xl border border-white/15 bg-zinc-900">
                        <img src="<?= h($this->Layout->mapImage((string)$g['map'], (string)$g['id'])) ?>" alt="" loading="lazy" class="absolute inset-0 h-full w-full object-cover">
                        <div class="absolute inset-0 bg-black/55"></div>
                        <div class="relative flex flex-col gap-3 p-4">
                            <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 drop-shadow">
                                <h3 class="text-xl font-extrabold tracking-wide"><a href="<?= $url ?>" class="hover:text-blue-300"><?= h($this->Layout->cleanMapName((string)$g['map'])) ?> <i class="fa-solid fa-chevron-right text-xs" aria-hidden="true"></i></a></h3>
                                <span class="text-xs text-zinc-200">
                                    <?= h(strtoupper((string)$g['mode'])) ?> &middot; <?= h((string)$g['team_size']) ?> &middot; <?= h(date('D, d M Y H:i', strtotime((string)$g['started_at']))) ?> &ndash; <?= h(date('H:i', strtotime((string)$g['ended_at']))) ?> UTC
                                    <?php if (!empty($m['clan_counted'])): ?><span class="ml-1 whitespace-nowrap rounded bg-white/15 px-1.5 py-0.5 text-zinc-200" title="<?= h((string)$g['reason']) ?>. It counts for the clans, not for the players' ratings.">clan record only</span>
                                    <?php elseif (!$g['counted']): ?><span class="ml-1 whitespace-nowrap rounded bg-amber-500/25 px-1.5 py-0.5 font-semibold text-amber-200" title="<?= h((string)$g['reason']) ?>">not counted</span><?php endif; ?>
                                    <?php if (!empty($g['note'])): ?><span class="ml-1 whitespace-nowrap rounded bg-white/15 px-1.5 py-0.5 text-zinc-200" title="<?= h((string)$g['note']) ?>">no final scoreboard</span><?php endif; ?>
                                </span>
                            </div>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <?php foreach (['CLA', 'RVSF'] as $team):
                                    $won = $g['counted'] && $m['winner'] !== null && $m['winner'] === $m['clans'][$team]; ?>
                                    <div class="overflow-hidden rounded-xl border border-white/15 bg-black/60 backdrop-blur-[2px]">
                                        <div class="flex items-center justify-between gap-2 px-3.5 py-2.5 <?= $teamStyle[$team] ?>">
                                            <span class="flex min-w-0 items-center gap-2">
                                                <a href="#<?= h(\App\Service\CompetitiveClans::anchor($m['clans'][$team])) ?>" class="truncate text-xl font-extrabold tracking-wide text-white hover:underline"><?= h($m['clans'][$team]) ?></a>
                                                <?php if ($won): ?><span class="rounded bg-yellow-400/25 px-1.5 py-0.5 text-[11px] font-bold text-yellow-300">🏆 wins</span><?php endif; ?><?php if (!empty($m['tie']) && ($g['counted'] || !empty($m['clan_counted']))): ?><span class="rounded bg-white/15 px-1.5 py-0.5 text-[11px] font-bold text-zinc-200">tie</span><?php endif; ?>
                                            </span>
                                            <span class="text-3xl font-extrabold leading-none tabular-nums text-white"><?= $m['score'][$team] ?></span>
                                        </div>
                                        <table class="w-full table-fixed text-sm tabular-nums">
                                            <thead>
                                            <tr class="text-[11px] uppercase tracking-wider text-zinc-400">
                                                <th class="px-3 py-1.5 text-left font-normal">Player</th>
                                                <?php if ($flagMode): ?><th class="w-12 px-1 py-1.5 text-right font-normal" title="Flags scored">Flags</th><?php endif; ?>
                                                <th class="w-12 px-1 py-1.5 text-right font-normal">Frags</th>
                                                <th class="w-14 py-1.5 pl-1 pr-3 text-right font-normal">Deaths</th>
                                            </tr>
                                            </thead>
                                            <tbody>
                                            <?php foreach ($m['teams'][$team] as $n => $p): ?>
                                                <tr class="border-t border-zinc-700/50 <?= $n === 0 ? 'bg-white/5' : '' ?>">
                                                    <td class="truncate px-3 py-1.5 font-semibold <?= $p['name'] === 'Anonymous' ? 'italic text-zinc-400' : 'text-white' ?>"><?= h($p['name']) ?></td>
                                                    <?php if ($flagMode): ?><td class="px-1 py-1.5 text-right font-extrabold text-white"><?= $p['flags'] ?></td><?php endif; ?>
                                                    <td class="px-1 py-1.5 text-right <?= $flagMode ? 'text-zinc-300' : 'font-extrabold text-white' ?>"><?= $p['frags'] ?></td>
                                                    <td class="py-1.5 pl-1 pr-3 text-right text-zinc-300"><?= $p['deaths'] ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
    <?php endif; ?>
</div>
</div>
