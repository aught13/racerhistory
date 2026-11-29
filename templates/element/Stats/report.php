<?php
declare(strict_types=1);

/**
 * Stats report with scope-aware columns and basketball views.
 *
 * @var \App\View\AppView $this
 * @var string $statType
 * @var string $statTypeLabel
 * @var string $currentSport
 * @var string $statsHeading
 * @var bool $statsIncludeTeamColumn
 * @var bool $statsHasAdvanced
 */
$this->assign('title', $statsHeading);
$hasTeamColumn = $statsIncludeTeamColumn;
$seasonLike = in_array($statType, [
    'player-season',
    'player-career',
    'team-season',
    'team-season-opponent',
], true);

$basicColumns = match ($statType) {
    'player-season', 'player-career' => [
        ['GP', 'GP'], ['GS', 'GS'], ['MIN', 'MIN'], ['FGM', 'FGM'], ['FGA', 'FGA'],
        ['TPM', '3PM'], ['TPA', '3PA'], ['FTM', 'FTM'], ['FTA', 'FTA'], ['ORB', 'ORB'],
        ['DRB', 'DRB'], ['RB', 'RB'], ['AST', 'AST'], ['STL', 'STL'], ['BS', 'BS'],
        ['TRN', 'TRN'], ['PF', 'PF'], ['PTS', 'PTS'],
    ],
    'team-season', 'team-season-opponent' => [
        ['GP', 'GP'], ['MIN', 'MIN'], ['FGM', 'FGM'], ['FGA', 'FGA'], ['TPM', '3PM'],
        ['TPA', '3PA'], ['FTM', 'FTM'], ['FTA', 'FTA'], ['ORB', 'ORB'], ['DRB', 'DRB'],
        ['RB', 'RB'], ['AST', 'AST'], ['STL', 'STL'], ['BS', 'BS'], ['TRN', 'TRN'],
        ['PF', 'PF'], ['PTS', 'PTS'],
    ],
    'player-game' => [
        ['GP', 'GP'], ['GS', 'GS'], ['MIN', 'MIN'], ['FGM', 'FGM'], ['FGA', 'FGA'],
        ['TPM', '3PM'], ['TPA', '3PA'], ['FTM', 'FTM'], ['FTA', 'FTA'], ['ORB', 'ORB'],
        ['DRB', 'DRB'], ['RB', 'RB'], ['AST', 'AST'], ['STL', 'STL'], ['BS', 'BS'],
        ['TRN', 'TRN'], ['PF', 'PF'], ['PTS', 'PTS'],
    ],
    'team-game', 'opponent-team-game' => [
        ['FGM', 'FGM'], ['FGA', 'FGA'], ['TPM', '3PM'], ['TPA', '3PA'], ['FTM', 'FTM'],
        ['FTA', 'FTA'], ['ORB', 'ORB'], ['DRB', 'DRB'], ['RB', 'RB'], ['AST', 'AST'],
        ['STL', 'STL'], ['BS', 'BS'], ['TRN', 'TRN'], ['PF', 'PF'], ['PTS', 'PTS'],
    ],
    default => [
        ['MIN', 'MIN'], ['FGM', 'FGM'], ['FGA', 'FGA'], ['TPM', '3PM'], ['TPA', '3PA'],
        ['FTM', 'FTM'], ['FTA', 'FTA'], ['ORB', 'ORB'], ['DRB', 'DRB'], ['RB', 'RB'],
        ['AST', 'AST'], ['STL', 'STL'], ['BS', 'BS'], ['TRN', 'TRN'], ['PF', 'PF'],
        ['PTS', 'PTS'],
    ],
};

$advancedCoreColumns = match ($statType) {
    'player-season', 'player-career', 'player-game', 'opponent-player-game' => [
        ['GP', 'GP'], ['GS', 'GS'], ['MIN', 'MIN'],
    ],
    'team-season', 'team-season-opponent' => [['GP', 'GP'], ['MIN', 'MIN']],
    default => [['MIN', 'MIN']],
};
$advancedKeys = in_array($statType, ['team-season', 'team-season-opponent', 'team-game', 'opponent-team-game'], true)
    ? [
        'PPG', '2PM', '2PA', 'FG%', '2P%', '3P%', 'FT%', 'FT/FGA', 'TS%', 'eFG%', '3PAr', 'FTr',
        'ORB%', 'DRB%', 'TRB%', 'AST%', 'STL%', 'BLK%', 'TOV%', 'USG%',
    ]
    : [
        'PPG', '2PM', '2PA', 'FG%', '2P%', '3P%', 'FT%', 'FT/FGA', 'TS%', 'eFG%', '3PAr', 'FTr',
        'ORB%', 'DRB%', 'TRB%', 'AST%', 'STL%', 'BLK%', 'TOV%', 'USG%', 'PProd',
    ];

