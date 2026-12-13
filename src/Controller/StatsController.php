<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\PublicSportScopeService;
use App\Service\SportConfigService;
use App\Service\StatsService;
use App\Service\StatsViewService;
use App\Service\TeamSeasonService;
use App\Service\TeamSportContextService;
use Cake\Controller\ComponentRegistry;
use Cake\Event\EventInterface;
use Cake\Http\Exception\BadRequestException;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\Routing\Router;
use Cake\Utility\Inflector;

/**
 * Public Stats Controller
 *
 * Displays searchable statistics across all sports with stat support.
 * Currently fully implemented for basketball.
 *
 * Actions:
 *   - index: landing page with stat type navigation
 *   - playerSeason: player season stats search
 *   - teamSeason: team season totals search
 *   - teamSeasonOpponent: opponent season totals search
 *   - playerCareer: career aggregated stats
 *   - playerGame: individual player game stats
 *   - opponentTeamGame: opponent team game box score stats
 *   - opponentPlayerGame: opponent player game stats
 *   - season: legacy single-season player stats view
 * All search actions support JSON responses for DataTables integration, as well as standard HTML views.
 * The season action is a legacy view that shows player stats for a specific team season and is not designed for DataTables.
 *
 * Security:
 * - All actions skip authorization to allow public access to stats information.
 * - The season action checks for the existence of the team season and redirects with an error message
 * if it does not exist, preventing access to invalid team season IDs.
 *
 * Dependencies:
 * - StatsService: Provides methods for retrieving and formatting various types of sports statistics, including player
 * season stats, team season stats, player career stats, and game stats. The service abstracts the data retrieval logic
 * and allows the controller to focus on request handling and response formatting.
 *
 * Components:
 * - AuthorizationComponent: Used to skip authorization checks for all actions in this controller, as the
 * stats information is intended to be publicly accessible.
 *
 * @property \Authorization\Controller\Component\AuthorizationComponent $Authorization
 */
class StatsController extends AppController
{
    /**
     * @var array{valid:bool,error:string|null,sportKey:string|null,teamId:int|null,teamName:string|null}|null
     */
    private ?array $resolvedPublicScope = null;

    private PublicSportScopeService $publicSportScopeService;

    private TeamSportContextService $teamSportContextService;

    private TeamSeasonService $teamSeasonService;

    /**
     * @var \App\Service\StatsService
     */
    protected StatsService $statsService;

    private StatsViewService $statsViewService;

    /**
     * @var \App\Service\SportConfigService
     */
    protected SportConfigService $sportConfigService;

    /**
     * Create the controller with the services used to render statistics.
     *
     * @param \Cake\Http\ServerRequest $request The current request.
     * @param \App\Service\StatsService $statsService The statistics service.
     * @param \App\Service\StatsViewService $statsViewService The statistics view service.
     * @param \App\Service\SportConfigService $sportConfigService The sport configuration service.
     * @param \App\Service\PublicSportScopeService $publicSportScopeService The public sport scope service.
     * @param \App\Service\TeamSportContextService $teamSportContextService The team sport context service.
     * @param \App\Service\TeamSeasonService $teamSeasonService The team season service.
     * @param \Cake\Controller\ComponentRegistry|null $components The component registry.
     */
    public function __construct(
        ServerRequest $request,
        StatsService $statsService,
        StatsViewService $statsViewService,
        SportConfigService $sportConfigService,
        PublicSportScopeService $publicSportScopeService,
        TeamSportContextService $teamSportContextService,
        TeamSeasonService $teamSeasonService,
        ?ComponentRegistry $components = null,
    ) {
        parent::__construct($request, null, null, $components);
        $this->statsService = $statsService;
        $this->statsViewService = $statsViewService;
        $this->sportConfigService = $sportConfigService;
        $this->publicSportScopeService = $publicSportScopeService;
        $this->teamSportContextService = $teamSportContextService;
        $this->teamSeasonService = $teamSeasonService;
    }

