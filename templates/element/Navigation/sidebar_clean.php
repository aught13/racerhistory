<?php
declare(strict_types=1);

/**
 * Unified public navigation.
 *
 * @var \App\View\AppView $this
 * @var array{valid:bool,error:string|null,sportKey:string|null,teamId:int|null,teamName:string|null} $publicScope
 * @var array<string,string> $publicSportOptions
 * @var array<int,array{label:string,sportKey:string}> $publicTeamOptions
 * @var bool $showPublicSportSelector
 * @var bool $showPublicTeamSelector
 * @var bool $isStatsController
 * @var bool $statsScopeSupported
 */

$currentTarget = (string)$this->getRequest()->getRequestTarget();
$navLinkAttributes = static function (string $url) use ($currentTarget): array {
    $attributes = [
        'class' => 'nav-link' . ($currentTarget === $url ? ' active' : ''),
    ];

    if ($currentTarget === $url) {
        $attributes['aria-current'] = 'page';
    }

    return $attributes;
};

$publicScope = $publicScope ?? ['sportKey' => null, 'teamId' => null, 'teamName' => null];
$scopeSport = $publicScope['sportKey'] ?? 'all';
$scopeTeam = $publicScope['teamName'] ?? (
    $publicScope['teamId'] === null ? 'all' : (string)$publicScope['teamId']
);
$showPublicSportSelector = $showPublicSportSelector ?? false;
$showPublicTeamSelector = $showPublicTeamSelector ?? false;
$isStatsController = $isStatsController ?? false;
$publicSportOptions = $publicSportOptions ?? [];
$publicTeamOptions = $publicTeamOptions ?? [];
$statsScopeSupported = $statsScopeSupported ?? false;
$hasPublicScopeSelection = $hasPublicScopeSelection
    ?? ($scopeSport !== 'all' || $scopeTeam !== 'all');
$currentPath = (string)$this->getRequest()->getUri()->getPath();
$withPublicScope = static function (string $url) use ($scopeSport, $scopeTeam): string {
    $parts = parse_url($url);
    if ($parts === false) {
        return $url;
    }

    $query = [];
    parse_str((string)($parts['query'] ?? ''), $query);
    $query['sport'] = $scopeSport;
    $query['team'] = $scopeTeam;

    return (string)($parts['path'] ?? '/') . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
};
$navLink = function (
    string $label,
    string $url,
) use (
    $withPublicScope,
    $navLinkAttributes,
    $scopeSport,
): string {
    if (str_starts_with($url, '/stats/') && $scopeSport === 'all') {
        $url = '/stats';
    }
    $scopedUrl = $withPublicScope($url);

    return $this->Html->link($label, $scopedUrl, $navLinkAttributes($scopedUrl));
};

$statsLinks = [
    ['label' => 'Player Season', 'url' => '/stats/player-season'],
    ['label' => 'Player Career', 'url' => '/stats/player-career'],
    ['label' => 'Team Season', 'url' => '/stats/team-season'],
    ['label' => 'Team Season Opponent', 'url' => '/stats/team-season-opponent'],
    ['label' => 'Team Game', 'url' => '/stats/team-game'],
    ['label' => 'Opponent Team Game', 'url' => '/stats/opponent-team-game'],
    ['label' => 'Player Game', 'url' => '/stats/player-game'],
    ['label' => 'Opponent Player Game', 'url' => '/stats/opponent-player-game'],
];

$rankedLinks = [
    ['label' => 'All Ranked', 'url' => '/games/ranked/:filter?filter=all'],
    ['label' => 'Team Ranked', 'url' => '/games/ranked/:filter?filter=team'],
    ['label' => 'Opponent Ranked', 'url' => '/games/ranked/:filter?filter=opponent'],
];

$hundredPointLinks = [
    ['label' => 'All 100+ Games', 'url' => '/games/hundred-point/'],
    ['label' => 'Team 100+ (Pts For)', 'url' => '/games/hundred-point/:filter?filter=team'],
    ['label' => 'Opponent 100+ (Pts Against)', 'url' => '/games/hundred-point/:filter?filter=opponent'],
];

$openersLinks = [
    ['label' => 'Season Opener', 'url' => '/games/openers'],
    ['label' => 'Home Opener', 'url' => '/games/openers/:type?type=home'],
    ['label' => 'Conference Opener', 'url' => '/games/openers/:type?type=conf'],
    ['label' => 'Conference Home Opener', 'url' => '/games/openers/:type?type=conf_home'],
];

