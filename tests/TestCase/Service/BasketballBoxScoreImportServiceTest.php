<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Model\Entity\Game;
use App\Model\Table\GamesTable;
use App\Service\BasketballBoxScoreImportService;
use App\Service\BasketballStatsAdminService;
use App\Service\GameService;
use App\Service\OfficialBasketballBoxScoreParser;
use Cake\ORM\Locator\LocatorInterface;
use InvalidArgumentException;
use Laminas\Diactoros\UploadedFile;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;
use Symfony\Component\DomCrawler\Crawler;

class BasketballBoxScoreImportServiceTest extends TestCase
{
    /**
     * Extract text from a valid uploaded PDF.
     *
     * @return void
     */
    public function testExtractPdfText(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'rh-pdf-test-');
        self::assertNotFalse($path);
        file_put_contents($path, $this->buildPdf('LiveStats PDF'));

        try {
            $file = new UploadedFile(
                $path,
                filesize($path),
                UPLOAD_ERR_OK,
                'box-score.pdf',
                'application/pdf',
            );
            $text = (new BasketballBoxScoreImportService())->extractPdfText($file);

            self::assertStringContainsString('LiveStats PDF', $text);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    /**
     * Reject uploads that are not PDFs.
     *
     * @return void
     */
    public function testRejectsNonPdfUpload(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'rh-not-pdf-');
        self::assertNotFalse($path);
        file_put_contents($path, 'not a PDF');

        try {
            $file = new UploadedFile($path, 9, UPLOAD_ERR_OK, 'score.txt', 'text/plain');
            $this->expectException(InvalidArgumentException::class);
            (new BasketballBoxScoreImportService())->extractPdfText($file);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    /**
     * Read a valid structured CSV upload and expose the fallback template.
     *
     * @return void
     */
    public function testExtractCsvTextAndTemplate(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'rh-csv-test-');
        self::assertNotFalse($path);
        $csv = "row_type,side,jersey,name,MIN,FGM,FGA,TPM,TPA,FTM,FTA,ORB,DRB,RB,PF,FD,PTS,AST,TRN,STL,BS,BD\n";
        file_put_contents($path, $csv);

        try {
            $file = new UploadedFile($path, strlen($csv), UPLOAD_ERR_OK, 'box-score.csv', 'text/csv');
            $service = new BasketballBoxScoreImportService();

            self::assertSame($csv, $service->extractCsvText($file));
            self::assertStringStartsWith('row_type,side,jersey,name,MIN', $service->getCsvTemplate());
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    /**
     * Normalize opponent names in CSV preview while leaving team names unchanged.
     *
     * @return void
     */
    public function testCsvPreviewNormalizesOpponentNamesOnly(): void
    {
        $headers = 'row_type,side,jersey,name,MIN,FGM,FGA,TPM,TPA,FTM,FTA,ORB,DRB,RB,PF,FD,PTS,AST,TRN,STL,BS,BD';
        $csv = $headers . "\n"
            . "player,team,1,\"Canaan, Isaiah\"\n"
            . "player,opponent,2,\"Smith, John Jr.\"\n";
        $game = new Game(['id' => 1, 'periods' => 2]);
        $service = new class ($game) extends BasketballBoxScoreImportService {
            /**
             * @param \App\Model\Entity\Game $game Game used by the preview.
             */
            public function __construct(private Game $game)
            {
                parent::__construct();
            }

            /**
             * @param int $gameId Game ID.
             * @return array<string, mixed>
             */
            public function getAdminImportData(int $gameId): array
            {
                return ['game' => $this->game, 'roster' => [], 'existingRosterIds' => []];
            }
        };

        $preview = $service->previewCsv(1, $csv);

        self::assertSame('Canaan, Isaiah', $preview['teamRows'][0]['name']);
        self::assertSame('John Smith', $preview['opponentRows'][0]['name']);
        self::assertFalse($preview['showTeamMapping']);
        self::assertSame(0, $preview['sourceTeamIndex']);
    }

    /**
     * Keep unmatched source teams unresolved until a user selects the game's team.
     *
     * @return void
     */
    public function testBuildPreviewUsesSelectedSourceTeamAndOffersAnUnresolvedMapping(): void
    {
        $game = new Game([
            'periods' => 2,
            'team_season' => (object)['team' => (object)[
                'team_name' => "Racers Women's Basketball",
                'team_nickname' => 'Racers',
                'team_scorebug' => 'MUR',
            ]],
            'opponent' => (object)[
                'opponent_name' => 'Northern Kentucky Noorse',
                'opponent_short' => 'Northern Kentucky',
                'opponent_abbr' => 'NKU',
            ],
        ]);
        $service = new class ($game) extends BasketballBoxScoreImportService {
            /**
             * @param \App\Model\Entity\Game $game Game used by the preview.
             */
            public function __construct(private Game $game)
            {
                parent::__construct();
            }

            /**
             * @param int $gameId Game ID.
             * @return array<string, mixed>
             */
            public function getAdminImportData(int $gameId): array
            {
                return ['game' => $this->game, 'roster' => [], 'existingRosterIds' => []];
            }
        };
        $parsed = [
            'date' => null,
            'teams' => [
                [
                    'label' => 'Source visitors',
                    'score' => 46,
                    'players' => [['jersey' => '12', 'name' => 'Opponent Player', 'PTS' => 10]],
                    'totals' => ['PTS' => 46],
                ],
                [
                    'label' => 'Source home',
                    'score' => 96,
                    'players' => [['jersey' => '8', 'name' => 'Team Player', 'PTS' => 17]],
                    'totals' => ['PTS' => 96],
                ],
            ],
            'game_results' => ['attendance' => null, 'officials' => [], 'period_scores' => []],
            'period_boxes' => [],
        ];
        $buildPreview = (new ReflectionClass(BasketballBoxScoreImportService::class))
            ->getMethod('buildPreview');

        $unmatched = $buildPreview->invoke($service, 1, $parsed, '');
        self::assertSame('', $unmatched['sourceTeamIndex']);
        self::assertSame('', $unmatched['appliedSourceTeamIndex']);
        self::assertSame(['Source visitors', 'Source home'], $unmatched['sourceTeamLabels']);
        self::assertStringContainsString('Choose which source team', implode(' ', $unmatched['warnings']));

        $mapped = $buildPreview->invoke($service, 1, $parsed, '', 1);
        self::assertSame('Source home', $mapped['team']['label']);
        self::assertSame('Source visitors', $mapped['opponent']['label']);
        self::assertSame('Team Player', $mapped['teamRows'][0]['name']);
        self::assertSame(1, $mapped['sourceTeamIndex']);
        self::assertSame(1, $mapped['appliedSourceTeamIndex']);
    }

    /**
     * Derive a missing half box from the final and first-half boxes in a legacy import.
     *
     * @return void
     */
    public function testPreviewDerivesMissingSecondHalfBoxForTwoPeriodLegacyGame(): void
    {
        $text = <<<'TEXT'
Official Basketball Box Score -- Game Totals -- Final Statistics
VISITORS: Gardner-Webb 0-3
Totals.............. 24-74 8-26 20-26 20 23 43 16 76 16 18 3 7 200
TOTAL FG% 1st Half: 9-32 28.1%   2nd Half: 15-42 35.7%   Game: 31.1%  DEADB
3-Pt. FG% 1st Half: 5-13 38.5%   2nd Half: 3-13 23.1%   Game: 30.8%   REBS
F Throw % 1st Half: 9-11 81.8%   2nd Half: 11-15 73.3%   Game: 77.8%   2,1
HOME TEAM: Murray State 1-0
Totals.............. 41-77 8-21 13-21 19 35 54 19 103 26 14 10 12 200
TOTAL FG% 1st Half: 20-35 57.1%   2nd Half: 21-42 50.0%   Game: 53.2%  DEADB
3-Pt. FG% 1st Half: 6-15 40.0%   2nd Half: 2-6 33.3%   Game: 38.1%   REBS
F Throw % 1st Half: 5-8 62.5%   2nd Half: 8-13 61.5%   Game: 61.9%   2,1
Officials: Tim Gattis, Lee Cassell, John
Hampton
Attendance: 1,957
Score by Periods 1st 2nd Total
Gardner-Webb.................. 32 44 - 76
Murray State.................. 51 52 - 103
Official Basketball Box Score -- 1st Half
VISITORS: Gardner-Webb
Totals.............. 9-32 5-13 9-11 6 12 18 8 32 9 11 1 5 100
HOME TEAM: Murray State
Totals.............. 20-35 6-15 5-8 6 19 25 8 51 14 11 6 8 100
TEXT;
        $game = new Game(['periods' => 2]);
        $service = new class ($game) extends BasketballBoxScoreImportService {
            /**
             * @param \App\Model\Entity\Game $game Game used by the preview.
             */
            public function __construct(private Game $game)
            {
                parent::__construct();
            }

            /**
             * @param int $gameId Game ID.
             * @return array<string, mixed>
             */
            public function getAdminImportData(int $gameId): array
            {
                return ['game' => $this->game, 'roster' => [], 'existingRosterIds' => []];
            }
        };

        $preview = $service->preview(1, $text, 0);

        self::assertSame(9, $preview['periodBoxes']['team_1']['FGM']);
        self::assertSame(15, $preview['periodBoxes']['team_2']['FGM']);
        self::assertSame(42, $preview['periodBoxes']['team_2']['FGA']);
        self::assertSame(44, $preview['periodBoxes']['team_2']['PTS']);
        self::assertSame(11, $preview['periodBoxes']['team_2']['DRB']);
        self::assertSame(21, $preview['periodBoxes']['opponent_2']['FGM']);
        self::assertSame(52, $preview['periodBoxes']['opponent_2']['PTS']);
        self::assertSame(16, $preview['periodBoxes']['opponent_2']['DRB']);
    }

    /**
     * Do not infer a half when the game has four periods, overtime, or both boxes.
     *
     * @return void
     */
    public function testPreviewOnlyDerivesOneMissingHalfForTwoPeriodNonOvertimeGames(): void
    {
        $parsed = [
            'date' => null,
            'teams' => [
                [
                    'label' => 'Team',
                    'score' => 30,
                    'players' => [],
                    'totals' => [
                        'FGM' => 12, 'FGA' => 30, 'TPM' => 5, 'TPA' => 10,
                        'FTM' => 1, 'FTA' => 2, 'PTS' => 30,
                    ],
                ],
                [
                    'label' => 'Opponent',
                    'score' => 32,
                    'players' => [],
                    'totals' => [
                        'FGM' => 14, 'FGA' => 30, 'TPM' => 3, 'TPA' => 8,
                        'FTM' => 1, 'FTA' => 2, 'PTS' => 32,
                    ],
                ],
            ],
            'game_results' => [
                'attendance' => null,
                'officials' => [],
                'period_scores' => [
                    '1' => ['team' => 10, 'opponent' => 11],
                    '2' => ['team' => 20, 'opponent' => 21],
                ],
            ],
            'period_boxes' => [
                '1' => [
                    'team' => [
                        'PTS' => 10, 'FGM' => 4, 'FGA' => 12, 'TPM' => 2, 'TPA' => 5,
                        'FTM' => 0, 'FTA' => 0,
                    ],
                    'opponent' => [
                        'PTS' => 11, 'FGM' => 5, 'FGA' => 12, 'TPM' => 1, 'TPA' => 3,
                        'FTM' => 0, 'FTA' => 0,
                    ],
                ],
                '2' => [
                    'team' => ['PTS' => 20],
                    'opponent' => ['PTS' => 21],
                ],
            ],
        ];
        $buildPreview = (new ReflectionClass(BasketballBoxScoreImportService::class))
            ->getMethod('buildPreview');
        $makeService = static function (int $periods): BasketballBoxScoreImportService {
            return new class (new Game(['periods' => $periods])) extends BasketballBoxScoreImportService {
                /**
                 * @param \App\Model\Entity\Game $game Game used by the preview.
                 */
                public function __construct(private Game $game)
                {
                    parent::__construct();
                }

                /**
                 * @param int $gameId Game ID.
                 * @return array<string, mixed>
                 */
                public function getAdminImportData(int $gameId): array
                {
                    return ['game' => $this->game, 'roster' => [], 'existingRosterIds' => []];
                }
            };
        };

        $fourPeriodPreview = $buildPreview->invoke($makeService(4), 1, $parsed, '', 0);
        self::assertArrayNotHasKey('FGM', $fourPeriodPreview['periodBoxes']['team_2']);

        $withOvertime = $parsed;
        $withOvertime['teams'][0]['score'] = 39;
        $withOvertime['teams'][0]['totals']['PTS'] = 39;
        $withOvertime['teams'][1]['score'] = 41;
        $withOvertime['teams'][1]['totals']['PTS'] = 41;
        $withOvertime['game_results']['period_scores']['OT'] = ['team' => 5, 'opponent' => 5];
        $withOvertime['game_results']['period_scores']['OT2'] = ['team' => 4, 'opponent' => 4];
        $withOvertime['period_boxes']['OT'] = [
            'team' => ['PTS' => 5],
            'opponent' => ['PTS' => 5],
        ];
        $withOvertime['period_boxes']['OT2'] = [
            'team' => ['PTS' => 4],
            'opponent' => ['PTS' => 4],
        ];
        $overtimePreview = $buildPreview->invoke($makeService(2), 1, $withOvertime, '', 0);
        self::assertArrayNotHasKey('FGM', $overtimePreview['periodBoxes']['team_2']);
        self::assertSame(5, $overtimePreview['periodBoxes']['team_OT']['PTS']);
        self::assertSame(4, $overtimePreview['periodBoxes']['team_OT2']['PTS']);
        self::assertSame('5', $overtimePreview['gameResults']['overtime_1_team']);
        self::assertSame('4', $overtimePreview['gameResults']['overtime_2_team']);

        $bothHalves = $parsed;
        $bothHalves['period_boxes']['2'] = [
            'team' => ['PTS' => 20, 'FGM' => 11],
            'opponent' => ['PTS' => 21, 'FGM' => 12],
        ];
        $completePreview = $buildPreview->invoke($makeService(2), 1, $bothHalves, '', 0);
        self::assertSame(11, $completePreview['periodBoxes']['team_2']['FGM']);

        $inconsistentScores = $parsed;
        $inconsistentScores['game_results']['period_scores']['2']['team'] = 19;
        $inconsistentScores['period_boxes']['2']['team']['PTS'] = 19;
        $scoreMismatchPreview = $buildPreview->invoke($makeService(2), 1, $inconsistentScores, '', 0);
        self::assertArrayNotHasKey('FGM', $scoreMismatchPreview['periodBoxes']['team_2']);

        $inconsistentTotals = $parsed;
        $inconsistentTotals['teams'][0]['totals']['FGM'] = 3;
        $negativeDifferencePreview = $buildPreview->invoke($makeService(2), 1, $inconsistentTotals, '', 0);
        self::assertArrayNotHasKey('FGM', $negativeDifferencePreview['periodBoxes']['team_2']);
    }

    /**
     * Reject a source team selection outside the two detected teams.
     *
     * @return void
     */
    public function testBuildPreviewRejectsInvalidSourceTeamIndex(): void
    {
        $buildPreview = (new ReflectionClass(BasketballBoxScoreImportService::class))
            ->getMethod('buildPreview');

        $this->expectException(InvalidArgumentException::class);
        $buildPreview->invoke(new BasketballBoxScoreImportService(), 1, [], '', 2);
    }

    /**
     * Serialize modern tables with regulation, overtime, and detailed team rows.
     *
     * @return void
     */
    public function testSerializesModernHtmlPeriodAndDetailTables(): void
    {
        $html = <<<'HTML'
<html><body>
<table>
<tr><th>Team</th><th>1st half1</th><th>2nd half2</th><th>OT</th><th>Total</th></tr>
<tr><td>Team A</td><td>30</td><td>28</td><td>10</td><td>68</td></tr>
<tr><td>Team B</td><td>25</td><td>20</td><td>8</td><td>53</td></tr>
</table>
<table><tr><th>#</th><th>Player</th></tr></table>
<table>
<tr><th>Team Summary</th><th>FG</th><th>3PT</th><th>FT</th></tr>
<tr><td>1st Half</td><td>15-30</td><td>4-10</td><td>5-8</td></tr>
<tr><td>OT</td><td>5-8</td><td>2-6</td><td>3-4</td></tr>
<tr><td>Total</td><td>35-68</td><td>10-30</td><td>8-12</td></tr>
<tr><td></td></tr>
</table>
<table><tr><th>#</th><th>Player</th></tr></table>
<table>
<tr><th>Team Summary</th><th>FG</th><th>3PT</th><th>FT</th></tr>
<tr><td>1st Half</td><td>12-25</td><td>3-9</td><td>5-7</td></tr>
<tr><td>OT</td><td>4-8</td><td>1-3</td><td>3-4</td></tr>
</table>
<table>
<tr><th>-</th><th>1</th><th>2</th><th>OT</th><th>T</th></tr>
<tr><td>Unrecognized detail section</td></tr>
<tr><th>Points in the Paint</th></tr>
<tr><td>Other Team</td><td>99</td><td>99</td><td>99</td><td>99</td></tr>
<tr><td>Team A</td><td>10</td><td>12</td><td>4</td><td>26</td></tr>
<tr><td>Team B</td><td>8</td><td>9</td><td>3</td><td>20</td></tr>
<tr><th>Field goals</th></tr>
<tr><td>Team A</td><td>15 - 30</td><td>15 - 30</td><td>5 - 8</td><td>35 - 68</td></tr>
<tr><td>Team B</td><td>12 - 25</td><td>12 - 24</td><td>4 - 8</td><td>28 - 57</td></tr>
<tr><th>Assists</th></tr>
<tr><td>Team A</td><td></td><td>5</td><td>0</td><td>5</td></tr>
<tr><td>Team B</td><td>4</td><td>3</td><td>1</td><td>8</td></tr>
<tr><th>Offensive rebounds</th></tr>
<tr><td>Team A</td><td>3</td><td>4</td><td class="s-text-paragraph-small-bold">15</td></tr>
<tr><td>Team B</td><td>2</td><td>4</td><td class="s-text-paragraph-small-bold">7</td></tr>
<tr><th>Total rebounds</th></tr>
<tr><td>Team A</td><td>13</td><td>8</td><td class="s-text-paragraph-small-bold">39</td></tr>
<tr><td>Team B</td><td>12</td><td>16</td><td class="s-text-paragraph-small-bold">44</td></tr>
</table>
Attendance: 1234
</body></html>
HTML;

        $text = $this->serializeHtmlBoxScoreTables($html);

        self::assertStringContainsString('PERIOD_SCORE_HEADERS|1st half1|2nd half2|OT|Total', $text);
        self::assertStringContainsString('PERIOD_SCORE|Team A|30|28|10|68', $text);
        self::assertStringContainsString('PERIOD_BOX|0|OT|5-8|2-6|3-4', $text);
        self::assertStringContainsString('PERIOD_DETAIL|0|PNT|1=10|2=12|OT=4', $text);
        self::assertStringContainsString('FINAL_DETAIL|0|PNT|26', $text);
        self::assertStringContainsString('PERIOD_DETAIL|0|FG|1=15 - 30|2=15 - 30|OT=5 - 8', $text);
        self::assertStringContainsString('PERIOD_DETAIL|0|ORB|1=3|2=4', $text);
        self::assertStringNotContainsString('PERIOD_DETAIL|0|ORB|1=3|2=4|OT=15', $text);
        self::assertStringContainsString('FINAL_DETAIL|0|ORB|15', $text);
        self::assertStringContainsString('PERIOD_DETAIL|1|RB|1=12|2=16', $text);
        self::assertStringContainsString('FINAL_DETAIL|1|RB|44', $text);
        self::assertStringContainsString('Attendance: 1234', $text);
    }

    /**
     * Ignore half summaries when the score table identifies quarter periods.
     *
     * @return void
     */
    public function testQuarterPeriodBoxesDoNotIncludeHalfSummaryTotals(): void
    {
        $html = <<<'HTML'
<html><body>
<table>
<tr><th>Team</th><th>1st quarter1</th><th>2nd quarter2</th><th>3rd quarter3</th><th>4th quarter4</th><th>Total</th></tr>
<tr><td>Team A</td><td>23</td><td>18</td><td>25</td><td>20</td><td>86</td></tr>
<tr><td>Team B</td><td>12</td><td>21</td><td>15</td><td>33</td><td>81</td></tr>
</table>
<table><tr><th>#</th><th>Player</th></tr></table>
<table>
<tr><th>Team Summary</th><th>FG</th><th>3PT</th><th>FT</th></tr>
<tr><td>1st Quarter</td><td>10-20</td><td>1-3</td><td>2-3</td></tr>
<tr><td>2nd Quarter</td><td>8-22</td><td>2-5</td><td>0-0</td></tr>
<tr><td>3rd Quarter</td><td>9-17</td><td>3-5</td><td>4-4</td></tr>
<tr><td>4th Quarter</td><td>7-16</td><td>2-4</td><td>4-6</td></tr>
<tr><td>1st Half</td><td>18-42</td><td>3-8</td><td>2-3</td></tr>
<tr><td>2nd Half</td><td>16-33</td><td>5-9</td><td>8-10</td></tr>
</table>
<table><tr><th>#</th><th>Player</th></tr></table>
<table>
<tr><th>Team Summary</th><th>FG</th><th>3PT</th><th>FT</th></tr>
<tr><td>1st Quarter</td><td>6-22</td><td>0-3</td><td>0-0</td></tr>
<tr><td>2nd Quarter</td><td>8-18</td><td>2-4</td><td>3-4</td></tr>
<tr><td>3rd Quarter</td><td>6-16</td><td>1-2</td><td>2-2</td></tr>
<tr><td>4th Quarter</td><td>12-22</td><td>5-10</td><td>4-5</td></tr>
<tr><td>1st Half</td><td>14-40</td><td>2-7</td><td>3-4</td></tr>
<tr><td>2nd Half</td><td>18-38</td><td>6-12</td><td>6-7</td></tr>
</table>
<table><tr><th>-</th><th>1</th><th>2</th><th>3</th><th>4</th><th>T</th></tr></table>
</body></html>
HTML;
        $payload = [];
        $appendPayloadValue = static function (mixed $value) use (&$payload): int {
            $payload[] = $value;

            return array_key_last($payload);
        };
        $appendSummary = static function (array $stats) use ($appendPayloadValue): int {
            $summary = [];
            foreach ($stats as $field => $value) {
                $summary[$field] = $appendPayloadValue((string)$value);
            }

            return $appendPayloadValue($summary);
        };
        $periodReferences = [];
        foreach (
            [
                [
                    'number' => '3',
                    'visitingSummary' => [
                        'offensiveRebounds' => 4, 'defensiveRebounds' => 8, 'totalRebounds' => 12,
                        'personalFouls' => 3, 'assists' => 3, 'turnovers' => 3, 'steals' => 2,
                        'blockedShots' => 1,
                    ],
                    'homeSummary' => [
                        'offensiveRebounds' => 2, 'defensiveRebounds' => 4, 'totalRebounds' => 6,
                        'personalFouls' => 3, 'assists' => 5, 'turnovers' => 3, 'steals' => 1,
                        'blockedShots' => 1,
                    ],
                ],
                [
                    'number' => '4',
                    'visitingSummary' => [
                        'offensiveRebounds' => 4, 'defensiveRebounds' => 6, 'totalRebounds' => 10,
                        'personalFouls' => 6, 'assists' => 5, 'turnovers' => 6, 'steals' => 1,
                        'blockedShots' => 1,
                    ],
                    'homeSummary' => [
                        'offensiveRebounds' => 4, 'defensiveRebounds' => 6, 'totalRebounds' => 10,
                        'personalFouls' => 7, 'assists' => 6, 'turnovers' => 1, 'steals' => 2,
                        'blockedShots' => 2,
                    ],
                ],
            ] as $period
        ) {
            $periodReferences[] = $appendPayloadValue([
                'number' => $appendPayloadValue($period['number']),
                'visitingSummary' => $appendSummary($period['visitingSummary']),
                'homeSummary' => $appendSummary($period['homeSummary']),
            ]);
        }
        $periodsWithPlaysReference = $appendPayloadValue($periodReferences);
        $appendPayloadValue(['periodsWithPlays' => $periodsWithPlaysReference]);
        $html = str_replace(
            '</body>',
            '<script id="__NUXT_DATA__" type="application/json">'
                . json_encode($payload, JSON_THROW_ON_ERROR)
                . '</script></body>',
            $html,
        );

        $text = $this->serializeHtmlBoxScoreTables($html);
        $parser = new OfficialBasketballBoxScoreParser();
        $parseHtmlPeriodBoxes = (new ReflectionClass($parser))->getMethod('parseHtmlPeriodBoxes');
        $periodBoxes = $parseHtmlPeriodBoxes->invoke($parser, $text);
        $parseHtmlPeriodDetails = (new ReflectionClass($parser))->getMethod('parseHtmlPeriodDetails');
        $periodDetails = $parseHtmlPeriodDetails->invoke($parser, $text, [
            ['label' => 'Team A', 'score' => 86, 'players' => [], 'totals' => []],
            ['label' => 'Team B', 'score' => 81, 'players' => [], 'totals' => []],
        ], ['1', '2', '3', '4']);

        self::assertStringContainsString('PERIOD_SCORE|Team A|23|18|25|20|86', $text);
        self::assertStringNotContainsString('PERIOD_BOX|0|1st Half|', $text);
        self::assertStringNotContainsString('PERIOD_BOX|1|2nd Half|', $text);
        self::assertStringContainsString('PERIOD_DETAIL|0|ORB|3=4|4=4', $text);
        self::assertStringContainsString('PERIOD_DETAIL|0|DRB|3=8|4=6', $text);
        self::assertStringContainsString('PERIOD_DETAIL|0|RB|3=12|4=10', $text);
        self::assertStringContainsString('PERIOD_DETAIL|0|PF|3=3|4=6', $text);
        self::assertStringContainsString('PERIOD_DETAIL|0|AST|3=3|4=5', $text);
        self::assertStringContainsString('PERIOD_DETAIL|0|TRN|3=3|4=6', $text);
        self::assertStringContainsString('PERIOD_DETAIL|0|STL|3=2|4=1', $text);
        self::assertStringContainsString('PERIOD_DETAIL|0|BS|3=1|4=1', $text);
        self::assertSame(10, $periodBoxes['1']['team']['FGM']);
        self::assertSame(8, $periodBoxes['2']['team']['FGM']);
        self::assertSame(6, $periodBoxes['1']['opponent']['FGM']);
        self::assertSame(8, $periodBoxes['2']['opponent']['FGM']);
        self::assertSame(8, $periodDetails['period_boxes']['3']['team']['DRB']);
        self::assertSame(6, $periodDetails['period_boxes']['4']['team']['DRB']);
        self::assertSame(2, $periodDetails['period_boxes']['3']['opponent']['ORB']);
        self::assertSame(4, $periodDetails['period_boxes']['4']['opponent']['ORB']);
    }

    /**
     * Preserve every non-empty preformatted section from older static pages.
     *
     * @return void
     */
    public function testSerializesAllLegacyPreformattedSections(): void
    {
        $text = $this->serializeHtmlBoxScoreTables(
            '<html><body><pre>Final box</pre><pre> </pre><pre>First-half box</pre></body></html>',
        );

        self::assertSame("Final box\nFirst-half box", $text);
    }

    /**
     * Ignore HTML score tables that do not contain two team rows.
     *
     * @return void
     */
    public function testSerializesMalformedHtmlScoreTableAsEmpty(): void
    {
        $html = '<table><tr><td>Invalid score table</td></tr></table>'
            . '<table></table><table></table><table></table>';

        self::assertSame('', $this->serializeHtmlBoxScoreTables($html));

        $partialHtml = <<<'HTML'
<html><body>
<table>
<tr><th>Team</th><th>1st half1</th><th>2nd half2</th><th>Total</th></tr>
<tr><td>Team A</td><td>2</td><td>3</td><td>5</td></tr>
<tr><td>Team B</td><td>1</td><td>2</td><td>3</td></tr>
</table>
<table><tr><th>#</th><th>Player</th></tr></table>
<table><tr><td>1st Half</td><td>1-3</td><td>0-1</td><td>2-2</td></tr></table>
<table><tr><th>#</th><th>Player</th></tr></table>
</body></html>
HTML;

        self::assertStringContainsString(
            'PERIOD_SCORE|Team A|2|3|5',
            $this->serializeHtmlBoxScoreTables($partialHtml),
        );
    }

    /**
     * Reject uploads that cannot be identified as CSV files.
     *
     * @return void
     */
    public function testRejectsNonCsvUpload(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'rh-not-csv-');
        self::assertNotFalse($path);
        file_put_contents($path, 'not CSV');

        try {
            $file = new UploadedFile($path, 7, UPLOAD_ERR_OK, 'score.txt', 'text/plain');
            $this->expectException(InvalidArgumentException::class);
            (new BasketballBoxScoreImportService())->extractCsvText($file);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    /**
     * Normalize LiveStats minutes before delegating rows to persistence.
     *
     * @return void
     */
    public function testSaveNormalizesPlayerMinutes(): void
    {
        $statsService = $this->createMock(BasketballStatsAdminService::class);
        $statsService->expects(self::once())
            ->method('saveAdminGamePersonRows')
            ->with(
                1,
                self::callback(static fn(array $rows): bool => $rows[0]['GS'] === '1'
                    && $rows[0]['MIN'] === '24.15'
                    && $rows[0]['name'] === 'Canaan, Isaiah'),
                false,
                true,
                true,
            )
            ->willReturn(['saved' => 1, 'skipped' => 0, 'errors' => [], 'failedRows' => []]);
        $statsService->expects(self::once())
            ->method('saveAdminGameOpponentRows')
            ->with(
                1,
                self::callback(static fn(array $rows): bool => count($rows) === 2
                    && $rows[0]['GS'] === '*'
                    && $rows[1]['GS'] === 'G'
                    && $rows[0]['MIN'] === '35.60'
                    && $rows[0]['name'] === 'Torey Alston'
                    && $rows[1]['name'] === 'Second Opponent Player'),
                true,
            )
            ->willReturn(['saved' => 1, 'skipped' => 0, 'errors' => [], 'failedRows' => []]);
        $statsService->expects(self::once())
            ->method('saveAdminGameBox')
            ->willReturn(['success' => true, 'game' => null, 'redirectToPeriods' => false]);

        $result = (new BasketballBoxScoreImportService(null, $statsService))->save(1, [
            'source_type' => 'html',
            'source_team_index' => '1',
            'applied_source_team_index' => '1',
            'team_rows' => [[
                'import' => '1',
                'team_season_roster_id' => 1,
                'name' => 'Canaan, Isaiah',
                'GS' => '1',
                'MIN' => '24:09',
                'PTS' => '8',
            ]],
            'opponent_rows' => [[
                'import' => '1',
                'name' => 'Alston, Torey Jr.',
                'GS' => '*',
                'MIN' => '35:36',
                'PTS' => '26',
            ], [
                'import' => '1',
                'name' => 'Second Opponent Player',
                'GS' => 'G',
                'MIN' => '12:00',
                'PTS' => '4',
            ]],
            'team_box' => ['PTS' => '87'],
            'opponent_box' => ['PTS' => '90'],
            'team_box_selected' => ['PTS' => '1'],
            'opponent_box_selected' => ['PTS' => '1'],
            'update_existing_rows' => '1',
            'update_existing_season_totals' => '1',
        ]);

        self::assertTrue($result['success']);
    }

    /**
     * Save only checked player, final-box, and period-box line items.
     *
     * @return void
     */
    public function testSaveAcceptsPartialSelections(): void
    {
        $statsService = $this->createMock(BasketballStatsAdminService::class);
        $statsService->expects(self::once())
            ->method('saveAdminGamePersonRows')
            ->with(1, self::callback(static fn(array $rows): bool => count($rows) === 1
                && $rows[0]['team_season_roster_id'] === 1
                && !array_key_exists('import', $rows[0])), false)
            ->willReturn(['saved' => 1, 'skipped' => 0, 'errors' => [], 'failedRows' => []]);
        $statsService->expects(self::never())->method('saveAdminGameOpponentRows');
        $statsService->expects(self::once())
            ->method('saveAdminGameBox')
            ->with(1, self::callback(static fn(array $box): bool => $box['team'] === ['PTS' => '70']
                && $box['opponent'] === []))
            ->willReturn(['success' => true, 'game' => null, 'redirectToPeriods' => false]);
        $statsService->expects(self::once())
            ->method('saveAdminGameBoxPeriods')
            ->with(1, ['team_1' => ['PTS' => '32']])
            ->willReturn(['success' => true, 'errors' => []]);

        $result = (new BasketballBoxScoreImportService(null, $statsService))->save(1, [
            'team_rows' => [[
                'import' => '1',
                'team_season_roster_id' => 1,
                'PTS' => '11',
            ], [
                'team_season_roster_id' => '',
                'PTS' => '99',
            ]],
            'opponent_rows' => [[
                'name' => 'Unchecked Player',
                'PTS' => '12',
            ]],
            'team_box' => ['PTS' => '70', 'FGM' => '21'],
            'opponent_box' => ['PTS' => '80'],
            'team_box_selected' => ['PTS' => '1'],
            'period_boxes' => ['team_1' => ['PTS' => '32', 'FGM' => '9']],
            'period_boxes_selected' => ['team_1' => ['PTS' => '1']],
        ]);

        self::assertTrue($result['success']);
        self::assertSame(1, $result['saved']);
    }

    /**
     * Require a selected and applied source-team mapping for parsed imports.
     *
     * @return void
     */
    public function testSaveRequiresSourceTeamMappingToBeApplied(): void
    {
        $service = new BasketballBoxScoreImportService();

        $missingSelection = $service->save(1, [
            'source_type' => 'html',
            'source_team_index' => '',
            'applied_source_team_index' => '',
        ]);
        self::assertFalse($missingSelection['success']);
        self::assertSame(
            ['Choose which source team represents the game team before saving.'],
            $missingSelection['errors'],
        );

        $stalePreview = $service->save(1, [
            'source_type' => 'html',
            'source_team_index' => '1',
            'applied_source_team_index' => '0',
        ]);
        self::assertFalse($stalePreview['success']);
        self::assertSame(
            ['Apply the selected team mapping and review the preview before saving.'],
            $stalePreview['errors'],
        );
    }

    /**
     * Ignore malformed and unchecked period and game-result form data.
     *
     * @return void
     */
    public function testNormalizersIgnoreMalformedAndUnsupportedSelections(): void
    {
        $service = new BasketballBoxScoreImportService();
        $reflection = new ReflectionClass(BasketballBoxScoreImportService::class);
        $normalizePeriodBoxes = $reflection->getMethod('normalizePeriodBoxes');
        $normalizeGameResults = $reflection->getMethod('normalizeGameResults');

        self::assertSame([], $normalizePeriodBoxes->invoke($service, null, []));
        self::assertSame([], $normalizePeriodBoxes->invoke($service, [
            'scalar' => 'not a row',
            'unselected' => ['PTS' => '4'],
            'unchecked' => ['PTS' => '5'],
        ], [
            'unchecked' => ['PTS' => '0'],
        ]));
        self::assertSame([], $normalizeGameResults->invoke($service, null, []));
        self::assertSame([
            'official_1' => 'Referee A',
            'period_1_team' => '20',
        ], $normalizeGameResults->invoke($service, [
            'attendance' => '',
            'official_1' => 'Referee A',
            'official_2' => ['not scalar'],
            'period_1_team' => '20',
            'overtime_1_opponent' => '',
            'unsupported' => 'ignore me',
        ], [
            'attendance' => '1',
            'official_1' => '1',
            'official_2' => '1',
            'period_1_team' => '1',
            'overtime_1_opponent' => '1',
            'unsupported' => '1',
            'missing' => '1',
            'official_3' => '0',
        ]));
    }

    /**
     * Return box-score writer errors instead of reporting a successful partial import.
     *
     * @return void
     */
    public function testSaveCollectsFinalAndPeriodWriterErrors(): void
    {
        $statsService = $this->createMock(BasketballStatsAdminService::class);
        $statsService->expects(self::never())->method('saveAdminGamePersonRows');
        $statsService->expects(self::never())->method('saveAdminGameOpponentRows');
        $statsService->expects(self::once())
            ->method('saveAdminGameBox')
            ->willReturn(['success' => false, 'game' => null, 'redirectToPeriods' => false]);
        $statsService->expects(self::once())
            ->method('saveAdminGameBoxPeriods')
            ->willReturn(['success' => false, 'errors' => ['Team Period 1']]);

        $result = (new BasketballBoxScoreImportService(null, $statsService))->save(1, [
            'team_box' => ['PTS' => '10'],
            'team_box_selected' => ['PTS' => '1'],
            'period_boxes' => ['team_1' => ['PTS' => '5']],
            'period_boxes_selected' => ['team_1' => ['PTS' => '1']],
        ]);

        self::assertFalse($result['success']);
        self::assertSame([
            'The team box score could not be saved.',
            'Team Period 1',
        ], $result['errors']);
    }

    /**
     * Report a game-result save error when the EAV writer throws.
     *
     * @return void
     */
    public function testSaveCollectsGameResultWriterException(): void
    {
        $gameService = $this->createMock(GameService::class);
        $gameService->expects(self::once())
            ->method('saveGameEavFromRequest')
            ->with(1, ['official_1' => 'Referee A'])
            ->willThrowException(new RuntimeException('EAV write failed.'));

        $result = (new BasketballBoxScoreImportService(null, null, null, $gameService))->save(1, [
            'game_results' => ['official_1' => 'Referee A'],
            'game_results_selected' => ['official_1' => '1'],
        ]);

        self::assertFalse($result['success']);
        self::assertSame(['Game period scores or officials could not be saved.'], $result['errors']);
    }

    /**
     * Report an attendance write failure from the Games table.
     *
     * @return void
     */
    public function testSaveReportsAttendanceWriteFailure(): void
    {
        $game = new Game(['id' => 1]);
        $gamesTable = $this->createMock(GamesTable::class);
        $gamesTable->expects(self::once())->method('get')->with(1)->willReturn($game);
        $gamesTable->expects(self::once())->method('save')->with($game)->willReturn(false);

        $locator = $this->createMock(LocatorInterface::class);
        $locator->expects(self::once())->method('get')->with('Games', [])->willReturn($gamesTable);
        $service = new BasketballBoxScoreImportService();
        $service->setTableLocator($locator);

        $result = $service->save(1, [
            'game_results' => ['attendance' => '1234'],
            'game_results_selected' => ['attendance' => '1'],
        ]);

        self::assertFalse($result['success']);
        self::assertSame(['Game attendance could not be saved.'], $result['errors']);
    }

    /**
     * Preserve explicit defensive rebounds and leave unresolvable values unchanged.
     *
     * @return void
     */
    public function testDerivedDefensiveReboundsPreserveExistingOrIncompleteValues(): void
    {
        $service = new BasketballBoxScoreImportService();
        $method = (new ReflectionClass(BasketballBoxScoreImportService::class))
            ->getMethod('derivePeriodDefensiveRebounds');

        $explicit = ['ORB' => 2, 'DRB' => 5, 'RB' => 7];
        self::assertSame($explicit, $method->invoke($service, $explicit));

        $incomplete = ['ORB' => 2, 'RB' => null];
        self::assertSame($incomplete, $method->invoke($service, $incomplete));
    }

    /**
     * Resolve an away-game source order using the opponent short name.
     *
     * @return void
     */
    public function testResolveTeamIndexUsesOpponentShortName(): void
    {
        $game = new Game([
            'team_season' => (object)[
                'team' => (object)[
                    'team_name' => "Men's Basketball",
                    'team_nickname' => 'Racers',
                    'team_scorebug' => 'MUR',
                ],
            ],
            'opponent' => (object)[
                'opponent_name' => 'Bellarmine University',
                'opponent_short' => 'Bellarmine',
                'opponent_abbr' => 'BELL',
            ],
        ]);
        $method = (new ReflectionClass(BasketballBoxScoreImportService::class))
            ->getMethod('resolveTeamIndex');

        $index = $method->invoke(new BasketballBoxScoreImportService(), [
            ['label' => 'Bellarmine'],
            ['label' => 'Murray St.'],
        ], $game);

        self::assertSame(1, $index);
    }

    /**
     * Resolve an abbreviated source name against the full opponent name.
     *
     * @return void
     */
    public function testResolveTeamIndexMatchesFullKentuckyNameToSourceAbbreviation(): void
    {
        $game = new Game([
            'team_season' => (object)[
                'team' => (object)[
                    'team_name' => "Women's Basketball",
                    'team_nickname' => 'Racers',
                    'team_scorebug' => 'MUR',
                ],
            ],
            'opponent' => (object)[
                'opponent_name' => 'Northern Kentucky Noorse',
                'opponent_short' => '',
                'opponent_abbr' => 'NKU',
            ],
        ]);
        $method = (new ReflectionClass(BasketballBoxScoreImportService::class))
            ->getMethod('resolveTeamIndex');

        $index = $method->invoke(new BasketballBoxScoreImportService(), [
            ['label' => 'Northern Ky.'],
            ['label' => 'Murray St.'],
        ], $game);

        self::assertSame(1, $index);
    }

    /**
     * Match player jerseys independent of leading zeroes.
     *
     * @return void
     */
    public function testMatchesJerseyWithLeadingZeroes(): void
    {
        $service = new BasketballBoxScoreImportService();
        $method = (new ReflectionClass(BasketballBoxScoreImportService::class))->getMethod('matchRoster');
        $result = $method->invoke($service, ['jersey' => '04', 'name' => 'Player Name'], [[
            'id' => 4,
            'jersey' => '4',
            'name' => 'Different Name',
            'label' => '#4 Roster Player',
        ]]);

        self::assertSame(['id' => 4, 'label' => '#4 Roster Player', 'type' => 'jersey'], $result);

        $normalizeJersey = (new ReflectionClass(BasketballBoxScoreImportService::class))
            ->getMethod('normalizeJersey');
        self::assertSame('tm', $normalizeJersey->invoke($service, ' TM '));
    }

    /**
     * Map source periods after regulation to numbered overtime periods.
     *
     * @return void
     */
    public function testMapsSourcePeriodsToConfiguredOvertimeCodes(): void
    {
        $service = new BasketballBoxScoreImportService();
        $method = (new ReflectionClass(BasketballBoxScoreImportService::class))->getMethod('mapSourcePeriod');

        self::assertSame('OT', $method->invoke($service, '3', 2));
        self::assertSame('OT2', $method->invoke($service, '4', 2));
        self::assertSame('3', $method->invoke($service, '3', 4));
        self::assertSame('OT', $method->invoke($service, 'OT', 2));
    }

    /**
     * Build a small text-bearing PDF without adding a binary fixture.
     *
     * @param string $text PDF text
     * @return string PDF bytes
     */
    private function buildPdf(string $text): string
    {
        $stream = 'BT /F1 12 Tf 72 720 Td (' . $text . ') Tj ET';
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 5 0 R >> >> /Contents 4 0 R >>',
            '<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1) . " 0 obj\n" . $object . "\nendobj\n";
        }
        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f \n";
        for ($index = 1; $index <= 5; $index++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$index]);
        }
        $pdf .= "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n" . $xrefOffset . "\n%%EOF\n";

        return $pdf;
    }

    /**
     * Invoke the HTML serializer with a local Crawler fixture.
     *
     * @param string $html HTML source
     * @return string Serialized text
     */
    private function serializeHtmlBoxScoreTables(string $html): string
    {
        $method = (new ReflectionClass(BasketballBoxScoreImportService::class))
            ->getMethod('serializeHtmlBoxScoreTables');
        $text = $method->invoke(new BasketballBoxScoreImportService(), new Crawler($html));
        self::assertIsString($text);

        return $text;
    }
}
