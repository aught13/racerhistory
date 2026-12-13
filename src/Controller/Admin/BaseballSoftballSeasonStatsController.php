<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Service\BaseballSoftballStatsAdminService;
use Cake\Controller\ComponentRegistry;
use Cake\Http\Response;
use Cake\Http\ServerRequest;

class BaseballSoftballSeasonStatsController extends AppController
{
    private BaseballSoftballStatsAdminService $statsAdminService;

    /**
     * @param \Cake\Http\ServerRequest $request Current request.
     * @param \App\Service\BaseballSoftballStatsAdminService $statsAdminService Season totals admin service.
     * @param \Cake\Controller\ComponentRegistry|null $components Component registry.
     */
    public function __construct(
        ServerRequest $request,
        BaseballSoftballStatsAdminService $statsAdminService,
        ?ComponentRegistry $components = null,
    ) {
        parent::__construct($request, null, null, $components);
        $this->statsAdminService = $statsAdminService;
    }

    /**
     * Edit manually maintained cumulative totals.
     *
     * @param int $teamSeasonId Team season ID.
     * @return \Cake\Http\Response|null
     */
    public function edit(int $teamSeasonId): ?Response
    {
        $this->request->allowMethod(['get', 'post', 'patch', 'put']);
        $identity = $this->request->getAttribute('identity');
        $viewData = $this->statsAdminService->getAdminSeasonTotalsEditData($teamSeasonId, $identity);
        $postedData = [];

        if ($this->request->is(['post', 'patch', 'put'])) {
            $postedData = (array)$this->request->getData();
            $result = $this->statsAdminService->saveAdminSeasonTotals($teamSeasonId, $postedData, $identity);
            if ($result['success']) {
                $this->Flash->success(__('The baseball/softball season totals have been saved.'));

                return $this->redirect([
                    'prefix' => 'Admin',
                    'controller' => 'TeamSeasons',
                    'action' => 'view',
                    $teamSeasonId,
                ]);
            }
            foreach ($result['errors'] as $error) {
                $this->Flash->error(__($error));
            }
        }

        $this->set($viewData + ['postedData' => $postedData]);

        return null;
    }
}
