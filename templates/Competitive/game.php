<?php
/**
 * One competitive game: the two teams with each player's numbers and Elo change.
 *
 * @var \App\View\AppView $this
 * @var array $game comp_games row
 * @var array $players comp_player_stats rows (+ profile_name, country)
 * @var array $dispute can / mine / count: may the viewer report this result (CompetitiveDisputes::state)
 * @var array|null $clanMatch the clans of a clan match [CLA => tag, RVSF => tag] (CompetitiveClans), or null
 */
$flagMode = in_array($game['mode'], ['ctf', 'htf', 'tktf'], true);
$scores = json_decode($game['team_scores'], true) ?: [];
$map = $this->Layout->cleanMapName((string)$game['map']);
$this->assign('title', $map . ' · Inter Games · cubeLadder');
// link preview: the game's match card (CompetitiveCardImage); a new picture URL when the game changes
$ogSite = rtrim((string)\Cake\Core\Configure::read('Ladder.discord.site') ?: 'https://cubeladder.ovh', '/');
$ogCard = \App\Service\CompetitiveCards::game((string)$game['id']);
[$ogTitle, $ogText] = \App\Service\CompetitiveCards::gameText($ogCard);
$ogUrl = $ogSite . '/competitive/game/' . $game['id'];
$ogVersion = substr(md5((string)json_encode($ogCard)), 0, 8);
// the map behind the page, as on the ladder games' pages and in the slider of /competitive
$mapBg = $this->Layout->mapImage((string)$game['map'], (string)$game['id']);
$this->start('meta'); ?>
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="cubeLadder">
    <meta property="og:title" content="<?= h($ogTitle) ?>">
    <meta property="og:description" content="<?= h($ogText) ?>">
    <meta property="og:url" content="<?= h($ogUrl) ?>">
    <meta property="og:image" content="<?= h($ogSite . '/previews/competitive_game/' . $game['id'] . '?v=' . $ogVersion) ?>">
    <meta property="og:image:width" content="<?= \App\Service\CompetitiveCardImage::WIDTH ?>">
    <meta property="og:image:height" content="<?= \App\Service\CompetitiveCardImage::HEIGHT ?>">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="description" content="<?= h($ogText) ?>">
<?php $this->end();
$afps = ($game['source'] ?? 'live') === 'actionfps';
$hasAcc = (bool)array_filter($players, fn($p) => (int)($p['shot_damage'] ?? 0) > 0);
$teamStyle = ['CLA' => ['band' => 'bg-red-600/45', 'text' => 'text-red-400'], 'RVSF' => ['band' => 'bg-blue-600/45', 'text' => 'text-blue-400']];
?>
<div class="relative min-h-[calc(100svh-4rem)] bg-zinc-950 bg-cover bg-center bg-fixed text-white"
     style="background-image: linear-gradient(to bottom, rgba(0,0,0,.55), rgba(0,0,0,.8)), url('<?= h($mapBg) ?>');">
