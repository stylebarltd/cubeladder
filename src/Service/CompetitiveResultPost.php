<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Core\Configure;
use Cake\Http\Client;
use Cake\Http\Client\FormData;

/**
 * The result of an Inter Game in the Discord results channel
 * (Ladder.competitive.results_webhook, else Ladder.discord.results.webhook):
 * the game's match card (CompetitiveCards / CompetitiveCardImage) with what
 * happened, the man of the match and links to the game and the ladder. A
 * silent message, like the ladder games' results.
 *
 * CompetitiveTracker posts every game that counts when it ends;
 * bin/cake discord_comp_result posts one by hand.
 */
class CompetitiveResultPost
{
    public static function webhook(): ?string
    {
        return ((string)(Configure::read('Ladder.competitive.results_webhook') ?: Configure::read('Ladder.discord.results.webhook'))) ?: null;
    }

    /**
     * @return array{0: array, 1: string, 2: string}|null [payload, filename, JPEG], null when there is no such game
     */
    public function build(string $gameId): ?array
    {
        $card = CompetitiveCards::game($gameId);
        if (!$card) {
            return null;
        }
        $site = rtrim((string)(Configure::read('Ladder.discord.site') ?: 'https://cubeladder.ovh'), '/');
        $names = fn(string $t) => implode(', ', array_map(fn($p) => self::plain($p['name']), $card['teams'][$t]['players']));
        $lines = ['**' . self::plain($card['headline']) . '**', '🔴 ' . $names('CLA'), '🔵 ' . $names('RVSF')];
        if ($card['mvp']) {
            $lines[] = '⭐ Man of the match: **' . self::plain($card['mvp'][0]) . '** · ' . $card['mvp'][1];
        }
        if ($card['note']) {
            $lines[] = '📈 ' . self::plain($card['note']);
        }
        $url = $site . '/competitive/game/' . $gameId;
        $filename = 'inter_game.jpg';
        $button = fn(string $label, string $link, string $emoji) => ['type' => 2, 'style' => 5, 'label' => $label, 'url' => $link, 'emoji' => ['name' => $emoji]];
        $payload = [
            'username' => 'cubeLadder Results',
            'avatar_url' => $site . '/img/brand/cubeladder-discord-icon-512.png',
            'embeds' => [[
                'title' => sprintf('👑 Inter Game · %s — CLA %d : %d RVSF', $card['map'], $card['score'][0], $card['score'][1]),
                'url' => $url,
                'description' => implode("\n", $lines),
                'color' => 0xEAB308,
                'footer' => ['text' => $card['meta']],
                'image' => ['url' => 'attachment://' . $filename],
            ]],
            'attachments' => [['id' => 0, 'filename' => $filename]],
            'allowed_mentions' => ['parse' => []],
            'flags' => 4096, // SUPPRESS_NOTIFICATIONS: posted without a ping or sound
            'components' => [[
                'type' => 1,
                'components' => [
                    $button('Game details', $url, '📊'),
                    $button('Inter Games ladder', $site . '/competitive', '👑'),
                ],
            ]],
        ];

        return [$payload, $filename, (new CompetitiveCardImage())->game($card)];
    }

    /** Posts the game; the Discord answer's status text, or why nothing was sent */
    public function post(string $gameId): string
    {
        $webhook = self::webhook();
        if (!$webhook) {
            return 'no results webhook configured';
        }
        $built = $this->build($gameId);
        if (!$built) {
            return 'no such game';
        }
        [$payload, $filename, $jpeg] = $built;
        $form = new FormData();
        $json = $form->newPart('payload_json', (string)json_encode($payload));
        $json->type('application/json');
        $form->add($json);
        $file = $form->newPart('files[0]', $jpeg);
        $file->filename($filename);
        $file->type('image/jpeg');
        $form->add($file);
        $res = (new Client(['timeout' => 20]))->post($webhook . '?wait=true&with_components=true', (string)$form,
            ['headers' => ['Content-Type' => $form->contentType()]]);

        return $res->isOk() ? 'posted' : 'Discord: HTTP ' . $res->getStatusCode() . ' ' . $res->getStringBody();
    }

    /** A name as Discord text: no markdown, no mention */
    private static function plain(string $s): string
    {
        return strtr($s, ['*' => "\u{2217}", '_' => "\\_", '`' => "\u{2CB}", '|' => "\\|", '~' => "\\~", '@' => "@\u{200B}"]);
    }
}
