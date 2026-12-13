<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\View\AppView;
use Cake\Http\ServerRequest;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * App\Controller\StatsController Test Case
 *
 * @link \App\Controller\StatsController
 */
class StatsControllerTest extends TestCase
{
    use IntegrationTestTrait;

    protected array $fixtures = [
        'app.Sports',
        'app.Teams',
        'app.Seasons',
        'app.TeamSeasons',
        'app.StatBasketSeasonPerson',
        'app.StatBasketSeasonTeam',
        'app.StatBasketSeasonOpponent',
        'app.StatBasketGamePerson',
        'app.StatBasketGameBox',
        'app.StatBasketGameOpponent',
        'app.StatBasketGameTeam',
        'app.TeamSeasonRosters',
        'app.Persons',
        'app.Games',
        'app.GameTypes',
        'app.Opponents',
        'app.Places',
        'app.Sites',
    ];

    /**
     * Configure report tests with an explicit supported sport.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->configRequest(['query' => ['sport' => 'basketball']]);
    }

    // ——— Index ————————————————————————————

    public function testIndex(): void
    {
        $this->replaceRequest([]);
        $this->get('/stats');
        $this->assertResponseOk();
        $this->assertResponseContains('Statistics');
        $this->assertResponseContains('id="stats-type-cards"');
        $this->assertResponseNotContains('id="stats-sport"');
        $this->assertResponseContains('property="og:image"');
        $this->assertResponseContains('/img/logo.png');
        $this->assertResponseContains('rh-public-scope-bar');
    }

    /**
     * Multiple supported sports show a grey selection prompt until a scope is chosen.
     *
     * @return void
     */
    public function testIndexMultipleSportsShowsSelectionPrompt(): void
    {
        $request = new ServerRequest(['url' => '/stats']);
        $view = new AppView($request);
        $view->set('statTypes', []);
        $view->set('currentSport', null);
        $view->set('statsScopeUnavailable', false);
        $view->set('supportedSports', [
            'basketball' => 'Basketball',
            'football' => 'Football',
        ]);
        $view->disableAutoLayout();

        $html = $view->render('Stats/index');

        $this->assertStringContainsString('rh-stats-selection-note', $html);
        $this->assertStringContainsString('Select a team or sport for stats', $html);
    }

    /**
     * Unsupported sport scopes show an unavailable-state prompt instead of an error.
     *
     * @return void
     */
    public function testIndexUnsupportedSportShowsUnavailablePrompt(): void
    {
        $this->replaceRequest(['query' => ['sport' => 'football', 'team' => 'all']]);
        $this->get('/stats?sport=football&team=all');

        $this->assertResponseOk();
        $this->assertNull($this->viewVariable('currentSport'));
        $this->assertTrue($this->viewVariable('statsScopeUnavailable'));
        $this->assertResponseContains('rh-stats-selection-note');
        $this->assertResponseContains('No stats are available for the selected sport or team');
        $this->assertResponseContains('Football');
        $this->assertResponseNotContains('>All teams</button>');
        $this->assertResponseNotContains('Statistics are not available for the selected sport');
    }

    /**
     * Invalid sports normalize safely instead of returning an error page.
     *
     * @return void
     */
    public function testIndexInvalidSportFallsBackSafely(): void
    {
        $this->replaceRequest(['query' => ['sport' => 'not-a-sport', 'team' => 'all']]);
        $this->get('/stats?sport=not-a-sport&team=all');

        $this->assertResponseOk();
        $this->assertSame('basketball', $this->viewVariable('currentSport'));
    }

    /**
     * Invalid teams keep a valid sport and clear the team scope.
     *
     * @return void
     */
    public function testIndexInvalidTeamKeepsValidSport(): void
    {
        $this->replaceRequest(['query' => ['sport' => 'basketball', 'team' => '999']]);
        $this->get('/stats?sport=basketball&team=999');

        $this->assertResponseOk();
        $this->assertSame('basketball', $this->viewVariable('publicScope')['sportKey']);
        $this->assertNull($this->viewVariable('publicScope')['teamId']);
    }

