<?php
/**
 * About: rules, points, credits and the changelog on the bullet artwork.
 *
 * @var \App\View\AppView $this
 * @var array $changelog config/changelog.php, newest first
 */
$check = '<span class="text-green-400">✔</span>';
$rules = [
    'Games must have <b>at least 4 players</b> and be <b>finished</b> to count: 4 at the start, or 4 playing for at least half of the game when they join after it started.',
    'Players are recognised by their <b>AssaultCube login (pubkey)</b> &ndash; name changes keep your stats. The default name <b>unarmed</b> is not tracked.',
    'Joining a game for <b>less than 3 minutes</b> does not count as a game played. Your kills and points still count.',
    'Games with <b>inaccurate data</b> do not count anywhere &ndash; they are marked &ldquo;not counted&rdquo;: flags scored against an empty team after everyone left, or team games where a team had <b>one player or none for half of the game</b>.',
    '<b>All Time Ranking</b>: points of the last 12 months, from <b>5,000 points</b> on (<b>1,000</b> when filtered by continent or country).',
    '<b>Inactive players</b>: no game in the last <b>' . \App\Utility\Activity::ACTIVE_DAYS . ' days</b> &ndash; out of the rankings and the CTF rating until the next game. Hall of Fame records stay, marked inactive.',
    '<b>the last 100</b>: ranking over the last 100 games played on our servers.',
    '<b>Hall of Fame</b>: best single game per category since <b>' . date('M Y', strtotime(\App\Controller\PlayersController::HOF_SINCE)) . '</b>, in games of <b>up to ' . \App\Controller\PlayersController::HOF_MAX_MINUTES . ' minutes</b> (the normal length &ndash; longer games count for everything else), plus the best round in the <a href="/play" class="text-blue-300 hover:underline">aim trainer</a>.',
    '<b>Weekly achievements</b> are awarded every <b>Sunday</b> &ndash; the week\'s best aim trainer round is one of them.',
    '<b>Damage rate</b> (dmg %, called accuracy until Dec 2026) is the game server&rsquo;s own number: <b>damage done out of the damage your shots could have done</b>, not hits out of shots &ndash; the servers don&rsquo;t tell us shots. A sniper headshot does three times the damage of the shot and a grenade can hit several players, so it can go <b>over 100%</b>. Measured by the live view since Oct 2026.',
    'Teams, minutes played and final scores come from the server logs, the live view straight from the game servers (every 5 seconds).',
];
?>
<!-- About on the bullet artwork -->
<div class="relative min-h-[calc(100svh-4rem)] bg-zinc-900 bg-cover bg-center bg-fixed text-white"
     style="background-image: linear-gradient(to bottom, rgba(0,0,0,.55), rgba(0,0,0,1) 35%, rgba(0,0,0,.85)), url('/img/bullet.jpg');">
