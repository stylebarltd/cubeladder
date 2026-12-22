<?php
/**
 * Share menu of the Inter Games (the ladder, a game): the card the link
 * shows as its preview (CompetitiveCardImage), then where to send it -
 * the phone's share sheet with the picture, copy link (Discord shows the
 * card), WhatsApp, Telegram, X, Facebook, Reddit - and downloading the card.
 * Like player_card_share, but filled when it opens from its data-
 * attributes, so one menu can follow the slider's current game.
 *
 * @var \App\View\AppView $this
 * @var string $url the address to share
 * @var string $card the card picture (/previews/competitive...)
 * @var string $text share text
 * @var string $file download file name
 * @var string $label the button ("Share", "Share this game")
 * @var string $id element id (optional)
 * @var string $align 'left' (default) or 'right': the side the menu hangs on
 */
$item = 'flex w-full items-center gap-3 rounded-md px-3 py-2 text-left text-sm text-zinc-200 hover:bg-white/10';
$links = ['whatsapp' => 'WhatsApp', 'telegram' => 'Telegram', 'x-twitter' => 'X', 'facebook' => 'Facebook', 'reddit' => 'Reddit'];
?>
<details class="comp-share relative inline-block"<?= !empty($id) ? ' id="' . h($id) . '"' : '' ?>
         data-url="<?= h($url) ?>" data-card="<?= h($card) ?>" data-text="<?= h($text) ?>" data-file="<?= h($file) ?>">
    <summary class="list-none cursor-pointer select-none rounded-lg border border-emerald-400/50 bg-black/40 px-4 py-2 text-sm font-semibold text-emerald-300 hover:bg-emerald-500/20 transition [&::-webkit-details-marker]:hidden">
        <i class="fa-solid fa-share-nodes mr-1"></i> <?= h($label ?? 'Share') ?>
    </summary>
    <div class="absolute <?= ($align ?? 'left') === 'right' ? 'right-0' : 'left-0' ?> z-30 mt-2 w-72 max-w-[calc(100vw-2rem)] rounded-xl border border-white/15 bg-zinc-950 p-2 shadow-2xl">
        <a data-share="card" href="<?= h($card) ?>" target="_blank" rel="noopener" class="mb-2 block overflow-hidden rounded-lg ring-1 ring-white/10">
            <img alt="The card your link shows" class="block w-full" width="1200" height="630">
        </a>
        <button type="button" data-share="native" class="<?= $item ?> hidden"><i class="fa-solid fa-share-from-square w-5 text-center"></i>Share&hellip;</button>
        <button type="button" data-share="copy" class="<?= $item ?>"><i class="fa-solid fa-link w-5 text-center"></i><span>Copy link <span class="text-zinc-400">(Discord shows the card)</span></span></button>
        <?php foreach ($links as $key => $name): ?>
            <a data-share="<?= $key ?>" href="#" target="_blank" rel="noopener" class="<?= $item ?>"><i class="fa-brands fa-<?= $key ?> w-5 text-center"></i><?= $name ?></a>
        <?php endforeach; ?>
        <a data-share="download" href="<?= h($card) ?>" class="<?= $item ?>"><i class="fa-solid fa-download w-5 text-center"></i>Download card</a>
    </div>
</details>
<script>
(() => {
    const box = document.currentScript.previousElementSibling;
    const q = (name) => box.querySelector('[data-share="' + name + '"]');
    const native = q('native'), copy = q('copy');
    if (navigator.share) {
        native.classList.remove('hidden');
    }
    // the links and the picture of what the menu shares right now
    box.addEventListener('toggle', () => {
        if (!box.open) return;
        const { url, card, text, file } = box.dataset;
        const u = encodeURIComponent(url), t = encodeURIComponent(text);
        q('card').href = card;
        q('card').querySelector('img').src = card;
        q('whatsapp').href = 'https://wa.me/?text=' + encodeURIComponent(text + ' ' + url);
        q('telegram').href = 'https://t.me/share/url?url=' + u + '&text=' + t;
        q('x-twitter').href = 'https://x.com/intent/post?url=' + u + '&text=' + t;
        q('facebook').href = 'https://www.facebook.com/sharer/sharer.php?u=' + u;
        q('reddit').href = 'https://www.reddit.com/submit?url=' + u + '&title=' + t;
        q('download').href = card;
        q('download').setAttribute('download', file);
    });
    native.addEventListener('click', async () => {
        const { url, card, text, file } = box.dataset;
        const data = { title: document.title, text, url };
        try {
            // with the card picture where the browser can share files (phones)
            const blob = await (await fetch(card)).blob();
            const img = new File([blob], file, { type: blob.type || 'image/jpeg' });
            if (navigator.canShare && navigator.canShare({ files: [img] })) {
                data.files = [img];
            }
        } catch (e) {}
        try {
            await navigator.share(data);
            box.open = false;
        } catch (e) {}
    });
    copy.addEventListener('click', async () => {
        const url = box.dataset.url;
        try {
            await navigator.clipboard.writeText(url);
        } catch (e) {
            const tmp = Object.assign(document.createElement('textarea'), { value: url });
            document.body.append(tmp);
            tmp.select();
            document.execCommand('copy');
            tmp.remove();
        }
        const label = copy.innerHTML;
        copy.innerHTML = '<i class="fa-solid fa-check w-5 text-center text-emerald-400"></i>Link copied';
        setTimeout(() => { copy.innerHTML = label; }, 1800);
    });
    // close when clicking elsewhere
    document.addEventListener('click', (e) => {
        if (box.open && !box.contains(e.target)) {
            box.open = false;
        }
    });
})();
</script>