    /**
     * Mismatched team/sport scopes use the valid team-specific sport.
     *
     * @return void
     */
    public function testIndexMismatchUsesTeamScopeLabel(): void
    {
        $this->replaceRequest(['query' => ['sport' => 'basketball', 'team' => '3']]);
        $this->get('/stats?sport=basketball&team=3');

        $this->assertResponseOk();
        $this->assertSame('football', $this->viewVariable('publicScope')['sportKey']);
        $this->assertSame(3, $this->viewVariable('publicScope')['teamId']);
        $this->assertResponseContains('New York Giants');
        $this->assertResponseNotContains('>All teams</button>');
    }

    /**
     * Tests index displays stat types.
     */
    public function testIndexDisplaysStatTypes(): void
    {
        $this->get('/stats');
        $this->assertResponseOk();

        $statTypes = $this->viewVariable('statTypes');
        $this->assertIsArray($statTypes);
        $this->assertArrayHasKey('player-season', $statTypes);
        $this->assertArrayHasKey('team-season', $statTypes);
        $this->assertArrayHasKey('player-career', $statTypes);
        $this->assertArrayHasKey('opponent-team-game', $statTypes);
    }

    /**
     * Tests index sets current sport.
     */
    public function testIndexSetsCurrentSport(): void
    {
        $this->replaceRequest([]);
        $this->get('/stats');
        $this->assertResponseOk();

        $this->assertSame(['basketball' => 'Basketball'], $this->viewVariable('supportedSports'));
        $this->assertSame('basketball', $this->viewVariable('publicScope')['sportKey']);
        $currentSport = $this->viewVariable('currentSport');
        $this->assertSame('basketball', $currentSport);
        $this->assertSame('basketball', $this->viewVariable('publicScope')['sportKey']);
        $this->assertFalse($this->viewVariable('showPublicSportSelector'));
        $this->assertResponseContains('href="/stats?sport=basketball&amp;team=all"');
        $this->assertResponseContains('href="/games?sport=basketball&amp;team=all"');
        $this->assertResponseNotContains('rh-nav-item--menu rh-nav-item--stats');
        $this->assertResponseNotContains('rh-nav-item--menu rh-nav-item--games');
    }

    /**
     * Sport-only scope keeps top-nav Stats and Games entries static.
     *
     * @return void
     */
    public function testSportOnlyScopeUsesStaticTopNavEntries(): void
    {
        $this->get('/stats?sport=basketball&team=all');

        $this->assertResponseOk();
        $this->assertNull($this->viewVariable('publicScope')['teamId']);
        $this->assertResponseContains('href="/stats?sport=basketball&amp;team=all"');
        $this->assertResponseContains('href="/games?sport=basketball&amp;team=all"');
        $this->assertResponseNotContains('rh-nav-item--menu rh-nav-item--stats');
        $this->assertResponseNotContains('rh-nav-item--menu rh-nav-item--games');
    }

    /**
     * Unsupported team scope retains the team label and uses a static Stats entry.
     *
     * @return void
     */
    public function testUnsupportedTeamScopeKeepsTeamLabelAndStaticStatsNav(): void
    {
        $this->replaceRequest(['query' => ['sport' => 'football', 'team' => '3']]);
        $this->get('/stats?sport=football&team=3');

        $this->assertResponseOk();
        $this->assertResponseContains('New York Giants');
        $this->assertResponseContains('rh-public-scope-current');
        $this->assertResponseNotContains('>All teams</button>');
        $this->assertResponseContains('href="/stats?sport=football&amp;team=New%20York%20Giants"');
        $this->assertResponseNotContains('rh-nav-item--menu rh-nav-item--stats');
        $this->assertResponseContains('No stats are available for the selected sport or team');
    }

    /**
     * Supported team scope keeps the Stats top-nav dropdown.
     *
     * @return void
     */
    public function testSupportedTeamScopeUsesStatsDropdown(): void
    {
        $this->replaceRequest(['query' => ['sport' => 'basketball', 'team' => '1']]);
        $this->get('/stats?sport=basketball&team=1');

        $this->assertResponseOk();
        $this->assertResponseContains('rh-nav-item--menu rh-nav-item--stats');
    }

