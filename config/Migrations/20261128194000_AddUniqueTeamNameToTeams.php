<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class AddUniqueTeamNameToTeams extends BaseMigration
{
    public bool $autoId = false;

    /**
     * Add the unique base-team-name index after reporting any existing duplicates.
     *
     * @return void
     */
    public function up(): void
    {
        $duplicates = $this->fetchAll(
            'SELECT team_name FROM teams '
            . 'WHERE team_name IS NOT NULL '
            . 'GROUP BY team_name HAVING COUNT(*) > 1',
        );
        if ($duplicates !== []) {
            $duplicateNames = array_map(
                static fn(array $row): string => (string)$row['team_name'],
                $duplicates,
            );
            throw new RuntimeException(
                'Cannot enforce unique team names until duplicates are resolved: '
                . implode(', ', $duplicateNames),
            );
        }

        $this->table('teams')
            ->addIndex(['team_name'], ['unique' => true, 'name' => 'uq_teams_team_name'])
            ->update();
    }

    /**
     * Remove the unique base-team-name index.
     *
     * @return void
     */
    public function down(): void
    {
        $this->table('teams')
            ->removeIndexByName('uq_teams_team_name')
            ->update();
    }
}
