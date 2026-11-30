<?php
use Migrations\BaseMigration;

class PlayerClanTags extends BaseMigration
{
    /**
     * Protected clan tags (App\Service\ClanTags, Ladder.protectedTags):
     * - players.clan_tag: the tag this profile may carry (set by the admin on the player's page);
     * - players.game_name: the name as played, while the site shows it without the tag.
     *
     * Every profile that carries a protected tag today starts as a member, so nobody
     * loses the tag with the deploy: the admin unticks those who are not.
     */
    public function up(): void
    {
        $this->table('players')
            ->addColumn('game_name', 'string', ['limit' => 64, 'null' => true, 'default' => null, 'after' => 'name'])
            ->addColumn('clan_tag', 'string', ['limit' => 16, 'null' => true, 'default' => null, 'after' => 'game_name'])
            ->update();

        foreach ($this->fetchAll('SELECT id, name FROM players WHERE name IS NOT NULL') as $p) {
            $tag = \App\Service\ClanTags::tagOf((string)$p['name']);
            if ($tag !== null) {
                $this->execute('UPDATE players SET clan_tag = ? WHERE id = ?', [$tag, $p['id']]);
            }
        }
    }

    public function down(): void
    {
        $this->execute('UPDATE players SET name = game_name WHERE game_name IS NOT NULL');
        $this->table('players')
            ->removeColumn('game_name')
            ->removeColumn('clan_tag')
            ->update();
    }
}