    /**
     * The shared Stats selector must not offer configured sports without stat support.
     */
    public function testStatsSelectorOmitsUnsupportedSports(): void
    {
        $this->get('/stats?sport=basketball');

        $this->assertResponseOk();
        $options = $this->viewVariable('publicSportOptions');
        $this->assertArrayHasKey('basketball', $options);
        $this->assertArrayNotHasKey('football', $options);
    }

    /**
     * The shared Stats selector offers all teams in the selected sport and each team.
     *
     * @return void
     */
    public function testStatsSelectorOffersSportAllAndTeamOptions(): void
    {
        $this->get('/stats?sport=basketball');

        $this->assertResponseOk();
        $this->assertResponseContains('rh-public-scope-current');
        $this->assertResponseContains('Basketball');
        $this->assertResponseContains('All teams');
        $this->assertResponseContains('Basketball teams');
        $this->assertResponseContains('sport=basketball&amp;team=Los%20Angeles%20Lakers');
        $this->assertResponseContains('sport=basketball&amp;team=Boston%20Celtics');
        $this->assertResponseNotContains('data-bs-theme="dark"');
        $this->assertResponseNotContains('>Apply</button>');
    }

    /**
     * Reports require an explicit supported sport.
     */
    public function testPlayerSeasonDefaultsToTheOnlySupportedSport(): void
    {
        $this->replaceRequest([]);
        $this->get('/stats/player-season');

        $this->assertResponseOk();
        $this->assertSame('player-season', $this->viewVariable('statType'));
        $this->assertSame('basketball', $this->viewVariable('currentSport'));
    }

    /**
     * Reports redirect configured sports without a supported stat service to Stats home.
     */
    public function testUnsupportedSportReportRedirectsToStatsHome(): void
    {
        $this->replaceRequest([]);
        $this->get('/stats/player-season?sport=football');

        $this->assertRedirectContains('/stats?sport=football&team=all');
    }

    // ——— Player Season ————————————————————

    public function testPlayerSeason(): void
    {
        $this->get('/stats/player-season');
        $this->assertResponseOk();
        $this->assertResponseContains('Player Season');
        $this->assertResponseContains('stats-results-table');
    }

    /**
     * Report headings and Team columns follow the selected public scope.
     *
     * @return void
     */
    public function testReportTitleAndTeamColumnFollowScope(): void
    {
        $this->get('/stats/player-season?sport=basketball&team=all');

        $this->assertResponseOk();
        $this->assertResponseContains('Basketball Player Season Stats</h1>');
        $this->assertResponseContains('<th>Team</th>');
        $this->assertResponseContains('Per Game');
        $this->assertResponseContains('Advanced');

        $this->get('/stats/player-season?sport=basketball&team=Los%20Angeles%20Lakers');

        $this->assertResponseOk();
        $this->assertResponseContains('Basketball Player Season Stats - Los Angeles Lakers</h1>');
        $this->assertResponseNotContains('<th>Team</th>');
    }

    /**
     * The requested report tab is selected when opening a shared URL.
     *
     * @return void
     */
    public function testReportOpensTheStatsViewSelectedInTheUrl(): void
    {
        $this->get('/stats/player-career?sport=basketball&team=all&stats_view=advanced');

        $this->assertResponseOk();
        $this->assertResponseContains('data-stats-default-view="totals"');
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML((string)$this->_response->getBody());
        libxml_clear_errors();
        $xpath = new DOMXPath($dom);
        $advancedTab = $xpath->query('//button[@data-stats-view-tab="advanced"]')->item(0);

        $this->assertInstanceOf(DOMElement::class, $advancedTab);
        $this->assertSame('true', $advancedTab->getAttribute('aria-selected'));
        $this->assertStringContainsString('active', $advancedTab->getAttribute('class'));
    }

    /**
     * All requested basketball report routes share the tabbed report renderer.
     *
     * @return void
     */
    public function testBasketballReportRoutesRenderPerGameAndAdvancedViews(): void
    {
        foreach (
            [
            '/stats/player-season',
            '/stats/player-career',
            '/stats/team-season',
            '/stats/team-season-opponent',
            '/stats/team-game',
            '/stats/opponent-team-game',
            '/stats/player-game',
            '/stats/opponent-player-game',
            ] as $route
        ) {
            $this->get($route . '?sport=basketball&team=all');

            $this->assertResponseOk();
            $this->assertResponseContains('data-stats-view="per_game"');
            $this->assertResponseContains('data-stats-view="advanced"');
            $this->assertResponseContains('Basketball Advanced Stats Glossary');
            $this->assertResponseContains('PTS / (2 * (FGA + 0.475 * FTA))');
        }
    }

