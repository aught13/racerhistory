<?php
/**
 * Admin data-completeness checks and drill-down records.
 *
 * @var \App\View\AppView $this
 * @var array{checks:list<array{key:string,label:string,description:string,count:int}>,total:int}|null $completeness
 * @var array{key:string,label:string,description:string,recordType:string}|null $check
 * @var list<array{
 *     id:int,label:string,context:string,controller:string,action:string,
 *     gameDate:string|null,teamSeasonId:int|null
 * }>|null $records
 * @var bool|null $filterable
 * @var bool|null $dateFilterable
 * @var array{
 *     teamSeasonId:int|null,gameDateFrom:string|null,gameDateTo:string|null,
 *     includeRedshirted:bool,sort:string
 * }|null $filters
 * @var list<array{value:string,label:string}>|null $sortOptions
 * @var list<array{id:int,label:string}>|null $teamSeasonOptions
 * @var int|null $page
 * @var int|null $pageSize
 * @var int|null $pageCount
 * @var int|null $total
 * @var bool|null $hasPrevious
 * @var bool|null $hasNext
 */

$isDetail = isset($check);
?>
<div class="admin data-completeness">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h1 class="h3 mb-1">Data Completeness</h1>
            <p class="mb-0 text-body-secondary">
                Review records missing related seasons, rosters, scores, or configured statistics.
            </p>
        </div>
        <a href="<?= $this->Url->build([
            'prefix' => 'Admin',
            'controller' => 'Dashboard',
            'action' => 'index',
        ]) ?>"
           class="btn btn-outline-secondary"
           data-turbo-frame="admin-content">
            <i class="bi bi-arrow-left me-1"></i>Dashboard
        </a>
    </div>

    <?php if (!$isDetail) : ?>
        <?php if ($completeness['checks'] === []) : ?>
            <div class="alert alert-secondary">
                No completeness checks are available for your admin permissions.
            </div>
        <?php elseif ($completeness['total'] === 0) : ?>
            <div class="alert alert-success">
                <i class="bi bi-check-circle-fill me-1"></i>
                No incomplete records found in the checks available to you.
            </div>
        <?php else : ?>
            <p class="mb-3">
                <span class="badge bg-warning text-dark"><?= $completeness['total'] ?></span>
                findings across these checks. A record can appear in more than one check.
            </p>
        <?php endif; ?>

        <?php if ($completeness['checks'] !== []) : ?>
            <div class="row">
                <?php foreach ($completeness['checks'] as $item) : ?>
                    <?php
                    $checkUrl = $this->Url->build([
                        'prefix' => 'Admin',
                        'controller' => 'Dashboard',
                        'action' => 'dataCompleteness',
                        '?' => ['check' => $item['key']],
                    ]);
                    $badgeClass = $item['count'] > 0 ? 'bg-warning text-dark' : 'bg-success';
                    ?>
                    <div class="col-lg-4 col-md-6 mb-3">
                        <a href="<?= $checkUrl ?>"
                           class="card h-100 text-body text-decoration-none"
                           data-turbo-frame="admin-content">
                            <div class="card-body d-flex justify-content-between gap-3">
                                <span>
                                    <strong><?= h($item['label']) ?></strong>
                                    <br>
                                    <small class="text-body-secondary"><?= h($item['description']) ?></small>
                                </span>
                                <span class="badge <?= $badgeClass ?> align-self-start"><?= $item['count'] ?></span>
                            </div>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php else : ?>
        <?php
        $firstRecord = $total > 0 ? (($page - 1) * $pageSize) + 1 : 0;
        $lastRecord = min($page * $pageSize, $total);
        $checkQuery = ['check' => $check['key']];
        if ($filterable) {
            if ($filters['teamSeasonId'] !== null) {
                $checkQuery['team_season_id'] = $filters['teamSeasonId'];
            }
            if ($filters['gameDateFrom'] !== null) {
                $checkQuery['game_date_from'] = $filters['gameDateFrom'];
            }
            if ($filters['gameDateTo'] !== null) {
                $checkQuery['game_date_to'] = $filters['gameDateTo'];
            }
            if ($filters['sort'] !== '') {
                $checkQuery['sort'] = $filters['sort'];
            }
            if ($filters['includeRedshirted']) {
                $checkQuery['include_redshirted'] = '1';
            }
        }
        ?>
        <div class="card">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h2 class="h5 mb-1"><?= h($check['label']) ?></h2>
                    <small class="text-body-secondary"><?= h($check['description']) ?></small>
                </div>
                <span class="badge <?= $total > 0 ? 'bg-warning text-dark' : 'bg-success' ?>">
                    <?= $total ?> record<?= $total === 1 ? '' : 's' ?>
                </span>
            </div>
            <?php if ($filterable) : ?>
                <?php
                $filterAction = $this->Url->build([
                    'prefix' => 'Admin',
                    'controller' => 'Dashboard',
                    'action' => 'dataCompleteness',
                ]);
                $teamSeasonColumnClass = $dateFilterable
                    ? 'col-lg-4 col-md-6'
                    : ($check['recordType'] === 'roster' ? 'col-lg-4 col-md-6' : 'col-lg-6 col-md-6');
                $sortColumnClass = $dateFilterable
                    ? 'col-lg-2 col-md-6'
                    : ($check['recordType'] === 'roster' ? 'col-lg-3 col-md-6' : 'col-lg-4 col-md-6');
                ?>
                <div class="card-body border-bottom">
                    <form method="get"
                          action="<?= $filterAction ?>"
                          class="row g-3 align-items-end"
                          data-turbo-frame="admin-content">
                        <input type="hidden" name="check" value="<?= h($check['key']) ?>">
                            <div class="<?= $teamSeasonColumnClass ?>">
                            <label for="completeness-team-season" class="form-label">Team season</label>
                            <select id="completeness-team-season"
                                    name="team_season_id"
                                    class="form-select">
                                <option value="">All team seasons</option>
                                <?php foreach ($teamSeasonOptions as $option) : ?>
                                    <option value="<?= $option['id'] ?>"
                                        <?= $filters['teamSeasonId'] === $option['id'] ? 'selected' : '' ?>>
                                        <?= h($option['label']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">Choose a team season to limit the incomplete records.</div>
                        </div>
                        <?php if ($check['recordType'] === 'roster') : ?>
                            <div class="col-lg-3 col-md-6">
                                <div class="form-check">
                                    <input id="completeness-include-redshirted"
                                           type="checkbox"
                                           name="include_redshirted"
                                           value="1"
                                           class="form-check-input"
                                           <?= $filters['includeRedshirted'] ? 'checked' : '' ?>>
                                    <label for="completeness-include-redshirted" class="form-check-label">
                                        Include redshirted players
                                    </label>
                                    <div class="form-text">
                                        Include roster entries with roster year R. They are excluded by default.
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                        <?php if ($dateFilterable) : ?>
                            <div class="col-lg-2 col-md-3">
                                <label for="completeness-game-date-from" class="form-label">Game date from</label>
                                <input id="completeness-game-date-from"
                                       type="date"
                                       name="game_date_from"
                                       value="<?= h($filters['gameDateFrom'] ?? '') ?>"
                                       class="form-control">
                                <div class="form-text">Include games on or after this date.</div>
                            </div>
                            <div class="col-lg-2 col-md-3">
                                <label for="completeness-game-date-to" class="form-label">Game date through</label>
                                <input id="completeness-game-date-to"
                                       type="date"
                                       name="game_date_to"
                                       value="<?= h($filters['gameDateTo'] ?? '') ?>"
                                       class="form-control">
                                <div class="form-text">Include games on or before this date.</div>
                            </div>
                        <?php endif; ?>
                        <div class="<?= $sortColumnClass ?>">
                            <label for="completeness-sort" class="form-label">Sort</label>
                            <select id="completeness-sort" name="sort" class="form-select">
                                <?php foreach ($sortOptions as $sortOption) : ?>
                                    <option value="<?= h($sortOption['value']) ?>"
                                        <?= $filters['sort'] === $sortOption['value'] ? 'selected' : '' ?>>
                                        <?= h($sortOption['label']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">
                                <?= $dateFilterable
                                    ? 'Group by team season or sort by game date.'
                                    : ($check['recordType'] === 'roster'
                                        ? 'Group by team season or sort by player name.'
                                        : 'Choose the team-season ordering.') ?>
                            </div>
                        </div>
                        <div class="col-lg-2 col-md-6 d-flex gap-2">
                            <button type="submit" class="btn btn-primary">Apply</button>
                            <a href="<?= $filterAction ?>?check=<?= rawurlencode($check['key']) ?>"
                               class="btn btn-outline-secondary"
                               data-turbo-frame="admin-content">Clear</a>
                        </div>
                    </form>
                </div>
            <?php endif; ?>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead>
                            <tr>
                                <?php if ($dateFilterable) : ?>
                                    <th scope="col">Game date</th>
                                    <th scope="col">Team season</th>
                                <?php elseif ($check['recordType'] === 'roster') : ?>
                                    <th scope="col">Roster entry</th>
                                    <th scope="col">Team season</th>
                                <?php elseif ($check['recordType'] === 'team_season') : ?>
                                    <th scope="col">Team season</th>
                                    <th scope="col">Record</th>
                                <?php else : ?>
                                    <th scope="col">Record</th>
                                    <th scope="col">Context</th>
                                <?php endif; ?>
                                <th scope="col" class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($records === []) : ?>
                                <tr>
                                    <td colspan="3" class="text-center text-body-secondary py-4">
                                        No incomplete records found for this check.
                                    </td>
                                </tr>
                            <?php else : ?>
                                <?php foreach ($records as $record) : ?>
                                    <tr>
                                        <?php if ($dateFilterable) : ?>
                                            <th scope="row"><?= h($record['gameDate'] ?? $record['label']) ?></th>
                                            <td><?= h($record['context']) ?></td>
                                        <?php else : ?>
                                            <th scope="row"><?= h($record['label']) ?></th>
                                            <td><?= h($record['context']) ?></td>
                                        <?php endif; ?>
                                        <td class="text-end">
                                            <a href="<?= $this->Url->build([
                                                'prefix' => 'Admin',
                                                'controller' => $record['controller'],
                                                'action' => $record['action'],
                                                $record['id'],
                                            ]) ?>"
                                               class="btn btn-sm btn-outline-primary"
                                               data-turbo-frame="admin-content">
                                                Open
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php if ($pageCount > 1) : ?>
                <div class="card-footer d-flex justify-content-between align-items-center">
                    <small class="text-body-secondary">
                        Showing <?= $firstRecord ?>-<?= $lastRecord ?> of <?= $total ?>
                    </small>
                    <div class="btn-group">
                        <?php if ($hasPrevious) : ?>
                            <a href="<?= $this->Url->build([
                                'prefix' => 'Admin',
                                'controller' => 'Dashboard',
                                'action' => 'dataCompleteness',
                                '?' => array_merge($checkQuery, ['page' => $page - 1]),
                            ]) ?>"
                               class="btn btn-sm btn-outline-secondary"
                               data-turbo-frame="admin-content">
                                Previous
                            </a>
                        <?php endif; ?>
                        <?php if ($hasNext) : ?>
                            <a href="<?= $this->Url->build([
                                'prefix' => 'Admin',
                                'controller' => 'Dashboard',
                                'action' => 'dataCompleteness',
                                '?' => array_merge($checkQuery, ['page' => $page + 1]),
                            ]) ?>"
                               class="btn btn-sm btn-outline-secondary"
                               data-turbo-frame="admin-content">
                                Next
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php elseif ($total > 0) : ?>
                <div class="card-footer">
                    <small class="text-body-secondary">Showing <?= $firstRecord ?>-<?= $lastRecord ?> of <?= $total ?></small>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