    /**
     * Allowed stat types and their labels.
     *
     * @var array<string, string>
     */
    protected array $statTypes = [
        'player-season' => 'Player Season',
        'player-career' => 'Player Career',
        'team-season' => 'Team Season',
        'team-season-opponent' => 'Team Season Opponent',
        'team-game' => 'Team Game',
        'opponent-team-game' => 'Opponent Team Game',
        'player-game' => 'Player Game',
        'opponent-player-game' => 'Opponent Player Game',
    ];

    /**
     * Initialize controller.
     */
    public function initialize(): void
    {
        parent::initialize();
        $this->loadComponent('Authorization.Authorization');
    }

    /**
     * Skip authorization for public actions.
     *
     * @param \Cake\Event\EventInterface $event
     */
    public function beforeFilter(EventInterface $event): void
    {
        parent::beforeFilter($event);
        $this->Authorization->skipAuthorization();

        $action = (string)$this->getRequest()->getParam('action');
        if ($action === 'index') {
            return;
        }

        $scope = $this->publicSportScopeService->resolveStatsScope(
            $this->getRequest()->getQueryParams(),
            $this->statsService->getReportSupportedSports(),
        );
        if (!$scope['valid']) {
            throw new BadRequestException('Invalid sport or team selection.');
        }

        $supportedSports = array_fill_keys(
            $this->statsService->getReportSupportedSports(),
            true,
        );
        $scopeSupported =
            $scope['sportKey'] !== null
            && isset($supportedSports[$scope['sportKey']]);
        if (!$scopeSupported) {
            $event->setResult($this->redirect([
                'controller' => 'Stats',
                'action' => 'index',
                '?' => [
                    'sport' => $scope['sportKey'] ?? 'all',
                    'team' => $scope['teamName']
                        ?? ($scope['teamId'] === null ? 'all' : (string)$scope['teamId']),
                ],
            ]));
        }
    }

    /**
     * Push stat types to every view for the sub-nav element.
     *
     * @param \Cake\Event\EventInterface $event
     */
    public function beforeRender(EventInterface $event): void
    {
        parent::beforeRender($event);
        $this->set('statTypes', $this->statTypes);
        $this->set('socialImageUrl', Router::url('/img/logo.png', true));

        $statType = Inflector::dasherize((string)$this->getRequest()->getParam('action'));
        if (!isset($this->statTypes[$statType])) {
            return;
        }

        $scope = $this->getResolvedPublicScope();
        $sportLabel = $this->getSupportedSportOptions()[$scope['sportKey'] ?? ''] ?? 'Sport';
        $statsHeading = $sportLabel . ' ' . $this->statTypes[$statType] . ' Stats';
        if ($scope['teamName'] !== null) {
            $statsHeading .= ' - ' . $scope['teamName'];
        }

        $this->set([
            'statsHeading' => $statsHeading,
            'statsIncludeTeamColumn' => $scope['teamId'] === null,
            'statsHasAdvanced' => $scope['sportKey'] === 'basketball',
        ]);
    }

    /**
     * Get common filter data from query params.
     *
     * @return array
     */
    protected function getFilters(): array
    {
        $filters = [];
        $request = $this->getRequest();

        $seasonId = $request->getQuery('season_id');
        if ($seasonId !== null && $seasonId !== '') {
            $filters['season_id'] = (int)$seasonId;
        }

        $teamId = $request->getQuery('team_id');
        if ($teamId !== null && $teamId !== '') {
            $filters['team_id'] = (int)$teamId;
        }

        $publicTeamId = $this->getResolvedPublicScope()['teamId'];
        if ($publicTeamId !== null) {
            $filters['public_team_id'] = $publicTeamId;
        }

        $gameId = $request->getQuery('game_id');
        if ($gameId !== null && $gameId !== '') {
            $filters['game_id'] = (int)$gameId;
        }

        $filters['limit'] = 0;

        return $filters;
    }