    /**
     * Tests player season json response.
     */
    public function testPlayerSeasonJsonResponse(): void
    {
        $this->configRequest([
            'headers' => ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'],
        ]);
        $this->get('/stats/player-season?sport=basketball');
        $this->assertResponseOk();
        $this->assertContentType('application/json');

        $body = (string)$this->_response->getBody();
        $json = json_decode($body, true);
        $this->assertIsArray($json);
        $this->assertArrayHasKey('data', $json);
    }

    /**
     * Tests player season json via format param.
     */
    public function testPlayerSeasonJsonViaFormatParam(): void
    {
        $this->get('/stats/player-season?format=json');
        $this->assertResponseOk();
        $this->assertContentType('application/json');

        $body = (string)$this->_response->getBody();
        $json = json_decode($body, true);
        $this->assertArrayHasKey('data', $json);
    }

    /**
     * Global team scope filters Stats and a team selection supplies its sport.
     *
     * @return void
     */
    public function testPlayerSeasonJsonUsesGlobalTeamScope(): void
    {
        $this->get('/stats/player-season?team=1&format=json');
        $this->assertResponseOk();
        $teamOne = json_decode((string)$this->_response->getBody(), true);
        $this->assertNotEmpty($teamOne['data']);

        $this->get('/stats/player-season?sport=basketball&team=2&format=json');
        $this->assertResponseOk();
        $teamTwo = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame([], $teamTwo['data']);
    }

    /**
     * The global team scope intersects with the report-local team_id filter.
     *
     * @return void
     */
    public function testPlayerSeasonGlobalTeamScopeIntersectsReportTeamFilter(): void
    {
        $this->get('/stats/player-season?sport=basketball&team=2&team_id=1&format=json');

        $this->assertResponseOk();
        $json = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame([], $json['data']);
    }

    /**
     * Advanced player-game views return calculated metrics in their ordered cells.
     *
     * @return void
     */
    public function testPlayerGameAdvancedJsonIncludesPercentages(): void
    {
        $this->get(
            '/stats/player-game?sport=basketball&team=Los%20Angeles%20Lakers&stats_view=advanced&format=json',
        );

        $this->assertResponseOk();
        $json = json_decode((string)$this->_response->getBody(), true);
        $this->assertNotEmpty($json['data']);
        $this->assertEqualsWithDelta(60.0, $json['data'][0][15], 0.001);
    }

    /**
     * Reject unknown DataTables view selectors instead of silently changing report shape.
     *
     * @return void
     */
    public function testInvalidStatsViewIsRejected(): void
    {
        $this->get('/stats/team-game?sport=basketball&stats_view=unsupported&format=json');

        $this->assertResponseCode(400);
        $this->assertResponseContains('Invalid statistics view.');
    }

    /**
     * Stats DataTables URLs preserve the global team selection.
     *
     * @return void
     */
    public function testPlayerSeasonAjaxUrlPreservesGlobalTeamScope(): void
    {
        $this->get('/stats/player-season?sport=basketball&team=2');

        $this->assertResponseOk();
        $this->assertResponseContains('team=Boston%20Celtics');
    }

    /**
     * Tests player season sets stat type.
     */
    public function testPlayerSeasonSetsStatType(): void
    {
        $this->get('/stats/player-season');
        $this->assertResponseOk();

        $this->assertSame('player-season', $this->viewVariable('statType'));
        $this->assertSame('Player Season', $this->viewVariable('statTypeLabel'));
    }

    // ——— Team Season —————————————————————

    public function testTeamSeason(): void
    {
        $this->get('/stats/team-season');
        $this->assertResponseOk();
        $this->assertResponseContains('Team Season');
        $this->assertResponseContains('stats-results-table');
    }

    /**
     * Tests team season json response.
     */
    public function testTeamSeasonJsonResponse(): void
    {
        $this->get('/stats/team-season?format=json');
        $this->assertResponseOk();
        $this->assertContentType('application/json');

        $body = (string)$this->_response->getBody();
        $json = json_decode($body, true);
        $this->assertArrayHasKey('data', $json);
    }