<div class="mx-auto w-full max-w-7xl px-4 py-6 md:px-16 md:py-10">

    <h1 class="mb-8 text-3xl md:text-5xl font-extrabold tracking-wide drop-shadow-lg">
        about <span class="text-blue-500">cube</span>Ladder
    </h1>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        <!-- Rules & info -->
        <section class="rounded-xl border border-white/15 bg-black/60 p-6 backdrop-blur-[2px] lg:col-span-2">
            <h2 class="mb-4 text-lg font-bold"><i class="fa-solid fa-scale-balanced mr-2 text-blue-400"></i>Rules &amp; Info</h2>
            <ul class="space-y-2 text-sm text-zinc-200">
                <?php foreach ($rules as $rule): ?>
                    <li class="flex gap-2"><?= $check ?><span><?= $rule ?></span></li>
                <?php endforeach; ?>
                <li class="flex gap-2">
                    <span class="text-yellow-400">⚠</span>
                    <span>Don&rsquo;t want to be tracked? Open your player page &rarr; <b>Edit profile</b> &rarr; <b>Don&rsquo;t track me</b>
                        (from the connection you play from), or
                        <?= $this->Html->link('write us a message', ['controller' => 'Messages', 'action' => 'sendToAdmin'], ['class' => 'underline hover:text-blue-300']) ?>.</span>
                </li>
                <li class="flex gap-2">
                    <span class="text-blue-400">?</span>
                    <span>Questions or ideas? <?= $this->Html->link('Write us a message', ['controller' => 'Messages', 'action' => 'sendToAdmin'], ['class' => 'underline hover:text-blue-300']) ?>
                        or join our <a href="https://discord.gg/tVX7FKCtK3" target="_blank" rel="noopener" class="underline hover:text-blue-300">Discord</a>.</span>
                </li>
                <li class="flex gap-2">
                    <span class="text-pink-400">♥</span>
                    <span>The world would be better if we were all
                        <a href="https://zz.ketar.eu/in-loving-memory-of-elias-armed/" class="underline italic hover:text-blue-300" target="_blank" rel="noopener">Armed</a>.</span>
                </li>
            </ul>
        </section>

        <!-- Player map -->
        <a href="/players/map" class="group flex flex-col rounded-xl border border-white/15 bg-black/60 p-6 backdrop-blur-[2px] hover:border-white/30 transition">
            <h2 class="mb-3 text-lg font-bold"><i class="fa-solid fa-earth-europe mr-2 text-green-400"></i>Player map</h2>
            <p class="text-sm text-zinc-300">Where in the world cubeLadder players come from &ndash; every country on one map.</p>
            <div class="flex flex-1 items-center justify-center py-6">
                <i class="fa-solid fa-earth-europe text-8xl text-white/15 group-hover:text-green-400/40 transition"></i>
            </div>
            <span class="mt-4 self-start rounded-lg bg-blue-600/80 px-4 py-2 text-sm font-semibold group-hover:bg-blue-700 transition">Open the map &rarr;</span>
        </a>

        <!-- Points -->
        <section class="rounded-xl border border-white/15 bg-black/60 p-6 backdrop-blur-[2px] lg:col-span-2 overflow-x-auto">
            <h2 class="mb-4 text-lg font-bold"><i class="fa-solid fa-calculator mr-2 text-yellow-300"></i>Points</h2>
            <table class="min-w-full text-sm text-white">
            <thead class="border-b border-white/10 text-zinc-400">
            <tr>
                <th class="px-3 py-2 text-left">Event</th>
                <th class="px-3 py-2 text-center">Points</th>
                <th class="px-3 py-2 text-left">Description</th>
            </tr>
            </thead>
            <tbody class="divide-y divide-white/10">
            <!-- Standard kills -->
            <tr class="bg-white/5">
                <td class="px-3 py-2 font-mono"><span class="flex items-center gap-2"><i class="fa-solid fa-crosshairs text-zinc-300 w-5 shrink-0 text-center"></i>kills</span></td>
                <td class="px-3 py-2 text-center font-bold text-green-400">+1</td>
                <td class="px-3 py-2">Any kill</td>
            </tr>

            <!-- Weapon kills -->
            <tr>
                <td class="px-3 py-2 font-mono"><span class="flex items-center gap-2"><img src="/img/weapons/pistol.svg" alt="" class="h-5 w-5 shrink-0" title="pistol">busted</span></td>
                <td class="px-3 py-2 text-center font-bold text-green-400">+1</td>
                <td class="px-3 py-2">Pistol kill</td>
            </tr>
            <tr>
                <td class="px-3 py-2 font-mono"><span class="flex items-center gap-2"><img src="/img/weapons/rifle.svg" alt="" class="h-5 w-5 shrink-0" title="rifle">shredded</span></td>
                <td class="px-3 py-2 text-center font-bold text-green-400">+1</td>
                <td class="px-3 py-2">Rifle kill</td>
            </tr>
            <tr>
                <td class="px-3 py-2 font-mono"><span class="flex items-center gap-2"><img src="/img/weapons/smg.svg" alt="" class="h-5 w-5 shrink-0" title="smg">sprayed</span></td>
                <td class="px-3 py-2 text-center font-bold text-green-400">+1</td>
                <td class="px-3 py-2">SMG kill</td>
            </tr>
            <tr>
                <td class="px-3 py-2 font-mono"><span class="flex items-center gap-2"><img src="/img/weapons/sniper.svg" alt="" class="h-5 w-5 shrink-0" title="sniper">punctured</span></td>
                <td class="px-3 py-2 text-center font-bold text-green-400">+1</td>
                <td class="px-3 py-2">Sniper kill</td>
            </tr>
            <tr>
                <td class="px-3 py-2 font-mono"><span class="flex items-center gap-2"><img src="/img/weapons/shotgun.svg" alt="" class="h-5 w-5 shrink-0" title="shotgun">splattered</span></td>
                <td class="px-3 py-2 text-center font-bold text-green-400">+1</td>
                <td class="px-3 py-2">Shotgun kill</td>
            </tr>
            <tr>
                <td class="px-3 py-2 font-mono"><span class="flex items-center gap-2"><img src="/img/weapons/shotgun.svg" alt="" class="h-5 w-5 shrink-0" title="shotgun">peppered</span></td>
                <td class="px-3 py-2 text-center font-bold text-green-400">+1</td>
                <td class="px-3 py-2">Shotgun kill</td>
            </tr>
            <tr>
                <td class="px-3 py-2 font-mono"><span class="flex items-center gap-2"><img src="/img/weapons/carabine.svg" alt="" class="h-5 w-5 shrink-0" title="carabine">picked_off</span></td>
                <td class="px-3 py-2 text-center font-bold text-green-400">+1</td>
                <td class="px-3 py-2">Carbine kill</td>
            </tr>

            <!-- Skill kills -->
            <tr class="bg-white/5">
                <td class="px-3 py-2 font-mono"><span class="flex items-center gap-2"><img src="/img/weapons/sniper.svg" alt="" class="h-5 w-5 shrink-0" title="sniper">headshot</span></td>
                <td class="px-3 py-2 text-center font-bold text-blue-400">+2</td>
                <td class="px-3 py-2">Precision headshot</td>
            </tr>
            <tr>
                <td class="px-3 py-2 font-mono"><span class="flex items-center gap-2"><img src="/img/weapons/knife.svg" alt="" class="h-5 w-5 shrink-0" title="knife">slashed</span></td>
                <td class="px-3 py-2 text-center font-bold text-blue-400">+2</td>
                <td class="px-3 py-2">Knife kill</td>
            </tr>
            <tr>
                <td class="px-3 py-2 font-mono"><span class="flex items-center gap-2"><img src="/img/weapons/grenade.svg" alt="" class="h-5 w-5 shrink-0" title="grenade">gibbed</span></td>
                <td class="px-3 py-2 text-center font-bold text-blue-400">+2</td>
                <td class="px-3 py-2">Grenade kill</td>
            </tr>

            <!-- Objective play -->
            <tr class="bg-white/5">
                <td class="px-3 py-2 font-mono"><span class="flex items-center gap-2"><i class="fa-solid fa-flag text-orange-300 w-5 shrink-0 text-center"></i>stole_the_flag</span></td>
                <td class="px-3 py-2 text-center font-bold text-emerald-400">+2</td>
                <td class="px-3 py-2">Flag stolen</td>
            </tr>
            <tr>
                <td class="px-3 py-2 font-mono"><span class="flex items-center gap-2"><i class="fa-solid fa-rotate-left text-blue-300 w-5 shrink-0 text-center"></i>returned_the_flag</span></td>
                <td class="px-3 py-2 text-center font-bold text-emerald-400">+2</td>
                <td class="px-3 py-2">Flag returned</td>
            </tr>
            <tr>
                <td class="px-3 py-2 font-mono"><span class="flex items-center gap-2"><i class="fa-solid fa-crosshairs text-blue-300 w-5 shrink-0 text-center"></i>failed_to_score</span></td>
                <td class="px-3 py-2 text-center font-bold text-emerald-400">+1</td>
                <td class="px-3 py-2">Hunt the flag: you got the flag carrier, but your team didn't have their flag on a player</td>
            </tr>
            <tr>
                <td class="px-3 py-2 font-mono"><span class="flex items-center gap-2"><i class="fa-solid fa-flag-checkered text-green-400 w-5 shrink-0 text-center"></i>scored_with_the_flag</span></td>
                <td class="px-3 py-2 text-center font-bold text-yellow-400">+5</td>
                <td class="px-3 py-2">Flag captured (hunt the flag: flag hunted; keep the flag: every 15 seconds you carry it)</td>
            </tr>
            <tr>
                <td class="px-3 py-2 font-mono"><span class="flex items-center gap-2"><i class="fa-solid fa-flag text-zinc-500 w-5 shrink-0 text-center"></i>lost_the_flag</span></td>
                <td class="px-3 py-2 text-center font-bold text-red-400">-1</td>
                <td class="px-3 py-2">Flag lost</td>
            </tr>

            <!-- Placement bonus (bin/cake PlacementBonus) -->
            <tr class="bg-white/5">
                <td class="px-3 py-2 font-mono"><span class="flex items-center gap-2"><i class="fa-solid fa-trophy text-yellow-300 w-5 shrink-0 text-center"></i>1st place</span></td>
                <td class="px-3 py-2 text-center font-bold text-amber-300">+20</td>
                <td class="px-3 py-2" rowspan="3">Free-for-all games (DM, OSOK, LSS, KTF, PF, survivor): the top 3 by points.
                    Equal points share the higher place; 1st and 2nd need 4+ players, 3rd 5+.</td>
            </tr>
            <tr>
                <td class="px-3 py-2 font-mono"><span class="flex items-center gap-2"><i class="fa-solid fa-medal text-zinc-300 w-5 shrink-0 text-center"></i>2nd place</span></td>
                <td class="px-3 py-2 text-center font-bold text-amber-300">+15</td>
            </tr>
            <tr>
                <td class="px-3 py-2 font-mono"><span class="flex items-center gap-2"><i class="fa-solid fa-medal text-amber-600 w-5 shrink-0 text-center"></i>3rd place</span></td>
                <td class="px-3 py-2 text-center font-bold text-amber-300">+10</td>
            </tr>

            <!-- Penalties -->
            <tr class="bg-white/5">
                <td class="px-3 py-2 font-mono"><span class="flex items-center gap-2"><i class="fa-solid fa-user-slash text-red-400 w-5 shrink-0 text-center"></i>teamkills</span></td>
                <td class="px-3 py-2 text-center font-bold text-red-400">-1</td>
                <td class="px-3 py-2">Team kill penalty</td>
            </tr>
            <tr>
                <td class="px-3 py-2 font-mono"><span class="flex items-center gap-2"><i class="fa-solid fa-skull text-red-400 w-5 shrink-0 text-center"></i>suicided</span></td>
                <td class="px-3 py-2 text-center font-bold text-red-400">-1</td>
                <td class="px-3 py-2">Suicide</td>
            </tr>
            </tbody>
        </table>
        </section>

        <div class="flex flex-col gap-6">
            <?php if ($guild = \Cake\Core\Configure::read('Ladder.discord.guild')): ?>
            <!-- Discord server widget: who is online, join button -->
            <section class="rounded-xl border border-[#5865F2]/60 bg-[#5865F2]/25 p-4 backdrop-blur-[2px]">
                <h2 class="mb-3 px-2 text-lg font-bold"><i class="fa-brands fa-discord mr-2 text-indigo-300"></i>Community</h2>
                <!-- loaded only after a click: the widget comes from discord.com, which then gets the visitor's IP (see /privacy) -->
                <div class="js-external" data-service="discord" data-html="<?= h('<iframe src="https://discord.com/widget?id=' . rawurlencode((string)$guild) . '&amp;theme=dark" title="cubeLadder on Discord" class="block h-[420px] w-full rounded-lg" allowtransparency="true" frameborder="0" sandbox="allow-popups allow-popups-to-escape-sandbox allow-same-origin allow-scripts"></iframe>') ?>">
                    <div class="flex h-[420px] flex-col items-center justify-center gap-3 rounded-lg bg-black/40 p-6 text-center text-sm text-zinc-300">
                        <i class="fa-brands fa-discord text-4xl text-indigo-300"></i>
                        <p>See who is online in our Discord. The widget is loaded from discord.com, which then receives your IP address. <a href="/privacy#discord" class="underline hover:text-white">Privacy</a></p>
                        <button type="button" class="js-external-load rounded-lg bg-[#5865F2] px-4 py-2 font-semibold text-white hover:bg-[#4752c4]">Show the Discord widget</button>
                        <label class="flex items-center gap-2 text-xs text-zinc-400"><input type="checkbox" class="js-external-remember accent-indigo-400"> Always load it on this device</label>
                        <a href="https://discord.gg/tVX7FKCtK3" rel="noopener" class="text-xs underline hover:text-white">Or just join our Discord</a>
                    </div>
                </div>
            </section>
            <?php endif; ?>

            <!-- Credits -->
            <section class="rounded-xl border border-white/15 bg-black/60 p-6 backdrop-blur-[2px]">
                <h2 class="mb-4 text-lg font-bold"><i class="fa-solid fa-handshake mr-2 text-orange-300"></i>Credits</h2>
                <ul class="space-y-2 text-sm text-zinc-200">
                    <li class="flex gap-2"><?= $check ?><span>ZZ|Perros for adding the [aCKa] servers to the ladder</span></li>
                    <li class="flex gap-2"><?= $check ?><span>ZZ|Ketar* for sponsoring the .ovh domain, ideas and feedback</span></li>
                    <li class="flex gap-2"><?= $check ?><span>Chobbz for adding the Banana &amp; POTATO servers to the ladder</span></li>
                    <li class="flex gap-2"><?= $check ?><span>O*BrutalSystem for the code snippets and idea of the live view</span></li>
                </ul>
            </section>

            <!-- Copyright -->
            <section class="rounded-xl border border-white/15 bg-black/60 p-6 backdrop-blur-[2px] text-center">
                <div class="text-3xl font-bold"><span class="text-blue-500">cube</span>Ladder</div>
                <div class="mt-2 text-sm text-zinc-300">&copy;<?= date('Y') ?> by <b class="text-white">pola|ZZ</b></div>
            </section>
        </div>

        <!-- CTF rating & player types (bin/cake CalculateRatings) -->
        <section id="rating" class="scroll-mt-20 rounded-xl border border-white/15 bg-black/60 p-6 backdrop-blur-[2px] lg:col-span-3">
            <h2 class="mb-4 text-lg font-bold"><i class="fa-solid fa-star-half-stroke mr-2 text-lime-300"></i>CTF rating &amp; player types</h2>
            <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
                <div class="space-y-3 text-sm text-zinc-200">
                    <p>Points show how <b>much</b> you did. The rating shows how much you helped your team <b>win</b> &ndash;
                        on a scale from 0 to 10 like a football match rating: <b>5.0</b> is the average player, <b>7+</b> is very good, <b>8+</b> is top.</p>
                    <p>Every CTF game you play for 3+ minutes (with 4+ players) gets a score. Everything is counted
                        <b>per minute</b> and <b>against the other players in the same game</b>, so short games, late joins and full servers are fair.
                        Your rating is the average of your <b>last 100 CTF games</b> (from 20 games on), updated after every import.
                        Players without a game in the last <?= \App\Utility\Activity::ACTIVE_DAYS ?> days are <b>inactive</b>: no rating and not in the rankings
                        until their next game &ndash; their records in the Hall of Fame stay.
                        Every CTF scoreboard also shows each player&rsquo;s rating <b>for that one game</b> (<b>rtg</b>) &ndash; 5.0 is an average game.</p>
                    <table class="w-full text-sm">
                        <tbody class="divide-y divide-white/10">
                            <tr><td class="py-1.5 pr-3 font-bold text-lime-300">55%</td><td class="py-1.5"><b>Flag play</b> &ndash; flags scored &times;5, steals +1, lost flags &minus;1, returns +1</td></tr>
                            <tr><td class="py-1.5 pr-3 font-bold text-lime-300">30%</td><td class="py-1.5"><b>Combat</b> &ndash; K/D (most) and frags per minute</td></tr>
                            <tr><td class="py-1.5 pr-3 font-bold text-lime-300">12%</td><td class="py-1.5"><b>Team result</b> &ndash; win, draw or loss</td></tr>
                            <tr><td class="py-1.5 pr-3 font-bold text-lime-300">3%</td><td class="py-1.5"><b>Discipline</b> &ndash; teamkills and suicides count against you</td></tr>
                        </tbody>
                    </table>
                    <p class="text-xs text-zinc-400">Why these weights? In our games the team with more flags scored wins 84% of the time,
                        the better K/D 67% &ndash; the team with more headshots only 54%, barely more than a coin flip. So headshots don&rsquo;t count extra.</p>
                </div>
                <ul class="space-y-2 text-sm text-zinc-200">
                    <li class="flex gap-2"><i class="fa-solid fa-star mt-1 w-4 text-yellow-300"></i><span><b>All-Rounder</b> &ndash; wins fights <i>and</i> plays the flag (top 35% in combat and attack).
                        With their strongest side: <b>Attack</b> (flag play), <b>Defense</b> (returns) or <b>Combat</b> (K/D and frags).</span></li>
                    <li class="flex gap-2"><i class="fa-solid fa-person-running mt-1 w-4 text-red-300"></i><span><b>Flag Runner</b> &ndash; goes for the enemy flag: many scores and steals, few lost flags (top 30% in attack).</span></li>
                    <li class="flex gap-2"><i class="fa-solid fa-shield-halved mt-1 w-4 text-blue-300"></i><span><b>Defender</b> &ndash; keeps the own flag home: many returns (top 30% in defense).</span></li>
                    <li class="flex gap-2"><i class="fa-solid fa-crosshairs mt-1 w-4 text-orange-300"></i><span><b>Fragger</b> &ndash; wins fights, but is not top in flag play (top 30% in combat).</span></li>
                    <li class="flex gap-2"><i class="fa-solid fa-angles-right mt-1 w-4 text-zinc-300"></i><span><b>Offensive Team Player</b> &ndash; nothing extreme, leans to attack.</span></li>
                    <li class="flex gap-2"><i class="fa-solid fa-shield mt-1 w-4 text-zinc-300"></i><span><b>Defensive Team Player</b> &ndash; nothing extreme, leans to defense.</span></li>
                    <li class="flex gap-2"><i class="fa-solid fa-gun mt-1 w-4 text-zinc-300"></i><span><b>Weapon</b> &ndash; shown when one weapon makes 40%+ of your kills.</span></li>
                </ul>
            </div>
            <p class="mt-4 text-sm text-zinc-200"><i class="fa-solid fa-chart-line mr-1 text-red-300"></i><b>Live win chance:</b> on a live CTF game the bar
                above the teams comes from the teams&rsquo; average rating (players without one count as 5.0) and the flag lead, weighed by the minutes left.
                It was fitted on our own games (6,764 CTF games, 149 of them minute by minute): early on a lead means little &ndash; 3 flags ahead with
                12 minutes left wins 56% &ndash;, in the last minute it decides (87%). When it said 80&ndash;90%, the favourite won 83% of the time.</p>
        </section>

        <section id="skill" class="scroll-mt-20 rounded-xl border border-white/15 bg-black/60 p-6 backdrop-blur-[2px] lg:col-span-3">
            <h2 class="mb-4 text-lg font-bold"><i class="fa-solid fa-user-ninja mr-2 text-sky-300"></i>Skill rating</h2>
            <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
                <div class="space-y-3 text-sm text-zinc-200">
                    <p>The CTF rating is about the team and the flag. The skill rating is about <b>you</b>: how good you are yourself &ndash; in a fight and with the flag &ndash;
                        in <b>every mode</b> (CTF, TDM, DM, OSOK, &hellip;). Same scale: <b>5.0</b> is average, <b>8+</b> is top.</p>
                    <p>Like the CTF rating, every game of 3+ minutes (4+ players) is measured <b>per minute</b> and <b>against the others in the same game</b>.
                        Your skill rating is the average of your <b>last 100 games</b>; you get it together with your CTF rating.
                        The arrow <span class="text-green-400">▲</span> / <span class="text-red-400">▼</span> shows your form: your last 10 games are 0.5+ better or worse than your last 100.</p>
                </div>
                <table class="w-full self-start text-sm">
                    <tbody class="divide-y divide-white/10">
                        <tr><td class="py-1.5 pr-3 font-bold text-sky-300">30%</td><td class="py-1.5"><b>Kill points</b> &ndash; per kill 1, <b>headshot, knife and grenade kills 1.5</b></td></tr>
                        <tr><td class="py-1.5 pr-3 font-bold text-sky-300">35%</td><td class="py-1.5"><b>K/D</b> &ndash; kills against deaths: staying alive matters</td></tr>
                        <tr><td class="py-1.5 pr-3 font-bold text-sky-300">10%</td><td class="py-1.5"><b>Flags</b> &ndash; flag scored 3, taking the flag 1, returning your flag 1 (CTF, KTF, HTF)</td></tr>
                        <tr><td class="py-1.5 pr-3 font-bold text-sky-300">10%</td><td class="py-1.5"><b>Kill streaks</b> &ndash; your longest streak in the game</td></tr>
                        <tr><td class="py-1.5 pr-3 font-bold text-sky-300">5%</td><td class="py-1.5"><b>Team wins</b> &ndash; only a little, the teams change all the time</td></tr>
                        <tr><td class="py-1.5 pr-3 font-bold text-sky-300">5%</td><td class="py-1.5"><b>Lobby strength</b> &ndash; doing well against strong players counts more</td></tr>
                        <tr><td class="py-1.5 pr-3 font-bold text-sky-300">5%</td><td class="py-1.5"><b>Discipline</b> &ndash; teamkills and suicides count against you</td></tr>
                    </tbody>
                </table>
            </div>
            <p class="mt-4 text-sm text-zinc-200"><i class="fa-solid fa-bolt mr-1 text-fuchsia-300"></i><b>Upsets:</b> two players who kill each other in a game have a duel.
                When the weaker one (by skill, <?= number_format(\App\Service\UpsetService::GAP, 0) ?>+ lower) wins it &ndash; <?= \App\Service\UpsetService::MIN_KILLS ?>+ kills on the stronger one and <?= \App\Service\UpsetService::MIN_LEAD ?>+ more than they got back &ndash;
                it is an <b>upset</b>: shown on the game page and in the Discord results, and as <b>Giant slayer</b> on the player page (games since Sep 2026).</p>
        </section>

        <section id="characters" class="scroll-mt-20 rounded-xl border border-white/15 bg-black/60 p-6 backdrop-blur-[2px] lg:col-span-3">
            <h2 class="mb-4 text-lg font-bold"><i class="fa-solid fa-masks-theater mr-2 text-purple-300"></i>Characters &amp; card tiers</h2>
            <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
                <div class="space-y-3 text-sm text-zinc-200">
                    <p>Some players are known for one thing. Over your <b>last 100 CTF games</b> (per minute, like the rating) you get a character
                        when you are in the <b>top <?= 100 - \App\Command\CalculateRatingsCommand::ARCHETYPE_PCT ?>%</b> of all rated players in its stat &ndash;
                        the strongest one if you have several. The <b>#1</b> in a stat is <b>&ldquo;The Butcher&rdquo;</b>, <b>&ldquo;The Headhunter&rdquo;</b> &hellip; with a crown.
                        It shows on your player page and your player card.</p>
                    <ul class="space-y-2">
                        <?php foreach (['Headhunter' => 'headshots', 'Butcher' => 'knife kills', 'Bomber' => 'grenade kills', 'Pistolero' => 'pistol kills', 'Berserker' => 'long kill streaks (the average longest streak per game)'] as $name => $stat): ?>
                            <li class="flex items-center gap-3"><img src="/img/characters/<?= strtolower($name) ?>.svg" alt="" class="h-8 w-8 shrink-0"><span><b><?= $name ?></b> &ndash; <?= $stat ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <div class="space-y-3 text-sm text-zinc-200">
                    <p>The card you get when you share your player page (Discord, WhatsApp &amp; co.) gets more epic with your CTF rating:</p>
                    <table class="w-full text-sm">
                        <tbody class="divide-y divide-white/10">
                            <tr><td class="py-1.5 pr-3 font-bold text-orange-300"><i class="fa-solid fa-crown mr-1"></i>Legend</td><td class="py-1.5">8.0+ &ndash; fire frame, light rays, glowing rating, the top 3 show their place</td></tr>
                            <tr><td class="py-1.5 pr-3 font-bold text-indigo-300"><i class="fa-solid fa-gem mr-1"></i>Diamond</td><td class="py-1.5">7.0+ &ndash; diamond frame, light rays, sparkles</td></tr>
                            <tr><td class="py-1.5 pr-3 font-bold text-yellow-300"><i class="fa-solid fa-medal mr-1"></i>Gold</td><td class="py-1.5">6.0+ &ndash; gold frame and glow</td></tr>
                            <tr><td class="py-1.5 pr-3 font-bold text-slate-300"><i class="fa-solid fa-shield-halved mr-1"></i>Silver</td><td class="py-1.5">5.0+ &ndash; silver frame</td></tr>
                            <tr><td class="py-1.5 pr-3 font-bold text-blue-300">Standard</td><td class="py-1.5">below 5.0 or not rated yet</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <?php
        // the changelog's little markdown (the same text goes to Discord): **bold**, `code`, [text](https://...);
        // applied after escaping, so a line cannot inject markup
        $md = fn(string $s): string => preg_replace(
            ['/\*\*(.+?)\*\*/', '/`([^`]+)`/', '/\[([^\]]+)\]\((https:\/\/[^\s)]+)\)/'],
            ['<b class="text-white">$1</b>', '<code class="rounded bg-white/10 px-1 text-[0.85em]">$1</code>', '<a href="$2" rel="noopener" class="underline hover:text-white">$1</a>'],
            h($s));
        ?>
        <?php if (!empty($changelog)): ?>
        <!-- What's new (config/changelog.php) -->
        <section class="rounded-xl border border-white/15 bg-black/60 p-6 backdrop-blur-[2px] lg:col-span-3">
            <h2 class="mb-4 text-lg font-bold"><i class="fa-solid fa-bullhorn mr-2 text-pink-300"></i>What&rsquo;s new</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <?php foreach ($changelog as $entry): ?>
                    <div>
                        <div class="flex flex-wrap items-baseline gap-x-3">
                            <span class="font-semibold text-white"><?= h($entry['title']) ?></span>
                            <span class="text-xs text-blue-400"><?= date('d M Y', strtotime($entry['date'])) ?></span>
                        </div>
                        <ul class="mt-1 list-disc space-y-0.5 pl-5 text-sm text-zinc-300">
                            <?php foreach ($entry['items'] as $item): ?>
                                <li><?= $md($item) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>
    </div>
</div>
</div>
