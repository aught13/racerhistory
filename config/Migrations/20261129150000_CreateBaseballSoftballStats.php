<?php
/**
 * Contributor Note: The `$autoId` property type must match your local CakePHP version's AbstractMigration parent class.
 * CI will auto-adapt this property type as needed (see .github/workflows/ci.yml, step: "Fix migration compatibility").
 * Do not attempt runtime adaptation in migration code; rely on CI logic.
 */

declare(strict_types=1);

use App\Service\BaseballSoftballStatFields;
use Migrations\BaseMigration;

class CreateBaseballSoftballStats extends BaseMigration
{
    public bool $autoId = false;

    /**
     * @return void
     */
    public function up(): void
    {
        $this->createStatsTable('stat_baseball_game_team', 'game_id', true);
        $this->createStatsTable('stat_baseball_game_opponent', 'game_id', true);
        $this->createStatsTable('stat_baseball_season_team', 'team_season_id', false);
        $this->createStatsTable('stat_baseball_season_opponent', 'team_season_id', false);
    }

    /**
     * @return void
     */
    public function down(): void
    {
        $this->table('stat_baseball_season_opponent')->drop()->save();
        $this->table('stat_baseball_season_team')->drop()->save();
        $this->table('stat_baseball_game_opponent')->drop()->save();
        $this->table('stat_baseball_game_team')->drop()->save();
    }

    /**
     * @param string $tableName Stat table name.
     * @param string $ownerColumn Owning game or team-season column.
     * @param bool $isGameTable Whether the table stores a game contribution flag.
     * @return void
     */
    private function createStatsTable(string $tableName, string $ownerColumn, bool $isGameTable): void
    {
        $table = $this->table($tableName, ['id' => false, 'primary_key' => ['id']])
            ->addColumn('id', 'integer', ['autoIncrement' => true, 'default' => null, 'signed' => false])
            ->addPrimaryKey(['id'])
            ->addColumn($ownerColumn, 'integer', ['null' => false, 'signed' => false]);

        if ($isGameTable) {
            $table->addColumn('season_totals_applied', 'boolean', ['null' => false, 'default' => false]);
        }

        foreach (BaseballSoftballStatFields::COLUMNS as $field) {
            $table->addColumn($field, 'integer', ['null' => true, 'default' => null]);
        }

        $table
            ->addColumn('created_at', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('updated_at', 'datetime', ['null' => true, 'default' => null])
            ->addIndex([$ownerColumn], ['unique' => true, 'name' => $tableName . '_owner'])
            ->create();
    }
}
