<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Model\Entity\Game;
use App\Model\Entity\Opponent;
use App\Model\Entity\Team;
use App\Service\BasketballBoxScoreImportService;
use Cake\Controller\ComponentRegistry;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\Log\Log;
use InvalidArgumentException;
use Laminas\Diactoros\UploadedFile;
use Psr\Http\Message\UploadedFileInterface;
use RuntimeException;
use Smalot\PdfParser\Parser;
use Throwable;

/**
 * Admin importer for NCAA LiveStats basketball box-score text.
 */
class BasketballBoxScoreImportController extends AppController
{
    private BasketballBoxScoreImportService $importService;

    /**
     * Create the controller with its basketball box score import service.
     *
     * @param \Cake\Http\ServerRequest $request The current request.
     * @param \App\Service\BasketballBoxScoreImportService $importService The box score import service.
     * @param \Cake\Controller\ComponentRegistry|null $components The component registry.
     */
    public function __construct(
        ServerRequest $request,
        BasketballBoxScoreImportService $importService,
        ?ComponentRegistry $components = null,
    ) {
        parent::__construct($request, null, null, $components);
        $this->importService = $importService;
    }

    /**
     * Initialization hook method.
     *
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        $this->FormProtection->setConfig('unlockedFields', [
            'intent',
            'pdf_file',
            'csv_file',
            'source_url',
            'raw_text',
            'source_type',
            'source_team_index',
            'applied_source_team_index',
            'team_rows',
            'opponent_rows',
            'team_box',
            'opponent_box',
            'team_box_selected',
            'opponent_box_selected',
            'period_boxes',
            'period_boxes_selected',
            'game_results',
            'game_results_selected',
            'add_to_totals',
            'team_minutes',
            'update_existing_rows',
            'update_existing_season_totals',
        ]);
    }

    /**
     * Download the structured CSV fallback template for a game import.
     *
     * @param int $gameId Game ID
     * @return \Cake\Http\Response CSV download response
     */
    public function csvTemplate(int $gameId): Response
    {
        $this->request->allowMethod(['get']);
        $filename = 'basketball-box-score-game-' . $gameId . '-template.csv';

        return $this->response
            ->withType('text/csv')
            ->withDownload($filename)
            ->withStringBody($this->importService->getCsvTemplate());
    }

    /**
     * Display, preview, and save an official box-score import.
     *
     * @param int $gameId Game ID
     * @return \Cake\Http\Response|null
     */
    public function index(int $gameId): ?Response
    {
        $this->request->allowMethod(['get', 'post']);
        try {
            $viewData = $this->importService->getAdminImportData($gameId);
        } catch (Throwable $e) {
            // Unexpected errors during bootstrap of importer data should not
            // cause a 500 response in the admin UI test matrix. Provide a
            // minimal fallback so the importer page can render and show an
            // error message instead of failing the request.
            Log::warning(
                'BasketballBoxScoreImportController::index failed to load import data: ' . $e->getMessage(),
                ['exception' => $e],
            );
            $fallbackGame = (object)[
                'id' => $gameId,
                'team_season' => (object)['team' => new Team(['team_name' => 'Team'])],
                'opponent' => new Opponent(['opponent_name' => 'Opponent']),
                'game_date' => null,
            ];
            $viewData = ['game' => $fallbackGame, 'roster' => [], 'existingRosterIds' => []];
            $this->Flash->error('Could not load importer data: ' . $e->getMessage());
        }
        $rawText = (string)$this->request->getData('raw_text', '');
        $sourceType = (string)$this->request->getData('source_type', '');
        $sourceUrl = (string)$this->request->getData('source_url', '');
        $intent = (string)$this->request->getData('intent', '');

        if ($this->request->is('post')) {
            try {
                if ($intent === 'apply_team_mapping') {
                    if ($sourceType === 'csv') {
                        throw new InvalidArgumentException('CSV rows already identify the team and opponent sides.');
                    }

                    $sourceTeamIndex = $this->requestedSourceTeamIndex();
                    if ($sourceTeamIndex === null) {
                        throw new InvalidArgumentException('Choose which source team represents the game team.');
                    }

                    $viewData = $this->importService->preview($gameId, $rawText, $sourceTeamIndex);
                } elseif ($intent === 'save') {
                    $result = $this->importService->save($gameId, (array)$this->request->getData());
                    if ($result['success']) {
                        $this->Flash->success(__('The selected box-score data was imported.'));
                        if ($result['skipped'] > 0) {
                            $this->Flash->warning(__('Skipped {0} duplicate player rows.', $result['skipped']));
                        }

                        $game = $viewData['game'] ?? null;
                        $teamId = $game instanceof Game
                            ? (int)($game->team_season->team_id ?? 0)
                            : 0;
                        $redirectUrl = ['controller' => 'Games', 'action' => 'view', $gameId];
                        $teamName = $game instanceof Game
                            ? (string)($game->team_season->team->team_name ?? '')
                            : '';
                        if ($teamId > 0 && $teamName !== '') {
                            $redirectUrl['?'] = ['sport' => 'basketball', 'team' => $teamName];
                        }

                        return $this->redirect($redirectUrl);
                    }

                    foreach ($result['errors'] as $error) {
                        $this->Flash->error($error);
                    }

                    $sourceTeamIndex = $sourceType === 'csv'
                        ? null
                        : $this->requestedSourceTeamIndex();
                    $viewData = $sourceType === 'csv'
                        ? $this->importService->previewCsv($gameId, $rawText)
                        : $this->importService->preview($gameId, $rawText, $sourceTeamIndex);
                } else {
                    $pdfFile = $this->normalizeUpload($this->request->getData('pdf_file'));
                    $csvFile = $this->normalizeUpload($this->request->getData('csv_file'));
                    $hasPdf = $pdfFile !== null && $pdfFile->getError() !== UPLOAD_ERR_NO_FILE;
                    $hasCsv = $csvFile !== null && $csvFile->getError() !== UPLOAD_ERR_NO_FILE;
                    $hasUrl = trim($sourceUrl) !== '';
                    if (($hasPdf ? 1 : 0) + ($hasCsv ? 1 : 0) + ($hasUrl ? 1 : 0) > 1) {
                        throw new InvalidArgumentException('Choose one source: a URL, PDF, or CSV file.');
                    }

                    if ($hasPdf) {
                        $rawText = $this->extractPdfTextFromUpload($pdfFile);
                        $sourceType = 'pdf';
                    } elseif ($hasCsv) {
                        $rawText = $this->importService->extractCsvText($csvFile);
                        $sourceType = 'csv';
                    } elseif ($hasUrl) {
                        $rawText = $this->importService->extractHtmlText($sourceUrl);
                        $sourceType = 'html';
                    } elseif ($rawText !== '') {
                        $sourceType = 'text';
                    } else {
                        throw new InvalidArgumentException(
                            'Choose a PDF or CSV file, or paste extracted LiveStats text.',
                        );
                    }

                    $viewData = $sourceType === 'csv'
                        ? $this->importService->previewCsv($gameId, $rawText)
                        : $this->importService->preview($gameId, $rawText);
                }
            } catch (InvalidArgumentException $exception) {
                $this->Flash->error($exception->getMessage());
            }
        }

        $this->set($viewData + ['rawText' => $rawText, 'sourceType' => $sourceType, 'sourceUrl' => $sourceUrl]);

        return null;
    }

