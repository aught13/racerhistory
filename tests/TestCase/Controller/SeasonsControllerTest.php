<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Service\BlogPostService;
use App\Test\TestCase\Support\TaggingServiceFactoryTestTrait;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * App\Controller\SeasonsController Test Case
 *
 * @link \App\Controller\SeasonsController
 */
class SeasonsControllerTest extends TestCase
{
    use IntegrationTestTrait;
    use TaggingServiceFactoryTestTrait;

    protected array $fixtures = [
        'app.Sports',
        'app.Teams',
        'app.Seasons',
        'app.TeamSeasons',
        'app.TeamSeasonRosters',
        'app.Persons',
        'app.Games',
        'app.GameTypes',
        'app.Opponents',
        'app.Places',
        'app.Sites',
        'app.Images',
        'app.ImageTags',
        'app.ImagesImageTags',
        'app.BlogPosts',
        'app.BlogTags',
        'app.BlogPostsBlogTags',
        'app.StatBasketSeasonPerson',
        'app.StatBasketSeasonTeam',
        'app.StatBasketSeasonOpponent',
        'app.StatBaseballSeasonTeam',
        'app.StatBaseballSeasonOpponent',
        'app.Advertisements',
        'app.AdvertisingSettings',
    ];

    /**
     * Tests index.
     */
    public function testIndex(): void
    {
        $this->get('/seasons');
        $this->assertResponseOk();
        $this->assertResponseContains('Seasons');
        $this->assertResponseContains('Team Seasons');
        // Ensure the table and controls are present in the rendered HTML
        $this->assertResponseContains('id="seasons-table"');
        $this->assertResponseContains('id="seasons-controls"');
        $this->assertResponseContains('id="searchbuilder-panel"');
        $this->assertResponseContains('id="seasons-table-frame"');
        $this->assertResponseContains('data-controller="seasons-page"');
        $this->assertResponseContains('rh-public-scope-bar');
        $this->assertResponseContains('rh-public-scope-current');
        $this->assertResponseContains('<button class="rh-public-scope-current"');
        $this->assertResponseNotContains('<a class="rh-public-scope-current"');
        $this->assertResponseContains('rh-public-scope-more-toggle');
    }

    /**
     * Tests shared public navigation preserves the scope on shared page links.
     */
    public function testSharedNavigationPreservesScope(): void
    {
        $this->get('/blog?sport=football&team=3');

        $this->assertResponseOk();
        $this->assertResponseContains('href="/seasons?sport=football&amp;team=New%20York%20Giants"');
        $this->assertResponseContains('href="/?sport=football&amp;team=New%20York%20Giants"');
        $this->assertResponseContains('href="/privacy?sport=football&amp;team=New%20York%20Giants"');
        $this->assertResponseContains('rh-public-scope-bar');
    }

    /**
     * All-scope blog pages do not show the public scope bar.
     *
     * @return void
     */
    public function testBlogAllScopeHidesScopeBar(): void
    {
        $this->get('/blog?sport=all&team=all');

        $this->assertResponseOk();
        $this->assertResponseNotContains('rh-public-scope-bar');
        $this->assertResponseContains('href="/stats"');
        $this->assertResponseContains('href="/games"');
    }

    /**
     * The subnav continues to expose a one-team sport's team options.
     *
     * @return void
     */
    public function testSubnavListsSingleTeamSportOptions(): void
    {
        $this->get('/seasons?sport=football&team=all');

        $this->assertResponseOk();
        $this->assertResponseContains('Football');
        $this->assertResponseContains('New York Giants');

        $this->get('/seasons?sport=football&team=3');

        $this->assertResponseOk();
        $this->assertResponseContains('rh-public-scope-current');
        $this->assertResponseContains('New York Giants');
    }

