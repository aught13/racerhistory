<?php
declare(strict_types=1);

use App\Service\SocialImageService;

/**
 * @var \App\Model\Entity\Game $game
 * @var array<string,mixed> $eav
 * @var array $teamBoxStats
 * @var array $opponentBoxStats
 * @var array $teamPeriodStats
 * @var array $opponentPeriodStats
 * @var \Cake\Collection\CollectionInterface|null $playerStats
 * @var \Cake\Collection\CollectionInterface|null $opponentPlayerStats
 * @var object|null $teamTeamStats
 * @var object|null $opponentTeamStats
 * @var bool $hasPeriodStats
 * @var array<string,string> $fieldLabels
 * @var string|null $statsElement
 * @var \Cake\Collection\CollectionInterface|array<\App\Model\Entity\Image> $images
 * @var array<int,\App\Model\Entity\BlogPost> $blogPosts
 * @var array<int,\App\Model\Entity\BlogPost> $gamePreviewPosts
 * @var array<int,\App\Model\Entity\BlogPost> $gameRecapPosts
 * @var array<string,mixed>|null $seriesRecord
 * @var bool $hasGameResult
 * @var \App\View\AppView $this
 * @var array $match
 */

$teamName = $game->team_season->team->getDisplayName();
$teamNickname = $game->team_season->team->team_nickname ?? $teamName;
$opponentName = $game->opponent?->getAbbreviatedDisplayName() ?? 'Opponent';
$opponentOfficialName = $game->opponent?->opponent_name ?: $opponentName;
$gameDate = $game->game_date?->format('M j, Y') ?? '';
$fullDate = $game->game_date?->format('l, F j, Y') ?? '';
$seasonStart = $game->team_season->season->start ?? '';
$seasonEnd = $game->team_season->season->end ?? '';
$seasonLabel = $seasonStart && $seasonEnd
    ? sprintf('%s-%s', $seasonStart, substr((string)$seasonEnd, -2))
    : trim((string)$seasonStart . '-' . (string)$seasonEnd, '-');
$resultFlag = $game->result_flag ?? null;
$sportName = $game->team_season->team->sport_name ?? $game->team_season->team->sport->sport_name ?? 'Sport';

$periods = (int)($game->periods ?? 0);
if ($periods < 1) {
    $periods = max(1, (int)($defaultPeriodCount ?? 2));
}
$otPeriods = max(0, (int)($game->ot ?? 0));
foreach ($eav as $key => $value) {
    if (preg_match('/^period_(\d+)_team$/', (string)$key, $match)) {
        $periods = max($periods, (int)$match[1]);
    }
    if (preg_match('/^overtime_(\d+)_team$/', (string)$key, $match)) {
        $otPeriods = max($otPeriods, (int)$match[1]);
    }
}

$periodLabels = [];
for ($i = 1; $i <= $periods; $i++) {
    $periodLabels[] = (string)$i;
}
for ($i = 1; $i <= $otPeriods; $i++) {
    $periodLabels[] = $otPeriods > 1 ? 'OT' . $i : 'OT';
}

$officials = array_filter([
    $eav['official_1'] ?? null,
    $eav['official_2'] ?? null,
    $eav['official_3'] ?? null,
]);

$gameTimeDisplay = '';
if (!empty($game->game_time)) {
    if ($game->game_time instanceof DateTimeInterface) {
        $gameTimeDisplay = $game->game_time->format('g:i A');
    } else {
        try {
            $timeObj = new DateTime($game->game_time);
            $gameTimeDisplay = $timeObj->format('g:i A');
        } catch (Throwable $e) {
            $gameTimeDisplay = (string)$game->game_time;
        }
    }
}

$this->assign('title', sprintf('%s vs %s', $teamNickname, $opponentName));
$this->assign('socialTitle', sprintf('%s vs %s', $teamNickname, $opponentName));
$teamScore = trim((string)($game->pts_mur ?? ''));
$opponentScore = trim((string)($game->pts_opp ?? ''));
$socialScoreSummary = sprintf('%s vs %s', $teamNickname, $opponentName);
if ($teamScore !== '' && $opponentScore !== '') {
    $socialScoreSummary = sprintf('%s %s, %s %s', $teamNickname, $teamScore, $opponentName, $opponentScore);
}
$this->assign(
    'socialDescription',
    sprintf('%s at %s on RacerHistory.', $socialScoreSummary, $gameDate ?: 'the date listed'),
);
if (!empty($images)) {
    $gameSocialImageCandidates = [];
    foreach ($images as $gameImage) {
        if (!isset($gameImage->id) || (int)$gameImage->id <= 0) {
            continue;
        }

        $gameImageUrl = $this->ImageServe->url((int)$gameImage->id, []);
        if ($gameImageUrl !== '') {
            $gameSocialImageCandidates[] = $gameImageUrl;
        }
    }
    if (!empty($gameSocialImageCandidates)) {
        $filteredCandidates = SocialImageService::filterCandidates($gameSocialImageCandidates);
        if (!empty($filteredCandidates)) {
            $this->assign('socialImageUrl', $this->Url->build($filteredCandidates[0], ['fullBase' => true]));
        }
    }
}