    /**
     * Resolve the requested stats-table view.
     *
     * @return string
     */
    private function getStatsView(): string
    {
        $view = $this->getRequest()->getQuery('stats_view');
        if ($view === null || $view === '') {
            return 'totals';
        }
        if (!is_string($view) || !in_array($view, ['totals', 'per_game', 'advanced'], true)) {
            throw new BadRequestException('Invalid statistics view.');
        }

        return $view;
    }

    /**
     * Build report filters and request advanced calculations only when needed.
     *
     * @param string $statsView Selected statistics view.
     * @return array<string,mixed>
     */
    private function getReportFilters(string $statsView): array
    {
        $filters = $this->getFilters();
        if ($statsView === 'advanced') {
            $filters['include_advanced'] = true;
        }

        return $filters;
    }

    /**
     * Whether the current Stats query includes all teams.
     *
     * @return bool
     */
    private function includesAllTeams(): bool
    {
        return $this->getResolvedPublicScope()['teamId'] === null;
    }

    /**
     * Check if the current request expects a JSON response.
     *
     * @return bool
     */
    protected function isJsonRequest(): bool
    {
        return $this->getRequest()->is('ajax')
            || $this->getRequest()->getQuery('format') === 'json';
    }

    /**
     * Return a JSON response with DataTables-compatible data array.
     *
     * @param array $rows
     * @return \Cake\Http\Response
     */
    protected function jsonResponse(array $rows): Response
    {
        return $this->getResponse()
            ->withType('application/json')
            ->withStringBody((string)json_encode(['data' => $rows]));
    }

    /**
     * Resolve sport ID from query param, defaulting to basketball.
     *
     * @return int
     */
    protected function resolveSportId(): int
    {
        $sport = $this->resolveCurrentSport();
        if ($sport === null) {
            throw new BadRequestException('Choose a sport before viewing statistics.');
        }

        $sportId = $this->statsService->getSportIdByName($sport);
        if ($sportId === null || !$this->statsService->hasReportSupport($sportId)) {
            throw new BadRequestException('Statistics are not available for the selected sport.');
        }

        return $sportId;
    }

    /**
     * Resolve the selected supported sport, or null when no sport is selected.
     */
    protected function resolveCurrentSport(): ?string
    {
        $sport = $this->getResolvedPublicScope()['sportKey'];
        if ($sport === null) {
            return null;
        }

        $sportId = $this->statsService->getSportIdByName($sport);
        if ($sportId === null || !$this->statsService->hasReportSupport($sportId)) {
            return null;
        }

        return $this->sportConfigService->getKeyById($sportId);
    }

    /**
     * Resolve the validated public sport/team scope once per request.
     *
     * @return array{valid:bool,error:string|null,sportKey:string|null,teamId:int|null,teamName:string|null}
     */
    private function getResolvedPublicScope(): array
    {
        if ($this->resolvedPublicScope !== null) {
            return $this->resolvedPublicScope;
        }

        $scope = $this->publicSportScopeService->resolveStatsScope(
            $this->getRequest()->getQueryParams(),
            $this->statsService->getReportSupportedSports(),
        );
        if (!$scope['valid']) {
            throw new BadRequestException('Invalid sport or team selection.');
        }

        $this->resolvedPublicScope = $scope;

        return $this->resolvedPublicScope;
    }

    /**
     * Stats index/landing page.
     */
    public function index(): void
    {
        $scope = $this->getResolvedPublicScope();
        $currentSport = $this->resolveCurrentSport();
        $statsScopeUnavailable =
            $currentSport === null
            && ($scope['sportKey'] !== null || $scope['teamId'] !== null);

        $this->set([
            'currentSport' => $currentSport,
            'supportedSports' => $this->getSupportedSportOptions(),
            'statsScopeUnavailable' => $statsScopeUnavailable,
        ]);
    }

    /**
     * @return array<string,string>
     */
    private function getSupportedSportOptions(): array
    {
        $options = [];
        foreach ($this->statsService->getReportSupportedSports() as $sportKey) {
            $sportId = $this->sportConfigService->getIdByKey((string)$sportKey);
            if ($sportId !== null && $this->statsService->hasSportSupport($sportId)) {
                $options[(string)$sportKey] = $this->sportConfigService->getSportDisplayName((string)$sportKey);
            }
        }

        return $options;
    }

