<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\BaseballSoftballBoxScoreImportService;
use App\Service\BaseballSoftballStatsAdminService;
use ArrayObject;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\TestCase;
use InvalidArgumentException;
use Laminas\Diactoros\UploadedFile;

class BaseballSoftballBoxScoreImportServiceTest extends TestCase
{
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

    private BaseballSoftballBoxScoreImportService $service;

    private ArrayObject $identity;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $teamsTable = TableRegistry::getTableLocator()->get('Teams');
        $team = $teamsTable->get(1);
        $team->set('sport_id', 3);
        $team->set('sport_key', 'baseball');
        $teamsTable->saveOrFail($team);

        $gamesTable = TableRegistry::getTableLocator()->get('Games');
        $game = $gamesTable->get(1);
        $game->set('periods', '9');
        $gamesTable->saveOrFail($game);

        $this->identity = new ArrayObject(['is_superuser' => true]);
        $this->service = new BaseballSoftballBoxScoreImportService(
            statsAdminService: new BaseballSoftballStatsAdminService(),
        );
    }

    /**
     * CSV preview maps totals, innings and extra innings.
     *
     * @return void
     */
    public function testCsvPreviewMapsInningsAndPreservesNCAAOutNotation(): void
    {
        $headers = str_getcsv(strtok($this->service->getCsvTemplate(), "\n"), ',', '"', '\\');
        $team = $this->row($headers, [
            'row_type' => 'totals',
            'side' => 'team',
            'AB' => '30',
            'R' => '5',
            'H' => '9',
            '2B' => '1',
            'IP' => '7.1',
            'ER' => '1',
        ]);
        $opponent = $this->row($headers, [
            'row_type' => 'totals',
            'side' => 'opponent',
            'AB' => '23',
            'R' => '2',
            'H' => '2',
            'IP' => '7.0',
            'ER' => '2',
        ]);
        $teamRun = $this->row($headers, [
            'row_type' => 'period',
            'side' => 'team',
            'period' => '1',
            'score' => '2',
        ]);
        $opponentRun = $this->row($headers, [
            'row_type' => 'period',
            'side' => 'opponent',
            'period' => '1',
            'score' => '1',
        ]);
        $extraInning = $this->row($headers, [
            'row_type' => 'period',
            'side' => 'team',
            'period' => '10',
            'score' => '0',
        ]);
        $csv = $this->csv($headers, [$team, $opponent, $teamRun, $opponentRun, $extraInning]);

        $preview = $this->service->previewCsv(1, $csv, $this->identity);

        $this->assertSame(30, $preview['teamStats']['AB']);
        $this->assertSame(1, $preview['teamStats']['B2']);
        $this->assertSame(22, $preview['teamStats']['IP_OUTS']);
        $this->assertSame('7.1', $preview['teamStats']['IP']);
        $this->assertSame(5, $preview['teamStats']['R']);
        $this->assertSame('2', $preview['gameResults']['period_1_team']);
        $this->assertSame('1', $preview['gameResults']['period_1_opponent']);
        $this->assertSame('0', $preview['gameResults']['overtime_1_team']);
        $this->assertTrue($preview['gameResultsSelected']['period_1_team']);
    }

    /**
     * Import saves game totals, score, attendance, and officials.
     *
     * @return void
     */
    public function testImportSavesTeamTotalsScoresAttendanceAndOfficials(): void
    {
        $result = $this->service->save(1, [
            'team' => ['AB' => '30', 'R' => '5', 'H' => '9', 'IP' => '7.0', 'ER' => '1'],
            'opponent' => ['AB' => '23', 'R' => '2', 'H' => '2', 'IP' => '7.0', 'ER' => '2'],
            'apply_to_season_totals' => '0',
            'game_results' => [
                'attendance' => '1250',
                'period_1_team' => '2',
                'period_1_opponent' => '1',
                'official_1' => 'Jordan Umpire',
            ],
            'game_results_selected' => [
                'attendance' => '1',
                'period_1_team' => '1',
                'period_1_opponent' => '1',
                'official_1' => '1',
            ],
        ], $this->identity);

        $this->assertTrue($result['success'], implode(' ', $result['errors']));
        $game = TableRegistry::getTableLocator()->get('Games')->get(1);
        $this->assertSame('5', (string)$game->get('pts_mur'));
        $this->assertSame('2', (string)$game->get('pts_opp'));
        $this->assertSame('1250', (string)$game->get('attendance'));
        $values = TableRegistry::getTableLocator()->get('GameEav')->getAttributesForGame(1);
        $this->assertSame('2', $values['period_1_team']);
        $this->assertSame('1', $values['period_1_opponent']);
        $this->assertSame('Jordan Umpire', $values['official_1']);
    }

    /**
     * X clears stale scores for half-innings that were not played.
     *
     * @return void
     */
    public function testUnplayedInningXClearsAStoredScoreInsteadOfSavingZero(): void
    {
        $gameEavTable = TableRegistry::getTableLocator()->get('GameEav');
        $gameEavTable->setAttribute(1, 'period_9_opponent', '0');

        $result = $this->service->save(1, [
            'team' => ['AB' => '30', 'R' => '5'],
            'opponent' => ['AB' => '23', 'R' => '2'],
            'game_results' => ['period_9_opponent' => 'X'],
            'game_results_selected' => ['period_9_opponent' => '1'],
        ], $this->identity);

        $this->assertTrue($result['success'], implode(' ', $result['errors']));
        $this->assertArrayNotHasKey('period_9_opponent', $gameEavTable->getAttributesForGame(1));
    }

    /**
     * URL imports reject hosts outside goracers.com.
     *
     * @return void
     */
    public function testOnlyGoracersUrlsAreAccepted(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->previewUrl(1, 'https://example.com/box-score', $this->identity);
    }

    /**
     * CSV uploads are read without persisting the temporary upload.
     *
     * @return void
     */
    public function testCsvUploadIsReadAndWrongExtensionIsRejected(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'box-score-');
        self::assertIsString($path);
        $contents = $this->service->getCsvTemplate();
        file_put_contents($path, $contents);

        try {
            $file = new UploadedFile($path, strlen($contents), UPLOAD_ERR_OK, 'box-score.csv', 'text/csv');
            $this->assertSame($contents, $this->service->extractCsvText($file));

            $wrongExtension = new UploadedFile($path, strlen($contents), UPLOAD_ERR_OK, 'box-score.txt', 'text/plain');
            $this->expectException(InvalidArgumentException::class);
            $this->service->extractCsvText($wrongExtension);
        } finally {
            unlink($path);
        }
    }

    /**
     * Importing requires totals for both sides.
     *
     * @return void
     */
    public function testSaveRequiresBothTeamAndOpponentTotals(): void
    {
        $result = $this->service->save(1, ['team' => ['AB' => '10']], $this->identity);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('Both team and opponent totals', implode(' ', $result['errors']));
        $this->assertNull(
            TableRegistry::getTableLocator()->get('StatBaseballGameTeam')
                ->find()->where(['game_id' => 1])->first(),
        );
    }

    /**
     * Invalid inning scores roll back imported totals.
     *
     * @return void
     */
    public function testInvalidInningScoreRollsBackImportedTotals(): void
    {
        $result = $this->service->save(1, [
            'team' => ['AB' => '10', 'R' => '5'],
            'opponent' => ['AB' => '8', 'R' => '2'],
            'game_results' => ['period_1_team' => 'bad'],
            'game_results_selected' => ['period_1_team' => '1'],
        ], $this->identity);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('Inning scores must be', implode(' ', $result['errors']));
        $this->assertNull(
            TableRegistry::getTableLocator()->get('StatBaseballGameTeam')
                ->find()->where(['game_id' => 1])->first(),
        );
    }

    /**
     * @param list<string> $headers
     * @param array<string,string> $values
     * @return list<string>
     */
    private function row(array $headers, array $values): array
    {
        $row = array_fill_keys($headers, '');
        foreach ($values as $key => $value) {
            $row[$key] = $value;
        }

        return array_values($row);
    }

    /**
     * @param list<string> $headers
     * @param list<list<string>> $rows
     * @return string
     */
    private function csv(array $headers, array $rows): string
    {
        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, $headers, ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($stream, $row, ',', '"', '');
        }
        rewind($stream);
        $contents = stream_get_contents($stream);
        fclose($stream);

        return $contents === false ? '' : $contents;
    }
}
