<?php
use Migrations\BaseMigration;

class AimRoundsWeapon extends BaseMigration
{
    /**
     * The 3D aim trainer (AimTrainer, from 2026-12-26): the round's weapon
     * (smg / sniper) and how the player looked around - cm of mouse way per
     * full turn as the page computed it from AC sensitivity and DPI, the field
     * of view, and whether the browser gave raw mouse input. Null for the
     * rounds of the 2D trainer before.
     */
    public function change(): void
    {
        $this->table('aim_rounds')
            ->addColumn('weapon', 'string', ['limit' => 8, 'null' => true, 'default' => null, 'after' => 'seconds'])
            ->addColumn('cm360', 'float', ['null' => true, 'default' => null, 'after' => 'zoom'])
            ->addColumn('fov', 'smallinteger', ['null' => true, 'default' => null, 'after' => 'cm360'])
            ->addColumn('raw_mouse', 'boolean', ['null' => true, 'default' => null, 'after' => 'fov'])
            ->update();
    }
}
