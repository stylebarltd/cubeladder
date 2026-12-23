<?php
/**
 * Admin: the competitive players and their names, similar names next to each
 * other. Tick the ones that are one person, pick who they are (one of them, or
 * a ladder profile) and merge (CompetitiveIdentity::merge). The eye button
 * takes a player off the public ranking or puts them back (comp_hidden). The
 * bin takes a player without a ladder profile whom nobody can identify out of
 * this list (comp_removed), nothing else; "show removed" lists them again.
 *
 * @var \App\View\AppView $this
 * @var array $players player_key => overview row
 * @var list<array> $disputes reported results waiting for a decision: game, reports (CompetitiveDisputes::pending)
 * @var string $tab
 */
$linked = count(array_filter($players, fn($p) => $p['profile']));
?>
<div class="relative min-h-[calc(100svh-4rem)] bg-zinc-950 text-white">
<div class="mx-auto flex w-full max-w-6xl flex-col gap-5 px-4 py-6 pb-28 md:px-10 md:py-8 md:pb-28">
    <?= $this->element('admin_nav') ?>
    <?php /* results without a final scoreboard that a player of the game reported (CompetitiveDisputes): the admin's word is final */ ?>
    <?php if (!empty($disputes)): ?>
        <section class="flex flex-col gap-3 rounded-xl border border-amber-300/40 bg-black/50 p-4">
            <h2 class="text-lg font-bold"><i class="fa-solid fa-triangle-exclamation mr-2 text-amber-300" aria-hidden="true"></i>Reported results (<?= count($disputes) ?>)</h2>
            <p class="max-w-3xl text-sm text-zinc-400">These games count although their final scoreboard was not seen, and a player of the game says the result is wrong.
                Keep the result, or take the game out: it then no longer counts and the Elo is recalculated. Either way the decision is final.</p>
            <?php foreach ($disputes as $d):
                $g = $d['game'];
                $sc = json_decode((string)($g['team_scores'] ?? ''), true) ?: []; ?>
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-white/10 pt-3 text-sm">
                    <div class="min-w-0">
                        <a href="<?= $this->Url->build(['controller' => 'Competitive', 'action' => 'game', $g['id']]) ?>" class="font-bold text-blue-300 hover:underline">
                            <?= h((string)($g['map'] ?? '?')) ?> &middot; <?= h((string)($g['team_size'] ?? '')) ?> &middot; CLA <?= (int)($sc['CLA']['flags'] ?? 0) ?> : <?= (int)($sc['RVSF']['flags'] ?? 0) ?> RVSF</a>
                        <span class="text-zinc-400"><?= h((string)($g['started_at'] ?? '')) ?> UTC</span>
                        <?php foreach ($d['reports'] as $r): ?>
                            <div class="text-zinc-300"><b><?= h((string)($r['name'] ?? 'a player')) ?></b>: <?= $r['text'] !== null ? h((string)$r['text']) : '<span class="text-zinc-500">no comment</span>' ?></div>
                        <?php endforeach; ?>
                    </div>
                    <?= $this->Form->create(null, ['class' => 'flex gap-2']) ?>
                        <button type="submit" name="dispute_keep" value="<?= h((string)$g['id']) ?>" class="rounded border border-white/20 px-3 py-1.5 font-semibold hover:bg-white/10">Keep the result</button>
                        <button type="submit" name="dispute_uncount" value="<?= h((string)$g['id']) ?>" class="rounded border border-red-400/60 px-3 py-1.5 font-semibold text-red-300 hover:bg-red-500/20"
                                onclick="return confirm('Take this game out? It no longer counts and the Elo is recalculated.')">Do not count the game</button>
                    <?= $this->Form->end() ?>
                </div>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
    <p class="max-w-3xl text-sm text-zinc-400">
        <?= count($players) ?> competitive players, <?= $linked ?> of them linked to a ladder profile. Similar names stand together.
        Tick the ones that are the same person, choose with <i class="fa-regular fa-circle-dot"></i> which one they are, or enter their ladder profile,
        and merge. Merged into a ladder profile, all their names become aliases of that profile. The Elo is recalculated right away.
        <i class="fa-solid fa-eye-slash"></i> takes a player off the public ranking: their games still count, they stay in the game lists
        and everybody's Elo stays the same.
        <i class="fa-solid fa-trash"></i> takes a player nobody can identify (only without a ladder profile) out of this list.
        Nothing else changes: their games, Elo and place on the ranking stay.
    </p>

    <div class="flex flex-wrap items-center gap-3 text-sm">
        <input type="search" id="filter" placeholder="Filter names…" autocomplete="off"
               class="w-64 rounded-lg border border-white/15 bg-black/60 px-3 py-1.5 text-white placeholder-zinc-500 focus:border-white/40 focus:outline-none">
        <label class="flex items-center gap-1.5 text-zinc-300"><input type="checkbox" id="unlinked"> only without a ladder profile</label>
        <label class="flex items-center gap-1.5 text-zinc-300"><input type="checkbox" id="onlyhidden"> only hidden (<?= count(array_filter($players, fn($p) => $p['hidden'])) ?>)</label>
        <label class="flex items-center gap-1.5 text-zinc-300"><input type="checkbox" id="showremoved"> show removed (<?= count(array_filter($players, fn($p) => $p['removed'])) ?>)</label>
        <span id="shown" class="text-xs text-zinc-500"></span>
    </div>

    <?= $this->Form->create(null, ['id' => 'merge-form']) ?>
    <input type="hidden" name="hide_note" value="">
    <div class="overflow-x-auto rounded-xl border border-white/10 bg-black/50">
        <table class="w-full text-sm">
            <thead class="text-[11px] uppercase tracking-wide text-zinc-400">
            <tr>
                <th class="w-8 px-2 py-2"></th>
                <th class="w-8 px-2 py-2" title="Merge into this one">is</th>
                <th class="px-2 py-2 text-left">Name</th>
                <th class="px-2 py-2 text-left">Also seen as</th>
                <th class="px-2 py-2 text-right">Games</th>
                <th class="px-2 py-2 text-right">Elo</th>
                <th class="px-2 py-2 text-left">Ladder profile</th>
                <th class="px-2 py-2 text-right" title="Networks (/24) seen in live games">Nets</th>
                <th class="px-2 py-2 text-right" title="On the public ranking?">Ranking</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($players as $key => $p): $others = array_values(array_diff($p['names'], [$p['name']])); ?>
                <tr class="js-row border-t border-white/5 hover:bg-white/5"
                    data-search="<?= h(mb_strtolower(implode(' ', $p['names']) . ' ' . $p['name'] . ' ' . ($p['profile']['name'] ?? ''))) ?>"
                    data-linked="<?= $p['profile'] ? 1 : 0 ?>" data-games="<?= (int)$p['games'] ?>" data-hidden="<?= $p['hidden'] ? 1 : 0 ?>" data-removed="<?= $p['removed'] ? 1 : 0 ?>">
                    <td class="px-2 py-1 text-center"><input type="checkbox" name="keys[]" value="<?= h($key) ?>" class="js-pick h-4 w-4 accent-amber-400"></td>
                    <td class="px-2 py-1 text-center"><input type="radio" name="into" value="<?= h($key) ?>" class="js-into h-4 w-4 accent-amber-400" disabled></td>
                    <td class="px-2 py-1 font-semibold<?= $p['hidden'] ? ' text-zinc-500 line-through' : ($p['removed'] ? ' text-zinc-500' : '') ?>"><?= h($p['name']) ?></td>
                    <td class="max-w-xs truncate px-2 py-1 text-xs text-zinc-400" title="<?= h(implode(', ', $others)) ?>"><?= h(implode(', ', $others)) ?></td>
                    <td class="px-2 py-1 text-right font-mono"><?= (int)$p['games'] ?></td>
                    <td class="px-2 py-1 text-right font-mono text-amber-300"><?= $p['rating'] !== null ? (int)round($p['rating']) : '<span class="text-zinc-600">–</span>' ?></td>
                    <td class="px-2 py-1">
                        <?= $p['profile']
                            ? $this->Html->link(h($p['profile']['name']) . ' ' . $this->Layout->flag($p['profile']['country']), ['controller' => 'Players', 'action' => 'view', $p['profile']['id']], ['escape' => false, 'class' => 'text-sky-300 hover:underline', 'target' => '_blank'])
                            : '<span class="text-zinc-600">–</span>' ?>
                    </td>
                    <td class="px-2 py-1 text-right font-mono text-zinc-400"><?= $p['nets'] ?: '' ?></td>
                    <td class="whitespace-nowrap px-2 py-1 text-right">
                        <?php if ($p['removed']): ?>
                            <button type="button" data-mode="restore" data-key="<?= h($key) ?>" data-name="<?= h($p['name']) ?>" title="Removed from this list. Put back"
                                    class="js-hide rounded border border-red-500/40 bg-red-500/10 px-2 py-0.5 text-xs text-red-300 hover:bg-red-500/20"><i class="fa-solid fa-trash-arrow-up mr-1"></i>removed</button>
                        <?php elseif (!$p['profile']): ?>
                            <button type="button" data-mode="remove" data-key="<?= h($key) ?>" data-name="<?= h($p['name']) ?>" title="Remove from this list: nobody can tell who this is"
                                    class="js-hide rounded border border-white/10 px-2 py-0.5 text-xs text-zinc-500 hover:border-red-500/50 hover:text-red-300"><i class="fa-solid fa-trash"></i></button>
                        <?php endif; ?>
                        <?php if ($p['hidden']): ?>
                            <button type="button" data-mode="unhide" data-key="<?= h($key) ?>" data-name="<?= h($p['name']) ?>" title="Hidden<?= $p['hidden_note'] ? ': ' . h($p['hidden_note']) : '' ?>. Put back on the ranking"
                                    class="js-hide rounded border border-red-500/40 bg-red-500/10 px-2 py-0.5 text-xs text-red-300 hover:bg-red-500/20"><i class="fa-solid fa-eye-slash mr-1"></i>hidden</button>
                        <?php else: ?>
                            <button type="button" data-mode="hide" data-key="<?= h($key) ?>" data-name="<?= h($p['name']) ?>" title="Take off the public ranking"
                                    class="js-hide rounded border border-white/10 px-2 py-0.5 text-xs text-zinc-500 hover:border-white/30 hover:text-white"><i class="fa-solid fa-eye"></i></button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="fixed inset-x-0 bottom-0 z-30 border-t border-white/15 bg-zinc-900/95 backdrop-blur">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center gap-3 px-4 py-3 text-sm md:px-10">
            <span id="picked" class="text-zinc-300">Nothing ticked</span>
            <label class="flex items-center gap-2 text-zinc-400">or ladder profile
                <input type="text" name="profile" placeholder="name or id" autocomplete="off"
                       class="w-48 rounded-lg border border-white/15 bg-black/60 px-2 py-1 text-white placeholder-zinc-600 focus:outline-none">
            </label>
            <button type="submit" id="merge" disabled
                    class="ml-auto rounded-lg bg-amber-500 px-4 py-1.5 font-bold text-black transition hover:bg-amber-400 disabled:cursor-not-allowed disabled:opacity-40">
                <i class="fa-solid fa-code-merge mr-1"></i>Merge
            </button>
        </div>
    </div>
    <?= $this->Form->end() ?>