$identityColumns = match ($statType) {
    'player-season' => array_merge(
        [['Player', 'player']],
        $hasTeamColumn ? [['Team', 'team']] : [],
        [['Season', 'season']],
    ),
    'player-career' => array_merge(
        [['Player', 'player']],
        $hasTeamColumn ? [['Team', 'team']] : [],
        [['Seasons', 'seasons']],
    ),
    'team-season', 'team-season-opponent' => array_merge(
        $hasTeamColumn ? [['Team', 'team']] : [],
        [['Season', 'season']],
    ),
    'player-game' => array_merge(
        [['Player', 'player']],
        $hasTeamColumn ? [['Team', 'team']] : [],
        [['Opponent', 'opponent'], ['Date', 'date']],
    ),
    'opponent-player-game' => array_merge(
        [['Name', 'name']],
        $hasTeamColumn ? [['Team', 'team']] : [],
        [['Opponent', 'opponent'], ['Date', 'date']],
    ),
    default => array_merge(
        $hasTeamColumn ? [['Team', 'team']] : [],
        [['Opponent', 'opponent'], ['Date', 'date']],
    ),
};

$views = $seasonLike
    ? [
        ['id' => 'totals', 'label' => 'Totals', 'columns' => $basicColumns],
        ['id' => 'per_game', 'label' => 'Per Game', 'columns' => $basicColumns],
    ]
    : [
        ['id' => 'per_game', 'label' => 'Per Game', 'columns' => $basicColumns],
    ];
if ($statsHasAdvanced) {
    $views[] = [
        'id' => 'advanced',
        'label' => 'Advanced',
        'columns' => array_merge(
            $advancedCoreColumns,
            array_map(static fn(string $key): array => [$key, $key], $advancedKeys),
        ),
    ];
}
$actionMap = [
    'player-season' => 'playerSeason',
    'team-season' => 'teamSeason',
    'team-season-opponent' => 'teamSeasonOpponent',
    'player-career' => 'playerCareer',
    'player-game' => 'playerGame',
    'team-game' => 'teamGame',
    'opponent-team-game' => 'opponentTeamGame',
    'opponent-player-game' => 'opponentPlayerGame',
];
$ajaxAction = $actionMap[$statType] ?? 'index';
$requestedView = $this->getRequest()->getQuery('stats_view');
$viewIds = array_column($views, 'id');
$activeViewId = is_string($requestedView) && in_array($requestedView, $viewIds, true)
    ? $requestedView
    : $views[0]['id'];
?>
<div
    class="container py-4 stats-report"
    data-controller="stats-page"
    data-stats-default-view="<?= h($views[0]['id']) ?>"
>
    <h1 class="h3 mb-4"><?= h($statsHeading) ?></h1>

    <?= $this->element('Stats/table_assets') ?>

    <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap mb-3">
        <ul class="nav nav-tabs flex-grow-1 mb-0 stats-report__nav" role="tablist" aria-label="Statistics views">
            <?php foreach ($views as $view) : ?>
                <?php $active = $view['id'] === $activeViewId; ?>
                <li class="nav-item" role="presentation">
                    <button
                        class="nav-link<?= $active ? ' active' : '' ?>"
                        id="stats-<?= h($statType) ?>-<?= h($view['id']) ?>-tab"
                        type="button"
                        role="tab"
                        data-bs-toggle="tab"
                        data-stats-view-tab="<?= h($view['id']) ?>"
                        data-bs-target="#stats-<?= h($statType) ?>-<?= h($view['id']) ?>-panel"
                        aria-controls="stats-<?= h($statType) ?>-<?= h($view['id']) ?>-panel"
                        aria-selected="<?= $active ? 'true' : 'false' ?>"
                    ><?= h($view['label']) ?></button>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if ($statsHasAdvanced) : ?>
            <?= $this->element('Stats/glossary') ?>
        <?php endif; ?>
    </div>

    <div class="tab-content">
        <?php foreach ($views as $view) : ?>
            <?php
            $active = $view['id'] === $activeViewId;
            $tableId = $view['id'] === $activeViewId
                ? 'stats-results-table'
                : 'stats-results-table-' . $view['id'];
            $ajaxUrl = $this->PublicScope->url([
                'controller' => 'Stats',
                'action' => $ajaxAction,
                '?' => [
                    'sport' => $currentSport,
                    'stats_view' => $view['id'],
                    'format' => 'json',
                ],
            ]);
            ?>
            <div
                class="tab-pane fade<?= $active ? ' show active' : '' ?>"
                id="stats-<?= h($statType) ?>-<?= h($view['id']) ?>-panel"
                role="tabpanel"
                aria-labelledby="stats-<?= h($statType) ?>-<?= h($view['id']) ?>-tab"
                data-stats-panel="<?= h($view['id']) ?>"
            >
                <div class="card">
                    <div class="card-body p-0">
                        <div
                            class="table-responsive stats-table-wrap"
                            id="stats-table-wrap-<?= h($statType . '-' . $view['id']) ?>"
                        >
                            <table
                                class="table table-striped table-hover table-sm mb-0 stats-results-table"
                                id="<?= h($tableId) ?>"
                                data-ajax-url="<?= h($ajaxUrl) ?>"
                                data-stats-view="<?= h($view['id']) ?>"
                            >
                                <thead class="table-dark">
                                    <tr>
                                        <?php foreach ($identityColumns as [$label]) : ?>
                                            <th><?= h($label) ?></th>
                                        <?php endforeach; ?>
                                        <?php foreach ($view['columns'] as [$label, $key]) : ?>
                                            <th
                                                data-stats-metric="true"
                                                <?= $view['id'] === 'advanced' && !in_array($key, ['GP', 'GS', 'MIN'], true)
                                                    ? 'data-stats-advanced-metric="true"'
                                                    : '' ?>
                                            ><?= h($label) ?></th>
                                        <?php endforeach; ?>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