    /**
     * Team selector links use the unique base team name in the query.
     *
     * @return void
     */
    public function testScopeBarEncodesBaseTeamNameInTeamLinks(): void
    {
        $this->fetchTable('Teams')->updateAll(
            ['team_name' => "Women's Basketball"],
            ['id' => 2],
        );

        $this->get('/seasons?sport=basketball&team=all');

        $this->assertResponseOk();
        $this->assertResponseContains(
            'href="/seasons?sport=basketball&amp;team=Women%27s%20Basketball"',
        );
    }

    /**
     * Tests index displays team seasons.
     */
    public function testIndexDisplaysTeamSeasons(): void
    {
        $this->get('/seasons');
        $this->assertResponseOk();

        // Check that view variable is set
        $teamSeasons = $this->viewVariable('teamSeasons');
        $this->assertIsArray($teamSeasons);
        $recordSummaries = $this->viewVariable('recordSummaries');
        $this->assertIsArray($recordSummaries);
        $this->assertResponseContains('/seasons/1?sport=basketball&amp;team=Los+Angeles+Lakers');
    }

    /**
     * Tests the seasons index applies a validated sport and team scope.
     */
    public function testIndexFiltersBySportAndTeam(): void
    {
        $teamSeasons = $this->getTableLocator()->get('TeamSeasons');
        $teamSeasons->saveOrFail($teamSeasons->newEntity([
            'team_id' => 3,
            'season_id' => 2,
            'semester' => 1,
        ]));

        $this->get('/seasons?sport=football&team=3');

        $this->assertResponseOk();
        $rows = $this->viewVariable('teamSeasons');
        $this->assertCount(1, $rows);
        $this->assertSame(3, (int)$rows[0]->team_id);
    }

    /**
     * Mismatched sport/team scopes normalize to the team-specific sport.
     */
    public function testIndexNormalizesMismatchedSportAndTeam(): void
    {
        $this->get('/seasons?sport=basketball&team=3');

        $this->assertResponseOk();
        $scope = $this->viewVariable('publicScope');
        $this->assertSame('football', $scope['sportKey']);
        $this->assertSame(3, $scope['teamId']);
        $this->assertSame('New York Giants', $scope['teamName']);
    }

    /**
     * A mismatched detail URL updates to the season's actual team and sport scope.
     */
    public function testViewUpdatesMismatchedSeasonScope(): void
    {
        $this->get('/seasons/1?sport=football');

        $this->assertResponseOk();
        $scope = $this->viewVariable('publicScope');
        $this->assertSame('basketball', $scope['sportKey']);
        $this->assertSame(1, $scope['teamId']);
    }

    /**
     * Tests index postseason type label replaces pct.
     */
    public function testIndexPostseasonTypeLabelReplacesPct(): void
    {
        $this->get('/seasons');
        $this->assertResponseOk();

        $html = (string)$this->_response->getBody();
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML($html);
        libxml_clear_errors();

        $xpath = new DOMXPath($dom);
        $cell = $xpath->query('//table[@id="seasons-table"]/tbody/tr[1]/td[last()]')->item(0);
        $this->assertNotNull($cell);
        $this->assertSame('-', trim((string)$cell->textContent));
    }

    /**
     * Tests view.
     */
    public function testView(): void
    {
        $this->get('/seasons/1');
        $this->assertResponseOk();
        $scope = $this->viewVariable('publicScope');
        $this->assertSame('basketball', $scope['sportKey']);
        $this->assertSame(1, $scope['teamId']);
        $this->assertSame('Los Angeles Lakers', $scope['teamName']);
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML((string)$this->_response->getBody());
        libxml_clear_errors();
        $xpath = new DOMXPath($dom);
        $breadcrumbLink = $xpath->query('//nav[@aria-label="breadcrumb"]//a')->item(0);
        $this->assertInstanceOf(DOMElement::class, $breadcrumbLink);
        $breadcrumbQuery = [];
        parse_str(
            (string)parse_url($breadcrumbLink->getAttribute('href'), PHP_URL_QUERY),
            $breadcrumbQuery,
        );
        $this->assertSame('basketball', $breadcrumbQuery['sport'] ?? null);
        $this->assertSame('Los Angeles Lakers', $breadcrumbQuery['team'] ?? null);
        $this->assertResponseContains('Game Log');
        $this->assertResponseContains('data-controller="season-view"');
        $this->assertResponseContains('<meta property="og:image" content="/img/storage/');
        $this->assertResponseContains('<meta property="twitter:image" content="/img/storage/');
        $this->assertStringNotContainsString('Undefined variable $page', (string)$this->_response->getBody());
        $this->assertStringNotContainsString('Undefined variable $limit', (string)$this->_response->getBody());
    }

