<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Game $game
 * @var object $teamStats
 * @var object $opponentStats
 * @var bool $applyToSeasonTotals
 * @var array<string,array<string,array{label:string,help:string,type?:string}>> $inputGroups
 * @var array<string,mixed> $postedData
 */
$teamName = (string)($game->team_season->team->team_nickname ?? $game->team_season->team->team_name ?? 'Team');
$opponentName = (string)($game->opponent?->getMascotDisplayName() ?? 'Opponent');
?>
<?php $this->assign('title', 'Edit Baseball/Softball Game Totals'); ?>
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1 class="h3 mb-1">Game Totals</h1>
            <p class="text-muted mb-0">
                <?= h($teamName) ?> vs <?= h($opponentName) ?>
                · <?= h($game->game_date?->format('M j, Y') ?? '') ?>
            </p>
        </div>
        <a class="btn btn-outline-success" href="<?= $this->Url->build([
            'prefix' => 'Admin',
            'controller' => 'BaseballSoftballGameStats',
            'action' => 'import',
            $game->id,
        ]) ?>">
            <i class="bi bi-file-earmark-arrow-up"></i> Import Box Score
        </a>
    </div>

    <?= $this->Form->create(null, ['data-turbo' => 'false']) ?>
        <?= $this->element('Admin/baseball_softball_stats_fields', [
            'inputGroups' => $inputGroups,
            'teamStats' => $teamStats,
            'opponentStats' => $opponentStats,
            'postedData' => $postedData ?? [],
            'teamLabel' => $teamName,
            'opponentLabel' => $opponentName,
        ]) ?>

        <div class="form-check mt-3">
            <?= $this->Form->control('apply_to_season_totals', [
                'type' => 'checkbox',
                'label' => 'Apply this game to cumulative season totals',
                'checked' => $applyToSeasonTotals,
                'class' => 'form-check-input',
            ]) ?>
            <div class="form-text">
                Select this only if the game is not already included in the season totals.
                Re-saving an applied game replaces its contribution; clearing the option removes that contribution.
            </div>
        </div>

        <div class="d-flex justify-content-end gap-2 mt-4">
            <a class="btn btn-secondary" href="<?= $this->Url->build([
                'prefix' => 'Admin',
                'controller' => 'Games',
                'action' => 'view',
                $game->id,
            ]) ?>">Cancel</a>
            <button type="submit" class="btn btn-primary">Save Totals</button>
        </div>
    <?= $this->Form->end() ?>
</div>
