<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Test\TestCase\Support\AuthTestTrait;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

class BaseballSoftballStatsControllerTest extends TestCase
{
    use AuthTestTrait;
    use IntegrationTestTrait;

    protected array $fixtures = [
        'app.Games',
        'app.TeamSeasons',
        'app.Teams',
        'app.Seasons',
        'app.Sports',
        'app.GameTypes',
        'app.Opponents',
        'app.Places',
        'app.Sites',
        'app.GameEav',
        'app.StatBaseballGameTeam',
        'app.StatBaseballGameOpponent',
        'app.StatBaseballSeasonTeam',
        'app.StatBaseballSeasonOpponent',
    ];

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->mockIdentity();
        $teamsTable = TableRegistry::getTableLocator()->get('Teams');
        $team = $teamsTable->get(1);
        $team->set('sport_id', 3);
        $team->set('sport_key', 'baseball');
        $teamsTable->saveOrFail($team);
    }

    /**
     * Game total entry renders and persists team/opponent values.
     *
     * @return void
     */
    public function testGameTotalsEditRendersAndSaves(): void
    {
        $this->get('/admin/baseball-softball-game-stats/edit/1');
        $this->assertResponseOk();
        $this->assertResponseContains('Game Totals');
        $this->assertResponseContains('innings and outs');

        $this->enableCsrfToken();
        $this->enableSecurityToken();
        $this->post('/admin/baseball-softball-game-stats/edit/1', [
            'team' => ['AB' => '30', 'R' => '5', 'IP' => '7.1'],
            'opponent' => ['AB' => '23', 'R' => '2', 'IP' => '7.0'],
        ]);

        $this->assertRedirect([
            'prefix' => 'Admin',
            'controller' => 'Games',
            'action' => 'view',
            1,
        ]);
        $teamStats = TableRegistry::getTableLocator()->get('StatBaseballGameTeam')
            ->find()->where(['game_id' => 1])->first();
        $this->assertSame(30, (int)$teamStats->get('AB'));
        $this->assertSame(22, (int)$teamStats->get('IP_OUTS'));
    }

    /**
     * The importer screen and its downloadable CSV template render.
     *
     * @return void
     */
    public function testImportPageAndCsvTemplateRender(): void
    {
        $this->get('/admin/baseball-softball-game-stats/import/1');
        $this->assertResponseOk();
        $this->assertResponseContains('goracers.com box-score URL');
        $this->assertStringContainsString('data-turbo="false"', (string)$this->_response->getBody());

        $this->get('/admin/baseball-softball-game-stats/csv-template/1');
        $this->assertResponseOk();
        $this->assertStringContainsString('row_type,side,period,score', (string)$this->_response->getBody());
        $this->assertStringContainsString('2B', (string)$this->_response->getBody());
    }

    /**
     * Manual season totals can be edited.
     *
     * @return void
     */
    public function testSeasonTotalsEditRendersAndSaves(): void
    {
        $this->get('/admin/baseball-softball-season-stats/edit/1');
        $this->assertResponseOk();
        $this->assertResponseContains('Season Team Totals');

        $this->enableCsrfToken();
        $this->enableSecurityToken();
        $this->post('/admin/baseball-softball-season-stats/edit/1', [
            'team' => ['GP' => '60', 'AB' => '1973', 'IP' => '504.1'],
            'opponent' => ['GP' => '60', 'AB' => '1946', 'IP' => '502.1'],
        ]);

        $this->assertRedirect([
            'prefix' => 'Admin',
            'controller' => 'TeamSeasons',
            'action' => 'view',
            1,
        ]);
        $seasonStats = TableRegistry::getTableLocator()->get('StatBaseballSeasonTeam')
            ->find()->where(['team_season_id' => 1])->first();
        $this->assertSame(60, (int)$seasonStats->get('GP'));
        $this->assertSame(1513, (int)$seasonStats->get('IP_OUTS'));
    }

    /**
     * Import URLs outside the configured host are rejected.
     *
     * @return void
     */
    public function testImporterRejectsUrlsOutsideTheConfiguredProvider(): void
    {
        $this->enableCsrfToken();
        $this->enableSecurityToken();
        $this->post('/admin/baseball-softball-game-stats/import/1', [
            'intent' => 'preview',
            'source_url' => 'https://example.com/box-score',
        ]);

        $this->assertResponseOk();
        $this->assertStringContainsString('data-turbo="false"', (string)$this->_response->getBody());
        $this->assertResponseContains('Enter a valid goracers.com box-score URL.');
    }

    /**
     * Failed import saves render the preview response without Turbo redirect errors.
     *
     * @return void
     */
    public function testFailedImportSaveReturnsVisibleFormResponse(): void
    {
        $this->enableCsrfToken();
        $this->enableSecurityToken();
        $this->post('/admin/baseball-softball-game-stats/import/1', [
            'intent' => 'save',
            'source_type' => 'csv',
            'team' => ['AB' => '10', 'R' => '5'],
            'opponent' => ['AB' => '8', 'R' => '2'],
            'game_results' => ['period_1_team' => 'not-a-score'],
            'game_results_selected' => ['period_1_team' => '1'],
        ]);

        $this->assertResponseOk();
        $this->assertResponseContains('Inning scores must be');
        $this->assertSame(
            2,
            substr_count((string)$this->_response->getBody(), 'data-turbo="false"'),
        );
    }
}