    /**
     * Baseball season totals render through the shared public stats element.
     *
     * @return void
     */
    public function testBaseballSeasonViewRendersTeamAndOpponentTotals(): void
    {
        $teamsTable = TableRegistry::getTableLocator()->get('Teams');
        $team = $teamsTable->get(1);
        $team->set('sport_id', 3);
        $team->set('sport_key', 'baseball');
        $teamsTable->saveOrFail($team);

        $teamStatsTable = TableRegistry::getTableLocator()->get('StatBaseballSeasonTeam');
        $teamStatsTable->saveOrFail($teamStatsTable->newEntity([
            'team_season_id' => 1,
            'GP' => 60,
            'AB' => 100,
            'R' => 30,
            'H' => 40,
            'B2' => 5,
            'B3' => 1,
            'HR' => 2,
            'BB' => 10,
            'HBP' => 2,
            'SF' => 1,
            'PO' => 100,
            'A' => 50,
            'E' => 5,
            'IP_OUTS' => 210,
            'ER' => 10,
        ]));
        $opponentStatsTable = TableRegistry::getTableLocator()->get('StatBaseballSeasonOpponent');
        $opponentStatsTable->saveOrFail($opponentStatsTable->newEntity([
            'team_season_id' => 1,
            'GP' => 60,
            'AB' => 100,
            'R' => 20,
            'H' => 30,
            'B2' => 4,
            'B3' => 1,
            'HR' => 1,
            'BB' => 8,
            'HBP' => 1,
            'SF' => 1,
            'PO' => 95,
            'A' => 45,
            'E' => 8,
            'IP_OUTS' => 210,
            'ER' => 15,
        ]));

        $this->replaceRequest(['query' => ['sport' => 'baseball', 'team' => '1']]);
        $this->get('/seasons/1?sport=baseball&team=1');

        $this->assertResponseOk();
        $this->assertResponseContains('Batting');
        $this->assertResponseContains('Pitching');
        $this->assertResponseContains('Fielding');
        $this->assertResponseContains('ERA');
        $this->assertResponseContains('Opponents');
    }

