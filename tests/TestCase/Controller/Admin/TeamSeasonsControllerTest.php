<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Test\TestCase\Support\AuthTestTrait;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

/**
 * @link \App\Controller\Admin\TeamSeasonsController
 */
class TeamSeasonsControllerTest extends TestCase
{
    use IntegrationTestTrait;
    use AuthTestTrait;

    protected array $fixtures = [
        'app.TeamSeasons',
        'app.Seasons',
        'app.Teams',
        'app.Users',
        'app.Images',
        'app.TeamSeasonRosters',
        'app.Persons',
        'app.Sports',
        'app.StatBasketSeasonTeam',
        'app.StatBasketSeasonOpponent',
        'app.StatBasketSeasonPerson',
        'app.Games',
        'app.GameTypes',
        'app.Opponents',
        'app.Sites',
        'app.Places',
        'app.Roles',
        'app.Permissions',
        'app.RoleDataScopes',
    ];

    /**
     * Tests index.
     */
    public function testIndex(): void
    {
        $this->mockIdentity();
        $this->get('/admin/team-seasons');
        $this->assertResponseOk();
        $this->assertResponseContains('data-controller="admin-index-table"');
        $this->assertResponseContains('data-admin-index-table-target="searchInput"');
        $this->assertResponseContains('id="confirm-delete-modal"');
        $this->assertResponseContains('data-controller="admin-confirm-delete"');
        $this->assertResponseContains('Roster Entries');
        $this->assertResponseContains('Games');
        $this->assertResponseContains('Team Totals');
        $this->assertResponseContains('Opponent Totals');
        $this->assertResponseNotContains('League Finish');
        $this->assertResponseNotContains('<th>Created</th>');

        $counts = $this->viewVariable('teamSeasonCounts');
        $this->assertSame(1, $counts[1]['roster_count']);
        $this->assertSame(4, $counts[1]['games_count']);
        $this->assertTrue($counts[1]['has_team_totals']);
        $this->assertTrue($counts[1]['has_opponent_totals']);
        $this->assertResponseNotContains('team-seasons-bulk-action-bar');
        $this->assertResponseNotContains('team-season-checkbox');
    }

    /**
     * Ensure the Team Seasons list filters by sport.
     */
    public function testIndexFiltersBySport(): void
    {
        $this->getTableLocator()->get('TeamSeasons')->saveOrFail(
            $this->getTableLocator()->get('TeamSeasons')->newEntity([
                'team_id' => 3,
                'season_id' => 2,
                'semester' => 1,
            ]),
        );
        $this->mockIdentity();

        $this->get('/admin/team-seasons?sport_key=football');

        $this->assertResponseOk();
        $teamSeasons = $this->viewVariable('teamSeasons')->toArray();
        $this->assertCount(1, $teamSeasons);
        $this->assertSame(3, (int)$teamSeasons[0]->team_id);
        $this->assertResponseContains('team-seasons-filter-sport');
    }

    /**
     * Ensure the Team Seasons list includes only seasons under granted teams.
     */
    public function testIndexFiltersTeamSeasonsToRoleGrant(): void
    {
        $teamSeasons = $this->getTableLocator()->get('TeamSeasons');
        $teamSeasons->saveOrFail($teamSeasons->newEntity([
            'team_id' => 3,
            'season_id' => 1,
            'semester' => 1,
        ]));
        $this->setContributorTeamGrant(3);
        $this->mockIdentity([
            'id' => 4,
            'role' => 'contributor',
            'role_id' => 4,
        ]);

        $this->get('/admin/team-seasons');

        $this->assertResponseOk();
        $rows = $this->viewVariable('teamSeasons')->toArray();
        $this->assertCount(1, $rows);
        $this->assertSame(3, (int)$rows[0]->team_id);
    }

    /**
     * Ensure guessed Team Season detail IDs outside a grant are not exposed.
     */
    public function testViewRejectsTeamSeasonOutsideRoleGrant(): void
    {
        $this->setContributorTeamGrant(3);
        $this->mockIdentity([
            'id' => 4,
            'role' => 'contributor',
            'role_id' => 4,
        ]);

        $this->get('/admin/team-seasons/view/1');

        $this->assertResponseCode(404);
    }