    /**
     * Player season stats search.
     *
     * @return \Cake\Http\Response|null
     */
    public function playerSeason(): ?Response
    {
        $sportId = $this->resolveSportId();
        $currentSport = $this->resolveCurrentSport();
        $statsView = $this->getStatsView();

        if ($this->isJsonRequest()) {
            $results = $this->statsService->searchPlayerSeasonStats(
                $sportId,
                $this->getReportFilters($statsView),
            );

            return $this->jsonResponse($this->statsViewService->playerSeasonRows(
                $results,
                $sportId,
                $statsView,
                $this->includesAllTeams(),
            ));
        }

        $this->set('statType', 'player-season');
        $this->set('statTypeLabel', $this->statTypes['player-season']);
        $this->set('currentSport', $currentSport);

        return $this->render('report');
    }

    /**
     * Team season stats search.
     *
     * @return \Cake\Http\Response|null
     */
    public function teamSeason(): ?Response
    {
        $sportId = $this->resolveSportId();
        $currentSport = $this->resolveCurrentSport();
        $statsView = $this->getStatsView();

        if ($this->isJsonRequest()) {
            $results = $this->statsService->searchTeamSeasonStats(
                $sportId,
                $this->getReportFilters($statsView),
            );

            return $this->jsonResponse($this->statsViewService->teamSeasonRows(
                $results,
                $sportId,
                $statsView,
                $this->includesAllTeams(),
            ));
        }

        $this->set('statType', 'team-season');
        $this->set('statTypeLabel', $this->statTypes['team-season']);
        $this->set('currentSport', $currentSport);

        return $this->render('report');
    }

    /**
     * Team season opponent stats search.
     *
     * @return \Cake\Http\Response|null
     */
    public function teamSeasonOpponent(): ?Response
    {
        $sportId = $this->resolveSportId();
        $currentSport = $this->resolveCurrentSport();
        $statsView = $this->getStatsView();

        if ($this->isJsonRequest()) {
            $results = $this->statsService->searchTeamSeasonOpponentStats(
                $sportId,
                $this->getReportFilters($statsView),
            );

            return $this->jsonResponse($this->statsViewService->teamSeasonRows(
                $results,
                $sportId,
                $statsView,
                $this->includesAllTeams(),
            ));
        }

        $this->set('statType', 'team-season-opponent');
        $this->set('statTypeLabel', $this->statTypes['team-season-opponent']);
        $this->set('currentSport', $currentSport);

        return $this->render('report');
    }

    /**
     * Player career stats search.
     *
     * @return \Cake\Http\Response|null
     */
    public function playerCareer(): ?Response
    {
        $sportId = $this->resolveSportId();
        $currentSport = $this->resolveCurrentSport();
        $statsView = $this->getStatsView();

        if ($this->isJsonRequest()) {
            $results = $this->statsService->searchPlayerCareerStats(
                $sportId,
                $this->getReportFilters($statsView),
            );

            return $this->jsonResponse($this->statsViewService->playerCareerRows(
                $results,
                $sportId,
                $statsView,
                $this->includesAllTeams(),
            ));
        }

        $this->set('statType', 'player-career');
        $this->set('statTypeLabel', $this->statTypes['player-career']);
        $this->set('currentSport', $currentSport);

        return $this->render('report');
    }

    /**
     * Player game stats search.
     *
     * @return \Cake\Http\Response|null
     */
    public function playerGame(): ?Response
    {
        $sportId = $this->resolveSportId();
        $currentSport = $this->resolveCurrentSport();
        $statsView = $this->getStatsView();

        if ($this->isJsonRequest()) {
            $results = $this->statsService->searchPlayerGameStats(
                $sportId,
                $this->getReportFilters($statsView),
            );

            return $this->jsonResponse($this->statsViewService->playerGameRows(
                $results,
                $sportId,
                $statsView,
                $this->includesAllTeams(),
            ));
        }

        $this->set('statType', 'player-game');
        $this->set('statTypeLabel', $this->statTypes['player-game']);
        $this->set('currentSport', $currentSport);

        return $this->render('report');
    }