    // ——— Team Season Opponent ——————————————

    public function testTeamSeasonOpponent(): void
    {
        $this->get('/stats/team-season-opponent');
        $this->assertResponseOk();
        $this->assertResponseContains('Team Season Opponent');
        $this->assertResponseContains('stats-results-table');
    }

    /**
     * Tests team season opponent json response.
     */
    public function testTeamSeasonOpponentJsonResponse(): void
    {
        $this->get('/stats/team-season-opponent?format=json');
        $this->assertResponseOk();
        $this->assertContentType('application/json');

        $body = (string)$this->_response->getBody();
        $json = json_decode($body, true);
        $this->assertArrayHasKey('data', $json);
    }

    // ——— Player Career ————————————————————

    public function testPlayerCareer(): void
    {
        $this->get('/stats/player-career');
        $this->assertResponseOk();
        $this->assertResponseContains('Player Career');
    }

    /**
     * Tests player career json response.
     */
    public function testPlayerCareerJsonResponse(): void
    {
        $this->get('/stats/player-career?format=json');
        $this->assertResponseOk();
        $this->assertContentType('application/json');

        $body = (string)$this->_response->getBody();
        $json = json_decode($body, true);
        $this->assertArrayHasKey('data', $json);
    }

    // ——— Player Game ——————————————————————

    public function testPlayerGame(): void
    {
        $this->get('/stats/player-game');
        $this->assertResponseOk();
        $this->assertResponseContains('Player Game');
        $this->assertResponseContains('stats-results-table');
    }

    /**
     * Tests player game json response.
     */
    public function testPlayerGameJsonResponse(): void
    {
        $this->get('/stats/player-game?format=json');
        $this->assertResponseOk();
        $this->assertContentType('application/json');

        $body = (string)$this->_response->getBody();
        $json = json_decode($body, true);
        $this->assertArrayHasKey('data', $json);
    }

    // ——— Opponent Player Game —————————————

    public function testOpponentPlayerGame(): void
    {
        $this->get('/stats/opponent-player-game');
        $this->assertResponseOk();
        $this->assertResponseContains('Opponent Player Game');
        $this->assertResponseContains('stats-results-table');
    }

    /**
     * Tests opponent player game json response.
     */
    public function testOpponentPlayerGameJsonResponse(): void
    {
        $this->get('/stats/opponent-player-game?format=json');
        $this->assertResponseOk();
        $this->assertContentType('application/json');

        $body = (string)$this->_response->getBody();
        $json = json_decode($body, true);
        $this->assertArrayHasKey('data', $json);
    }

    // ——— Team Game ————————————————————————

    public function testTeamGame(): void
    {
        $this->get('/stats/team-game');
        $this->assertResponseOk();
        $this->assertResponseContains('Team Game');
        $this->assertResponseContains('stats-results-table');
    }

    /**
     * Tests team game json response.
     */
    public function testTeamGameJsonResponse(): void
    {
        $this->get('/stats/team-game?format=json');
        $this->assertResponseOk();
        $this->assertContentType('application/json');

        $body = (string)$this->_response->getBody();
        $json = json_decode($body, true);
        $this->assertArrayHasKey('data', $json);
    }

    /**
     * Tests team game json uses team final points.
     */
    public function testTeamGameJsonUsesTeamFinalPoints(): void
    {
        $this->get('/stats/team-game?format=json');
        $this->assertResponseOk();

        $json = json_decode((string)$this->_response->getBody(), true);
        $this->assertIsArray($json);
        $this->assertArrayHasKey('data', $json);
        $this->assertNotEmpty($json['data']);
        $this->assertSame(78, $json['data'][0][17]);
    }

    /**
     * Tests team game contains ajax url.
     */
    public function testTeamGameContainsAjaxUrl(): void
    {
        $this->get('/stats/team-game');
        $this->assertResponseOk();
        $this->assertResponseContains('data-ajax-url=');
    }

    // ——— Opponent Team Game —————————————

    public function testOpponentTeamGame(): void
    {
        $this->get('/stats/opponent-team-game');
        $this->assertResponseOk();
        $this->assertResponseContains('Opponent Team Game');
        $this->assertResponseContains('stats-results-table');
    }

