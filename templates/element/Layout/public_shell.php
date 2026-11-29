<?php
/**
 * Public layout shell.
 *
 * @var \App\View\AppView $this
 * @var mixed $identity
 * @var bool $isAdmin
 * @var bool $isMainPage
 * @var string $bodyClass
 * @var string $content
 * @var string $flash
 * @var array{sportKey:string|null,teamId:int|null,teamName:string|null} $publicScope
 * @var array<string,string> $publicSportOptions
 * @var array<int,array{label:string,sportKey:string,teamName:string}> $publicTeamOptions
 * @var bool $showPublicSportSelector
 * @var bool $showPublicTeamSelector
 * @var bool $isStatsController
 * @var bool $showPublicScopeBar
 * @var bool $hasPublicScopeSelection
 * @var string|null $publicScopeTeamLabel
 * @var string|null $publicScopeSportLabel
 * @var bool $statsScopeSupported
 */
$publicScope = $publicScope ?? ['sportKey' => null, 'teamId' => null, 'teamName' => null];
$publicSportOptions = $publicSportOptions ?? [];
$publicTeamOptions = $publicTeamOptions ?? [];
$showPublicSportSelector = $showPublicSportSelector ?? false;
$showPublicTeamSelector = $showPublicTeamSelector ?? false;
$isStatsController = $isStatsController ?? false;
$showPublicScopeBar = $showPublicScopeBar ?? false;
$hasPublicScopeSelection = $hasPublicScopeSelection ?? false;
$publicScopeTeamLabel = $publicScopeTeamLabel ?? null;
$publicScopeSportLabel = $publicScopeSportLabel ?? null;
$statsScopeSupported = $statsScopeSupported ?? false;
$scopeQueryString = http_build_query([
    'sport' => $publicScope['sportKey'] ?? 'all',
    'team' => $publicScope['teamName'] ?? ($publicScope['teamId'] ?? 'all'),
], '', '&', PHP_QUERY_RFC3986);
?>
<a class="rh-skip-link" href="#main-content">Skip to main content</a>
<div class="rh-page" data-controller="public-shell">
    <header class="rh-header">
        <?php if ($identity) : ?>
        <div class="rh-user-bar" role="status">
            <div class="rh-header-inner rh-header-row">
                <div class="rh-user-info">
                    <span class="rh-user-label">Logged in as</span>
                    <strong><?= h($identity->get('username')) ?></strong>
                    <a class="rh-user-link" href="<?= $this->Url->build(['controller' => 'Users', 'action' => 'changePassword', 'plugin' => false]) ?>">Change Password</a>
                    <a class="rh-user-link" href="<?= $this->Url->build(['controller' => 'Users', 'action' => 'logout', 'plugin' => false]) ?>">Logout</a>
                </div>
                <?php if ($isAdmin) : ?>
                    <a class="rh-admin-link" href="<?= $this->Url->build(['prefix' => 'Admin', 'controller' => 'Dashboard', 'action' => 'index']) ?>">Admin Dashboard</a>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($isMainPage) : ?>
        <div class="rh-head" data-head>
            <div class="rh-header-inner rh-head-inner">
                <div class="rh-head-logo">
                    <img src="<?= $this->Url->build('/img/logo.png') ?>" alt="RacerHistory" class="rh-hero-logo-img">
                </div>
            </div>
        </div>
        <?php endif; ?>

    </header>

    <div class="rh-nav-wrap rh-unified-nav-wrap" data-nav>
        <?= $this->element('Navigation/sidebar_clean', [
            'publicScope' => $publicScope,
            'publicSportOptions' => $publicSportOptions,
            'publicTeamOptions' => $publicTeamOptions,
            'showPublicSportSelector' => $showPublicSportSelector,
            'showPublicTeamSelector' => $showPublicTeamSelector,
            'isStatsController' => $isStatsController,
            'hasPublicScopeSelection' => $hasPublicScopeSelection,
            'publicScopeTeamLabel' => $publicScopeTeamLabel,
            'publicScopeSportLabel' => $publicScopeSportLabel,
            'statsScopeSupported' => $statsScopeSupported,
        ]) ?>
        <?php if ($showPublicScopeBar) : ?>
            <?= $this->element('Navigation/scope_bar', [
                'publicScope' => $publicScope,
                'publicSportOptions' => $publicSportOptions,
                'publicTeamOptions' => $publicTeamOptions,
                'showPublicSportSelector' => $showPublicSportSelector,
                'showPublicTeamSelector' => $showPublicTeamSelector,
                'isStatsController' => $isStatsController,
                'publicScopeTeamLabel' => $publicScopeTeamLabel,
                'publicScopeSportLabel' => $publicScopeSportLabel,
                'statsScopeSupported' => $statsScopeSupported,
            ]) ?>
        <?php endif; ?>
    </div>

    <main id="main-content" class="rh-main">
        <div class="rh-main-bg">
            <div class="rh-main-inner">
                <?= $this->element('Ads/block', ['slot' => 'below_nav']) ?>
                <?= $flash ?>
                <?= $content ?>

                <?php if ($this->getRequest()->getParam('controller') !== 'Seasons' || $this->getRequest()->getParam('action') !== 'view') : ?>
                    <?= $this->element('Ads/block', ['slot' => 'below_content']) ?>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <footer class="rh-footer">
        <?= $this->element('Ads/block', ['slot' => 'footer']) ?>
        <div class="rh-footer-inner">
            <div class="rh-footer-copy">
                <span class="text-muted">&copy; <?= date('Y') ?> RacerHistory</span>
                <span class="text-muted">RacerHistory is in independent development and is not associated with any official sports organizations.</span>
            </div>
            <div class="rh-footer-controls">
                <button
                    type="button"
                    class="btn btn-outline-secondary btn-sm"
                    data-controller="theme-toggle"
                    data-action="click->theme-toggle#toggle"
                    aria-pressed="false">
                    <i class="bi bi-circle-half" aria-hidden="true"></i>
                    <span class="ms-1" data-theme-toggle-target="label">System</span>
                </button>
            </div>
            <div class="rh-footer-links">
                <a href="<?= $this->Url->build('/privacy?' . $scopeQueryString) ?>">Privacy</a>
                <a href="<?= $this->Url->build(['controller' => 'Users', 'action' => 'login']) ?>"><i class="fa-solid fa-arrow-right-to-bracket"></i> Login</a>
            </div>
        </div>
    </footer>
    <button class="rh-scroll-top" type="button" aria-label="Scroll to top" data-action="click->public-shell#scrollToTop">
        <i class="bi bi-arrow-up"></i>
    </button>
</div>