    /**
     * The basketball advanced table includes per-game and derived metrics.
     */
    public function testViewIncludesAdvancedSeasonMetrics(): void
    {
        $this->get('/seasons/1');

        $this->assertResponseOk();
        $seasonStats = $this->viewVariable('seasonStats');
        $playerStat = $seasonStats['playerStats']->first();
        $advancedStats = $playerStat->get('advanced_stats');

        $this->assertEqualsWithDelta(12.0, $advancedStats['PPG'], 0.001);
        $this->assertEqualsWithDelta(0.5917159763, $advancedStats['TS%'], 0.0001);
        $this->assertGreaterThan(0, $advancedStats['AST%']);
        $this->assertGreaterThan(0, $advancedStats['PProd']);
        $this->assertLessThan(1, $advancedStats['USG%']);
        $this->assertResponseContains('data-season-advanced-table');
        $this->assertResponseContains('Basic Box Score Stats');
        $this->assertResponseContains('Advanced Box Score Stats');
        $this->assertResponseContains('Basketball Advanced Stats Glossary');
        $this->assertResponseNotContains('marks the highest value');
        $this->assertResponseContains('Per Game');
        $this->assertResponseNotContains('GS = games started.');
        $this->assertResponseNotContains('* = game starter.');
        $this->assertResponseContains('<th>Name</th>');
        $this->assertResponseContains('<th>GP</th>');
        $this->assertResponseContains('<th>GS</th>');
        $this->assertResponseContains('id="season-per-game-table"');
        $this->assertResponseContains('PProd');

        $html = (string)$this->_response->getBody();
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML($html);
        libxml_clear_errors();

        $xpath = new DOMXPath($dom);
        $pointsPerGame = $xpath->query('//table[@id="season-per-game-table"]/tbody/tr[1]/td[last()]')->item(0);
        $this->assertNotNull($pointsPerGame);
        $this->assertSame('12.0', trim((string)$pointsPerGame->textContent));
        $this->assertSame(
            1,
            $xpath->query(
                './/span[contains(concat(" ", normalize-space(@class), " "), " box-score-stat-leader ")]',
                $pointsPerGame,
            )->length,
        );

        $advancedGamesPlayed = $xpath->query('//table[@id="season-advanced-stats-table"]/tbody/tr[1]/td[2]')->item(0);
        $this->assertNotNull($advancedGamesPlayed);
        $this->assertSame('10', trim((string)$advancedGamesPlayed->textContent));

        $seasonPoints = $xpath->query('//table[@id="season-stats-table"]/tbody/tr[1]/td[last()]')->item(0);
        $this->assertNotNull($seasonPoints);
        $this->assertSame(
            1,
            $xpath->query(
                './/span[contains(concat(" ", normalize-space(@class), " "), " box-score-stat-leader ")]',
                $seasonPoints,
            )->length,
        );

        $advancedPointsProduced = $xpath->query('//table[@id="season-advanced-stats-table"]/tbody/tr[1]/td[last()]')->item(0);
        $this->assertNotNull($advancedPointsProduced);
        $this->assertSame(
            1,
            $xpath->query(
                './/span[contains(concat(" ", normalize-space(@class), " "), " box-score-stat-leader ")]',
                $advancedPointsProduced,
            )->length,
        );
    }

    /**
     * Season stats only render populated columns and rows.
     */
    public function testViewFiltersSeasonStatsToAvailableValues(): void
    {
        $playerFields = [
            'GP', 'GS', 'MIN', 'FGM', 'FGA', 'TPM', 'TPA', 'FTM', 'FTA',
            'ORB', 'DRB', 'RB', 'AST', 'STL', 'BS', 'TRN', 'PF', 'TF', 'PTS',
        ];
        $teamFields = [
            'GP', 'MIN', 'FGM', 'FGA', 'TPM', 'TPA', 'FTM', 'FTA',
            'ORB', 'DRB', 'RB', 'AST', 'STL', 'BS', 'TRN', 'PF', 'TF', 'PTS',
        ];
        $emptyPlayerStats = array_fill_keys($playerFields, null);
        $emptyTeamStats = array_fill_keys($teamFields, null);

        $playerStatsTable = $this->fetchTable('StatBasketSeasonPerson');
        $playerStatsTable->updateAll($emptyPlayerStats, ['id' => 1]);
        $playerStatsTable->saveOrFail($playerStatsTable->newEntity([
            'team_season_roster_id' => 1,
            'GP' => '2',
            'MIN' => '30',
            'FGM' => '8',
            'FGA' => '20',
            'TPM' => '2',
            'TPA' => '6',
            'FTM' => '4',
            'FTA' => '5',
            'PTS' => 22,
        ]));
        $this->fetchTable('StatBasketSeasonTeam')->updateAll($emptyTeamStats, ['id' => 1]);
        $this->fetchTable('StatBasketSeasonOpponent')->updateAll($emptyTeamStats, ['id' => 1]);

        $this->get('/seasons/1');

        $this->assertResponseOk();
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML((string)$this->_response->getBody());
        libxml_clear_errors();

        $xpath = new DOMXPath($dom);
        $basicHeaders = $xpath->query('//table[@id="season-stats-table"]/thead/tr/th');
        $this->assertNotFalse($basicHeaders);
        $basicHeaderNames = [];
        foreach ($basicHeaders as $header) {
            $basicHeaderNames[] = trim($header->textContent);
        }
        $this->assertSame([
            'Name', 'GP', 'MP', 'FG', 'FGA', 'FG%', '2P', '2PA', '2P%',
            '3P', '3PA', '3P%', 'FT', 'FTA', 'FT%', 'PTS',
        ], $basicHeaderNames);
        $this->assertSame(
            1,
            $xpath->query('//table[@id="season-stats-table"]/tbody/tr')->length,
        );
        $this->assertSame(
            1,
            $xpath->query('//table[@id="season-per-game-table"]/tbody/tr')->length,
        );

        $advancedHeaders = $xpath->query('//table[@id="season-advanced-stats-table"]/thead/tr/th');
        $this->assertNotFalse($advancedHeaders);
        $advancedHeaderNames = [];
        foreach ($advancedHeaders as $header) {
            $advancedHeaderNames[] = trim($header->textContent);
        }
        $this->assertSame(['Name', 'GP', 'MP', 'TS%', 'eFG%', '3PAr', 'FTr'], $advancedHeaderNames);
        $this->assertSame(
            1,
            $xpath->query('//table[@id="season-advanced-stats-table"]/tbody/tr')->length,
        );
    }