    /**
     * Tests opponent team game json response.
     */
    public function testOpponentTeamGameJsonResponse(): void
    {
        $this->get('/stats/opponent-team-game?format=json');
        $this->assertResponseOk();
        $this->assertContentType('application/json');

        $body = (string)$this->_response->getBody();
        $json = json_decode($body, true);
        $this->assertArrayHasKey('data', $json);
    }

    /**
     * Tests opponent team game json uses opponent final points.
     */
    public function testOpponentTeamGameJsonUsesOpponentFinalPoints(): void
    {
        $this->get('/stats/opponent-team-game?format=json');
        $this->assertResponseOk();

        $json = json_decode((string)$this->_response->getBody(), true);
        $this->assertIsArray($json);
        $this->assertArrayHasKey('data', $json);
        $this->assertNotEmpty($json['data']);
        $this->assertSame(70, $json['data'][0][17]);
    }

    /**
     * Tests opponent team game contains ajax url.
     */
    public function testOpponentTeamGameContainsAjaxUrl(): void
    {
        $this->get('/stats/opponent-team-game');
        $this->assertResponseOk();
        $this->assertResponseContains('data-ajax-url=');
        $this->assertResponseContains('/stats/opponent-team-game');
        $this->assertResponseContains('format=json');
    }

    // ——— Legacy Season ————————————————————

    public function testSeason(): void
    {
        $this->get('/stats/season/1');
        $this->assertResponseOk();
        $this->assertResponseContains('Stats');

        $teamSeason = $this->viewVariable('teamSeason');
        $this->assertNotNull($teamSeason);
        $this->assertResponseContains(h($teamSeason->team->getTeamDisplayName()));
    }

    /**
     * Tests season with invalid id.
     */
    public function testSeasonWithInvalidId(): void
    {
        $this->get('/stats/season/9999');
        $this->assertRedirect();
    }

    /**
     * Tests season sets variables.
     */
    public function testSeasonSetsVariables(): void
    {
        $this->get('/stats/season/1');
        $this->assertResponseOk();

        $teamSeason = $this->viewVariable('teamSeason');
        $this->assertNotNull($teamSeason);

        $playerStats = $this->viewVariable('playerStats');
        $this->assertIsArray($playerStats);
    }

    // ——— Auth & Security ——————————————————

    public function testAuthorizationSkipped(): void
    {
        // Public pages should not require authentication
        $this->get('/stats');
        $this->assertResponseOk();

        $this->get('/stats/player-season');
        $this->assertResponseOk();

        $this->get('/stats/team-season');
        $this->assertResponseOk();

        $this->get('/stats/player-career');
        $this->assertResponseOk();

        $this->get('/stats/player-game');
        $this->assertResponseOk();

        $this->get('/stats/opponent-player-game');
        $this->assertResponseOk();

        $this->get('/stats/opponent-team-game');
        $this->assertResponseOk();

        $this->get('/stats/team-season-opponent');
        $this->assertResponseOk();

        $this->get('/stats/season/1');
        $this->assertResponseOk();
    }

    // ——— Invalid sort/direction handling ——

    public function testPlayerSeasonInvalidSort(): void
    {
        $this->get('/stats/player-season?sort=INVALID&direction=INVALID');
        $this->assertResponseOk();
    }

    /**
     * Tests player season limit clamp.
     */
    public function testPlayerSeasonLimitClamp(): void
    {
        $this->get('/stats/player-season?limit=500');
        $this->assertResponseOk();
    }

    // ——— Filter form presence ——————————————

    public function testPlayerSeasonContainsAjaxUrl(): void
    {
        $this->get('/stats/player-season');
        $this->assertResponseOk();
        $this->assertResponseContains('data-ajax-url');
        $this->assertResponseContains('format=json');
    }

    /**
     * Tests team season contains ajax url.
     */
    public function testTeamSeasonContainsAjaxUrl(): void
    {
        $this->get('/stats/team-season');
        $this->assertResponseOk();
        $this->assertResponseContains('data-ajax-url');
    }

    // ——— Page structure ——————————————————————

