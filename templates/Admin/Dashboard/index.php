<?php
/**
 * Admin Dashboard Index Template — AdminLTE 4
 *
 * Landing page for the administrative interface.
 * Shows entity count "small boxes" at the top for a quick data overview,
 * followed by the deployment-audit health accordion and quick-action buttons.
 *
 * @var \App\View\AppView $this
 * @var array{results: array<array{category: string, label: string, status: string, detail: string}>, errors: int, warnings: int, overall: string} $audit
 * @var array{sports: int, teams: int, games: int, images: int} $counts
 * @var array{checks:list<array{key:string,label:string,description:string,count:int}>,total:int} $completeness
 */

$this->assign('title', 'Admin Dashboard');

$statusIcon = [
    'ok' => '<i class="bi bi-check-circle-fill text-success"></i>',
    'warn' => '<i class="bi bi-exclamation-triangle-fill text-warning"></i>',
    'fail' => '<i class="bi bi-x-circle-fill text-danger"></i>',
];

$overallClass = match ($audit['overall']) {
    'pass' => 'bg-success',
    'warn' => 'bg-warning text-dark',
    default => 'bg-danger',
};

$overallLabel = match ($audit['overall']) {
    'pass' => 'All checks passed',
    'warn' => 'Warnings found — review recommended',
    default => 'Errors found — action required',
};