    /**
     * Per-game and advanced tabs are omitted without their required result data.
     */
    public function testViewHidesSeasonStatsTabsWhenValuesAreUnavailable(): void
    {
        $playerFields = [
            'GP', 'GS', 'MIN', 'FGM', 'FGA', 'TPM', 'TPA', 'FTM', 'FTA',
            'ORB', 'DRB', 'RB', 'AST', 'STL', 'BS', 'TRN', 'PF', 'TF', 'PTS',
        ];
        $teamFields = [
            'GP', 'MIN', 'FGM', 'FGA', 'TPM', 'TPA', 'FTM', 'FTA',
            'ORB', 'DRB', 'RB', 'AST', 'STL', 'BS', 'TRN', 'PF', 'TF', 'PTS',
        ];
        $emptyPlayerStats = array_fill_keys($playerFields, null);
        $emptyPlayerStats['FGM'] = '8';
        $emptyTeamStats = array_fill_keys($teamFields, null);
        $this->fetchTable('StatBasketSeasonPerson')->updateAll($emptyPlayerStats, ['id' => 1]);
        $this->fetchTable('StatBasketSeasonTeam')->updateAll($emptyTeamStats, ['id' => 1]);
        $this->fetchTable('StatBasketSeasonOpponent')->updateAll($emptyTeamStats, ['id' => 1]);

        $this->get('/seasons/1');

        $this->assertResponseOk();
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML((string)$this->_response->getBody());
        libxml_clear_errors();

        $xpath = new DOMXPath($dom);
        $this->assertSame(1, $xpath->query('//button[@data-season-stats-tab="basic"]')->length);
        $this->assertSame(0, $xpath->query('//button[@data-season-stats-tab="per-game"]')->length);
        $this->assertSame(0, $xpath->query('//button[@data-season-stats-tab="advanced"]')->length);

        $basicHeaders = $xpath->query('//table[@id="season-stats-table"]/thead/tr/th');
        $this->assertNotFalse($basicHeaders);
        $basicHeaderNames = [];
        foreach ($basicHeaders as $header) {
            $basicHeaderNames[] = trim($header->textContent);
        }
        $this->assertSame(['Name', 'FG'], $basicHeaderNames);
        $this->assertSame(
            1,
            $xpath->query('//table[@id="season-stats-table"]/tbody/tr')->length,
        );

        $emptyPlayerStats = array_fill_keys($playerFields, null);
        $this->fetchTable('StatBasketSeasonPerson')->updateAll($emptyPlayerStats, ['id' => 1]);
        $this->get('/seasons/1');

        $this->assertResponseOk();
        $this->assertResponseContains('No stats available.');
        $this->assertResponseNotContains('data-season-stats-tab=');
    }