    /**
     * Tests delete accepts modal-style CSRF-only payload (no FormProtection _Token fields).
     */
    public function testDeleteAcceptsCsrfOnlyModalPayload(): void
    {
        $this->mockIdentity();
        $this->enableCsrfToken();

        // Mirrors modal-style submit shape: no FormProtection _Token[*] payload.
        // enableCsrfToken() injects a valid CSRF token for the request.
        $this->post('/admin/team-seasons/delete/1', []);

        $this->assertRedirect(['prefix' => 'Admin', 'controller' => 'TeamSeasons', 'action' => 'index']);
    }

    /**
     * Tests view.
     */
    public function testView(): void
    {
        $this->mockIdentity();
        $this->get('/admin/team-seasons/view/1');
        $this->assertResponseOk();
        // Should include image element debug comment now that fixture sets team_season_image
        // Image presence now handled client-side; ensure basic page content loads instead
        $this->assertResponseContains('Basic Information');
        $this->assertResponseContains('data-controller="team-season-image"');
        $this->assertResponseContains('data-team-season-image-target="image"');
        // Should also contain games management section
        $this->assertResponseContains('Games for this Season');
        // Season statistics heading should appear for basketball
        $this->assertResponseContains('Season Statistics');
    }

    /**
     * Tests view season stats display.
     */
    public function testViewSeasonStatsDisplay(): void
    {
        $this->mockIdentity();
        $this->get('/admin/team-seasons/view/1');
        $this->assertResponseOk();
        $this->assertResponseContains('Season Statistics');
        $this->assertResponseContains('TEAM TOTALS');
        $this->assertResponseContains('OPPONENT TOTALS');
        $this->assertResponseContains('FGM');
        $this->assertResponseContains('PTS');
    }

    /**
     * Tests view contains roster management element.
     */
    public function testViewContainsRosterManagementElement(): void
    {
        $this->mockIdentity();
        $this->get('/admin/team-seasons/view/1');
        $this->assertResponseOk();
        // Assert roster management element is present
        $this->assertResponseContains('Team Roster');
        $this->assertResponseContains('Add Roster Entry');
        $this->assertResponseContains('bulk-action-form-rosters');
        $this->assertResponseContains('rosters-table');
    }

    /**
     * Tests view with roster entries shows table.
     */
    public function testViewWithRosterEntriesShowsTable(): void
    {
        $this->mockIdentity();
        // First create a roster entry
        $rostersTable = $this->getTableLocator()->get('TeamSeasonRosters');
        $roster = $rostersTable->newEntity([
            'team_season_id' => 1,
            'person_id' => 1,
            'roster_number' => '10',
            'roster_position' => 'Forward',
        ]);
        $rostersTable->save($roster);

        $this->get('/admin/team-seasons/view/1');
        $this->assertResponseOk();
        // Should show the roster table with data
        $this->assertResponseContains('rosters-table');
        $this->assertResponseContains('roster-checkbox');
        $this->assertResponseContains('select-all-rosters');
    }

    /**
     * Tests view with no roster entries shows empty message.
     */
    public function testViewWithNoRosterEntriesShowsEmptyMessage(): void
    {
        $this->mockIdentity();
        // Ensure no roster entries exist for a deterministic empty-state assertion
        $rosters = $this->getTableLocator()->get('TeamSeasonRosters');
        $rosters->deleteAll(['team_season_id' => 1]);

        $this->get('/admin/team-seasons/view/1');
        $this->assertResponseOk();
        // Should show empty message when no rosters exist
        $this->assertResponseContains('No roster entries have been created for this team season yet');
        $this->assertResponseContains('Add the first roster entry');
    }

    /**
     * Tests add get.
     */
    public function testAddGet(): void
    {
        $this->mockIdentity();
        $this->get('/admin/team-seasons/add');
        $this->assertResponseOk();
        $this->assertResponseContains('data-controller="team-season-form"');
        $this->assertResponseContains('data-controller="team-name-preview"');
        $this->assertResponseContains('data-team-name-preview-target="fullTeamName"');
        $this->assertResponseContains('Organization / Name Prefix');
        $this->assertResponseContains('Full Team Name');
        $this->assertResponseContains('hidden-team-form');
        $this->assertResponseContains('hidden-season-form');
        $this->assertResponseNotContains('team-season-preview');
        $this->assertResponseNotContains('team-season-recap');
    }