$streaksWinningLinks = [
    ['label' => 'Overall', 'url' => '/games/streaks?result=W'],
    ['label' => 'Home', 'url' => '/games/streaks?result=W&filter=home'],
    ['label' => 'Road', 'url' => '/games/streaks?result=W&filter=road'],
    ['label' => 'Conf Overall', 'url' => '/games/streaks?result=W&filter=conf'],
    ['label' => 'Conf Home', 'url' => '/games/streaks?result=W&filter=conf_home'],
    ['label' => 'Conf Road', 'url' => '/games/streaks?result=W&filter=conf_road'],
];

$streaksLosingLinks = [
    ['label' => 'Overall', 'url' => '/games/streaks?result=L'],
    ['label' => 'Home', 'url' => '/games/streaks?result=L&filter=home'],
    ['label' => 'Road', 'url' => '/games/streaks?result=L&filter=road'],
    ['label' => 'Conf Overall', 'url' => '/games/streaks?result=L&filter=conf'],
    ['label' => 'Conf Home', 'url' => '/games/streaks?result=L&filter=conf_home'],
    ['label' => 'Conf Road', 'url' => '/games/streaks?result=L&filter=conf_road'],
];

$marginsWinningLinks = [
    ['label' => 'Overall', 'url' => '/games/margins?type=win&filter=overall'],
    ['label' => 'Home', 'url' => '/games/margins?type=win&filter=home'],
    ['label' => 'Road', 'url' => '/games/margins?type=win&filter=road'],
    ['label' => 'Neutral', 'url' => '/games/margins?type=win&filter=neutral'],
    ['label' => 'Conf Overall', 'url' => '/games/margins?type=win&filter=conf'],
    ['label' => 'Conf Home', 'url' => '/games/margins?type=win&filter=conf_home'],
    ['label' => 'Conf Road', 'url' => '/games/margins?type=win&filter=conf_road'],
];

$marginsLosingLinks = [
    ['label' => 'Overall', 'url' => '/games/margins?type=loss&filter=overall'],
    ['label' => 'Home', 'url' => '/games/margins?type=loss&filter=home'],
    ['label' => 'Road', 'url' => '/games/margins?type=loss&filter=road'],
    ['label' => 'Neutral', 'url' => '/games/margins?type=loss&filter=neutral'],
    ['label' => 'Conf Overall', 'url' => '/games/margins?type=loss&filter=conf'],
    ['label' => 'Conf Home', 'url' => '/games/margins?type=loss&filter=conf_home'],
    ['label' => 'Conf Road', 'url' => '/games/margins?type=loss&filter=conf_road'],
];
?>