    /**
     * Tests season ad placements around recap, game log, and stats content.
     */
    public function testViewAdPlacements(): void
    {
        /** @var \App\Model\Table\AdvertisementsTable $advertisements */
        $advertisements = TableRegistry::getTableLocator()->get('Advertisements');
        $adDataEntries = [
            [
                'title' => 'Below content test ad',
                'placement' => 'below_content',
                'html' => '<div>Below content test ad</div>',
            ],
            [
                'title' => 'News test ad',
                'placement' => 'news_after_first',
                'html' => '<div>News test ad</div>',
            ],
        ];
        foreach ($adDataEntries as $adData) {
            $entityData = $adData + [
                'target_type' => 'site',
                'is_active' => true,
                'mode' => 'custom',
                'display_order' => 0,
            ];
            $advertisements->saveOrFail($advertisements->newEntity($entityData));
        }

        $this->get('/seasons/1');
        $this->assertResponseOk();
        $html = (string)$this->_response->getBody();
        $this->assertSame(1, substr_count($html, 'data-ad-slot="below_content"'));
        $this->assertSame(1, preg_match('/id="season-games".*?data-ad-slot="below_content".*?id="season-stats"/s', $html));
        $this->assertStringNotContainsString('data-ad-slot="news_after_first"', $html);

        $this->blogPostTaggingService()->attachTags(1, [
            ['slug' => 'teamseason-1', 'name' => 'Team Season 1'],
            'preview',
        ]);

        $this->get('/seasons/1');
        $this->assertResponseOk();
        $html = (string)$this->_response->getBody();
        $this->assertSame(1, preg_match('/id="season-preview".*?data-ad-slot="news_after_first".*?id="season-games"/s', $html));
        $this->assertSame(1, preg_match('/id="season-games".*?data-ad-slot="below_content".*?id="season-stats"/s', $html));
    }

    /**
     * Recap preset posts appear in the season recap section, not season stories.
     */
    public function testRecapPresetAppearsInSeasonRecapSection(): void
    {
        $this->blogPostTaggingService()->replaceTags(1, [
            ['slug' => 'teamseason-1', 'name' => 'Team Season 1'],
            ['slug' => 'Recap', 'name' => 'Recap'],
        ]);
        $this->get('/seasons/1');

        $this->assertResponseOk();
        $reviewPosts = $this->viewVariable('reviewPosts');
        $otherPosts = $this->viewVariable('otherPosts');
        $this->assertCount(1, $reviewPosts);
        $this->assertSame('first-post', (string)$reviewPosts[0]->slug);
        $this->assertSame([], $otherPosts);

        $html = (string)$this->_response->getBody();
        $recapPosition = strpos($html, 'id="season-recap"');
        $postPosition = strpos($html, 'href="/blog/first-post');
        $gamesPosition = strpos($html, 'id="season-games"');
        $this->assertNotFalse($recapPosition);
        $this->assertNotFalse($postPosition);
        $this->assertLessThan($postPosition, $recapPosition);
        $this->assertNotFalse($gamesPosition);
        $this->assertLessThan($gamesPosition, $recapPosition);
    }