    /**
     * Tests edit get.
     */
    public function testEditGet(): void
    {
        $this->mockIdentity();
        $this->get('/admin/team-seasons/edit/1');
        $this->assertResponseOk();
        $this->assertResponseContains('data-controller="team-season-form"');
        $this->assertResponseContains('data-team-season-form-target="heroVariantButton"');
        $this->assertResponseContains('team-season-image-selector');
    }

    /**
     * Tests add post valid.
     */
    public function testAddPostValid(): void
    {
        $this->mockIdentity();
        $this->enableCsrfToken();
        $this->enableSecurityToken();

    // semester must be an integer per migrations/schema
        $data = ['team_id' => 1, 'season_id' => 1, 'semester' => 1];
        $this->post('/admin/team-seasons/add', $data);
        $this->assertRedirect(['prefix' => 'Admin', 'controller' => 'TeamSeasons', 'action' => 'index']);
    }

    /**
     * Ensure create rejects a submitted team id outside the role grant.
     */
    public function testAddPostRejectsOutOfScopeTeam(): void
    {
        $this->setContributorTeamGrant(3);
        $this->mockIdentity([
            'id' => 4,
            'role' => 'contributor',
            'role_id' => 4,
        ]);
        $this->enableCsrfToken();
        $this->enableSecurityToken();
        $this->enableRetainFlashMessages();

        $this->post('/admin/team-seasons/add', [
            'team_id' => 1,
            'season_id' => 1,
            'semester' => 1,
        ]);

        $this->assertResponseOk();
        $this->assertFlashMessage('The team season could not be saved. Please, try again.');
        $this->assertSame(2, $this->getTableLocator()->get('TeamSeasons')->find()->count());
    }

    /**
     * Tests add post invalid.
     */
    public function testAddPostInvalid(): void
    {
        $this->mockIdentity();
        $this->enableCsrfToken();
        $this->enableSecurityToken();
        $this->enableRetainFlashMessages();

        // Missing required team_id should fail
        $data = ['team_id' => '', 'season_id' => ''];
        $this->post('/admin/team-seasons/add', $data);
        $this->assertResponseOk();
        $this->assertFlashMessage('The team season could not be saved. Please, try again.');
        $this->assertResponseContains('The team season could not be saved.');
    }

    /**
     * Tests delete post.
     */
    public function testDeletePost(): void
    {
        $this->mockIdentity();
        $this->enableCsrfToken();
        $this->enableSecurityToken();

        $this->post('/admin/team-seasons/delete/1');
        $this->assertRedirect(['prefix' => 'Admin', 'controller' => 'TeamSeasons', 'action' => 'index']);
    }

    /**
     * Tests bulk delete.
     */
    public function testBulkDelete(): void
    {
        $this->mockIdentity();
        $this->enableCsrfToken();
        $this->enableSecurityToken();
        $this->enableRetainFlashMessages();

        $this->post('/admin/team-seasons/bulk', ['bulk_action' => 'delete', 'team_season_ids' => [1]]);
        $this->assertRedirect(['prefix' => 'Admin', 'controller' => 'TeamSeasons', 'action' => 'index']);
        $this->assertFlashMessage('Bulk delete is no longer available for team seasons.');
    }

    /**
     * Tests bulk delete empty selection.
     */
    public function testBulkDeleteEmptySelection(): void
    {
        $this->mockIdentity();
        $this->enableCsrfToken();
        $this->enableSecurityToken();
        $this->enableRetainFlashMessages();

        $this->post('/admin/team-seasons/bulk', ['bulk_action' => 'delete', 'team_season_ids' => ['']]);
        $this->assertRedirect(['prefix' => 'Admin', 'controller' => 'TeamSeasons', 'action' => 'index']);
        $this->assertFlashMessage('Bulk delete is no longer available for team seasons.');
    }

    /**
     * Replace contributor's unrestricted role scope with one team grant.
     *
     * @param int $teamId Team identifier.
     * @return void
     */
    private function setContributorTeamGrant(int $teamId): void
    {
        $scopes = $this->getTableLocator()->get('RoleDataScopes');
        $scopes->deleteAll(['role_id' => 4]);
        $scopes->saveOrFail($scopes->newEntity([
            'role_id' => 4,
            'scope_type' => 'team',
            'team_id' => $teamId,
        ]));
    }