// Group audit results by category
$grouped = [];
foreach ($audit['results'] as $r) {
    $grouped[$r['category']][] = $r;
}
?>
<div class="admin dashboard">

    <!-- ══════════════════════════════════════════════════════════════
         ENTITY COUNT SMALL BOXES
         ══════════════════════════════════════════════════════════════ -->
    <div class="row" id="admin-small-boxes">

        <!-- Sports -->
        <div class="col-lg-3 col-md-6 col-sm-6 col-12 mb-3">
            <div class="small-box bg-info text-white">
                <div class="inner">
                    <h3><?= $counts['sports'] ?></h3>
                    <p>Sports</p>
                </div>
                <i class="small-box-icon bi bi-trophy-fill"></i>
                <a href="<?= $this->Url->build(['prefix' => 'Admin', 'controller' => 'SiteOptions', 'action' => 'sportsConfigs']) ?>"
                   class="small-box-footer link-light link-underline-opacity-0 link-underline-opacity-50-hover"
                   data-turbo-frame="admin-content">
                    Manage Sport Configs <i class="bi bi-arrow-right-circle ms-1"></i>
                </a>
            </div>
        </div>

        <!-- Teams -->
        <div class="col-lg-3 col-md-6 col-sm-6 col-12 mb-3">
            <div class="small-box bg-success text-white">
                <div class="inner">
                    <h3><?= $counts['teams'] ?></h3>
                    <p>Teams</p>
                </div>
                <i class="small-box-icon bi bi-people-fill"></i>
                <a href="<?= $this->Url->build(['prefix' => 'Admin', 'controller' => 'Teams', 'action' => 'index']) ?>"
                   class="small-box-footer link-light link-underline-opacity-0 link-underline-opacity-50-hover"
                   data-turbo-frame="admin-content">
                    Manage Teams <i class="bi bi-arrow-right-circle ms-1"></i>
                </a>
            </div>
        </div>

        <!-- Games -->
        <div class="col-lg-3 col-md-6 col-sm-6 col-12 mb-3">
            <div class="small-box bg-warning text-white">
                <div class="inner">
                    <h3><?= $counts['games'] ?></h3>
                    <p>Games</p>
                </div>
                <i class="small-box-icon bi bi-calendar-event-fill"></i>
                <a href="<?= $this->Url->build(['prefix' => 'Admin', 'controller' => 'Games', 'action' => 'index']) ?>"
                   class="small-box-footer link-light link-underline-opacity-0 link-underline-opacity-50-hover"
                   data-turbo-frame="admin-content">
                    Manage Games <i class="bi bi-arrow-right-circle ms-1"></i>
                </a>
            </div>
        </div>

        <!-- Images -->
        <div class="col-lg-3 col-md-6 col-sm-6 col-12 mb-3">
            <div class="small-box bg-danger text-white">
                <div class="inner">
                    <h3><?= $counts['images'] ?></h3>
                    <p>Images</p>
                </div>
                <i class="small-box-icon bi bi-images"></i>
                <a href="<?= $this->Url->build(['prefix' => 'Admin', 'controller' => 'Images', 'action' => 'index']) ?>"
                   class="small-box-footer link-light link-underline-opacity-0 link-underline-opacity-50-hover"
                   data-turbo-frame="admin-content">
                    Manage Images <i class="bi bi-arrow-right-circle ms-1"></i>
                </a>
            </div>
        </div>

    </div><!-- /.row #admin-small-boxes -->

    <div class="row mb-4" id="admin-completeness-summary">
        <div class="col-12">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="bi bi-clipboard2-check me-2"></i>Data Completeness</h5>
                    <a href="<?= $this->Url->build([
                        'prefix' => 'Admin',
                        'controller' => 'Dashboard',
                        'action' => 'dataCompleteness',
                    ]) ?>"
                       class="btn btn-sm btn-outline-primary"
                       data-turbo-frame="admin-content">
                        All checks <i class="bi bi-arrow-right ms-1"></i>
                    </a>
                </div>
                <div class="card-body">
                    <?php if ($completeness['checks'] === []) : ?>
                        <p class="mb-0 text-body-secondary">
                            No completeness checks are available for your admin permissions.
                        </p>
                    <?php elseif ($completeness['total'] === 0) : ?>
                        <p class="mb-3 text-success">
                            <i class="bi bi-check-circle-fill me-1"></i>
                            No incomplete records found in the checks available to you.
                        </p>
                    <?php else : ?>
                        <p class="mb-3">
                            <span class="badge bg-warning text-dark"><?= $completeness['total'] ?></span>
                            findings across the checks below. A record can appear in more than one check.
                        </p>
                    <?php endif; ?>

                    <?php if ($completeness['checks'] !== []) : ?>
                        <div class="row">
                            <?php foreach ($completeness['checks'] as $check) : ?>
                                <?php
                                $checkUrl = $this->Url->build([
                                    'prefix' => 'Admin',
                                    'controller' => 'Dashboard',
                                    'action' => 'dataCompleteness',
                                    '?' => ['check' => $check['key']],
                                ]);
                                $checkBadgeClass = $check['count'] > 0
                                    ? 'bg-warning text-dark'
                                    : 'bg-success';
                                ?>
                                <div class="col-lg-4 col-md-6 mb-2">
                                    <a href="<?= $checkUrl ?>"
                                       class="d-flex h-100 align-items-start justify-content-between gap-3 rounded border p-3 text-body text-decoration-none"
                                       data-turbo-frame="admin-content">
                                        <span>
                                            <strong><?= h($check['label']) ?></strong>
                                            <br>
                                            <small class="text-body-secondary"><?= h($check['description']) ?></small>
                                        </span>
                                        <span class="badge <?= $checkBadgeClass ?>"><?= $check['count'] ?></span>
                                    </a>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════════════════
         QUICK ACTIONS + SYSTEM HEALTH
         ══════════════════════════════════════════════════════════════ -->
    <div class="row">

        <!-- Quick Actions card -->
        <div class="col-lg-4 mb-4">
            <div class="card h-100">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0"><i class="bi bi-lightning-charge me-2"></i>Quick Actions</h5>
                </div>
                <div class="card-body">
                    <div class="d-grid gap-2">
                        <?= $this->Form->create(null, [
                            'url' => ['controller' => 'Dashboard', 'action' => 'clearCache', 'prefix' => 'Admin'],
                            'id' => 'clear-cache-form',
                            'data-controller' => 'admin-dashboard',
                            'data-action' => 'submit->admin-dashboard#confirmAndSubmit',
                            'data-admin-dashboard-confirm-message-value' => 'Clear all CakePHP cache engines?',
                            'data-admin-dashboard-loading-label-value' => 'Clearing...',
                        ]) ?>
                            <button type="submit" class="btn btn-outline-warning" id="btn-clear-cache" data-admin-dashboard-target="button">
                                <i class="bi bi-trash3 me-2"></i>Clear CakePHP Cache
                            </button>
                        <?= $this->Form->end() ?>

                        <a href="<?= $this->Url->build(['controller' => 'Dashboard', 'action' => 'normalizeOpponentNames', 'prefix' => 'Admin']) ?>"
                           class="btn btn-outline-danger"
                           data-turbo-frame="admin-content">
                            <i class="bi bi-person-bounding-box me-2"></i>Normalize Opponent Player Names
                        </a>

                        <a href="<?= $this->Url->build(['controller' => 'Users', 'action' => 'index', 'prefix' => 'Admin']) ?>"
                           class="btn btn-outline-primary">
                            <i class="bi bi-people me-2"></i>Manage Users
                        </a>

                        <a href="<?= $this->Url->build(['controller' => 'Images', 'action' => 'bulkUploadForm', 'prefix' => 'Admin']) ?>"
                           class="btn btn-outline-secondary">
                            <i class="bi bi-upload me-2"></i>Upload Images
                        </a>

                        <a href="<?= $this->Url->build(['controller' => 'BlogPosts', 'action' => 'index', 'prefix' => 'Admin']) ?>"
                           class="btn btn-outline-secondary">
                            <i class="bi bi-pencil-square me-2"></i>Manage Blog
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- System Health card -->
        <div class="col-lg-8 mb-4">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="bi bi-heart-pulse me-2"></i>System Health</h5>
                    <span class="badge <?= $overallClass ?>">
                        <?= h($overallLabel) ?>
                        <?php if ($audit['errors']) : ?>
                            &middot; <?= $audit['errors'] ?> error<?= $audit['errors'] !== 1 ? 's' : '' ?>
                        <?php endif; ?>
                        <?php if ($audit['warnings']) : ?>
                            &middot; <?= $audit['warnings'] ?> warning<?= $audit['warnings'] !== 1 ? 's' : '' ?>
                        <?php endif; ?>
                    </span>
                </div>
                <div class="card-body p-0">
                    <div class="accordion accordion-flush" id="healthAccordion">
                        <?php $i = 0;
                        foreach ($grouped as $category => $items) :
                            $i++;
                            $catHasError = false;
                            $catHasWarn = false;
                            foreach ($items as $item) {
                                if ($item['status'] === 'fail') {
                                    $catHasError = true;
                                }
                                if ($item['status'] === 'warn') {
                                    $catHasWarn = true;
                                }
                            }
                            $catBadge = $catHasError ? 'bg-danger' : ($catHasWarn ? 'bg-warning text-dark' : 'bg-success');
                            $catIcon = $catHasError ? 'bi-x-circle-fill text-danger' : ($catHasWarn ? 'bi-exclamation-triangle-fill text-warning' : 'bi-check-circle-fill text-success');
                            $expanded = $catHasError || $catHasWarn ? 'true' : 'false';
                            $showClass = $catHasError || $catHasWarn ? 'show' : '';
                            ?>
                            <div class="accordion-item">
                                <h2 class="accordion-header" id="healthHeading<?= $i ?>">
                                    <button class="accordion-button <?= !$catHasError && !$catHasWarn ? 'collapsed' : '' ?>"
                                            type="button" data-bs-toggle="collapse"
                                            data-bs-target="#healthCollapse<?= $i ?>"
                                            aria-expanded="<?= $expanded ?>"
                                            aria-controls="healthCollapse<?= $i ?>">
                                        <i class="bi <?= $catIcon ?> me-2"></i>
                                        <?= h($category) ?>
                                        <span class="badge <?= $catBadge ?> ms-2"><?= count($items) ?></span>
                                    </button>
                                </h2>
                                <div id="healthCollapse<?= $i ?>"
                                     class="accordion-collapse collapse <?= $showClass ?>"
                                     aria-labelledby="healthHeading<?= $i ?>"
                                     data-bs-parent="#healthAccordion">
                                    <div class="accordion-body p-0">
                                        <ul class="list-group list-group-flush">
                                            <?php foreach ($items as $item) : ?>
                                                <li class="list-group-item d-flex align-items-start">
                                                    <span class="me-2 mt-1"><?= $statusIcon[$item['status']] ?></span>
                                                    <div>
                                                        <span><?= h($item['label']) ?></span>
                                                        <?php if ($item['detail']) : ?>
                                                            <br><small class="text-body-secondary"><?= h($item['detail']) ?></small>
                                                        <?php endif; ?>
                                                    </div>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

    </div><!-- /.row -->
</div><!-- /.admin.dashboard -->

