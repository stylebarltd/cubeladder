<?php
declare(strict_types=1);

namespace App\Command;

use App\Service\MilestoneService;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Core\Configure;
use Cake\Http\Client;
use Cake\Http\Client\FormData;
use Cake\I18n\DateTime;
use Throwable;

/**
 * Rebuilds player_milestones and player_milestone_progress (MilestoneService)
 * after every import, and announces new Gold-and-up milestones of tracked
 * players in the Discord achievements channel, one embed per player with
 * their preview card as an attachment (Ladder.discord.achievements.webhook,
 * the results channel when there is none).
 *
 * "New" = not in the table before this run; the very first run (empty
 * table) announces nothing, and only milestones reached in the last
 * ANNOUNCE_DAYS are announced, so a rebuild cannot flood the channel.
 */
class CalculateMilestonesCommand extends Command
{
    private const ANNOUNCE_DAYS = 3;
    private const MAX_LINES = 15;
    private const MAX_EMBEDS = 10;

    public static function defaultName(): string
    {
        return 'CalculateMilestones';
    }

    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser->setDescription('Calculate player milestones and announce new big ones in Discord')
            ->addOption('no-announce', ['help' => 'Store only, post nothing to Discord', 'boolean' => true]);
    }

    public function execute(Arguments $args, ConsoleIo $io): ?int
    {
        $started = microtime(true);
        $result = (new MilestoneService())->compute();
        $connection = $this->fetchTable('PlayerStatsPerGame')->getConnection();

        // what was there before, to find the new ones
        $before = [];
        foreach ($connection->execute('SELECT player_id, milestone, tier FROM player_milestones')->fetchAll('assoc') as $r) {
            $before[$r['player_id'] . '|' . $r['milestone'] . '|' . $r['tier']] = true;
        }
        $new = $before ? array_values(array_filter(
            $result['milestones'],
            fn($m) => !isset($before[$m['player_id'] . '|' . $m['milestone'] . '|' . $m['tier']])
        )) : [];

        $now = DateTime::now();
        $connection->transactional(function ($connection) use ($result, $now) {
            $connection->execute('DELETE FROM player_milestones');
            foreach (array_chunk($result['milestones'], 500) as $chunk) {
                $query = $connection->insertQuery('player_milestones')
                    ->insert(['player_id', 'milestone', 'tier', 'threshold', 'reached_at', 'game_id', 'detail']);
                foreach ($chunk as $row) {
                    $query->values($row);
                }
                $query->execute();
            }
            $connection->execute('DELETE FROM player_milestone_progress');
            foreach (array_chunk($result['progress'], 500, true) as $chunk) {
                $query = $connection->insertQuery('player_milestone_progress')
                    ->insert(['player_id', 'progress', 'calculated_at'], ['calculated_at' => 'datetime']);
                foreach ($chunk as $playerId => $progress) {
                    $query->values(['player_id' => $playerId, 'progress' => json_encode($progress), 'calculated_at' => $now]);
                }
                $query->execute();
            }
        });

        $io->out(sprintf('%d milestones of %d players (%d new) in %.1f s',
            count($result['milestones']), count($result['progress']), count($new), microtime(true) - $started));

        if (!$args->getOption('no-announce')) {
            $this->announce($new, $io);
            $this->announceChristmas($new, $io);
        }

        return self::CODE_SUCCESS;
    }

    /**
     * One quiet Discord line for the tracked players who just earned the
     * "Christmas frag" special (a ladder game on 24, 25 or 26 December).
     */
    private function announceChristmas(array $new, ConsoleIo $io): void
    {
        $webhook = Configure::read('Ladder.discord.achievements.webhook') ?: Configure::read('Ladder.discord.results.webhook');
        $since = date('Y-m-d H:i:s', strtotime('-' . self::ANNOUNCE_DAYS . ' days'));
        $ids = array_values(array_unique(array_column(array_filter($new,
            fn($m) => $m['milestone'] === 'christmas' && $m['reached_at'] >= $since), 'player_id')));
        if (!$webhook || !$ids) {
            return;
        }
        $site = rtrim((string)(Configure::read('Ladder.discord.site') ?: 'https://cubeladder.ovh'), '/');
        $names = [];
        $length = 0;
        $players = $this->fetchTable('Players')->find()->select(['id', 'name'])
            ->where(['id IN' => $ids, 'track' => 1])->orderBy(['name' => 'ASC'])->all()->toList();
        foreach ($players as $i => $p) {
            $link = sprintf('[%s](%s/players/view/%s)', strtr((string)$p->name, ['[' => '(', ']' => ')', '*' => "\u{2217}", '`' => "\u{2CB}"]), $site, $p->id);
            if ($length + strlen($link) > 3500) {
                $names[] = sprintf('and %d more', count($players) - $i);
                break;
            }
            $names[] = $link;
            $length += strlen($link) + 2;
        }
        if (!$names) {
            return;
        }
        try {
            $res = (new Client(['timeout' => 15]))->post($webhook . '?wait=true', (string)json_encode([
                'username' => 'cubeLadder Milestones',
                'avatar_url' => $site . '/img/brand/cubeladder-discord-icon-512.png',
                'embeds' => [[
                    'title' => "\u{1F384} Christmas frag",
                    'description' => 'Played a ladder game over Christmas and earned the badge: ' . implode(', ', $names),
                    'color' => 0xDC2626,
                ]],
                'allowed_mentions' => ['parse' => []],
                'flags' => 4096, // SUPPRESS_NOTIFICATIONS
            ]), ['type' => 'json']);
            $io->out($res->isOk() ? 'Announced ' . count($players) . ' Christmas frag(s)' : 'Discord: HTTP ' . $res->getStatusCode());
        } catch (Throwable $e) {
            $io->err('Discord: ' . $e->getMessage());
        }
    }

    /**
     * One Discord message listing the new Gold+ tiers of tracked players.
     */
    private function announce(array $new, ConsoleIo $io): void
    {
        $webhook = Configure::read('Ladder.discord.achievements.webhook') ?: Configure::read('Ladder.discord.results.webhook');
        $since = date('Y-m-d H:i:s', strtotime('-' . self::ANNOUNCE_DAYS . ' days'));
        $big = array_values(array_filter($new, fn($m) => isset(MilestoneService::MILESTONES[$m['milestone']])
            && $m['tier'] >= MilestoneService::ANNOUNCE_FROM_TIER && $m['reached_at'] >= $since));
        if (!$webhook || !$big) {
            return;
        }

        $players = $this->fetchTable('Players')->find()
            ->select(['id', 'name'])
            ->where(['id IN' => array_unique(array_column($big, 'player_id')), 'track' => 1])
            ->all()->combine('id', 'name')->toArray();
        // highest tiers first; a player who jumped two tiers at once only gets the top one
        usort($big, fn($a, $b) => $b['tier'] <=> $a['tier']);
        $seen = [];
        $byPlayer = [];
        $site = rtrim((string)(Configure::read('Ladder.discord.site') ?: 'https://cubeladder.ovh'), '/');
        foreach ($big as $m) {
            if (!isset($players[$m['player_id']]) || isset($seen[$m['player_id'] . $m['milestone']])) {
                continue;
            }
            $seen[$m['player_id'] . $m['milestone']] = true;
            $def = MilestoneService::MILESTONES[$m['milestone']];
            $byPlayer[$m['player_id']][] = sprintf(
                '%s reached **%s %s** · %s',
                $m['tier'] >= 5 ? '💎' : '🏆',
                number_format((int)$m['threshold']),
                $def['unit'],
                MilestoneService::TIER_NAMES[$m['tier']] ?? ''
            );
        }
        if (!$byPlayer) {
            return;
        }

        // one embed per player (Discord allows 10) with their preview card under it
        $embeds = [];
        $more = count($byPlayer) - self::MAX_EMBEDS;
        foreach (array_slice($byPlayer, 0, self::MAX_EMBEDS, true) as $playerId => $lines) {
            $url = $site . '/players/view/' . $playerId;
            $embeds[] = [
                'title' => strtr($players[$playerId], ['*' => "\u{2217}", '`' => "\u{2CB}"]),
                'url' => $url,
                'description' => implode("\n", array_slice($lines, 0, self::MAX_LINES)),
                'color' => 0xEAB308,
            ];
        }
        // the cards go up as attachments: Discord shows linked webhook images unreliably
        $http = new Client(['timeout' => 15]);
        $files = [];
        foreach (array_slice(array_keys($byPlayer), 0, self::MAX_EMBEDS) as $i => $playerId) {
            try {
                $res = $http->get($site . '/players/card/' . $playerId);
                if ($res->isOk() && str_starts_with($res->getHeaderLine('Content-Type'), 'image/')) {
                    $files[$i] = ['card-' . $i . '.jpg', $res->getStringBody()];
                    $embeds[$i]['image'] = ['url' => 'attachment://card-' . $i . '.jpg'];
                }
            } catch (Throwable $e) {
                $io->err('Card of ' . $playerId . ': ' . $e->getMessage());
            }
        }
        if ($more > 0) {
            $embeds[count($embeds) - 1]['footer'] = ['text' => "… and {$more} more players"];
        }
        $count = array_sum(array_map('count', $byPlayer));

        try {
            $form = new FormData();
            $json = $form->newPart('payload_json', (string)json_encode([
                'username' => 'cubeLadder Milestones',
                'avatar_url' => $site . '/img/brand/cubeladder-discord-icon-512.png',
                'content' => $count === 1 ? '**New milestone**' : '**New milestones**',
                'embeds' => $embeds,
                'allowed_mentions' => ['parse' => []],
                'flags' => 4096, // SUPPRESS_NOTIFICATIONS: no sound in the achievements channel
            ]));
            $json->type('application/json');
            $form->add($json);
            foreach ($files as $i => [$filename, $jpeg]) {
                $part = $form->newPart('files[' . $i . ']', $jpeg);
                $part->filename($filename);
                $part->type('image/jpeg');
                $form->add($part);
            }
            $res = $http->post($webhook . '?wait=true', (string)$form, ['headers' => ['Content-Type' => $form->contentType()]]);
            $io->out($res->isOk() ? 'Announced ' . $count . ' milestone(s)' : 'Discord: HTTP ' . $res->getStatusCode());
        } catch (Throwable $e) {
            $io->err('Discord: ' . $e->getMessage());
        }
    }
}
