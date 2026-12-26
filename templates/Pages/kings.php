<?php
/**
 * The Three Kings (/kings): the 2026 Christmas film, with its own link preview
 * (poster, title, and the video itself for apps that play it in the card).
 * A bare .mp4 link has no preview in Telegram or Discord; this page is what to share.
 *
 * Files (webroot/video/, not in git, upload with the deploy):
 *   kings.mp4  web version, 1080p, starts quickly
 *   kings.jpg  poster frame, 1280x720
 * The film is made in ~/Development/cubeladder-film (shot_kings.mjs).
 *
 * @var \App\View\AppView $this
 */
use Cake\Core\Configure;

$site = rtrim((string)(Configure::read('Ladder.discord.site') ?: 'https://cubeladder.ovh'), '/');
$title = 'The Three Kings · a cubeLadder Christmas tale';
$text = 'Three kings, one star and a company of seventeen cross the desert, the mines and the mountains, past every cheater AssaultCube has known. Merry Christmas, cubers.';
$file = WWW_ROOT . 'video' . DS . 'kings.mp4';
$v = is_file($file) ? filemtime($file) : 1;

$this->assign('title', $title);
$this->start('meta'); ?>
    <meta property="og:type" content="video.other">
    <meta property="og:site_name" content="cubeLadder">
    <meta property="og:title" content="<?= h($title) ?>">
    <meta property="og:description" content="<?= h($text) ?>">
    <meta property="og:url" content="<?= h($site . '/kings') ?>">
    <meta property="og:image" content="<?= h($site . '/video/kings.jpg?v=' . $v) ?>">
    <meta property="og:image:width" content="1280">
    <meta property="og:image:height" content="720">
    <meta property="og:video" content="<?= h($site . '/video/kings.mp4?v=' . $v) ?>">
    <meta property="og:video:secure_url" content="<?= h($site . '/video/kings.mp4?v=' . $v) ?>">
    <meta property="og:video:type" content="video/mp4">
    <meta property="og:video:width" content="1920">
    <meta property="og:video:height" content="1080">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="description" content="<?= h($text) ?>">
<?php $this->end(); ?>
<div class="mx-auto w-full max-w-5xl px-4 py-8 md:px-8 text-zinc-200">
    <div class="rounded-xl border border-white/15 bg-black/70 p-4 md:p-8 backdrop-blur-[2px]">
        <div class="mb-1 text-xs font-bold uppercase tracking-[0.3em] text-amber-300">Christmas 2026</div>
        <h1 class="text-3xl md:text-4xl font-extrabold text-white">The Three Kings</h1>
        <p class="mt-1 text-zinc-400">a cubeLadder Christmas tale</p>

        <div class="mt-5 overflow-hidden rounded-lg border border-white/10 bg-black aspect-video">
            <video class="h-full w-full" src="/video/kings.mp4?v=<?= $v ?>" poster="/video/kings.jpg?v=<?= $v ?>"
                   controls playsinline preload="metadata" aria-label="The Three Kings, a cubeLadder Christmas tale"></video>
        </div>

        <p class="mt-5 leading-relaxed"><?= h($text) ?></p>
        <p class="mt-3 text-sm text-zinc-400">
            Every player in it is a real cubeLadder player; the cheaters are not.
            Music: We Three Kings (J. H. Hopkins Jr., 1857), played in code. Player models and sounds: AssaultCube.
        </p>
        <p class="mt-5">
            <a href="/players" class="inline-block rounded-lg bg-amber-500 px-4 py-2 font-bold text-black hover:bg-amber-400">Come and join cubeLadder</a>
        </p>
    </div>
</div>
