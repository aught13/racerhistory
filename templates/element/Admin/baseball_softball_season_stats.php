<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\TeamSeason $teamSeason
 * @var object|null $teamStats
 * @var object|null $opponentStats
 */
$teamName = (string)($teamSeason->team->team_nickname ?? $teamSeason->team->team_name ?? 'Team');
$hasStats = $teamStats !== null || $opponentStats !== null;
$canUpdateTeamSeasons = $this->Rbac->can('TeamSeasons', 'update');
?>
<section class="card mt-4 baseball-softball-season-stats">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h2 class="h5 mb-0">Baseball/Softball Season Totals</h2>
        <?php if ($canUpdateTeamSeasons) : ?>
            <a class="btn btn-sm <?= $hasStats ? 'btn-secondary' : 'btn-outline-secondary' ?>" href="<?= $this->Url->build([
                'prefix' => 'Admin',
                'controller' => 'BaseballSoftballSeasonStats',
                'action' => 'edit',
                $teamSeason->id,
            ]) ?>">
                <?= $hasStats ? 'Edit' : 'Add' ?> Season Totals
            </a>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <?= $this->element('BaseballSoftball/stats_tables', [
            'teamStats' => $teamStats ?? null,
            'opponentStats' => $opponentStats ?? null,
            'teamLabel' => $teamName,
            'opponentLabel' => 'Opponents',
        ]) ?>
    </div>
</section>
