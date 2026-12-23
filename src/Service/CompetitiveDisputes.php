<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;

/**
 * Reported results of Inter Games (comp_disputes). Only a game that counts
 * without its final scoreboard having been seen (comp_games.note,
 * CompetitiveTracker::UNSEEN_NOTE) can be reported, and only by a player of
 * that game with a ladder profile, once. An admin has the last word
 * (Admin -> Competitive): the result stays, or the game no longer counts
 * and the Elo is recalculated.
 */
class CompetitiveDisputes
{
    /** comp_games.reason of a game an admin took out after a report */
    public const REASON = 'result reported as wrong: not counted (admin)';

    private Connection $conn;

    public function __construct(?Connection $conn = null)
    {
        $this->conn = $conn ?? ConnectionManager::get('default');
    }

    /** Can this game's result be reported at all? */
    public static function open(array $game): bool
    {
        return !empty($game['counted']) && !empty($game['note']);
    }

    /**
     * What the game page shows $playerId (null = not logged in):
     * can (may report now), mine (reported already), count (open reports).
     *
     * @return array{can: bool, mine: bool, count: int}
     */
    public function state(array $game, ?string $playerId): array
    {
        $rows = $this->conn->execute(
            'SELECT player_id FROM comp_disputes WHERE comp_game_id = ? AND decision IS NULL', [$game['id']])->fetchAll('assoc');
        $mine = $playerId !== null && in_array($playerId, array_column($rows, 'player_id'), true);
        $decided = (bool)$this->conn->execute(
            'SELECT 1 FROM comp_disputes WHERE comp_game_id = ? AND decision IS NOT NULL LIMIT 1', [$game['id']])->fetchColumn(0);

        return [
            // once an admin decided, the result is final
            'can' => self::open($game) && !$decided && !$mine && $playerId !== null && $this->played((string)$game['id'], $playerId),
            'mine' => $mine,
            'count' => count($rows),
        ];
    }

    /** Was this ladder profile a player of the game? */
    private function played(string $gameId, string $playerId): bool
    {
        return (bool)$this->conn->execute(
            'SELECT 1 FROM comp_player_stats WHERE comp_game_id = ? AND player_id = ? LIMIT 1', [$gameId, $playerId])->fetchColumn(0);
    }

    /** A player reports the result; false when they may not (state()['can']) */
    public function add(array $game, string $playerId, string $text): bool
    {
        if (!$this->state($game, $playerId)['can']) {
            return false;
        }
        $text = mb_substr(trim($text), 0, 255);
        $this->conn->execute(
            'INSERT IGNORE INTO comp_disputes (comp_game_id, player_id, text, created) VALUES (?, ?, ?, ?)',
            [$game['id'], $playerId, $text !== '' ? $text : null, gmdate('Y-m-d H:i:s')]);

        return true;
    }

    /**
     * The reports waiting for an admin, by game, oldest first.
     *
     * @return list<array{game: array, reports: list<array>}>
     */
    public function pending(): array
    {
        $out = [];
        foreach ($this->conn->execute(
            'SELECT d.comp_game_id, d.text, d.created, p.name FROM comp_disputes d
             LEFT JOIN players p ON p.id = d.player_id
             WHERE d.decision IS NULL ORDER BY d.created')->fetchAll('assoc') as $r) {
            $out[$r['comp_game_id']]['reports'][] = $r;
        }
        foreach ($out as $id => &$o) {
            $o['game'] = $this->conn->execute('SELECT * FROM comp_games WHERE id = ?', [$id])->fetch('assoc') ?: ['id' => $id];
        }
        unset($o);

        return array_values($out);
    }

    /**
     * The admin's decision on a game's reports: $uncount = the game no longer
     * counts (Elo recalculated), else the result stays. Final either way.
     */
    public function decide(string $gameId, bool $uncount): void
    {
        if ($uncount) {
            $this->conn->execute('UPDATE comp_games SET counted = 0, reason = ? WHERE id = ?', [self::REASON, $gameId]);
            (new CompetitiveRatings())->recalculate();
        }
        $this->conn->execute(
            'UPDATE comp_disputes SET decision = ?, decided_at = ? WHERE comp_game_id = ? AND decision IS NULL',
            [$uncount ? 'uncounted' : 'kept', gmdate('Y-m-d H:i:s'), $gameId]);
    }
}
