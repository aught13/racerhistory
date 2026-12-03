<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\TeamSeason $teamSeason
 * @var object $teamStats
 * @var object $opponentStats
 * @var array<string,array<string,array{label:string,help:string,type?:string}>> $inputGroups
 * @var array<string,mixed> $postedData
 */
$teamName = (string)($teamSeason->team->team_nickname ?? $teamSeason->team->team_name ?? 'Team');
$seasonName = (string)($teamSeason->season->end ?? '');
?>
<?php $this->assign('title', 'Edit Baseball/Softball Season Totals'); ?>
<div class="container-fluid">
    <div class="mb-3">
        <h1 class="h3 mb-1">Season Team Totals</h1>
        <p class="text-muted mb-0"><?= h($teamName) ?> <?= h($seasonName) ?></p>
    </div>

    <?= $this->Form->create(null, ['data-turbo' => 'false']) ?>
        <?= $this->element('Admin/baseball_softball_stats_fields', [
            'inputGroups' => $inputGroups,
            'teamStats' => $teamStats,
            'opponentStats' => $opponentStats,
            'postedData' => $postedData ?? [],
            'teamLabel' => $teamName,
            'opponentLabel' => 'Opponents',
        ]) ?>

        <div class="alert alert-info mt-3 mb-0">
            Season values may include manually maintained totals that are not available in individual game box scores.
        </div>
        <div class="d-flex justify-content-end gap-2 mt-4">
            <a class="btn btn-secondary" href="<?= $this->Url->build([
                'prefix' => 'Admin',
                'controller' => 'TeamSeasons',
                'action' => 'view',
                $teamSeason->id,
            ]) ?>">Cancel</a>
            <button type="submit" class="btn btn-primary">Save Season Totals</button>
        </div>
    <?= $this->Form->end() ?>
</div>