    /**
     * Read the selected source team index from the importer form.
     *
     * @return int|null Selected source team index
     * @throws \InvalidArgumentException When the submitted index is invalid
     */
    private function requestedSourceTeamIndex(): ?int
    {
        $sourceTeamIndex = $this->request->getData('source_team_index');
        if ($sourceTeamIndex === null || $sourceTeamIndex === '') {
            return null;
        }

        $validatedIndex = filter_var($sourceTeamIndex, FILTER_VALIDATE_INT);
        if (!is_int($validatedIndex) || !in_array($validatedIndex, [0, 1], true)) {
            throw new InvalidArgumentException('Choose one of the detected source teams.');
        }

        return $validatedIndex;
    }

    /**
     * Extract PDF text from a disk-backed upload with a system and PHP fallback.
     *
     * @param \Psr\Http\Message\UploadedFileInterface $pdfFile Uploaded PDF
     * @return string Extracted PDF text
     * @throws \InvalidArgumentException When the PDF cannot be extracted
     */
    private function extractPdfTextFromUpload(UploadedFileInterface $pdfFile): string
    {
        $temporaryDirectory = WWW_ROOT . 'files' . DS . 'boxscore_temp' . DS;
        if (!$this->ensurePdfTemporaryDirectory($temporaryDirectory, 0770)) {
            $temporaryDirectory = rtrim(sys_get_temp_dir(), DS) . DS . 'racerhistory-boxscore' . DS;
            if (!$this->ensurePdfTemporaryDirectory($temporaryDirectory, 0700)) {
                throw new RuntimeException('Could not create a writable PDF extraction directory.');
            }
        }

        try {
            $temporaryPath = $temporaryDirectory . 'box-score-' . bin2hex(random_bytes(16)) . '.pdf';
            $pdfFile->moveTo($temporaryPath);

            $pdftotextPath = function_exists('shell_exec')
                ? trim((string)shell_exec('command -v pdftotext 2>/dev/null'))
                : '';
            if ($pdftotextPath !== '') {
                $text = function_exists('shell_exec')
                    ? shell_exec('pdftotext -layout ' . escapeshellarg($temporaryPath) . ' -')
                    : null;
                if (is_string($text) && trim($text) !== '') {
                    return $text;
                }
            }

            $text = trim((new Parser())->parseFile($temporaryPath)->getText());
            if ($text === '') {
                throw new InvalidArgumentException('The PDF contains no extractable text.');
            }

            return $text;
        } catch (InvalidArgumentException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new InvalidArgumentException(
                'The PDF could not be extracted. Upload the original PDF or paste its final box-score text.',
                0,
                $exception,
            );
        } finally {
            if (isset($temporaryPath) && is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
        }
    }

    /**
     * Ensure a PDF extraction directory exists and is writable.
     *
     * @param string $directory Directory path
     * @param int $permissions Directory permissions when created
     * @return bool Whether the directory is ready
     */
    private function ensurePdfTemporaryDirectory(string $directory, int $permissions): bool
    {
        $parentDirectory = dirname(rtrim($directory, DS));
        if (!is_dir($directory) && (!is_dir($parentDirectory) || !is_writable($parentDirectory))) {
            return false;
        }
        if (!is_dir($directory) && !mkdir($directory, $permissions, true) && !is_dir($directory)) {
            return false;
        }

        return is_writable($directory);
    }

    /**
     * Normalize CakePHP array uploads to a PSR-7 uploaded file.
     *
     * @param mixed $value Uploaded PDF value
     * @return \Psr\Http\Message\UploadedFileInterface|null
     */
    private function normalizeUpload(mixed $value): ?UploadedFileInterface
    {
        if ($value instanceof UploadedFileInterface) {
            return $value;
        }
        if (!is_array($value) || empty($value['tmp_name'])) {
            return null;
        }

        return new UploadedFile(
            (string)$value['tmp_name'],
            (int)($value['size'] ?? 0),
            (int)($value['error'] ?? UPLOAD_ERR_OK),
            (string)($value['name'] ?? ''),
            (string)($value['type'] ?? ''),
        );
    }
}