<div class="mx-auto flex w-full max-w-5xl flex-col gap-5 px-4 py-6 md:px-10 md:py-8">
    <div>
        <a href="<?= $this->Url->build(['action' => 'index']) ?>" class="text-sm text-zinc-400 hover:text-white"><i class="fa-solid fa-chevron-left mr-1"></i>Inter Games</a>
        <h1 class="mt-1 text-3xl font-extrabold"><?= h($map) ?></h1>
        <p class="mt-1 flex flex-wrap gap-x-3 text-sm text-zinc-400">
            <span class="rounded bg-amber-500/20 px-2 py-0.5 text-xs font-bold uppercase text-amber-200">Inter Games</span>
            <?php if (!empty($clanMatch)): ?>
                <a href="<?= $this->Url->build(['action' => 'clans']) ?>" class="rounded bg-amber-400 px-2 py-0.5 text-xs font-bold uppercase text-black hover:bg-amber-300" title="All clan matches">
                    <i class="fa-solid fa-shield-halved mr-1" aria-hidden="true"></i>Clan match: <?= h($clanMatch['CLA']) ?> vs <?= h($clanMatch['RVSF']) ?></a>
            <?php endif; ?>
            <span><?= h(strtoupper((string)$game['mode'])) ?> &middot; <?= h($game['team_size']) ?></span>
            <span><?= $afps ? 'from ActionFPS' : h($this->Layout->serverName($game['server_name'])) ?></span>
            <span><?= h(date('D, d M Y H:i', strtotime((string)$game['started_at']))) ?> UTC</span>
            <?php if (!$game['counted']): ?>
                <span class="text-amber-300">not counted: <?= h((string)$game['reason']) ?></span>
            <?php endif; ?>
        </p>
        <?php /* the final scoreboard was not seen (CompetitiveTracker::UNSEEN_NOTE): say so; a player of the game
                 may report a counted result, an admin decides (CompetitiveDisputes) */ ?>
        <?php if (!empty($game['note'])): ?>
            <div class="mt-3 flex max-w-3xl flex-col gap-2 rounded-lg border border-amber-300/40 bg-black/50 px-3.5 py-2.5 text-sm text-amber-100">
                <p><i class="fa-solid fa-triangle-exclamation mr-1.5 text-amber-300" aria-hidden="true"></i><?= h(ucfirst((string)$game['note'])) ?>.
                    A flag of the last seconds may be missing<?= $game['counted'] ? '; the game counts because the teams were 2 flags or more apart' : '' ?>.</p>
                <?php if ($dispute['mine']): ?>
                    <p class="text-zinc-300">You reported this result. An admin decides.</p>
                <?php elseif ($dispute['can']): ?>
                    <?= $this->Form->create(null, ['url' => ['action' => 'dispute', $game['id']], 'class' => 'flex flex-wrap items-center gap-2']) ?>
                        <label for="dispute-text" class="sr-only">What was the real result?</label>
                        <input type="text" name="text" id="dispute-text" maxlength="255" placeholder="What was the real result? (optional)"
                               class="min-w-0 flex-1 rounded border border-white/20 bg-black/60 px-2.5 py-1.5 text-sm text-white placeholder:text-zinc-400">
                        <button type="submit" class="rounded border border-amber-300/60 px-3 py-1.5 text-sm font-semibold text-amber-200 hover:bg-amber-500/20">Report this result as wrong</button>
                    <?= $this->Form->end() ?>
                <?php elseif ($dispute['count']): ?>
                    <p class="text-zinc-300">Reported by <?= $dispute['count'] ?> <?= $dispute['count'] === 1 ? 'player' : 'players' ?> of this game. An admin decides.</p>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <?php /* share: the link shows the match card as its preview */ ?>
        <div class="mt-4">
            <?= $this->element('comp_share', [
                'url' => $ogUrl,
                'card' => '/previews/competitive_game/' . $game['id'] . '?v=' . $ogVersion,
                'text' => sprintf('Inter Game on %s (%s): CLA %d : %d RVSF', $game['map'], $game['team_size'], $ogCard['score'][0], $ogCard['score'][1]),
                'file' => 'cubeladder-inter-game-' . $game['map'] . '.jpg',
                'label' => 'Share this game',
            ]) ?>
        </div>
    </div>

    <?php /* top fragger, most flags, best aim, biggest Elo gain, upset: as on the slider of /competitive */ ?>
    <?= $this->element('comp_game_facts', ['game' => $game, 'players' => $players]) ?>

    <div class="grid gap-4 md:grid-cols-2">
        <?php foreach (['CLA', 'RVSF'] as $team): $rows = array_values(array_filter($players, fn($p) => $p['team'] === $team)); $sc = $scores[$team] ?? []; ?>
            <section class="overflow-hidden rounded-xl border border-white/10 bg-black/50">
                <div class="flex items-center justify-between px-4 py-2 <?= $teamStyle[$team]['band'] ?>">
                    <span class="text-xl font-extrabold"><?= $team ?><?= $game['winner'] === $team ? ' <span class="ml-1 rounded bg-yellow-400/30 px-1.5 py-0.5 text-xs">wins</span>' : '' ?></span>
                    <span class="font-mono text-2xl font-extrabold"><?= (int)($sc[$flagMode ? 'flags' : 'frags'] ?? 0) ?></span>
                </div>
                <table class="w-full text-sm">
                    <thead class="text-[11px] uppercase tracking-wide text-zinc-400">
                    <tr>
                        <th class="px-3 py-1 text-left">Player</th>
                        <?php if ($flagMode): ?><th class="px-2 py-1 text-right">Flags</th><?php endif; ?>
                        <th class="px-2 py-1 text-right">Frags</th>
                        <th class="px-2 py-1 text-right">Deaths</th>
                        <?php if ($hasAcc): ?><th class="px-2 py-1 text-right" title="damage done out of the damage the shots could have done - sniper headshots and grenades that hit several players can push it over 100%">Dmg %</th><?php endif; ?>
                        <th class="px-2 py-1 text-right" title="individual rating of this game, 0.1 - 9.9 (5.0 = average): flags, damage, K/D, result, teamkills against the others in this game">Rtg</th>
                        <th class="px-2 py-1 text-right" title="Elo change in this game">Elo</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rows as $p): $delta = $p['rating_after'] !== null ? (float)$p['rating_after'] - (float)$p['rating_before'] : null; ?>
                        <tr class="border-t border-white/5 <?= $p['at_end'] ? '' : 'text-zinc-500' ?>">
                            <td class="px-3 py-1">
                                <?= $p['profile_url']
                                    ? '<a href="' . h($p['profile_url']) . '" class="hover:text-amber-300">' . h((string)($p['profile_name'] ?? $p['name'])) . ' ' . $this->Layout->flag($p['country']) . '</a>'
                                    : ($p['player_id']
                                    ? $this->Html->link(h((string)($p['profile_name'] ?? $p['name'])) . ' ' . $this->Layout->flag($p['country']), ['controller' => 'Players', 'action' => 'view', $p['player_id']], ['escape' => false, 'class' => 'hover:text-blue-300'])
                                    : h($p['name'])) ?>
                                <?php if (!$p['at_end']): ?><span class="text-[10px]" title="played <?= round((float)$p['share'] * 100) ?>% of the game">left</span><?php endif; ?>
                            </td>
                            <?php if ($flagMode): ?><td class="px-2 py-1 text-right font-mono"><?= (int)$p['flags'] ?></td><?php endif; ?>
                            <td class="px-2 py-1 text-right font-mono"><?= (int)$p['frags'] ?></td>
                            <td class="px-2 py-1 text-right font-mono text-zinc-400"><?= $afps ? '–' : (int)$p['deaths'] ?></td>
                            <?php if ($hasAcc): ?><td class="px-2 py-1 text-right font-mono text-zinc-300" title="<?= (int)$p['damage'] ?> of <?= (int)$p['shot_damage'] ?> damage"><?= (int)$p['shot_damage'] > 0 ? round((int)$p['damage'] / (int)$p['shot_damage'] * 100) . '%' : '–' ?></td><?php endif; ?>
                            <?php $ir = $p['ind_rating'] !== null ? (float)$p['ind_rating'] : null; ?>
                            <td class="px-2 py-1 text-right font-mono <?= $ir === null ? 'text-zinc-600' : ($ir >= 6 ? 'text-green-400' : ($ir >= 4 ? 'text-zinc-200' : 'text-red-400')) ?>"><?= $ir !== null ? number_format($ir, 1) : '–' ?></td>
                            <td class="px-2 py-1 text-right font-mono <?= $delta === null ? 'text-zinc-600' : ($delta >= 0 ? 'text-green-400' : 'text-red-400') ?>"
                                title="<?= $delta === null ? 'not rated (played under half of it, or the game was not counted)' : (int)round((float)$p['rating_before']) . ' → ' . (int)round((float)$p['rating_after']) ?>">
                                <?= $delta === null ? '–' : ($delta >= 0 ? '+' : '') . number_format($delta, 1) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </section>
        <?php endforeach; ?>
    </div>
    <?php // the Elo calculation of every rated player (CompetitiveRatings): before + K x (result - win chance) = after
    $rated = array_values(array_filter($players, fn($p) => $p['rating_after'] !== null && $p['expected'] !== null));
    usort($rated, fn($a, $b) => [$a['team'], -(float)$a['rating_before']] <=> [$b['team'], -(float)$b['rating_before']]); ?>
    <?php if ($rated): ?>
        <section class="overflow-hidden rounded-xl border border-white/10 bg-black/50">
            <div class="flex flex-wrap items-baseline justify-between gap-2 px-4 pt-3">
                <h2 class="text-lg font-bold"><i class="fa-solid fa-calculator mr-2 text-amber-300"></i>Elo calculation</h2>
                <a href="<?= $this->Url->build(['action' => 'index']) ?>#how" class="text-xs text-amber-300 hover:underline">how the Elo works</a>
            </div>
            <p class="px-4 pb-2 text-xs text-zinc-400">Team strength = average Elo of its rated players before the game.
                Win chance = 1 / (1 + 10<sup>(other &minus; own) / 400</sup>). Change = K &times; (result &minus; win chance).</p>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-[11px] uppercase tracking-wide text-zinc-400">
                    <tr>
                        <th class="px-3 py-1 text-left">Player</th>
                        <th class="px-2 py-1 text-right">Before</th>
                        <th class="px-2 py-1 text-right" title="average Elo of the player's team">Team</th>
                        <th class="px-2 py-1 text-right" title="average Elo of the other team">Other</th>
                        <th class="px-2 py-1 text-right">Win chance</th>
                        <th class="px-2 py-1 text-right" title="win 1, draw 0.5, loss 0">Result</th>
                        <th class="px-2 py-1 text-right" title="<?= (int)\App\Service\CompetitiveRatings::K_NEW ?> for the first <?= \App\Service\CompetitiveRatings::NEW_GAMES ?> games, then <?= (int)\App\Service\CompetitiveRatings::K ?>">K</th>
                        <th class="px-2 py-1 text-right">Change</th>
                        <th class="px-2 py-1 text-right">After</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rated as $p):
                        $res = $game['winner'] === null ? 0.5 : ($game['winner'] === $p['team'] ? 1 : 0);
                        $delta = (float)$p['rating_after'] - (float)$p['rating_before']; ?>
                        <tr class="border-t border-white/5">
                            <td class="px-3 py-1 <?= $teamStyle[$p['team']]['text'] ?>"><?= h((string)($p['player_id'] ? ($p['profile_name'] ?? $p['name']) : $p['name'])) ?></td>
                            <td class="px-2 py-1 text-right font-mono"><?= number_format((float)$p['rating_before'], 1, '.', '') ?></td>
                            <td class="px-2 py-1 text-right font-mono text-zinc-400"><?= number_format((float)$p['team_rating'], 1, '.', '') ?></td>
                            <td class="px-2 py-1 text-right font-mono text-zinc-400"><?= number_format((float)$p['opp_rating'], 1, '.', '') ?></td>
                            <td class="px-2 py-1 text-right font-mono"><?= number_format((float)$p['expected'] * 100, 1) ?>%</td>
                            <td class="px-2 py-1 text-right font-mono"><?= $res === 1 ? '1' : ($res === 0 ? '0' : '½') ?></td>
                            <td class="px-2 py-1 text-right font-mono text-zinc-400"><?= (int)$p['k_factor'] ?></td>
                            <td class="px-2 py-1 text-right font-mono <?= $delta >= 0 ? 'text-green-400' : 'text-red-400' ?>"
                                title="<?= (int)$p['k_factor'] ?> × (<?= $res ?> − <?= number_format((float)$p['expected'], 3) ?>)"><?= ($delta >= 0 ? '+' : '') . number_format($delta, 1) ?></td>
                            <td class="px-2 py-1 text-right font-mono font-bold text-amber-300"><?= number_format((float)$p['rating_after'], 1, '.', '') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>
    <p class="text-xs text-zinc-500"><?= $afps
        ? 'From actionfps.com, the clan scene\'s old ladder: flags and frags only.'
        : 'Seen by the live view every few seconds (these servers have no logs we get): no kills by weapon' . ($hasAcc ? '.' : ', and no damage rate - the server hides it in match mode.') ?></p>
</div>
</div>