    /**
     * Game-tagged recaps stay out of season recaps and all season articles appear below the roster.
     */
    public function testGameTaggedRecapIsListedSeparatelyFromSeasonRecap(): void
    {
        $tagging = $this->blogPostTaggingService();
        $tagging->replaceTags(1, [
            ['slug' => 'teamseason-1', 'name' => 'Team Season 1'],
            ['slug' => 'game-1', 'name' => 'Game 1'],
            ['slug' => 'recap', 'name' => 'Recap'],
            ['slug' => 'preview', 'name' => 'Preview'],
        ]);

        $postsTable = $this->fetchTable('BlogPosts');
        $gameRecap = $postsTable->get(1);
        $gameRecap->excerpt = 'Game recap &mdash; &lt;script&gt;';
        $postsTable->saveOrFail($gameRecap);

        $seasonStory = (new BlogPostService($this->taggingServiceFactory()))->createPost([
            'title' => 'Season Story',
            'slug' => 'season-story',
            'body' => 'Season story body',
            'is_published' => true,
        ]);
        $this->assertNotFalse($seasonStory);
        $tagging->replaceTags((int)$seasonStory->id, ['teamseason-1']);
        $this->imageTaggingService()->replaceTags(1, ['teamseason-1']);

        $this->get('/seasons/1');

        $this->assertResponseOk();
        $this->assertSame([], $this->viewVariable('previewPosts'));
        $this->assertSame([], $this->viewVariable('reviewPosts'));
        $this->assertSame(
            ['first-post'],
            array_map(
                static fn($post): string => (string)$post->slug,
                $this->viewVariable('gamePosts'),
            ),
        );
        $this->assertSame(
            ['season-story'],
            array_map(
                static fn($post): string => (string)$post->slug,
                $this->viewVariable('otherPosts'),
            ),
        );

        $html = (string)$this->_response->getBody();
        $rosterPosition = strpos($html, 'id="season-roster"');
        $gameArticlesPosition = strpos($html, 'id="season-game-posts"');
        $otherStoriesPosition = strpos($html, 'id="season-other-posts"');
        $photosPosition = strpos($html, 'id="season-images"');
        $this->assertNotFalse($rosterPosition);
        $this->assertNotFalse($gameArticlesPosition);
        $this->assertNotFalse($otherStoriesPosition);
        $this->assertNotFalse($photosPosition);
        $this->assertLessThan($gameArticlesPosition, $rosterPosition);
        $this->assertLessThan($otherStoriesPosition, $gameArticlesPosition);
        $this->assertLessThan($photosPosition, $otherStoriesPosition);
        $this->assertStringContainsString('Game recap — &lt;script&gt;', $html);
        $this->assertStringNotContainsString('Game recap &amp;mdash;', $html);
        $this->assertStringNotContainsString('Game recap — <script>', $html);
    }

    /**
     * Tests view with invalid id.
     */
    public function testViewWithInvalidId(): void
    {
        $this->get('/seasons/9999');
        $this->assertResponseError();
        $this->assertResponseCode(404);
    }

    /**
     * Tests view sets variables.
     */
    public function testViewSetsVariables(): void
    {
        $this->get('/seasons/1');
        $this->assertResponseOk();

        $teamSeason = $this->viewVariable('teamSeason');
        $this->assertNotNull($teamSeason);

        $images = $this->viewVariable('images');
        $this->assertIsArray($images);

        $previewPosts = $this->viewVariable('previewPosts');
        $this->assertIsArray($previewPosts);

        $reviewPosts = $this->viewVariable('reviewPosts');
        $this->assertIsArray($reviewPosts);

        $otherPosts = $this->viewVariable('otherPosts');
        $this->assertIsArray($otherPosts);

        $gamePosts = $this->viewVariable('gamePosts');
        $this->assertIsArray($gamePosts);

        $games = $this->viewVariable('games');
        $this->assertIsArray($games);

        $roster = $this->viewVariable('roster');
        $this->assertIsArray($roster);

        $recordSummary = $this->viewVariable('recordSummary');
        $this->assertIsArray($recordSummary);
    }