</div>
</div>
<script>
(() => {
    const rows = [...document.querySelectorAll('.js-row')];
    const filter = document.getElementById('filter');
    const unlinked = document.getElementById('unlinked');
    const onlyHidden = document.getElementById('onlyhidden');
    const showRemoved = document.getElementById('showremoved');
    const form = document.getElementById('merge-form');
    const profile = form.querySelector('[name=profile]');
    const button = document.getElementById('merge');
    const picked = document.getElementById('picked');

    const applyFilter = () => {
        const q = filter.value.trim().toLowerCase();
        let n = 0;
        rows.forEach(r => {
            const show = (!q || r.dataset.search.includes(q)) && (!unlinked.checked || r.dataset.linked === '0')
                && (!onlyHidden.checked || r.dataset.hidden === '1')
                && (showRemoved.checked || r.dataset.removed === '0')
                || r.querySelector('.js-pick').checked; // ticked ones stay visible
            r.hidden = !show;
            n += show;
        });
        document.getElementById('shown').textContent = `${n} shown`;
    };

    const update = () => {
        const ticked = rows.filter(r => r.querySelector('.js-pick').checked);
        rows.forEach(r => {
            const radio = r.querySelector('.js-into');
            radio.disabled = !r.querySelector('.js-pick').checked;
            if (radio.disabled) radio.checked = false;
        });
        // default: the linked one, else the one with the most games
        if (ticked.length) {
            const best = ticked.find(r => r.dataset.linked === '1')
                || ticked.reduce((a, b) => +b.dataset.games > +a.dataset.games ? b : a);
            best.querySelector('.js-into').checked = true;
        }
        const hasProfile = profile.value.trim() !== '';
        const into = ticked.find(r => r.querySelector('.js-into').checked);
        picked.innerHTML = !ticked.length ? 'Nothing ticked'
            : `<b>${ticked.length}</b> ticked → ` + (hasProfile ? 'ladder profile <b></b>' : `<b></b>`);
        if (ticked.length) picked.querySelector('b:last-child').textContent = hasProfile ? profile.value.trim() : into.cells[2].textContent;
        button.disabled = !(ticked.length >= 2 || (ticked.length === 1 && hasProfile));
    };

    filter.addEventListener('input', applyFilter);
    unlinked.addEventListener('change', applyFilter);
    onlyHidden.addEventListener('change', applyFilter);
    showRemoved.addEventListener('change', applyFilter);
    form.addEventListener('change', e => { if (e.target.classList.contains('js-pick')) rows.forEach(r => r.querySelector('.js-into').checked = false); update(); });
    profile.addEventListener('input', update);
    form.addEventListener('submit', e => {
        if (!confirm(picked.textContent + '\nMerge them?')) e.preventDefault();
    });
    // the eye: off the ranking (with a note for the other admins) or back on it. Plain buttons, so Enter in
    // the form never triggers one; the key goes in a field of its own and the form is sent without the merge check
    form.addEventListener('click', e => {
        const b = e.target.closest('.js-hide');
        if (!b) return;
        if (b.dataset.mode === 'remove') {
            if (!confirm(`Remove ${b.dataset.name} from this list?\nTheir games, Elo and ranking stay as they are.`)) return;
        } else if (b.dataset.mode === 'restore') {
            if (!confirm(`Put ${b.dataset.name} back in this list?`)) return;
        } else if (b.dataset.mode === 'unhide') {
            if (!confirm(`Put ${b.dataset.name} back on the ranking?`)) return;
        } else {
            const note = prompt(`Take ${b.dataset.name} off the competitive ranking?\nTheir games still count and show. Note (why):`, '');
            if (note === null) return;
            form.querySelector('[name=hide_note]').value = note;
        }
        const field = document.createElement('input');
        field.type = 'hidden'; field.name = b.dataset.mode; field.value = b.dataset.key;
        form.appendChild(field);
        form.submit();
    });
    applyFilter();
})();
</script>