    /**
     * Team game box score stats search.
     *
     * @return \Cake\Http\Response|null
     */
    public function teamGame(): ?Response
    {
        $sportId = $this->resolveSportId();
        $currentSport = $this->resolveCurrentSport();
        $statsView = $this->getStatsView();

        if ($this->isJsonRequest()) {
            $results = $this->statsService->searchTeamGameStats(
                $sportId,
                $this->getReportFilters($statsView),
            );

            return $this->jsonResponse(
                $this->statsViewService->teamGameRows(
                    $results,
                    $sportId,
                    'team-game',
                    $statsView,
                    $this->includesAllTeams(),
                ),
            );
        }

        $this->set('statType', 'team-game');
        $this->set('statTypeLabel', $this->statTypes['team-game']);
        $this->set('currentSport', $currentSport);

        return $this->render('report');
    }

    /**
     * Opponent team game box score stats search.
     *
     * @return \Cake\Http\Response|null
     */
    public function opponentTeamGame(): ?Response
    {
        $sportId = $this->resolveSportId();
        $currentSport = $this->resolveCurrentSport();
        $statsView = $this->getStatsView();

        if ($this->isJsonRequest()) {
            $results = $this->statsService->searchOpponentTeamGameStats(
                $sportId,
                $this->getReportFilters($statsView),
            );

            return $this->jsonResponse(
                $this->statsViewService->teamGameRows(
                    $results,
                    $sportId,
                    'opponent-team-game',
                    $statsView,
                    $this->includesAllTeams(),
                ),
            );
        }

        $this->set('statType', 'opponent-team-game');
        $this->set('statTypeLabel', $this->statTypes['opponent-team-game']);
        $this->set('currentSport', $currentSport);

        return $this->render('report');
    }

    /**
     * Opponent player game stats search.
     *
     * @return \Cake\Http\Response|null
     */
    public function opponentPlayerGame(): ?Response
    {
        $sportId = $this->resolveSportId();
        $currentSport = $this->resolveCurrentSport();
        $statsView = $this->getStatsView();

        if ($this->isJsonRequest()) {
            $results = $this->statsService->searchOpponentPlayerGameStats(
                $sportId,
                $this->getReportFilters($statsView),
            );

            return $this->jsonResponse(
                $this->statsViewService->opponentPlayerGameRows(
                    $results,
                    $sportId,
                    $statsView,
                    $this->includesAllTeams(),
                ),
            );
        }

        $this->set('statType', 'opponent-player-game');
        $this->set('statTypeLabel', $this->statTypes['opponent-player-game']);
        $this->set('currentSport', $currentSport);

        return $this->render('report');
    }

    /**
     * Legacy season stats view.
     *
     * @param int $teamSeasonId
     * @return \Cake\Http\Response|null
     */
    public function season(int $teamSeasonId)
    {
        $selectedSportId = $this->resolveSportId();
        $teamSeason = $this->teamSeasonService->getTeamSeasonById($teamSeasonId);

        if (!$teamSeason) {
            $this->Flash->error('Season not found');

            return $this->redirect(['action' => 'index']);
        }

        $teamSportId = $this->teamSportContextService
            ->resolveSportIdFromTeam($teamSeason->team ?? null);
        if ($teamSportId !== $selectedSportId) {
            throw new NotFoundException('Statistics not found for the selected sport.');
        }
        $selectedTeamId = $this->getResolvedPublicScope()['teamId'];
        if ($selectedTeamId !== null && $selectedTeamId !== (int)$teamSeason->get('team_id')) {
            throw new NotFoundException('Statistics not found for the selected team.');
        }

        $playerStats = $this->statsService->getSeasonPlayerStatsList($teamSeasonId);

        $this->set(compact('teamSeason', 'playerStats') + ['currentSport' => $this->resolveCurrentSport()]);

        return null;
    }
}
