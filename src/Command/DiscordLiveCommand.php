<?php
declare(strict_types=1);

namespace App\Command;

use App\Service\DiscordLiveService;
use App\Service\CompetitiveTracker;
use App\Service\LiveStatsRecorder;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Core\Configure;
use Throwable;

/**
 * Update the Discord "live servers" message(s).
 *
 * Ladder.discord describes the default feed; Ladder.discord.feeds adds
 * more channels (each inherits the default settings and overrides its
 * own webhook / servers / …). Every run updates all configured feeds.
 *
 *   bin/cake discord_live                      one update
 *   bin/cake discord_live --every=15           keep running, update every 15 s (screen/systemd)
 *   bin/cake discord_live --every=15 --for=55  refresh every 15 s but exit after ~55 s; meant
 *                                              to be started by cron every minute, so it works
 *                                              on shared hosting that kills long processes
 *   bin/cake discord_live --feed=mys           only this feed (default feed is called "default")
 *   bin/cake discord_live --new                post fresh messages instead of editing the old ones
 */
class DiscordLiveCommand extends Command
{
    /** Seconds between two polls of the competitive servers */
    public const COMP_EVERY = 5;
    /** ... while a game is in its last minute (CompetitiveTracker::closing()): its final scoreboard shows for 10 s */
    public const COMP_EVERY_END = 2;
    /** Seconds the Discord feeds wait at most while a game is in its last minute, so the tracker polls without gaps */
    public const COMP_FEEDS_WAIT = 120;
    /** With --for: minutes a run goes on past its end while a game is in its last minute (pauses stop the clock) */
    public const COMP_EXTEND = 3;

