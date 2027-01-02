<?php
/**
 * "What's new" box on the front page. Newest first; the front page shows the
 * latest few. Add an entry here with every change players can notice.
 * 'hidden' => true keeps an entry off the site and Discord until its feature is public.
 */
return [
    'Changelog' => [
        [
            'date' => '2027-01-02',
            'title' => 'Inter Games: weapons, kill streaks and duels from the server logs',
            'link' => '/competitive',
            'items' => [
                'The **zzgang** match servers (EU and US) now give cubeLadder their logs. A game played there shows what the live view cannot see: **kills by weapon**, headshots, gibs, knife kills, the **longest kill streak**, flags stolen, returned and lost.',
                'The game page gets a **who killed whom** grid and the scoreboard **minute by minute**; longest streak and most headshots join the highlights row.',
                'Your Inter Games profile gets a **From the server logs** part: your weapons, your best streak, your flag work and your **duels** against each opponent.',
                'Games on servers without a log stay as they were (flags, frags, damage rate from the live view). The logs are used for the Inter Games only, never for the public rankings, and no chat is kept.',
                'One match was added from the log: the 3v3 on Werk of 28 November on zzgang US, played two days before that server joined the list.',
            ],
        ],
        [
            'date' => '2027-01-01',
            'title' => 'Rankings count the last 12 months',
            'link' => '/players',
            'items' => [
                'The All Time Ranking counted the points of the calendar year, so on 1 January it was empty. It now counts **the last 12 months**: nobody starts from zero at New Year, and who stops playing still drops out after a year.',
                'The limits stay the same: 5,000 points to be listed (1,000 with a continent or country filter), 5 hours played for the rates.',
            ],
        ],
        [
            'date' => '2027-01-01',
            'title' => 'New server: FTB Brasil CTF',
            'link' => '/live',
            'hidden' => true,
            'items' => [
                '**FTB Brasil CTF** (84.75.130.143:2312) joins cubeLadder: its games count for the rankings and show in the live view.',
            ],
        ],
        [
            'date' => '2026-12-30',
            'title' => 'Maps keep their number: Desert 3 is not Desert',
            'link' => '/maps',
            'items' => [
                'ac_desert, ac_desert2 and ac_desert3 are three different maps, but all of them showed as "Desert". A number that is part of a map\'s name is shown now, everywhere on the site: Desert 3, Dust 2, Arctic 2, Hangar 18.',
            ],
        ],
        [
            'date' => '2026-12-30',
            'title' => 'Inter Games: level on flags is a draw',
            'link' => '/competitive',
            'items' => [
                '**A game that ends level on flags is now a draw**, 6:6 is 6:6. Until today the team with more frags got the win.',
                'This holds for every game played so far too: those games are draws now, and everybody\'s Elo and record were worked out again from the first game.',
                'The page of a single game now shows its highlights above the teams, as the recent games on the Inter Games page do: top fragger, most flags, best aim, biggest Elo gain, and an upset when there was one.',
            ],
        ],
        [
            'date' => '2026-12-30',
            'title' => 'Inter Games: every player has a profile of their own',
            'link' => '/competitive',
            'items' => [
                '**A click on a name on the Inter Games pages now opens the player\'s Inter Games profile**, apart from the ladder profile: only the games on the clan match servers.',
                'On it: the Elo game by game from the first one, form and streaks, the record as favourite, as underdog and in close games, the biggest upset, every map with its record, team sizes, sides and servers.',
                '**Team mates and opponents**: who you won most with, your favourite opponent and your nemesis, and the record with and against everyone you played.',
                'Personal bests, games a week, and the match log with the Elo change of every game. Players without a ladder profile have one too.',
                'The ladder profile gets an "Inter Games profile" button, and the Inter Games profile leads back to it.',
                '**Share your profile**: the "Share this profile" button gives you a card with your rank, Elo, its course game by game, your record and your form. A link to your profile shows that card in Discord, WhatsApp and the others.',
            ],
        ],
        [
            'date' => '2026-12-28',
            'title' => 'cubeLadder is one year old: the Birthday Party film',
            'link' => '/',
            'items' => [
                '**One year of cubeLadder.** The whole ladder came to the roof of the Cube for a party, many in their own skins, and there is a rap about the players who are here every day and the people who run the servers.',
                'The film is on the front page and on our YouTube channel. Thank you all for this year!',
            ],
        ],
        [
            'date' => '2026-12-26',
            'title' => 'New servers on the ladder: FROZEN CUBE New York and São Paulo',
            'link' => '/live',
            'items' => [
                'Games on the two public FROZEN CUBE servers, New York and São Paulo, count for the ladder from today on. Both are on the Live page too.',
            ],
        ],
        [
            'date' => '2026-12-26',
            'title' => 'Aim trainer: pistol, a tracking game and its own range',
            'link' => '/play',
            'items' => [
                '**Tracking, a second game** (thanks KillerRay for the idea): the submachine gun on automatic and one player who never dies and never stands still - sidesteps, strafe runs, circles. Stay on them. It gets faster every 5 seconds, and every hit scores the speed level, 1 to 9. Tracking has its own weekly and all-time board.',
                '**The pistol replaces the submachine gun in the aim game**: one shot a click. A headshot now kills with the pistol too, not only with the sniper rifle.',
                '**No more reloading.** Both games have endless ammunition: it is an aim trainer.',
                '**The scope works as in AssaultCube**: hold the right mouse button to scope, let go to unscope. With the pistol the right button throws a grenade, as in the game.',
                '**A range of its own.** The trainer moved from cl_lost to a small walled range, cl_aim, with stripes on the floor every 10 cubes. It loads at once.',
                'The rules changed, so the boards start again: rounds played with the submachine gun in the first hours are off them.',
            ],
        ],
        [
            'date' => '2026-12-26',
            'title' => 'Accuracy is now called damage rate',
            'link' => '/about',
            'items' => [
                '**"Accuracy" on the scoreboards and player pages is now "damage rate" (dmg %).** The number is the same: the damage you did out of the damage your shots could have done. It was never hits out of shots, and a sniper headshot or a grenade that hits several players can push it over 100% - which looked wrong under the name accuracy.',
                'The aim trainer and Run & Gun keep the word accuracy: there it is hits out of shots and cannot go over 100%.',
            ],
        ],
        [
            'date' => '2026-12-26',
            'title' => 'The aim trainer is 3D now',
            'link' => '/play',
            'items' => [
                '**A new aim trainer, built like AssaultCube.** You stand on the lawn of the Barracks on cl_lost in first person: the crosshair stays in the middle and your mouse turns the view. Players come up near and far, some stand, some strafe. A round is 45 seconds.',
                '**Your own sensitivity.** Type your AssaultCube sensitivity and your mouse DPI: the trainer turns exactly as far per mouse step as the game does, and shows you your cm for a full turn. The field of view is yours to set, 75 to 120.',
                '**Two weapons, with the game\'s numbers.** The submachine gun: automatic, 30 rounds, 7 hits kill, and it spreads and kicks as in the game, so short bursts are more accurate. The sniper rifle: 5 rounds, scope on right click, a headshot kills and the body takes two. Plus 3 grenades a round (G or the middle mouse button): who stands near the bang is gibbed.',
                '**Your crosshair.** Cross, dot, T shape or AssaultCube\'s own, with colour, size, gap, thickness and outline. Your settings stay in your browser.',
                '**The boards start empty.** The old trainer was a different game, so its scores are off the weekly board, the all-time board and the Hall of Fame list. Thanks to the player who wrote down what a real aim trainer needs.',
                'Desktop with a mouse, as before. The server replays every round from its shots and counts the points itself.',
            ],
        ],
        [
            'date' => '2026-12-26',
            'title' => 'cubeLadder has a YouTube channel',
            'link' => '/',
            'items' => [
                '**Our films and clips moved to youtube.com/@cubeladder**: The Three Kings, Tiebreak, the short clips, and every new film first.',
                'The front page links to the channel and does not load the clips itself any more, so it opens faster.',
            ],
        ],
        [
            'date' => '2026-12-26',
            'title' => 'Hall of Fame: flag records need a map of normal size',
            'link' => '/players/hall_of_fame/flags',
            'items' => [
                '**Most Flags scored and Flag Helper now have a minimum map size.** A game only counts for these two lists when the two flags of its map stand at least 40 cubes apart. Today that takes out one map, ac_toilet: its flags are 38 cubes apart, a flag is scored there every few seconds, and nobody could beat that on a normal map. Every other map stays in. For comparison: douze_ctf has 76 cubes, ac_favela 77, ac_dusk 88.',
                'The records set on ac_toilet (53 flags, 102 steals and returns) are out of both lists, and out of the records on your player page. Those games still count for the rankings, your rating and every other list.',
                'The distances are measured from the map files and are public with the code. A map that is not measured yet counts as big enough.',
                '**Radar** is no longer a Hall of Fame list: the Hall of Fame is for what happens in the game. Its all-time board stays on the Radar page (cubeladder.ovh/radar). The Aim Trainer stays in the Hall of Fame.',
            ],
        ],
        [
            'date' => '2026-12-26',
            'title' => 'Inter Games: your score survives a reconnect',
            'link' => '/competitive',
            'items' => [
                '**Back after a disconnect under the same name?** The server starts you at 0 again, and until now the Inter Games counted only those new numbers. Your flags and frags from before the disconnect now count too, as they do on the server\'s own scoreboard.',
                'The ac_gothic game of 25 December (HrC against h@ze and SoF.Joga.01) is corrected: CLA won 10 : 6, not RVSF 6 : 5. Thanks to KillerRay for reporting it.',
            ],
        ],
        [
            'date' => '2026-12-24',
            'title' => 'The Three Kings: a cubeLadder Christmas film',
            'link' => '/kings',
            'items' => [
                '**Our Christmas film is online:** three kings, one star and a company of seventeen cross the desert, the mines and the mountains. Five minutes, with real cubeLadder players in it.',
                'Merry Christmas, cubers.',
            ],
        ],
        [
            'date' => '2026-12-24',
            'title' => 'Clans: logos on the clan cards',
            'link' => '/competitive/clans',
            'items' => [
                '**The clan cards of the Inter Games now show each clan\'s logo:** HrC, ZZ, SoF and O* today, and FTB, Wy6 and oNe as soon as they play their first clan match.',
                'Is your clan\'s logo old or wrong? Send the new one to pola on Discord.',
            ],
        ],
        [
            'date' => '2026-12-24',
            'title' => 'Clan matches: full-length games count for the clans',
            'link' => '/competitive/clans',
            'items' => [
                '**A clan match that ran its full time but ended without a final scoreboard now counts for the clan record,** with the result of the last look. So does a full-length match that a player left. This goes for the older matches too; they are marked "clan record only".',
                'The players\' ratings are not changed by this. Games under 14 minutes are not shown as clan matches, and each match shows its time from start to end.',
            ],
        ],
        [
            'date' => '2026-12-24',
            'title' => 'Game pages: the awards of the game',
            'link' => '/games',
            'items' => [
                '**Every game page now names its best players:** the MVP (most points), best ratio, most kills, longest streak, most flags and most headshots, each with the number that earned it.',
                'Best ratio goes to a player with 5 kills or more. Longest streak shows for games since October 2026, when streaks started to be recorded.',
            ],
        ],
        [
            'date' => '2026-12-24',
            'title' => 'Inter Games: fewer lost games',
            'link' => '/competitive',
            'items' => [
                '**A game no longer drops out because its final scoreboard was missed.** When the next map loads before cubeLadder saw the end, a game that was watched into its last minute now counts, if the teams were 2 flags or more apart. Closer than that it stays out, because a flag of the last seconds could have decided it.',
                '**The game page says so:** "final scoreboard not seen", with the result as it stood in the final minute.',
                '**Wrong result? Report it.** If you played in such a game and are logged in, a button on its page reports the result. An admin decides whether the game keeps counting.',
                'This applies to new games. Older games stay as they were judged.',
            ],
        ],
        [
            'date' => '2026-12-24',
            'title' => 'Inter Games: clans',
            'link' => '/competitive/clans',
            'items' => [
                '**The clans have their own page:** every clan with its wins and losses in clan matches, and how it did against each clan it met.',
                '**Clan matches are found on their own:** an Inter Game where every player of a team plays for the same clan, clan against clan. All of them are listed with their line-ups, back to October.',
                '**You play for a clan from the first game you wear its tag,** with or without the tag after that, until you wear another clan\'s tag. Only clan matches that counted for the Elo go into the record.',
                '**Find them from Inter Games:** the Clans button at the top, the clan strip under the stat tiles, and a "Clan match" badge on each of those games.',
                '**A sixth stat tile, Flag runner:** the ranked player with the most flags per counted game. On a phone the tiles now sit two per row.',
            ],
        ],
        [
            'date' => '2026-12-22',
            'title' => 'Christmas on cubeLadder',
            'link' => '/players',
            'items' => [
                '**Christmas frag:** play a ladder game on 24, 25 or 26 December and you earn the Christmas badge. It shows under Specials on your player page, with the game that earned it.',
                '**The cube wears a hat** and a little snow falls in the top bar until 1 January. The snowflake next to the logo switches the snow off.',
                '**Snow on the Inter Games cards:** match cards and the ladder card of these days carry a snow edge and "Christmas 2026".',
            ],
        ],
        [
            'date' => '2026-12-21',
            'title' => 'Inter Games: match cards',
            'link' => '/competitive',
            'items' => [
                '**Every Inter Game has its own match card.** Share a game\'s link (the new Share button on its page) and the preview shows the map, both line-ups with flags, frags and Elo changes, the score, and the man of the match.',
                '**The card knows what happened:** an upset, a game decided by one flag, a domination, or a player passing 1,100 Elo.',
                '**The Inter Games ladder has a card too:** the top 3 as a podium, #4 to #10 and the latest game.',
                '**Share menus** on the Inter Games pages: for the ladder, for the game the slider shows and on every game page. Each shows the card and sends it to WhatsApp, Telegram, Discord (copy link) and more.',
                '**Results in Discord:** every Inter Game that counts is posted to the results channel with its match card when it ends.',
            ],
        ],
        [
            'date' => '2026-12-17',
            'title' => 'Hall of Fame: normal-length games only',
            'link' => '/players/hall_of_fame',
            'items' => [
                '**Hall of Fame records now come from games of up to 15 minutes**, the normal game length. A 60-minute game had taken the kills record at an ordinary pace. Longer games still count for the rankings, your stats and achievements.',
            ],
        ],
        [
            'date' => '2026-12-15',
            'title' => 'Inter Games in the menu',
            'link' => '/competitive',
            'items' => [
                '**The Inter Games ladder has its own place in the menu now**: the golden crown at the top, the Elo ranking of the clan match servers and their latest games.',
            ],
        ],
        [
            'date' => '2026-12-15',
            'title' => 'Inter Games: play to keep your place',
            'link' => '/competitive',
            'items' => [
                '**The ranking now shows players with a game in the last 30 days** (it was 90). A break never costs Elo: you keep your rating and are back on the ranking with your next game.',
                '**Back after 30 days or more?** Your first 5 games count faster (K 40 instead of 24), so the Elo finds your level again quickly, up or down.',
            ],
        ],
        [
            'date' => '2026-12-15',
            'title' => 'Inter Games: fair play on the ranking',
            'link' => '/competitive',
            'items' => [
                '**Admins can take players off the Inter Games ranking for bad behaviour.** Their games still count and they still show in the game lists, so nobody else\'s Elo changes; they just have no place on the ranking.',
            ],
        ],
        [
            'date' => '2026-12-14',
            'title' => 'Accuracy explained',
            'link' => '/about',
            'items' => [
                '**Why can accuracy be over 100%?** It is the game server\'s own number: damage done out of the damage your shots could have done, not hits out of shots. Sniper headshots do three times the damage and a grenade can hit several players. Now explained on the scoreboards (hover the number) and on the about page.',
            ],
        ],
        [
            'date' => '2026-12-03',
            'title' => 'QR hunt: your colour frames your page',
            'items' => [
                '**On your player page the name colour is now a glowing border** around the header instead of a fill. In the rankings, the Hall of Fame and Inter Games it still lies behind your name.',
            ],
        ],
        [
            'date' => '2026-12-03',
            'title' => 'shooty.me is now zzgang.ac',
            'link' => '/live',
            'items' => [
                '**The shooty match servers moved to a new address:** zzgang.ac 1111 (EU) and us.zzgang.ac 1111 (US). Same servers, same place on /live, in the Discord feeds and on the Inter Matches Ladder.',
            ],
        ],
        [
            'date' => '2026-12-02',
            'title' => 'Games that fill up after the start count',
            'link' => '/about',
            'items' => [
                '**A game no longer has to start with 4 players.** When the map loads with fewer and players join right after, the game counts if at least 4 played for half of it or more. Until now such a game was dropped, however full it got.',
            ],
        ],
        [
            'date' => '2026-12-02',
            'title' => 'QR hunt: name colour and crown',
            'items' => [
                '**Your name colour fills the row.** The colour you unlock with 8 codes is no longer a frame around your name: it now lies behind it, strong on the left and fading out to the right, in the rankings, the Hall of Fame, Inter Games, your player card and your page.',
                '**The Cube Master crown sits after the country flag**, with the other badges.',
            ],
        ],
        [
            'date' => '2026-11-30',
            'title' => 'New match servers: shooty.me',
            'link' => '/live',
            'items' => [
                '**shooty.me 1111 (EU) and us.shooty.me 1111 (US)** are on /live with the match servers and in the Inter matches Discord feed, and their games count for the Inter Matches Ladder.',
            ],
        ],
        [
            'date' => '2026-11-30',
            'title' => 'Clan tags are for members',
            'items' => [
                '**The ZZ tag is shown for ZZ members only.** Playing with the tag without being in the clan changes nothing for your games, points and rank: cubeLadder just shows your name without the tag.',
                '**New in ZZ and your tag is missing?** Tell an admin on Discord and it is back at once.',
            ],
        ],
        [
            'date' => '2026-11-26',
            'title' => 'Inter Games: full line-ups only',
            'link' => '/competitive',
            'hidden' => true,
            'items' => [
                '**A game counts for the Elo only when both teams finish with the players they started with.** If somebody leaves, the game counts for nobody, also when a sub comes in.',
                '**Somebody dropped?** Pause the game and go on when the player is back under the same name: a pause costs nothing.',
                '**New column "Left":** how many games a player left before the end. No penalty, it only shows how often it happens.',
            ],
        ],
        [
            'date' => '2026-11-25',
            'title' => '/run is the QR hunt now',
            'link' => '/run',
            'items' => [
                '**The QR hunt has the page to itself:** the QR code in the menu takes you straight there. Flag run and Run & Gun are closed for now; their boards are kept.',
                '**10 codes, 10 unlocks:** every code you find unlocks something new on cubeLadder, from your share card to your own avatar and the gold badge.',
            ],
        ],
        [
            'date' => '2026-11-23',
            'title' => 'Your flag follows you',
            'items' => [
                '**Moved to another country?** Your flag changes to the country you played most games from in the last 30 days (at least 2). A short trip keeps your flag.',
            ],
        ],
        [
            'date' => '2026-11-20',
            'title' => 'Hall of Fame news in its own Discord channel',
            'link' => '/players/hall_of_fame',
            'items' => [
                '**New entries and records in the Hall of Fame** are posted in **#hall-of-fame** now, as a real notification, so you see it when someone takes a top 10 spot.',
            ],
        ],
        [
            'date' => '2026-11-20',
            'title' => 'Vortex games are counted again',
            'link' => '/live',
            'items' => [
                '**Games on the Vortex CTF servers since 15 November were missing**: their log files got too big to download in one go. They come in pieces now, and the missing games are added over the next hours.',
            ],
        ],
        [
            'date' => '2026-11-18',
            'title' => 'pioac.eu servers with their own logo',
            'link' => '/live',
            'items' => [
                '**pioac 5000 and 6000** show their own badge on /live and in the Discord live messages, like the MyS servers.',
            ],
        ],
        [
            'date' => '2026-11-18',
            'title' => 'Competitive: new look',
            'link' => '/competitive',
            'hidden' => true,
            'items' => [
                '**Top 3 on a podium**, the leaders in K/D, accuracy, games and beating the odds, and the rest in the All Time Ranking style.',
                '**Knocking on the door:** provisional players closest to 10 games first, with how many games they still need. Recent games in a slider like the game pages: the map behind the scoreboard of both teams, and the Elo change of every player, plus top fragger, most flags, best aim, biggest Elo gain and upsets.',
            ],
        ],
        [
            'date' => '2026-11-16',
            'title' => 'See a live game from any tab',
            'link' => '/live',
            'items' => [
                '**The browser tab tells you:** while a game is on, a cubeLadder tab shows a green dot on its icon and the number of players in its title, like "(6) Rankings". Handy when the site sits among many open tabs.',
            ],
        ],
        [
            'date' => '2026-11-15',
            'title' => 'Two pioac.eu match servers',
            'link' => '/live',
            'items' => [
                '**pioac.eu 5000 and 6000** are on /live with the clan match servers, and their games count for the competitive ladder.',
            ],
        ],
        [
            'date' => '2026-11-12',
            'title' => 'Cheaters off the ladder, for good',
            'items' => [
                '**Blacklist:** a player caught cheating is taken off the ladder completely: no rankings, Hall of Fame, rating, milestones, achievements or run boards, Anonymous in games, on /live and on Discord. Their games still count for everyone who played against them.',
                '**A new name does not help:** a new profile with the same AssaultCube key is blacklisted by the next import.',
                '**Profile pages:** the "This was my profile" button is gone. To join an old profile with yours, write to the admin.',
            ],
        ],
        [
            'date' => '2026-11-11',
            'title' => 'xrd match server on the Live page',
            'link' => '/live',
            'items' => [
                '**xrd** now shows on /live with the clan match servers: who is playing, the map and the score, live.',
            ],
        ],
        [
            'date' => '2026-11-10',
            'title' => 'Flag run: fast runs count, wall cheats do not',
            'link' => '/run',
            'items' => [
                '**Fast runs count now.** The flag run refused times below a minimum taken from the walking route, and good runners beat that minimum for real, with corner cuts and jumps off the roofs. On ac_favela a fair run under 9 seconds was turned away. The minimum is now the straight line from flag to flag and back at top speed. Thanks for the video!',
                '**Through walls no longer counts.** Every run is now checked against the map\'s walls: a run that stands in or passes through a wall is refused, however fast it is.',
            ],
        ],
        [
            'date' => '2026-11-10',
            'title' => 'QR hunt: see who found the codes',
            'link' => '/run',
            'items' => [
                '**QR hunters** on /run: the QR hunt tab now lists every player who found codes, with their level and how many of the 10 they have. Most codes first; on a tie, whoever got there first.',
            ],
        ],
        [
            'date' => '2026-11-08',
            'title' => 'AssaultCube in your browser: the QR hunt is open',
            'link' => '/run',
            'items' => [
                '**cubeladder.ovh/run is open:** walk the real maps in first person in your browser, with AssaultCube\'s own movement: strafe jumps, crouch jumps, ladders and all. Desktop with a mouse.',
                '**The QR hunt:** 10 codes hidden in three maps. Three in **cl_angkorwat**, three on **cl_lost**, the island from Lost (beach camp, the Swan, the Barracks, the Pearl, the Orchid, the Flame and a cave under it), and four inside **cl_cube**, our logo as a giant cube with a pyramid inside. Scan a code with your phone, level up, and unlock things on your profile: stats, avatars, name frames, banners, and a gold crown for all ten.',
                '**Deep in cl_cube:** the **Hall of Fame** as a great hall with the top three of every list, a chamber that shows **you**, and above the maze **the star chamber**: one star for each of our more than 6,000 players, grouped by country. Yours is gold.',
                '**Flag run:** from your flag to theirs and home again, against the clock, on ac_werk, ac_casa, ac_favela and ac_desert3.',
                '**Run & Gun:** 90 seconds with the assault rifle on ac_village, ac_werk, ac_dusk and ac_ingress. Collect the pickups in order and shoot the players standing at the spawn points; points for hits, headshots, pickups and the time left.',
                'Weekly and all-time boards for both. Just for fun, not part of the ladder.',
            ],
        ],
        [
            'date' => '2026-11-08',
            'title' => 'New QR hunt map: cl_cube, inside the cubeLadder logo',
            'link' => '/run',
            'items' => [
                '**cl_cube**: a white world and our logo as a giant cube in the middle, blue paint dripping down its sides. Climb the blue ladder to the small door near the top (browser only, on /run).',
                'Inside it feels like a pyramid: a long descending passage, a dark maze, the grand gallery, a hidden queen\'s chamber and the king\'s chamber at the top. **The last four QR codes** are hidden in there: levels 7 to 10.',
                'Deep inside: **the Hall of Fame** as a huge hall of arches and great lamps, with the first three of every list on its walls, live. And a chamber that shows **you**: your picture, your numbers and your places in the Hall of Fame.',
                'Above the maze, up a ladder from one of its dead ends: **the star chamber**. A dome with one star for every player who has ever played on our servers, more than 6,000 of them, grouped by country into constellations. More games make a brighter star, a higher rating a hotter one. **Your own star is gold**, and its light falls on you.',
                'Sound: both cl_cube and cl_lost now have their own soundscapes. Listen in the jungle at night.',
            ],
        ],
        [
            'date' => '2026-11-08',
            'title' => 'QR hunt levels 7 to 10: your own avatar, name frames, profile banners, the last avatars',
            'link' => '/run',
            'items' => [
                '**7 codes - Your own avatar:** upload your own picture (JPEG, PNG or WebP up to 2 MB) on your profile settings page. We cut it to a square and save a fresh copy without any photo data. Keep it friendly: offensive pictures get removed.',
                '**8 codes - Name style:** a coloured frame around your name in the rankings, the Hall of Fame, your hover card and your player page. Pick from 9 colours.',
                '**9 codes - Profile banner:** pick one of our maps to show behind the header of your player page.',
                '**10 codes - The last avatars:** a final set of 16 gold-framed avatars and a **gold crown badge** next to your name, for those who found every code.',
                'New level names for the next map, a giant cube with a maze inside: Cube Climber, Passage Seeker, Chamber Keeper and Cube Master.',
            ],
        ],
        [
            'date' => '2026-11-08',
            'title' => 'New QR hunt map: cl_lost, the island',
            'link' => '/run',
            'items' => [
                '**cl_lost**, the island from the TV show Lost, rebuilt for the QR hunt on /run (browser only, not on the servers): the whole island is playable - beaches, jungle, hills and trails.',
                'Six places to explore: the **crash beach camp**, **the Swan** (down the hatch), **the Barracks**, **the Pearl**, **the Orchid** and **the Flame**. **Three new QR codes** are hidden there: levels 4 to 6.',
                'Below the Flame a **cave** opens onto the east beach: a dark maze lit by torches, glowing crystals and fungi, and old Dharma lamps. The 3D view now draws real light and darkness underground.',
                'A big map: give it a moment to load. Start on the beach.',
            ],
        ],
        [
            'date' => '2026-11-08',
            'title' => 'QR hunt levels 4 to 6: special stats, explorer avatars, weapon colours',
            'link' => '/run',
            'items' => [
                '**4 codes - Special stats:** your K/D week by week for the last 26 weeks, your accuracy over time (measured since Oct 2026), your best and worst maps and **your hours**: by weekday and time of day, in your own time zone. Open it with "Special stats" next to Nemesis on your profile; everyone can see it once you have unlocked it.',
                '**5 codes - Explorer avatars:** 44 new avatars that only QR hunters can pick, in their own group on your profile settings page.',
                '**6 codes - Weapon colours:** tint your weapon icons on your profile, in the rankings, the Hall of Fame and your hover card. Pick from 9 colours on your profile settings page.',
                'The hunt levels have names now: Explorer, Temple Raider, Relic Hunter, Castaway, Dharma Recruit and Island Survivor.',
            ],
        ],
        [
            'date' => '2026-11-08',
            'title' => 'QR hunt level 3: Nemesis advanced stats',
            'link' => '/run',
            'items' => [
                'Find **three QR codes** and your profile gets **all your duels in detail**: every opponent with your kills and deaths against them, per map (with who rules you there), week by week with the nemesis of each week, and per weapon.',
                'Pick any opponent for the **head to head**: per map, per weapon, week by week and your last games together. Open it with "All duels" next to Nemesis on your profile; everyone can see it once you have unlocked it.',
                'Weapons are counted from today on (the servers\' kill messages: sprayed, shredded, headshot ...), duels since Sep 2026. The third code in cl_angkorwat is now **higher up and smaller** - look up from the logo.',
            ],
        ],
        [
            'date' => '2026-11-07',
            'title' => 'Flag run, Run & Gun, QR hunt: AssaultCube in your browser',
            'link' => '/run',
            'items' => [
                'New games - **walk the real maps in first person** in your browser. **Flag run:** from your flag to the enemy flag and back home, against the clock, on ac_werk, ac_casa, ac_favela and ac_desert3.',
                '**Run & Gun:** 90 seconds with the assault rifle on ac_village, ac_werk, ac_dusk and ac_ingress - collect the map\'s pickups in their order and shoot the players standing at the spawn points, five at a time. The same course and the same players for everyone; points for hits, headshots, pickups and the time you have left.',
                '**QR hunt:** cl_angkorwat free to roam with the rifle - find the hidden QR codes and level up on cubeLadder. **A third code** is now hidden in the temple (map revision 4, your game fetches it by itself). Its recoil pushes you: shoot at the ground while you jump to reach higher edges.',
                'It moves like the game, because it uses AssaultCube\'s own movement code: same speed, jumps, crouch (Shift), **crouch jumps** (jump, then Shift), strafe jumps, ladders, boxes and barrels to stand on. The rifle fires, kicks and reloads like the game\'s. With the game\'s sounds and music, the real flags and pickups, and a radar.',
                'The best time or score per map goes on a weekly and an all-time board. Desktop with a mouse; just for fun, not part of the ladder.',
            ],
        ],
        [
            'date' => '2026-11-07',
            'title' => 'Radar: which map is this?',
            'link' => '/radar',
            'items' => [
                'A new game in your browser - **also on your phone**: you see a piece of a map\'s floor plan from above and pick the map from four. The piece grows every 6 seconds until it shows the whole map; the sooner you know it, the more points. After each answer the whole map stays on screen until you tap Next. 10 maps per round, from the 16 played most on cubeLadder.',
                'Maps played less are worth more (up to x1.5), and every 3 right answers in a row give +20. After each answer you see the whole map, so you learn them as you play.',
                'The best round of the week is a weekly achievement - the **Cartographer** badge - and the all-time top 10 is a new Hall of Fame category. Your best round shows with your personal records.',
            ],
        ],
        [
            'date' => '2026-11-02',
            'title' => 'Live page: only our servers',
            'link' => '/live',
            'items' => [
                'The Live page now shows only the cubeLadder servers and the clan match / inter servers. Other public AC servers are no longer listed or asked for their status.',
                'It refreshes every **10 seconds** instead of every 5.',
            ],
        ],
        [
            'date' => '2026-10-30',
            'title' => 'Discord: only the servers that are on air',
            'link' => '/live',
            'items' => [
                'The live message in our Discord now shows only the servers somebody is playing on, with the scoreboard as before. Empty and offline servers are just counted at the bottom; when nobody plays, it says so. All 13 ladder servers are watched again - the Vortex servers at the end of the list were cut off before.',
            ],
        ],
        [
            'date' => '2026-10-30',
            'title' => 'Aim trainer: one size and a mouse for everyone',
            'link' => '/play',
            'items' => [
                'The aim trainer is now always **1280 × 720** and played **with a mouse only** - so every round on the board is played under the same conditions. Tapping targets on a touch screen, or shrinking the game to shorten the mouse paths, no longer counts.',
                'You need a desktop or laptop with a browser window at least 1340 px wide. On smaller screens the page shows the boards and the points.',
            ],
        ],
        [
            'date' => '2026-10-28',
            'title' => 'New server on the ladder: Vortex CTF UK',
            'link' => '/live',
            'items' => [
                'Games on Vortex CTF UK count for the ladder from today on, like the other Vortex CTF servers. It is on the Live page too.',
            ],
        ],
        [
            'date' => '2026-10-27',
            'title' => 'cl_angkorwat - the first official cubeLadder map',
            'items' => [
                'Our first own map is out: **cl_angkorwat**, a CTF map in the ruins of Angkor Wat. Five temple towers, vaulted hallways, sunken courtyards, a flooded pool, and the jungle taking it all back. Only on the **aCKa servers**.',
                'Both bases on the upper floor, red in the south-west tower, blue in the north-east. Three lanes: through the courtyards and the great hall, over the north-west tower, or down to the ground floor and back up. Sniper balconies in the great hall, ladders onto the roofs.',
                '**Install the model pack once** - a server only sends the map, not its models: download from [github.com/stylebarltd/cl_angkorwat](https://github.com/stylebarltd/cl_angkorwat) and unzip `cubeladder_khmer_pack.zip` into `packages/models/mapmodels/`. Without it the roofs and towers are missing.',
                '**QR hunt:** two QR codes are hidden in the temple. Find one, scan it off your screen with your phone and you level up on cubeLadder. Every code is a point: 1 point unlocks your own colour and tagline on your share card, 2 points a short text about yourself on your player page. More unlocks with every new map - 10 codes in total. (The code on the cubeLadder logo cube just links to the site.)',
            ],
        ],
        [
            'date' => '2026-10-27',
            'title' => 'QR codes unlock things',
            'link' => '/players/profile',
            'items' => [
                'Every hidden QR code you find in our maps is a point, and points unlock things on your profile. 1 point: pick the colour of your share card and add a tagline after your name. 2 points: write a short text about yourself on your player page. More unlocks come with more maps - your profile shows them all.',
                'Editing your profile works from anywhere now: if cubeLadder does not recognise your connection, your profile page shows a code - say it in a game and that browser is yours for a year.',
            ],
        ],
        [
            'date' => '2026-10-27',
            'title' => 'Something is hidden in cl_angkorwat',
            'items' => [
                'Two QR codes are hidden in the temple. Scan one with your phone and you level up on cubeLadder: your level shows as a badge on your profile, and the QR hunters list who found what first. Not part of the ladder - just for the explorers. The cubeLadder logo\'s code is not one of them.',
            ],
        ],
        [
            'date' => '2026-10-26',
            'title' => 'Privacy: less data, and a privacy page',
            'link' => '/privacy',
            'items' => [
                'cubeLadder no longer keeps the game chat. Only a link code like cl-48213 is saved, and only for a day. Because of that, the "said gg" count is gone from player pages.',
                'Old server logs are deleted after 30 days, your IP address 90 days after your last game, and inbox messages after 12 months.',
                'The site no longer loads anything from other websites until you click: the Discord widget on the About page and the map background on the player map wait for your click.',
                'Everything is explained on the new privacy page: the shield icon at the top of every page.',
            ],
        ],
        [
            'date' => '2026-10-26',
            'title' => 'Aim trainer says "guest" although you play here?',
            'link' => '/play',
            'items' => [
                'Some connections (VPNs, some internet providers, phones) reach the website from a different address than the game, so cubeLadder could not tell who you are. The aim trainer page now shows you a code like cl-48213: say it in the chat of any game on a cubeLadder server, and within about 10 minutes the page recognises you by itself - on that browser for a year, also on your phone.',
            ],
        ],
        [
            'date' => '2026-10-25',
            'title' => 'New servers on the ladder: the Vortex CTF servers',
            'link' => '/live',
            'items' => [
                'Games on Vortex CTF USA West, USA East, Brazil, Germany and Singapore count for the ladder from today on. The servers are on the Live page too.',
            ],
        ],
        [
            'date' => '2026-10-24',
            'title' => 'Aim trainer: weekly achievement and Hall of Fame',
            'link' => '/players/hall_of_fame/aim-trainer',
            'items' => [
                'The best aim trainer round of the week is a weekly achievement now, like Most points or Best K/D: a Sharpshooter badge next to your name for a week, a message in your inbox and a line in the Discord achievements post.',
                'The all-time top 10 is a Hall of Fame category (/players/hall_of_fame/aim-trainer) with its own share card, and your best round sits with your personal records on your player page. Entering the top 10 or beating your own record makes the Hall of Fame news in Discord.',
                'After a round the result tells you where you stand all time, not only this week.',
                'The pop-up names the streak bonus ("+30 HEADSHOT + STREAK"), and the points per hit are in a table next to the boards.',
                'On a phone the page shows the boards and the points only - the game itself is played with a mouse.',
            ],
        ],
        [
            'date' => '2026-10-21',
            'title' => 'Share the aim trainer',
            'link' => '/play',
            'items' => [
                'Post cubeladder.ovh/play in Discord or WhatsApp and the link shows its own card: the all-time top 10 and this week\'s leader to beat. Free places say "your name here?" - go take one.',
            ],
        ],
        [
            'date' => '2026-10-21',
            'title' => 'Aim trainer',
            'link' => '/play',
            'items' => [
                'Waiting for a server to fill up? 40 seconds of targets on our maps: head 20, body 10, every 5 hits in a row +10. The best round of the week and of all time go on a board - just for fun, not part of the ladder.',
                '5 grenades per round (right-click or G, on a phone tap the grenade): 15 per gib, +10 for every further gib of the same grenade - wait until they stand close together.',
                'With sound: a pistol shot for every hit, "Headshot!" for every headshot and an explosion for every grenade - the button under the game turns it off.',
            ],
        ],
        [
            'date' => '2026-10-21',
            'title' => 'Weapon icons and Hall of Fame pictures',
            'items' => [
                'The live kill feed shows the weapon of every kill, and its own icon for headshots, knife kills, gibs, teamkills and flags. Players are in their team\'s colour: CLA red, RVSF blue.',
                'Hall of Fame news in Discord now comes with a picture: the new top 10 with every value, the players the news is about highlighted. Flag Helper also shows how many steals and returns made the score.',
                'Every Hall of Fame category has its own link now (e.g. /players/hall_of_fame/flag-helper) and a Share button: the link shows the category\'s top 10 as a picture in Discord, WhatsApp & co.',
            ],
        ],
        [
            'date' => '2026-10-20',
            'title' => 'Live: win chance, highlights and the final whistle',
            'link' => '/live',
            'items' => [
                'Win chance on live CTF games: a bar above the teams, from the teams\' ratings and the flag lead - early on a lead means little, in the last minutes it decides. How it works is on the About page.',
                'Highlights while you watch: hat-tricks, a map\'s flag record in danger or broken, career milestones in reach - and who is on fire (5+ frags without dying).',
                'Rating and rank next to every player in the live scoreboard; hover for their player type.',
                'When a game ends: the winner big, the top player, and an upset badge when the weaker team won.',
            ],
        ],
        [
            'date' => '2026-10-20',
            'title' => 'See who\'s watching, and other AC servers',
            'link' => '/live',
            'items' => [
                'Live match pages now show how many people are following the game on cubeladder.ovh right now, you included - players who are logged in by name, everybody else as guests. Spectators in the game are listed separately, as before.',
                'The "this game on the ladder" link on a live match no longer points to the previous round when the same map is played again.',
                'Other AC servers: the Live page now lists the other public AssaultCube servers too, busiest first - also the empty ones, like the server browser in the game.',
            ],
        ],
        [
            'date' => '2026-10-19',
            'title' => 'Keep the flag, name changes and B[] New York',
            'items' => [
                'Your flags now come straight from the server\'s scoreboard in every flag mode, so they match what you saw in the game. Keep the flag: every 15 seconds you carry the flag is a flag (before, a whole carry was one). Hunt the flag: a hunt while you carry the flag counts 2, as on the server. Each flag is still worth 5 points.',
                'Most Flags scored (Hall of Fame, map records and the weekly award) counts capture the flag games only - a hunt or 15 seconds of carrying isn\'t a capture.',
                'Changing your name during a game no longer loses your stats from that moment on - also when you joined as "unarmed" and picked your name later.',
                'Games on the B[] New York server showed up 6 hours too early - its log runs on New York time. They now sit at the right time between the other servers\' games, and get their accuracy and damage too.',
                'Leaving during the end-of-game scoreboard no longer takes your flags and frags out of your team\'s result. The server drops whoever left from its final totals, so a won game could show up as lost.',
            ],
        ],
        [
            'date' => '2026-10-15',
            'title' => 'Trends and the busiest hours',
            'link' => '/stats',
            'items' => [
                'Community stats: this week so far against last week, players and games week by week, and how many newcomers come back.',
                'A heatmap of every day and hour, in your own time zone: see when the servers are full before you join.',
            ],
        ],
        [
            'date' => '2026-10-15',
            'title' => 'Community stats',
            'link' => '/stats',
            'items' => [
                'Where do all those players on the front page come from? Click the numbers: the new stats page shows how many play regularly, how many are online at once by time of day, month by month and by server.',
            ],
        ],
        [
            'date' => '2026-10-15',
            'title' => 'Accuracy',
            'items' => [
                'Game scoreboards show each player\'s accuracy (acc): the damage you did out of the damage your shots could have done, as the server counts it. The damage itself has its own column (dmg) on wide screens.',
                'Player pages show your accuracy over all games with it - hover for your damage per minute.',
                'It comes from the live view, so it starts with today\'s games, and clan matches (match mode) have none - the server keeps it secret there.',
            ],
        ],
        [
            'date' => '2026-10-15',
            'title' => 'Minute by minute',
            'items' => [
                'Game pages: the score over the whole game as a chart, and a slider to see the scoreboard of every minute - who scored when, and everyone\'s ping.',
                'Game pages also list the votes of the game: map, kick, ban, shuffle and mastermode votes, who called them and whether they passed.',
                'Player pages: your average ping over the last 90 days (hover it for each server).',
                'Hunt the flag: hunting the flag now counts as a flag scored (5 points), like it shows in the game. Getting their flag carrier while your team doesn\'t have their flag on a player ("failed to score") gives 1 point.',
                'New games only - the servers\' minute scoreboards were not kept before.',
            ],
        ],
        [
            'date' => '2026-10-12',
            'title' => 'B[] New York joins the ladder!',
            'items' => [
                "Barry's | B[] | New York server is now a ladder server: games there count for the ranking, Hall of Fame, achievements and milestones, just like aCKa, Banana and POTATO.",
                'Our first server in America - good ping for players from North and South America.',
                'Join: /connect 107.173.23.18 28763 - or find it on the Live page.',
                'Thanks to Barry for bringing it back!',
            ],
        ],
        [
            'date' => '2026-10-12',
            'title' => 'Merge your old profile',
            'items' => [
                'Two profiles of yours (another PC, a reinstall)? Open the old one and click "This was my profile" - an admin merges it into your current profile with all games, points and awards, and you get a message when it is done.',
                'After the merge both PCs log in to the same profile. Links to the old profile lead to the new one.',
            ],
        ],
        [
            'date' => '2026-10-12',
            'title' => 'Points fix for March',
            'items' => [
                'Games played 9 - 27 March 2026 counted headshots and knife kills as 1 point instead of 2. Fixed: 8,642 points added back to 260 players.',
            ],
        ],
        [
            'date' => '2026-10-12',
            'title' => 'Placement bonus',
            'items' => [
                'Free-for-all games (DM, OSOK, LSS, KTF, PF, survivor): 1st place gets +20 points, 2nd +15, 3rd +10. 1st and 2nd need 4+ players, 3rd 5+. Counted for all earlier games too.',
                'The scoreboard shows the bonus next to the points, e.g. 112 +20 - see About.',
            ],
        ],
        [
            'date' => '2026-10-11',
            'title' => 'Game cards',
            'items' => [
                'Games is now a page of game cards, last played first: the map, the result, the top 3 players, server, players and minutes - 50 per page. Click a card to open the game.',
                'On a game page the arrows (and the ← → keys) go on in the same order: ← the newer game, → the older one.',
            ],
        ],
        [
            'date' => '2026-10-11',
            'title' => 'Ranking by rates',
            'items' => [
                'All Time Ranking: the stat columns are now rates instead of totals, so they show who is good, not only who plays the most - kills per 10 minutes, headshot / grenade / knife kills in % of your kills, flags per hour, teamkills per 100 kills (fewest first) and points per game. The total stays small under each number.',
                'The "Totals" switch next to the region filter shows the year\'s totals as before. Sorting by a rate needs 5 hours played this year.',
            ],
        ],
        [
            'date' => '2026-10-11',
            'title' => 'Share a game',
            'items' => [
                'Game pages: a "Share result" button, with a preview of the result picture - copy the link (Discord shows the scoreboard), WhatsApp, Telegram, X, Facebook, Reddit or download the picture.',
            ],
        ],
        [
            'date' => '2026-10-11',
            'title' => 'Browse the players',
            'items' => [
                'Player pages: arrows on the left and right to the previous and next player by CTF rating - hover for their picture, name, flag and rank. Also the ← and → keys (on the Games tab they still flip through the games).',
                'The name and flag now sit in one row above the picture.',
            ],
        ],
        [
            'date' => '2026-10-11',
            'title' => 'Skill trend',
            'items' => [
                'The skill rating now has a trend arrow, like the CTF rating: ▲ when your last 10 games are clearly better than your last 100, ▼ when they are worse. In the rankings, on the player page, the hover card and the shared card.',
            ],
        ],
        [
            'date' => '2026-10-11',
            'title' => 'Upsets and giant slayers',
            'items' => [
                'Game pages and the Discord results: the "Upset of the game" - when a much weaker player (3+ skill lower) wins the duel against a much stronger one, e.g. 5-2 in kills on each other.',
                'Player pages: "Giant slayer" - your duels won against much stronger players, the biggest ones first.',
            ],
        ],
        [
            'date' => '2026-10-11',
            'title' => 'Skill rating',
            'items' => [
                'New: the skill rating (0-10) - your individual rating in every mode, next to the CTF rating. It counts your kills (headshot, knife and grenade kills a bit more) and your K/D most, plus flags (scored, taken, returned), kill streaks, a little team wins and how strong the lobby was. See About.',
                'Rankings: a new "Skill" column - sort by it to see the best fighters. Also on the player page, the hover card and the shared player card.',
            ],
        ],
        [
            'date' => '2026-10-11',
            'title' => 'Share your card',
            'items' => [
                'Player pages: a "Share card" button - copy the link for Discord, or share to WhatsApp, Telegram, X, Facebook and Reddit, or download the card. On phones it opens the share menu with the card picture.',
                'Rankings and Hall of Fame: your character shows as a small emblem next to your name - hover it for the full title.',
                'All Time Ranking, Hall of Fame, map and game pages: hovering a name now shows a mini player card in the style of the shared card - tier frame, character, rating and stats.',
            ],
        ],
        [
            'date' => '2026-10-11',
            'title' => 'More weapon icons',
            'items' => [
                'Weapons: a second gun now shows from 40% of your main gun\'s kills (was 65%), knife and grenade from 12% (was 20%) - more players get more than one weapon. Shotgun "peppered" kills now count too.',
                'Pistol kills now count for the weapon icons too - a pistol-heavy game shows the pistol.',
            ],
        ],
        [
            'date' => '2026-10-11',
            'title' => 'Characters and epic player cards',
            'items' => [
                'Characters: the top 10% in headshots, knife kills, grenade kills, pistol kills or kill streaks become Headhunter, Butcher, Bomber, Pistolero or Berserker - with an emblem on their player page and card. The #1 in each is "The Butcher" & co.',
                'Player cards now get more epic with the CTF rating: Silver from 5.0, Gold from 6.0, Diamond from 7.0 and Legend from 8.0 - frames, glow, light rays and sparkles.',
            ],
        ],
        [
            'date' => '2026-10-10',
            'title' => 'New player cards',
            'items' => [
                'Sharing a player page in Discord, WhatsApp & co. now shows a new card: CTF rating and trend, type, rank, weapons of choice on the favourite map, attack / defense / combat and the totals - kills, flags, wins and MVPs.',
            ],
        ],
        [
            'date' => '2026-10-10',
            'title' => 'Map rankings explained',
            'items' => [
                'Map pages: the best CTF rating list counts players with 10 rated CTF games on that map - your own stats show how many you have, e.g. "5 of 10 games to be ranked".',
                'About: the points table shows the weapon of every kill type.',
            ],
        ],
        [
            'date' => '2026-10-10',
            'title' => 'Fairer games and a quieter Discord',
            'items' => [
                'Fairer stats: team games where a team had one player or none for half of the game no longer count - 362 earlier games are marked "not counted".',
                'Keep the flag: one flag per carry - holding the flag longer does not add more.',
                'Only one post still makes a sound: when a game starts while all ladder servers were empty - time to join!',
                'Game results, milestones, Hall of Fame news, weekly achievements and site updates now arrive silently.',
                'Milestone posts now show the player\'s card.',
            ],
        ],
        [
            'date' => '2026-10-10',
            'title' => 'Only active players in the rankings',
            'items' => [
                'Players without a game in the last 90 days are inactive: they leave the All Time Ranking, the CTF rating and the map ratings, and are back with their next game.',
                'Their Hall of Fame records stay, marked inactive - and their player pages say so too.',
                'Keep the flag and team keep the flag games now count every score as a flag scored - earlier games got their flags filled in.',
            ],
        ],
        [
            'date' => '2026-10-10',
            'title' => 'New player pages, hover cards and the best by country',
            'items' => [
                'All-Rounders now show their specialization - Attack (flag play), Defense (returns) or Combat (K/D and frags) - on player pages, in the All Time Ranking and in link previews.',
                'Every game and every map can now have two pictures: games show one or the other, new pictures for Casa, Favela, Kasa, Rapier, Syria, Village and VM Village.',
                'Maps show how often CLA and RVSF win there - on Favela RVSF wins two of three games.',
                'the last 100 got the CTF rating column and the player types too, and the Hall of Fame shows each player\'s rating, rank and type.',
                'Player pages are tidier: the header with your weapons of choice and CTF rating, fun facts right under it, and the rest in three tabs - Overview, Milestones & awards, Games.',
                'Points, K/D and your CTF rating are now one chart, oldest to newest game - kills and flags can be switched on in its legend, and a click on a game opens it in the recent games below.',
                'Last week\'s best (Best K/D, Most flags, Top scorer ...) now show as blue badges next to the player\'s flag in the rankings, the Hall of Fame and on player pages.',
                'Maps: your own stats now show your average CTF rating on that map, compared with your overall rating - and hovering any player on a map page shows the same for them, with their CTF rating and type.',
                'Maps: the top 12 is now ranked by CTF rating on that map (from 10 rated games) instead of total points.',
                'Rankings: hover a player\'s name for a small player card - CTF rating, type, attack / defense / combat, weapons of choice and totals.',
                'All Time Ranking: filter by continent or country - who is the best in Europe, in South America, in Brazil? (from 1,000 points this year)',
                'Calmer, darker backgrounds on player pages, the front page, the rankings and the Hall of Fame - easier to read.',
                'Player pages show your weapons of choice with big icons and their share of your kills, and the link preview card shows them too - with the cubeLadder logo.',
            ],
        ],
        [
            'date' => '2026-10-09',
            'title' => 'New: milestones and fun facts',
            'items' => [
                'Player pages have a milestone wall: hours, games, days, maps, kills, headshots, knife and grenade kills, flags scored, returned and stolen, wins, win streaks and MVPs - each from Bronze up to Legend, with the date you reached it and how far it is to the next one.',
                'Specials: Marathon, Map addict, Tourist, Untouchable, Hat-trick and Super hat-trick.',
                'Fun facts: how many players and countries you have met, your most played teammate, favourite server and weekday, how often you said gg and more.',
                'Big milestones (Gold and up) are announced in our Discord #results channel.',
                'Weekly achievements on player pages now also list your "Best on map" wins, with the map.',
            ],
        ],
        [
            'date' => '2026-10-09',
            'title' => 'New: CTF rating and player types',
            'items' => [
                'Every player with 20+ CTF games now has a CTF rating from 0 to 10 (5.0 is the average player) on their player page - how much they help their team win, not just how many points they make.',
                'It counts flag play most, then K/D, the team result and discipline - per minute and against the others in the same game. Headshots barely decide CTF games, so they do not count extra.',
                'Your player type: All-Rounder, Flag Runner, Defender, Fragger, or Offensive / Defensive Team Player - plus your favourite weapon.',
                'Every CTF scoreboard shows each player\'s rating for that one game (rtg column).',
                'How it works: About page, "CTF rating & player types".',
            ],
        ],
        [
            'date' => '2026-10-09',
            'title' => 'New inbox',
            'items' => [
                'Weekly achievements arrive as cards: the week, your score in big numbers, and the map in the background for map champions.',
                'New messages are marked "new", and you can reply straight from the inbox.',
                'News from cubeLadder, like the invite to our Discord, shows as its own card.',
                'Fixed the stray "\n" in achievement messages.',
            ],
        ],
        [
            'date' => '2026-10-09',
            'title' => 'Fair play: inaccurate games',
            'items' => [
                'Games where flags were scored against an empty team (everyone else left) no longer count anywhere - rankings, Hall of Fame, achievements.',
                'Such games are marked "not counted" in your recent games; records set in them show as "not qualified".',
                'Old games were checked against the server logs: 7 games were taken out.',
                'Joining a game for less than 3 minutes no longer counts as a game played and no longer sets "best K/D" records (kills and points still count). Every scoreboard now shows the minutes played.',
                'New About page (the ? in the menu) with all rules, points, credits and this changelog.',
            ],
        ],
        [
            'date' => '2026-10-09',
            'title' => 'cubeLadder - a new look',
            'items' => [
                'New logo: a hand-drawn cube in a blue splash, with a ladder leaning on it.',
                'Games look like the in-game scoreboard: full-screen map with the stats on top.',
                'Team games show CLA (red) and RVSF (blue) side by side with the final team score and the winner.',
                'Arrows (or the arrow keys) jump to the previous / next game.',
                'Search is now in the header on phones too.',
                'Live is now an icon next to search that slowly pulses green while a game is on air (on phones it stays in the menu); the Live page shows the running map full-screen behind the scoreboard.',
                'Maps: full-screen map pages with records, top players and weekly winners, plus a map picker with thumbnails to jump to any of the maps played.',
                'Maps: recognised players see their own stats on each map - place, points, games and time, K/D, flags, headshots and best game.',
                'All Time Ranking in the same scoreboard style - click a column to sort by it.',
                'Join our Discord (link on the front page) for live game stats of ladder games and inters.',
                'New Discord #results channel: the final scoreboard of every finished game, with the winner, best player, most frags and flags.',
                'See who is on our Discord right now: online members on the front page, the Discord widget on the About page.',
                'Discord live channel: every running game is shown as a scoreboard picture (map, CLA vs RVSF, flags, frags, deaths), with buttons to open the live pages.',
                'Player pages: your most played map as background, personal records next to your top 10 nemesis and top 10 prey, weekly achievements and your last-100 stats.',
                'Player pages show your total time played and your time in the last 100 games.',
                'Recent games on your player page look like the game pages - flip through them with the arrows, your row is highlighted.',
                'Live: pick a server from a dropdown with map thumbnails, like on the maps page.',
                'Hall of Fame: one full-screen page per category - flip through with the arrows. It also loads much faster now.',
                'New front page: Hall of Fame record holders and last week\'s achievements at a glance.',
                'Your name in the menu opens your player page; from there "Edit profile" (only from the IP you play from) lets you pick an avatar or choose "Don\'t track me".',
            ],
        ],
        [
            'date' => '2026-09-09',
            'title' => 'Personal records',
            'items' => [
                'Player pages show your best game in every Hall of Fame category.',
            ],
        ],
        [
            'date' => '2026-09-02',
            'title' => 'Live page',
            'items' => [
                'Live server list with a match view per server, kill feed and the busiest server picked for you.',
                'Nemesis stats: who kills you most and whom you kill most.',
            ],
        ],
        [
            'date' => '2026-08-30',
            'title' => 'Kill streaks',
            'items' => [
                'Longest kill streak per game, with its own Hall of Fame category.',
            ],
        ],
    ],
];