    /**
     * Tests bulk invalid action.
     */
    public function testBulkInvalidAction(): void
    {
        $this->mockIdentity();
        $this->enableCsrfToken();
        $this->enableSecurityToken();
        $this->enableRetainFlashMessages();

        $this->post('/admin/team-seasons/bulk', ['bulk_action' => 'nope', 'team_season_ids' => [1]]);
        $this->assertRedirect(['prefix' => 'Admin', 'controller' => 'TeamSeasons', 'action' => 'index']);
        $this->assertFlashMessage('Bulk delete is no longer available for team seasons.');
    }

    /**
     * Tests roster bulk delete through team seasons view.
     */
    public function testRosterBulkDeleteThroughTeamSeasonsView(): void
    {
        $this->mockIdentity();
        $this->enableCsrfToken();
        $this->enableSecurityToken();

        // Create roster entries to delete
        $rostersTable = $this->getTableLocator()->get('TeamSeasonRosters');
        $roster1 = $rostersTable->newEntity(['team_season_id' => 1, 'person_id' => 1]);
        $roster2 = $rostersTable->newEntity(['team_season_id' => 1, 'person_id' => 1]);
        $rostersTable->save($roster1);
        $rostersTable->save($roster2);

        // Perform bulk delete via TeamSeasonRosters bulk action
        $this->post('/admin/team-season-rosters/bulk', [
            'bulk_action' => 'delete',
            'team_season_roster_ids' => [$roster1->id, $roster2->id],
        ]);

        // Should redirect back to team season view
        $this->assertRedirectContains('/admin/team-seasons/view/1');

        // Verify rosters were deleted
        $remaining = $rostersTable->find()->where(['id IN' => [$roster1->id, $roster2->id]])->count();
        $this->assertEquals(0, $remaining);
    }

    /**
     * Tests roster bulk delete empty selection through team seasons view.
     */
    public function testRosterBulkDeleteEmptySelectionThroughTeamSeasonsView(): void
    {
        $this->mockIdentity();
        $this->enableCsrfToken();
        $this->enableSecurityToken();
        $this->enableRetainFlashMessages();

        // Try bulk delete with no selections
        $this->post('/admin/team-season-rosters/bulk', [
            'bulk_action' => 'delete',
            'team_season_roster_ids' => [''],
        ]);

        // Should redirect and show error message
        $this->assertRedirect();
        $this->assertFlashMessage('No team season rosters selected for deletion.');
    }

    /**
     * Tests view with same sport navigation.
     */
    public function testViewWithSameSportNavigation(): void
    {
        $this->mockIdentity();

        // Create additional team seasons for the same sport for navigation testing
        $teamSeasonsTable = $this->getTableLocator()->get('TeamSeasons');
        $seasonsTable = $this->getTableLocator()->get('Seasons');

        // Create additional seasons (fixture has 2023-2024 (id=1) and 2024-2025 (id=2))
        $season2022 = $seasonsTable->newEntity(['start' => 2022, 'end' => 2023]);
        $seasonsTable->save($season2022);

        $season2025 = $seasonsTable->newEntity(['start' => 2025, 'end' => 2026]);
        $seasonsTable->save($season2025);

        // Create team seasons for navigation using existing teams in the same sport.
        $teamSeason2022 = $teamSeasonsTable->newEntity([
            'team_id' => 2, // Use different team but same sport
            'season_id' => $season2022->id,
            'semester' => 1, // Fall (integer in fixture)
        ]);
        $teamSeasonsTable->save($teamSeason2022);

        $teamSeason2025 = $teamSeasonsTable->newEntity([
            'team_id' => 2, // Use different team but same sport
            'season_id' => $season2025->id,
            'semester' => 2, // Spring (integer in fixture)
        ]);
        $teamSeasonsTable->save($teamSeason2025);

        // View the middle team season (fixture ID 1 is team_id=1, season_id=1 which is 2023-2024)
        $this->get('/admin/team-seasons/view/1');
        $this->assertResponseOk();

        // Check navigation variables are set correctly
        $previousTeamSeason = $this->viewVariable('previousTeamSeason');
        $this->assertNotNull($previousTeamSeason, 'Previous team season should be available');
        $this->assertEquals(2023, $previousTeamSeason->season->end, 'Previous should be 2022-2023 season');
        $this->assertEquals('basketball', $previousTeamSeason->team->sport_key, 'Previous should be same sport');

        $nextTeamSeason = $this->viewVariable('nextTeamSeason');
        $this->assertNotNull($nextTeamSeason, 'Next team season should be available');
        // The next should be 2025-2026 since we created that season above
        $this->assertEquals(2026, $nextTeamSeason->season->end, 'Next should be 2025-2026 season');
        $this->assertEquals('basketball', $nextTeamSeason->team->sport_key, 'Next should be same sport');
    }

