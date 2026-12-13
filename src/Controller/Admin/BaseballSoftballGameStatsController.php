<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Service\BaseballSoftballBoxScoreImportService;
use App\Service\BaseballSoftballStatFields;
use App\Service\BaseballSoftballStatsAdminService;
use Cake\Controller\ComponentRegistry;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use InvalidArgumentException;
use Psr\Http\Message\UploadedFileInterface;

class BaseballSoftballGameStatsController extends AppController
{
    private BaseballSoftballStatsAdminService $statsAdminService;

    private BaseballSoftballBoxScoreImportService $importService;

    /**
     * @param \Cake\Http\ServerRequest $request Current request.
     * @param \App\Service\BaseballSoftballStatsAdminService $statsAdminService Team totals admin service.
     * @param \App\Service\BaseballSoftballBoxScoreImportService $importService Box-score importer.
     * @param \Cake\Controller\ComponentRegistry|null $components Component registry.
     */
    public function __construct(
        ServerRequest $request,
        BaseballSoftballStatsAdminService $statsAdminService,
        BaseballSoftballBoxScoreImportService $importService,
        ?ComponentRegistry $components = null,
    ) {
        parent::__construct($request, null, null, $components);
        $this->statsAdminService = $statsAdminService;
        $this->importService = $importService;
    }

    /**
     * Edit team and opponent totals for one game.
     *
     * @param int $gameId Game ID.
     * @return \Cake\Http\Response|null
     */
    public function edit(int $gameId): ?Response
    {
        $this->request->allowMethod(['get', 'post', 'patch', 'put']);
        $identity = $this->request->getAttribute('identity');
        $viewData = $this->statsAdminService->getAdminGameTotalsEditData($gameId, $identity);
        $postedData = [];

        if ($this->request->is(['post', 'patch', 'put'])) {
            $postedData = (array)$this->request->getData();
            $result = $this->statsAdminService->saveAdminGameTotals($gameId, $postedData, $identity);
            if ($result['success']) {
                $this->Flash->success(__('The baseball/softball game totals have been saved.'));

                return $this->redirect([
                    'prefix' => 'Admin',
                    'controller' => 'Games',
                    'action' => 'view',
                    $gameId,
                ]);
            }
            foreach ($result['errors'] as $error) {
                $this->Flash->error(__($error));
            }
        }

        $this->set($viewData + ['postedData' => $postedData]);

        return null;
    }

    /**
     * Preview and save an NCAA LiveStats URL or CSV import.
     *
     * @param int $gameId Game ID.
     * @return \Cake\Http\Response|null
     */
    public function import(int $gameId): ?Response
    {
        $this->request->allowMethod(['get', 'post']);
        $identity = $this->request->getAttribute('identity');
        $viewData = $this->importService->getAdminImportData($gameId, $identity);
        $sourceUrl = (string)$this->request->getData('source_url', '');
        $sourceType = (string)$this->request->getData('source_type', '');
        $postedData = [];

        if ($this->request->is('post')) {
            $postedData = (array)$this->request->getData();
            $intent = (string)($postedData['intent'] ?? 'preview');
            try {
                if ($intent === 'save') {
                    $result = $this->importService->save($gameId, $postedData, $identity);
                    if ($result['success']) {
                        $this->Flash->success(__('The baseball/softball box score was imported.'));

                        return $this->redirect([
                            'prefix' => 'Admin',
                            'controller' => 'Games',
                            'action' => 'view',
                            $gameId,
                        ]);
                    }
                    foreach ($result['errors'] as $error) {
                        $this->Flash->error(__($error));
                    }
                    $sourceType = (string)($postedData['source_type'] ?? '');
                    $viewData = array_merge(
                        $this->importService->getAdminImportData($gameId, $identity),
                        [
                        'teamStats' => (array)($postedData['team'] ?? []),
                        'opponentStats' => (array)($postedData['opponent'] ?? []),
                        'gameResults' => (array)($postedData['game_results'] ?? []),
                        'warnings' => [],
                        'inputGroups' => BaseballSoftballStatFields::INPUT_GROUPS,
                        ],
                    );
                } else {
                    $csvFile = $this->uploadedCsvFile($postedData['csv_file'] ?? null);
                    $hasCsv = $csvFile !== null && $csvFile->getError() !== UPLOAD_ERR_NO_FILE;
                    $hasUrl = trim($sourceUrl) !== '';
                    if (($hasCsv ? 1 : 0) + ($hasUrl ? 1 : 0) !== 1) {
                        throw new InvalidArgumentException(
                            'Choose exactly one source: a goracers.com URL or a CSV file.',
                        );
                    }

                    if ($hasCsv) {
                        $contents = $this->importService->extractCsvText($csvFile);
                        $sourceType = 'csv';
                        $viewData = $this->importService->previewCsv($gameId, $contents, $identity);
                    } else {
                        $sourceType = 'url';
                        $viewData = $this->importService->previewUrl($gameId, $sourceUrl, $identity);
                    }
                }
            } catch (InvalidArgumentException $exception) {
                $this->Flash->error(__($exception->getMessage()));
            }
        }

        $this->set($viewData + [
            'sourceUrl' => $sourceUrl,
            'sourceType' => $sourceType,
            'postedData' => $postedData,
        ]);

        return null;
    }

    /**
     * Download the structured CSV template.
     *
     * @param int $gameId Game ID.
     * @return \Cake\Http\Response
     */
    public function csvTemplate(int $gameId): Response
    {
        $this->request->allowMethod(['get']);

        return $this->response
            ->withType('text/csv')
            ->withDownload('baseball-softball-game-' . $gameId . '-template.csv')
            ->withStringBody($this->importService->getCsvTemplate());
    }

    /**
     * @param mixed $file Posted upload value.
     * @return \Psr\Http\Message\UploadedFileInterface|null
     */
    private function uploadedCsvFile(mixed $file): ?UploadedFileInterface
    {
        if ($file === null) {
            return null;
        }
        if (!$file instanceof UploadedFileInterface) {
            throw new InvalidArgumentException('The selected CSV upload is invalid.');
        }

        return $file;
    }
}