    /**
     * Tests public season view includes previous/next team-season navigation.
     */
    public function testViewIncludesPreviousAndNextTeamSeasonNavigation(): void
    {
        $seasonsTable = $this->getTableLocator()->get('Seasons');
        $teamSeasonsTable = $this->getTableLocator()->get('TeamSeasons');

        $previousSeason = $seasonsTable->newEntity(['start' => 2021, 'end' => 2022]);
        $nextSeason = $seasonsTable->newEntity(['start' => 2025, 'end' => 2026]);
        $seasonsTable->saveOrFail($previousSeason);
        $seasonsTable->saveOrFail($nextSeason);

        $teamSeasonsTable->saveOrFail($teamSeasonsTable->newEntity([
            'team_id' => 1,
            'season_id' => $previousSeason->id,
            'semester' => 1,
        ]));
        $teamSeasonsTable->saveOrFail($teamSeasonsTable->newEntity([
            'team_id' => 1,
            'season_id' => $nextSeason->id,
            'semester' => 1,
        ]));

        $this->get('/seasons/1');
        $this->assertResponseOk();

        $previousTeamSeason = $this->viewVariable('previousTeamSeason');
        $this->assertNotNull($previousTeamSeason);
        $this->assertSame(2022, (int)$previousTeamSeason->season->end);

        $nextTeamSeason = $this->viewVariable('nextTeamSeason');
        $this->assertNotNull($nextTeamSeason);
        $this->assertSame(2026, (int)$nextTeamSeason->season->end);
    }

    /**
     * Tests authorization skipped.
     */
    public function testAuthorizationSkipped(): void
    {
        // Public pages should not require authentication
        $this->get('/seasons');
        $this->assertResponseOk();

        $this->get('/seasons/1');
        $this->assertResponseOk();
    }

    /**
     * Tests splits.
     */
    public function testSplits(): void
    {
        $this->get('/seasons/splits?team=all');
        $this->assertResponseOk();
        $this->assertResponseContains('Season Splits');
        $this->assertResponseContains('id="season-splits-table"');
        $this->assertResponseContains('id="seasons-table-frame"');
        $this->assertResponseContains('data-controller="seasons-page"');
    }

    /**
     * Tests splits turbo frame.
     */
    public function testSplitsTurboFrame(): void
    {
        $this->configRequest([
            'headers' => ['Turbo-Frame' => 'seasons-table-frame'],
        ]);
        $this->get('/seasons/splits?team=all');
        $this->assertResponseOk();
        $this->assertResponseContains('id="seasons-table-frame"');
        $this->assertResponseContains('id="season-splits-table"');
    }

    /**
     * Tests splits postseason type shows dash when missing.
     */
    public function testSplitsPostseasonTypeShowsDashWhenMissing(): void
    {
        $this->get('/seasons/splits?team=all');
        $this->assertResponseOk();

        $html = (string)$this->_response->getBody();
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML($html);
        libxml_clear_errors();

        $xpath = new DOMXPath($dom);
        $cell = $xpath->query('//table[@id="season-splits-table"]/tbody/tr[1]/td[last()]')->item(0);
        $this->assertNotNull($cell);
        $this->assertSame('-', trim((string)$cell->textContent));
    }

    /**
     * Test that games are sorted by game_date ascending in view
     */
    public function testViewGamesSortedByDateAscending(): void
    {
        $this->get('/seasons/1');
        $this->assertResponseOk();

        $games = $this->viewVariable('games');
        $this->assertIsArray($games);

        $dates = [];
        foreach ($games as $game) {
            if ($game->game_date) {
                $dates[] = $game->game_date->format('Y-m-d');
            }
        }

        // Verify dates are in ascending order
        $sorted = $dates;
        sort($sorted);
        $this->assertSame($sorted, $dates, 'Games should be sorted by date ascending');
    }

    /**
     * Tests season view uses direct storage-backed image URLs for billboards and roster avatars.
     */
    public function testViewUsesProfileBasedImageUrls(): void
    {
        $this->get('/seasons/1');
        $this->assertResponseOk();

        $teamSeason = $this->viewVariable('teamSeason');
        if (!empty($teamSeason?->team_season_image)) {
            $this->assertResponseContains('/img/storage/');
        }

        $roster = $this->viewVariable('roster');
        $hasRosterImage = false;
        foreach ($roster as $entry) {
            if (!empty($entry?->person?->person_image)) {
                $hasRosterImage = true;
                break;
            }
        }
        if ($hasRosterImage) {
            $this->assertResponseContains('/img/storage/');
        }
    }
}