    public static function defaultName(): string
    {
        return 'discord_live';
    }

    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription('Post / refresh the live server status message(s) in Discord')
            ->addOption('every', [
                'help' => 'Keep running and refresh every N seconds (default: run once)',
                'default' => null,
            ])
            ->addOption('for', [
                'help' => 'With --every: exit after N seconds, for cron-restarted runs',
                'default' => null,
            ])
            ->addOption('feed', [
                'help' => 'Only update this feed ("default" or a key of Ladder.discord.feeds)',
                'default' => null,
            ])
            ->addOption('new', [
                'help' => 'Post new messages instead of editing the remembered ones',
                'boolean' => true,
            ]);
    }

    public function execute(Arguments $args, ConsoleIo $io): ?int
    {
        $every = (int)($args->getOption('every') ?? 0);
        $for = (int)($args->getOption('for') ?? 0);
        $forceNew = (bool)$args->getOption('new');
        $only = $args->getOption('feed');

        // Looping runs hold a lock so overlapping cron starts (or a leftover
        // screen session) never edit the same webhook messages concurrently.
        if ($every > 0) {
            $lock = fopen(TMP . 'discord_live_' . ($only ?? 'all') . '.lock', 'c');
            if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
                $io->out('another discord_live run is active - exiting');

                return self::CODE_SUCCESS;
            }
        }

        $services = [];
        foreach ($this->feedConfigs() as $name => $cfg) {
            if ($only !== null && $only !== $name) {
                continue;
            }
            if (empty($cfg['webhook'])) {
                if ($only === $name) {
                    $io->err("Feed '{$name}' has no webhook configured");
                    return self::CODE_ERROR;
                }
                continue;
            }
            $services[$name] = new DiscordLiveService($cfg);
        }
        if (!$services) {
            $io->err($only !== null ? "Unknown feed '{$only}'" : 'No feed has a webhook configured');
            return self::CODE_ERROR;
        }

        $deadline = ($every > 0 && $for > 0) ? time() + $for : null;

        // the competitive ladder (clan match servers, no logs): a poll every
        // COMP_EVERY seconds while waiting and around the feeds' updates, every
        // COMP_EVERY_END in a game's last minute, so its 10-second final
        // scoreboard is seen (CompetitiveTracker)
        $tracker = $every > 0 && $only === null ? new CompetitiveTracker() : null;
        $compTick = function () use ($tracker, $io): void {
            if ($tracker) {
                try {
                    $tracker->tick();
                } catch (Throwable $e) {
                    $io->err('[' . date('H:i:s') . '] competitive: ' . $e->getMessage());
                }
            }
        };
        $waitUntil = function (int $until) use ($tracker, $compTick): void {
            while (($left = $until - time()) > 0) {
                $tick = time();
                $compTick();
                $left = $until - time();
                if ($left <= 0) {
                    break;
                }
                // a game in its last minute: look more often, the final scoreboard is short
                $interval = $tracker && $tracker->closing() ? self::COMP_EVERY_END : self::COMP_EVERY;
                sleep(max(1, min($left, $interval - (time() - $tick))));
            }
        };
        $extended = 0;
        $closingSince = null;

        do {
            $started = time();
            $failed = false;
            // the Inter Games tracker comes first: a feed update takes up to 10 s without a poll, as long as a
            // final scoreboard shows. While a game is in its last minute the Discord feeds (and the live stats
            // that ride on their polls) wait, at most a minute or so per game; the tracker polls on (waitUntil)
            $compTick();
            // ... but not for longer than COMP_FEEDS_WAIT: a paused clan game stands in its last minute for long
            $closingSince = $tracker !== null && $tracker->closing() ? ($closingSince ?? time()) : null;
            $paused = $closingSince !== null && time() - $closingSince < self::COMP_FEEDS_WAIT;
            if ($paused) {
                $io->out('[' . date('H:i:s') . '] feeds wait: an Inter Game is ending');
            }
            foreach ($paused ? [] : $services as $name => $service) {
                // also between the feeds: their updates take seconds
                $compTick();
                if ($closingSince === null && $tracker !== null && $tracker->closing()) {
                    break; // a game just entered its last minute: the other feeds wait too
                }
                try {
                    // countdown in the message: a little margin, so the next
                    // edit arrives before it reaches zero (cron restart, polling)
                    $r = $service->update($forceNew, $every > 0 ? $every + 3 : null);
                    $io->out(sprintf(
                        '[%s] %s: %s message %s – %d online, %d players',
                        date('H:i:s'), $name, $r['action'], $r['message_id'], $r['online'], $r['players']
                    ));
                } catch (Throwable $e) {
                    $io->err('[' . date('H:i:s') . "] {$name}: " . $e->getMessage());
                    $failed = true;
                }
            }
            // damage / accuracy of the ladder games, which the logs don't have (only from a fresh poll:
            // LiveStatsRecorder bridges a wait of up to RUN_GAP seconds)
            if (!$paused) {
                $polled = [];
                foreach ($services as $service) {
                    $polled += $service->lastPoll;
                }
                try {
                    (new LiveStatsRecorder())->record($polled);
                } catch (Throwable $e) {
                    $io->err('[' . date('H:i:s') . '] live stats: ' . $e->getMessage());
                }
            }

            $forceNew = $forceNew && $paused;
            if ($every > 0) {
                if ($deadline !== null && time() + $every >= $deadline) {
                    // the competitive polls go on until the run ends
                    $waitUntil($deadline);
                    // not in the middle of a game's end: the gap until cron's next start is where final
                    // scoreboards were missed. Another minute (cron's start in between finds the lock taken)
                    if ($tracker && $tracker->closing() && $extended < self::COMP_EXTEND) {
                        $extended++;
                        $deadline += 60;
                        continue;
                    }
                    break;
                }
                // fixed rhythm: the run time is part of the interval
                $waitUntil($started + $every);
            }
        } while ($every > 0);

        return $failed ? self::CODE_ERROR : self::CODE_SUCCESS;
    }

    /**
     * Default feed + Ladder.discord.feeds, each merged over the defaults.
     *
     * @return array<string, array>
     */
    private function feedConfigs(): array
    {
        $base = Configure::read('Ladder.discord') ?: [];
        $feeds = (array)($base['feeds'] ?? []);
        unset($base['feeds']);

        $configs = ['default' => $base];
        foreach ($feeds as $name => $feed) {
            // 'like' => another feed: the same posts in one more channel (own webhook, own state)
            $like = isset($feed['like']) ? (array)($feeds[$feed['like']] ?? []) : [];
            unset($like['state'], $like['webhook']);
            $cfg = (array)$feed + $like + $base;
            // never share the default feed's state file
            if (empty($feed['state'])) {
                $cfg['state'] = TMP . 'discord_live_' . $name . '.json';
            }
            $configs[$name] = $cfg;
        }

        return $configs;
    }
}