    /**
     * Tests view with different sport does not show in navigation.
     */
    public function testViewWithDifferentSportDoesNotShowInNavigation(): void
    {
        $this->mockIdentity();

        // Create a future team season in a different sport (fixture team_id=3 is football).
        $seasonsTable = $this->getTableLocator()->get('Seasons');
        $teamSeasonsTable = $this->getTableLocator()->get('TeamSeasons');

        // Create a team season with the different sport in a future season
        $futureSeason = $seasonsTable->newEntity(['start' => 2025, 'end' => 2026]);
        $seasonsTable->save($futureSeason);

        $teamSeasonsTable->save($teamSeasonsTable->newEntity([
            'team_id' => 3,
            'season_id' => $futureSeason->id,
            'semester' => 1,
        ]));

        // View the original team season (should not see the different sport in navigation)
        $this->get('/admin/team-seasons/view/1');
        $this->assertResponseOk();

        // Should not have the different sport team season in navigation
        $nextTeamSeason = $this->viewVariable('nextTeamSeason');
        if ($nextTeamSeason) {
            $this->assertNotEquals(
                'football',
                $nextTeamSeason->team->sport_key,
                'Navigation should not include different sport team seasons',
            );
        }
    }

    /**
     * Tests view navigation buttons show team season links.
     */
    public function testViewNavigationButtonsShowTeamSeasonLinks(): void
    {
        $this->mockIdentity();

        // Create additional team season for navigation
        $teamSeasonsTable = $this->getTableLocator()->get('TeamSeasons');
        $seasonsTable = $this->getTableLocator()->get('Seasons');

        $futureSeason = $seasonsTable->newEntity(['start' => 2025, 'end' => 2026]);
        $seasonsTable->save($futureSeason);

        $futureTeamSeason = $teamSeasonsTable->newEntity([
            'team_id' => 2, // Different team but same sport as fixture
            'season_id' => $futureSeason->id,
            'semester' => 2, // Spring (integer in fixture)
        ]);
        $teamSeasonsTable->save($futureTeamSeason);

        $this->get('/admin/team-seasons/view/1');
        $this->assertResponseOk();

        // Check for team season navigation elements
        $this->assertResponseContains('/admin/team-seasons/view/', 'Should link to team seasons controller');
        $this->assertResponseContains('bi-chevron-left', 'Previous button icon should be present');
        $this->assertResponseContains('bi-chevron-right', 'Next button icon should be present');
        $this->assertResponseContains('2025-2026', 'Should show next season year range');
    }

    /**
     * Test add/edit forms do not include removed preview/recap fields.
     */
    public function testAddAndEditFormsDoNotExposePreviewOrRecapFields(): void
    {
        $this->mockIdentity();

        $this->get('/admin/team-seasons/add');
        $this->assertResponseOk();
        $this->assertResponseNotContains('team_season_preview');
        $this->assertResponseNotContains('team_season_recap');

        $this->get('/admin/team-seasons/edit/1');
        $this->assertResponseOk();
        $this->assertResponseNotContains('team_season_preview');
        $this->assertResponseNotContains('team_season_recap');
    }

    /**
     * Test that games are sorted by game_date ascending (chronological)
     */
    public function testViewGamesSortedByDateAscending(): void
    {
        $this->mockIdentity();
        $this->get('/admin/team-seasons/view/1');
        $this->assertResponseOk();

        $teamSeasonGames = $this->viewVariable('teamSeasonGames');
        $this->assertNotNull($teamSeasonGames);

        $dates = [];
        foreach ($teamSeasonGames as $game) {
            $dates[] = $game->game_date->format('Y-m-d');
        }

        // Verify dates are in ascending order
        $sorted = $dates;
        sort($sorted);
        $this->assertSame($sorted, $dates, 'Games should be sorted by date ascending');
    }
}