$this->start('css'); ?>
<?php $this->end(); ?>

<div class="container py-4 game-view" data-game-view data-controller="game-view" data-action="turbo:before-cache@document->game-view#beforeCache">
    <nav aria-label="breadcrumb" class="mb-3">
        <ol class="breadcrumb">
            <li class="breadcrumb-item">
                <a href="<?= $this->PublicScope->url(['controller' => 'Games', 'action' => 'index']) ?>">Games</a>
            </li>
            <?php if (!empty($game->team_season->id)) : ?>
                <li class="breadcrumb-item">
                    <a href="<?= $this->PublicScope->url(['controller' => 'Seasons', 'action' => 'view', $game->team_season->id]) ?>">
                        <?= h($seasonLabel ?: $sportName) ?> Season
                    </a>
                </li>
            <?php endif; ?>
            <li class="breadcrumb-item active" aria-current="page">
                <?= h($gameDate) ?>
            </li>
        </ol>
    </nav>

    <div class="game-hero card shadow-sm mb-4">
        <div class="card-body">
            <?php if (!$hasGameResult && !empty($game->team_season->id)) : ?>
                <div class="mb-3">
                    <a href="<?= $this->PublicScope->url(['controller' => 'Seasons', 'action' => 'view', $game->team_season->id]) ?>"
                        class="btn btn-outline-secondary btn-sm">
                        <i class="bi bi-arrow-left"></i> Back to <?= h($seasonLabel ?: $sportName) ?> Season
                    </a>
                </div>
            <?php elseif (isset($previousGame) || isset($nextGame)) : ?>
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <?php if (isset($previousGame)) : ?>
                        <a href="<?= $this->PublicScope->url(['controller' => 'Games', 'action' => 'view', $previousGame->id]) ?>"
                            class="btn btn-outline-secondary btn-sm" title="Previous Game: <?= h($previousGame->opponent?->getDisplayName() ?? 'Opponent') ?>">
                            <i class="bi bi-chevron-left"></i> <?= h($previousGame->game_date?->format('M j, Y') ?? '') ?>
                        </a>
                    <?php else : ?>
                        <span></span>
                    <?php endif; ?>

                    <?php if (isset($nextGame)) : ?>
                        <a href="<?= $this->PublicScope->url(['controller' => 'Games', 'action' => 'view', $nextGame->id]) ?>"
                            class="btn btn-outline-secondary btn-sm" title="Next Game: <?= h($nextGame->opponent?->getDisplayName() ?? 'Opponent') ?>">
                            <?= h($nextGame->game_date?->format('M j, Y') ?? '') ?> <i class="bi bi-chevron-right"></i>
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <div class="row align-items-center g-3">
                <div class="col-lg-5 text-center text-lg-start">
                    <div class="game-scoreline">
                        <h1 class="display-6 mb-0"><?= h($teamNickname) ?></h1>
                        <p class="text-muted mb-2"><?= h($teamName) ?></p>
                    </div>
                </div>
                <div class="col-lg-2 text-center">
                    <div class="game-score-badge">
                        <span class="game-score-value"><?= h($game->pts_mur ?? '-') ?></span>
                        <span class="game-score-divider">-</span>
                        <span class="game-score-value"><?= h($game->pts_opp ?? '-') ?></span>
                        <?php if (!empty($resultFlag)) : ?>
                            <span class="badge bg-<?= $resultFlag === 'W' ? 'success' : ($resultFlag === 'L' ? 'danger' : 'secondary') ?> game-result-badge">
                                <?= h($resultFlag) ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="col-lg-5 text-center text-lg-end">
                    <div class="game-scoreline">
                        <h1 class="display-6 mb-0"><?= h($opponentName) ?></h1>
                        <p class="text-muted mb-2"><?= h($opponentOfficialName) ?></p>
                    </div>
                </div>
            </div>

            <div class="row mt-4 g-3">
                <div class="col-lg-7">
                    <div class="game-meta-grid">
                        <div class="game-meta-item">
                            <span class="game-meta-label">Date</span>
                            <span class="game-meta-value"><?= h($fullDate) ?></span>
                        </div>
                        <div class="game-meta-item">
                            <span class="game-meta-label">Location</span>
                            <span class="game-meta-value"><?= h(trim((string)($game->place_city ?? ''))) ?><?= !empty($game->place_state) ? ', ' . h($game->place_state) : '' ?></span>
                            <?php if (!empty($game->site_name)) : ?>
                                <span class="game-meta-subtext"><?= h($game->site_name) ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($game->game_type->type_name)) : ?>
                            <div class="game-meta-item">
                                <span class="game-meta-label">Type</span>
                                <span class="game-meta-value">
                                    <span class="badge bg-info game-type-badge"><?= h($game->game_type->type_name) ?></span>
                                </span>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($gameTimeDisplay)) : ?>
                            <div class="game-meta-item">
                                <span class="game-meta-label">Tipoff</span>
                                <span class="game-meta-value"><?= h($gameTimeDisplay) ?></span>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($game->attendance)) : ?>
                            <div class="game-meta-item">
                                <span class="game-meta-label">Attendance</span>
                                <span class="game-meta-value"><?= h($game->attendance) ?></span>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($game->game_duration)) : ?>
                            <div class="game-meta-item">
                                <span class="game-meta-label">Duration</span>
                                <span class="game-meta-value"><?= h($game->game_duration) ?></span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="col-lg-5">
                    <div class="game-line-score">
                        <?php if ($hasGameResult) : ?>
                            <div class="table-responsive">
                                <table class="table table-sm mb-0">
                                <thead>
                                    <tr>
                                        <th scope="col"></th>
                                        <?php foreach ($periodLabels as $label) : ?>
                                            <th scope="col" class="text-center"><?= h($label) ?></th>
                                        <?php endforeach; ?>
                                        <th scope="col" class="text-center">F</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <th scope="row" class="text-nowrap"><?= h($teamNickname) ?></th>
                                        <?php for ($i = 1; $i <= $periods; $i++) : ?>
                                            <td class="text-center"><?= h($eav['period_' . $i . '_team'] ?? '') ?></td>
                                        <?php endfor; ?>
                                        <?php for ($i = 1; $i <= $otPeriods; $i++) : ?>
                                            <td class="text-center"><?= h($eav['overtime_' . $i . '_team'] ?? '') ?></td>
                                        <?php endfor; ?>
                                        <td class="text-center fw-bold"><?= h($game->pts_mur ?? '') ?></td>
                                    </tr>
                                    <tr>
                                        <th scope="row" class="text-nowrap"><?= h($game->opponent?->getMascotDisplayName() ?? 'Opponent') ?></th>
                                        <?php for ($i = 1; $i <= $periods; $i++) : ?>
                                            <td class="text-center"><?= h($eav['period_' . $i . '_opponent'] ?? '') ?></td>
                                        <?php endfor; ?>
                                        <?php for ($i = 1; $i <= $otPeriods; $i++) : ?>
                                            <td class="text-center"><?= h($eav['overtime_' . $i . '_opponent'] ?? '') ?></td>
                                        <?php endfor; ?>
                                        <td class="text-center fw-bold"><?= h($game->pts_opp ?? '') ?></td>
                                    </tr>
                                </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($officials)) : ?>
                            <div class="game-officials mt-2">
                                <span class="game-meta-label">Officials</span>
                                <span class="game-meta-value"><?= h(implode(', ', $officials)) ?></span>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($game->notes)) : ?>
                            <p class="text-muted small mt-2 mb-0"><?= h($game->notes) ?></p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-12">
            <?php if ($seriesRecord !== null) : ?>
                <div class="accordion game-section mb-4" id="game-series-history">
                    <div class="accordion-item">
                        <h2 class="accordion-header" id="game-series-history-heading">
                            <button
                                class="accordion-button<?= $hasGameResult ? ' collapsed' : '' ?>"
                                type="button"
                                data-bs-toggle="collapse"
                                data-bs-target="#game-series-history-collapse"
                                aria-expanded="<?= $hasGameResult ? 'false' : 'true' ?>"
                                aria-controls="game-series-history-collapse"
                            >
                                Series History vs <?= h($opponentName) ?>
                            </button>
                        </h2>
                        <div
                            id="game-series-history-collapse"
                            class="accordion-collapse collapse<?= $hasGameResult ? '' : ' show' ?>"
                            aria-labelledby="game-series-history-heading"
                        >
                            <div class="accordion-body">
                                <?= $this->element('Games/series_summary', ['record' => $seriesRecord]) ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!empty($gamePreviewPosts)) : ?>
                <section class="card shadow-sm game-section" id="game-preview">
                    <div class="card-header">
                        <h2 class="h5 mb-0">Game Preview</h2>
                    </div>
                    <div class="card-body" data-game-blog>
                        <?= $this->element('blog/list_items', ['paginatedPosts' => $gamePreviewPosts]) ?>
                    </div>
                </section>
            <?php endif; ?>

            <?php if (!empty($gameRecapPosts)) : ?>
                <section class="card shadow-sm game-section" id="game-recap">
                    <div class="card-header">
                        <h2 class="h5 mb-0">Game Recap</h2>
                    </div>
                    <div class="card-body" data-game-blog>
                        <?= $this->element('blog/list_items', ['paginatedPosts' => $gameRecapPosts]) ?>
                    </div>
                </section>
            <?php endif; ?>

            <section class="card shadow-sm game-section">
                <div class="card-header">
                    <h2 class="h5 mb-0">Box Score</h2>
                </div>
                <div class="card-body">
                    <?php if ($hasGameResult) : ?>
                        <turbo-frame id="game-stats-frame" src="<?= $this->PublicScope->url(['action' => 'stats', $game->id]) ?>" data-turbo-cache="false">
                            <p class="text-muted mb-0">Loading game stats...</p>
                        </turbo-frame>
                    <?php else : ?>
                        <p class="text-muted mb-0">Box score will be available after the game.</p>
                    <?php endif; ?>
                </div>
            </section>

            <?php if (!empty($images)) : ?>
                <section class="card shadow-sm game-section" id="game-images">
                    <div class="card-header">
                        <h2 class="h5 mb-0">Game Photos</h2>
                    </div>
                    <div class="card-body">
                        <div class="game-photos-grid" data-game-image-gallery>
                            <?php foreach ($images as $image) : ?>
                                <div class="game-photo-thumb">
                                    <?php
                                    $photoUrl = $this->ImageServe->urlForImage($image);
                                    $imgContent = $this->ImageServe->picture(
                                        $image,
                                        [],
                                        [
                                            'alt' => (string)$image->filename,
                                            'class' => 'game-photo-thumb-img',
                                        ],
                                    );
                                    ?>
                                    <a
                                        class="game-photo-thumb-link d-block w-100 h-100"
                                        href="<?= h($photoUrl) ?>"
                                        data-bs-toggle="modal"
                                        data-bs-target="#gameImageModal"
                                        data-image-url="<?= h($photoUrl) ?>"
                                        data-image-filename="<?= h((string)$image->filename) ?>"
                                        data-photo-credit="<?= h((string)($image->photo_credit ?? '')) ?>"
                                        aria-label="<?= h('View photo: ' . (string)$image->filename) ?>"
                                    >
                                        <?= $this->element('image_with_credit', [
                                            'image' => $image,
                                            'imgContent' => $imgContent,
                                            'wrapperClass' => 'position-relative w-100 h-100',
                                        ]) ?>
                                    </a>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </section>

                <div class="modal fade image-gallery-modal game-image-modal" id="gameImageModal" tabindex="-1" aria-labelledby="gameImageModalLabel" aria-hidden="true" data-game-image-modal data-game-view-target="imageModal">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">
                            <div class="modal-header border-0">
                                <h2 class="visually-hidden" id="gameImageModalLabel">Game photo</h2>
                                <button type="button" class="btn-close btn-close-white" aria-label="Close" data-bs-dismiss="modal" data-game-view-target="imageModalDismiss"></button>
                            </div>
                            <div class="modal-body">
                                <picture class="image-gallery-modal-picture">
                                    <source type="image/webp" data-modal-image-webp>
                                    <img alt="" data-modal-image data-modal-image-fallback class="image-gallery-modal-image">
                                </picture>
                                <div data-modal-photo-credit class="image-gallery-modal-credit position-absolute bottom-0 end-0 p-2 m-3 rounded text-white d-none"></div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!empty($blogPosts)) : ?>
                <section class="card shadow-sm game-section" id="game-stories">
                    <div class="card-header">
                        <h2 class="h5 mb-0">Game Stories</h2>
                    </div>
                    <div class="card-body" data-game-blog>
                        <?= $this->element('blog/list_items', ['paginatedPosts' => $blogPosts]) ?>
                    </div>
                </section>
            <?php endif; ?>
        </div>
    </div>
</div>