    public function testPlayerSeasonContainsPageStructure(): void
    {
        $this->get('/stats/player-season');
        $this->assertResponseOk();
        $this->assertResponseContains('Player Season');
        $this->assertResponseContains('stats-results-table');
    }

    // ——— Script inclusion ——————————————————

    public function testIndexIncludesStatsScript(): void
    {
        $this->get('/stats');
        $this->assertResponseOk();
        $this->assertResponseContains('dist/assets/main-');
    }

    /**
     * Tests player season includes stats script.
     */
    public function testPlayerSeasonIncludesStatsScript(): void
    {
        $this->get('/stats/player-season');
        $this->assertResponseOk();
        $this->assertResponseContains('dist/assets/main-');
    }

    // ——— Sub-nav presence ——————————————————

    public function testIndexContainsSubNav(): void
    {
        $this->get('/stats');
        $this->assertResponseOk();
        $this->assertResponseContains('data-controller="nav-accordion"');
        $this->assertResponseContains('Player Season');
        $this->assertResponseContains('Team Season');
    }

    /**
     * Tests player season contains sub nav.
     */
    public function testPlayerSeasonContainsSubNav(): void
    {
        $this->get('/stats/player-season');
        $this->assertResponseOk();
        $this->assertResponseContains('data-controller="nav-accordion"');
    }

    /**
     * Tests team season contains sub nav.
     */
    public function testTeamSeasonContainsSubNav(): void
    {
        $this->get('/stats/team-season');
        $this->assertResponseOk();
        $this->assertResponseContains('data-controller="nav-accordion"');
    }

    /**
     * Tests player career contains sub nav.
     */
    public function testPlayerCareerContainsSubNav(): void
    {
        $this->get('/stats/player-career');
        $this->assertResponseOk();
        $this->assertResponseContains('data-controller="nav-accordion"');
    }

    /**
     * Tests opponent player game contains sub nav.
     */
    public function testOpponentPlayerGameContainsSubNav(): void
    {
        $this->get('/stats/opponent-player-game');
        $this->assertResponseOk();
        $this->assertResponseContains('data-controller="nav-accordion"');
    }

    /**
     * Tests team game contains sub nav.
     */
    public function testTeamGameContainsSubNav(): void
    {
        $this->get('/stats/team-game');
        $this->assertResponseOk();
        $this->assertResponseContains('data-controller="nav-accordion"');
    }

    /**
     * Tests opponent team game contains sub nav.
     */
    public function testOpponentTeamGameContainsSubNav(): void
    {
        $this->get('/stats/opponent-team-game');
        $this->assertResponseOk();
        $this->assertResponseContains('data-controller="nav-accordion"');
    }

    // ——— Stat types available on all pages ——

    public function testStatTypesSetOnAllActions(): void
    {
        $pages = [
            '/stats',
            '/stats/player-season',
            '/stats/team-season',
            '/stats/team-season-opponent',
            '/stats/player-career',
            '/stats/player-game',
            '/stats/opponent-team-game',
            '/stats/opponent-player-game',
        ];

        foreach ($pages as $url) {
            $this->get($url);
            $this->assertResponseOk();
            $statTypes = $this->viewVariable('statTypes');
            $this->assertIsArray($statTypes, "statTypes not set on {$url}");
            $this->assertNotEmpty($statTypes, "statTypes empty on {$url}");
        }
    }

    // ——— DataTables CSS assets ——————————————

    public function testPlayerSeasonIncludesDataTablesCss(): void
    {
        $this->get('/stats/player-season');
        $this->assertResponseOk();
        $this->assertResponseContains('/dist/assets/main-');
        $this->assertResponseContains('#stats-table-wrap,.stats-table-wrap,#games-table-wrap{cursor:grab}');
        $this->assertResponseContains(
            '#stats-searchbuilder-slot,.stats-searchbuilder-slot,#games-searchbuilder-slot{margin-bottom:1rem}',
        );
    }

    /**
     * Tests team season includes data tables css.
     */
    public function testTeamSeasonIncludesDataTablesCss(): void
    {
        $this->get('/stats/team-season');
        $this->assertResponseOk();
        $this->assertResponseContains('/dist/assets/main-');
        $this->assertResponseContains('#stats-results-table,.stats-results-table,#games-results-table');
    }
}