<nav class="navbar navbar-expand-lg rh-navbar" aria-label="Primary navigation">
    <div class="navbar-container">
        <a class="navbar-brand rh-logo-link" href="<?= $this->Url->build('/?' . http_build_query(['sport' => $scopeSport, 'team' => $scopeTeam], '', '&', PHP_QUERY_RFC3986)) ?>" aria-label="RacerHistory Home">
            <img src="<?= $this->Url->build('/img/logo.png') ?>" alt="" style="max-height: 32px; object-fit: contain;" loading="eager" class="rh-nav-logo">
        </a>
        <button class="navbar-toggler nav-link rh-nav-toggle-link" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav"
            aria-controls="navbarNav" aria-expanded="false" aria-label="Menu">
            <span class="navbar-toggler-text">Menu</span>
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse rh-unified-nav-collapse" id="navbarNav" data-controller="nav-accordion">
            <ul class="navbar-nav rh-nav-list w-100 gap-1">
                <li class="nav-item rh-nav-item rh-nav-item--link">
                    <?= $navLink('News', '/blog') ?>
                </li>
                <li class="nav-item rh-nav-item rh-nav-item--link">
                    <?= $navLink('Seasons', '/seasons') ?>
                </li>
                <li class="nav-item rh-nav-item rh-nav-item--link">
                    <?= $navLink('People', '/people') ?>
                </li>

                <?php if ($scopeTeam === 'all' || !$statsScopeSupported) : ?>
                <li class="nav-item rh-nav-item rh-nav-item--link rh-nav-item--stats">
                    <?php if ($scopeSport === 'all') : ?>
                        <a class="nav-link<?= str_starts_with($currentPath, '/stats') ? ' active' : '' ?>"
                           href="<?= h($this->Url->build('/stats')) ?>"
                           data-preserve-public-scope="false"
                           <?= str_starts_with($currentPath, '/stats') ? 'aria-current="page"' : '' ?>>
                            Stats
                        </a>
                    <?php else : ?>
                        <?= $navLink('Stats', '/stats') ?>
                    <?php endif; ?>
                </li>
                <?php else : ?>
                <li class="nav-item rh-nav-item rh-nav-item--menu rh-nav-item--stats">
                    <button
                        type="button"
                        class="nav-link rh-accordion-toggle rh-nav-parent-toggle d-flex align-items-center justify-content-between w-100 border-0 bg-transparent text-start"
                        data-nav-accordion-target="toggle"
                        data-nav-accordion-prefix="/stats"
                        data-action="click->nav-accordion#toggle"
                        aria-controls="stats-panel"
                        aria-expanded="false">
                        <span>Stats</span>
                        <i class="bi bi-caret-down-fill nav-accordion-caret" aria-hidden="true"></i>
                    </button>
                    <div class="rh-nav-panel d-none ps-3 pt-2 pb-1" data-nav-accordion-target="panel" id="stats-panel" hidden>
                        <div class="rh-nav-submenu-links d-flex flex-column gap-1">
                            <?= $navLink('Stats Home', '/stats') ?>
                            <?php foreach ($statsLinks as $link) : ?>
                                <?= $navLink($link['label'], $link['url']) ?>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </li>
                <?php endif; ?>

                <?php if ($scopeTeam === 'all') : ?>
                <li class="nav-item rh-nav-item rh-nav-item--link rh-nav-item--games">
                    <?php if ($scopeSport === 'all') : ?>
                        <a class="nav-link<?= str_starts_with($currentPath, '/games') ? ' active' : '' ?>"
                           href="<?= h($this->Url->build('/games')) ?>"
                           data-preserve-public-scope="false"
                           <?= str_starts_with($currentPath, '/games') ? 'aria-current="page"' : '' ?>>
                            Games
                        </a>
                    <?php else : ?>
                        <?= $navLink('Games', '/games') ?>
                    <?php endif; ?>
                </li>
                <?php else : ?>
                <li class="nav-item rh-nav-item rh-nav-item--menu rh-nav-item--games">
                    <button
                        type="button"
                        class="nav-link rh-accordion-toggle rh-nav-parent-toggle d-flex align-items-center justify-content-between w-100 border-0 bg-transparent text-start"
                        data-nav-accordion-target="toggle"
                        data-nav-accordion-prefix="/games"
                        data-action="click->nav-accordion#toggle"
                        aria-controls="games-panel"
                        aria-expanded="false">
                        <span>Games</span>
                        <i class="bi bi-caret-down-fill nav-accordion-caret" aria-hidden="true"></i>
                    </button>
                    <div class="rh-nav-panel d-none ps-3 pt-2 pb-1" data-nav-accordion-target="panel" id="games-panel" hidden>
                        <div class="rh-nav-submenu-links d-flex flex-column gap-2">
                            <?= $navLink('All Games', '/games/all-games') ?>

                            <?php if ($scopeTeam !== 'all') : ?>
                                <?= $navLink('Games Home', '/games') ?>

                            <div class="rh-nav-subgroup rh-nav-subgroup--level2">
                                <button
                                    type="button"
                                    class="nav-link rh-accordion-toggle rh-nav-parent-toggle d-flex align-items-center justify-content-between w-100 border-0 bg-transparent text-start ps-2"
                                    data-nav-accordion-target="toggle"
                                    data-nav-accordion-prefix="/games/ranked"
                                    data-action="click->nav-accordion#toggle"
                                    aria-controls="games-ranked-panel"
                                    aria-expanded="false">
                                    <span>Ranked Games</span>
                                    <i class="bi bi-caret-down-fill nav-accordion-caret" aria-hidden="true"></i>
                                </button>
                                <div class="rh-nav-panel d-none ps-3 pt-2 pb-1" data-nav-accordion-target="panel" id="games-ranked-panel" hidden>
                                    <div class="rh-nav-submenu-links d-flex flex-column gap-1">
                                        <?php foreach ($rankedLinks as $link) : ?>
                                            <?= $navLink($link['label'], $link['url']) ?>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>

                                <?= $navLink('Overtime Games', '/games/overtime') ?>

                                <?php if ($scopeSport === 'basketball') : ?>
                            <div class="rh-nav-subgroup rh-nav-subgroup--level2">
                                <button
                                    type="button"
                                    class="nav-link rh-accordion-toggle rh-nav-parent-toggle d-flex align-items-center justify-content-between w-100 border-0 bg-transparent text-start ps-2"
                                    data-nav-accordion-target="toggle"
                                    data-nav-accordion-prefix="/games/hundred-point"
                                    data-action="click->nav-accordion#toggle"
                                    aria-controls="games-hundred-point-panel"
                                    aria-expanded="false">
                                    <span>100 Point Games</span>
                                    <i class="bi bi-caret-down-fill nav-accordion-caret" aria-hidden="true"></i>
                                </button>
                                <div class="rh-nav-panel d-none ps-3 pt-2 pb-1" data-nav-accordion-target="panel" id="games-hundred-point-panel" hidden>
                                    <div class="rh-nav-submenu-links d-flex flex-column gap-1">
                                        <?php foreach ($hundredPointLinks as $link) : ?>
                                            <?= $navLink($link['label'], $link['url']) ?>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                                <?php endif; ?>

                            <div class="rh-nav-subgroup rh-nav-subgroup--level2">
                                <button
                                    type="button"
                                    class="nav-link rh-accordion-toggle rh-nav-parent-toggle d-flex align-items-center justify-content-between w-100 border-0 bg-transparent text-start ps-2"
                                    data-nav-accordion-target="toggle"
                                    data-nav-accordion-prefix="/games/openers"
                                    data-action="click->nav-accordion#toggle"
                                    aria-controls="games-openers-panel"
                                    aria-expanded="false">
                                    <span>Season Openers</span>
                                    <i class="bi bi-caret-down-fill nav-accordion-caret" aria-hidden="true"></i>
                                </button>
                                <div class="rh-nav-panel d-none ps-3 pt-2 pb-1" data-nav-accordion-target="panel" id="games-openers-panel" hidden>
                                    <div class="rh-nav-submenu-links d-flex flex-column gap-1">
                                        <?php foreach ($openersLinks as $link) : ?>
                                            <?= $navLink($link['label'], $link['url']) ?>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>

                            <div class="rh-nav-subgroup rh-nav-subgroup--level2">
                                <button
                                    type="button"
                                    class="nav-link rh-accordion-toggle rh-nav-parent-toggle d-flex align-items-center justify-content-between w-100 border-0 bg-transparent text-start ps-2"
                                    data-nav-accordion-target="toggle"
                                    data-nav-accordion-prefix="/games/streaks"
                                    data-action="click->nav-accordion#toggle"
                                    aria-controls="games-streaks-panel"
                                    aria-expanded="false">
                                    <span>Streaks</span>
                                    <i class="bi bi-caret-down-fill nav-accordion-caret" aria-hidden="true"></i>
                                </button>
                                <div class="rh-nav-panel d-none ps-3 pt-2 pb-1" data-nav-accordion-target="panel" id="games-streaks-panel" hidden>
                                    <div class="rh-nav-submenu-links d-flex flex-column gap-2">
                                        <div class="rh-nav-subgroup rh-nav-subgroup--level3">
                                            <button
                                                type="button"
                                                class="nav-link rh-accordion-toggle rh-nav-parent-toggle d-flex align-items-center justify-content-between w-100 border-0 bg-transparent text-start ps-2"
                                                data-nav-accordion-target="toggle"
                                                data-nav-accordion-prefix="/games/streaks?result=W"
                                                data-action="click->nav-accordion#toggle"
                                                aria-controls="games-streaks-winning-panel"
                                                aria-expanded="false">
                                                <span>Winning</span>
                                                <i class="bi bi-caret-down-fill nav-accordion-caret" aria-hidden="true"></i>
                                            </button>
                                            <div class="rh-nav-panel d-none ps-3 pt-2 pb-1" data-nav-accordion-target="panel" id="games-streaks-winning-panel" hidden>
                                                <div class="rh-nav-submenu-links d-flex flex-column gap-1">
                                                    <?php foreach ($streaksWinningLinks as $link) : ?>
                                                        <?= $navLink($link['label'], $link['url']) ?>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="rh-nav-subgroup rh-nav-subgroup--level3">
                                            <button
                                                type="button"
                                                class="nav-link rh-accordion-toggle rh-nav-parent-toggle d-flex align-items-center justify-content-between w-100 border-0 bg-transparent text-start ps-2"
                                                data-nav-accordion-target="toggle"
                                                data-nav-accordion-prefix="/games/streaks?result=L"
                                                data-action="click->nav-accordion#toggle"
                                                aria-controls="games-streaks-losing-panel"
                                                aria-expanded="false">
                                                <span>Losing</span>
                                                <i class="bi bi-caret-down-fill nav-accordion-caret" aria-hidden="true"></i>
                                            </button>
                                            <div class="rh-nav-panel d-none ps-3 pt-2 pb-1" data-nav-accordion-target="panel" id="games-streaks-losing-panel" hidden>
                                                <div class="rh-nav-submenu-links d-flex flex-column gap-1">
                                                    <?php foreach ($streaksLosingLinks as $link) : ?>
                                                        <?= $navLink($link['label'], $link['url']) ?>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="rh-nav-subgroup rh-nav-subgroup--level2">
                                <button
                                    type="button"
                                    class="nav-link rh-accordion-toggle rh-nav-parent-toggle d-flex align-items-center justify-content-between w-100 border-0 bg-transparent text-start ps-2"
                                    data-nav-accordion-target="toggle"
                                    data-nav-accordion-prefix="/games/margins"
                                    data-action="click->nav-accordion#toggle"
                                    aria-controls="games-margins-panel"
                                    aria-expanded="false">
                                    <span>Margins</span>
                                    <i class="bi bi-caret-down-fill nav-accordion-caret" aria-hidden="true"></i>
                                </button>
                                <div class="rh-nav-panel d-none ps-3 pt-2 pb-1" data-nav-accordion-target="panel" id="games-margins-panel" hidden>
                                    <div class="rh-nav-submenu-links d-flex flex-column gap-2">
                                        <div class="rh-nav-subgroup rh-nav-subgroup--level3">
                                            <button
                                                type="button"
                                                class="nav-link rh-accordion-toggle rh-nav-parent-toggle d-flex align-items-center justify-content-between w-100 border-0 bg-transparent text-start ps-2"
                                                data-nav-accordion-target="toggle"
                                                data-nav-accordion-prefix="/games/margins?result=W"
                                                data-action="click->nav-accordion#toggle"
                                                aria-controls="games-margins-winning-panel"
                                                aria-expanded="false">
                                                <span>Winning</span>
                                                <i class="bi bi-caret-down-fill nav-accordion-caret" aria-hidden="true"></i>
                                            </button>
                                            <div class="rh-nav-panel d-none ps-3 pt-2 pb-1" data-nav-accordion-target="panel" id="games-margins-winning-panel" hidden>
                                                <div class="rh-nav-submenu-links d-flex flex-column gap-1">
                                                    <?php foreach ($marginsWinningLinks as $link) : ?>
                                                        <?= $navLink($link['label'], $link['url']) ?>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="rh-nav-subgroup rh-nav-subgroup--level3">
                                            <button
                                                type="button"
                                                class="nav-link rh-accordion-toggle rh-nav-parent-toggle d-flex align-items-center justify-content-between w-100 border-0 bg-transparent text-start ps-2"
                                                data-nav-accordion-target="toggle"
                                                data-nav-accordion-prefix="/games/margins?result=L"
                                                data-action="click->nav-accordion#toggle"
                                                aria-controls="games-margins-losing-panel"
                                                aria-expanded="false">
                                                <span>Losing</span>
                                                <i class="bi bi-caret-down-fill nav-accordion-caret" aria-hidden="true"></i>
                                            </button>
                                            <div class="rh-nav-panel d-none ps-3 pt-2 pb-1" data-nav-accordion-target="panel" id="games-margins-losing-panel" hidden>
                                                <div class="rh-nav-submenu-links d-flex flex-column gap-1">
                                                    <?php foreach ($marginsLosingLinks as $link) : ?>
                                                        <?= $navLink($link['label'], $link['url']) ?>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                                <?= $navLink('Series History', '/games/series-history') ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </li>
                <?php endif; ?>

                <li class="nav-item ms-auto">
                    <div class="rh-theme-toggle"></div>
                </li>
            </ul>
        </div>
    </div>
</nav>
