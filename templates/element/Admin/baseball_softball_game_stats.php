<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Game $game
 * @var object|null $teamTeamStats
 * @var object|null $opponentTeamStats
 */
$teamName = (string)($game->team_season->team->team_nickname ?? $game->team_season->team->team_name ?? 'Team');
$opponentName = (string)($game->opponent?->getMascotDisplayName() ?? 'Opponent');
$hasStats = $teamTeamStats !== null || $opponentTeamStats !== null;
$canUpdateGames = $this->Rbac->can('Games', 'update');
?>
<section class="row mt-4 baseball-softball-game-stats">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="h4 mb-0">Baseball/Softball Game Totals</h2>
            <?php if ($canUpdateGames) : ?>
                <div class="btn-group">
                    <a class="btn btn-sm <?= $hasStats ? 'btn-info' : 'btn-outline-info' ?>" href="<?= $this->Url->build([
                        'prefix' => 'Admin',
                        'controller' => 'BaseballSoftballGameStats',
                        'action' => 'edit',
                        $game->id,
                    ]) ?>">
                        <?= $hasStats ? 'Edit' : 'Add' ?> Game Totals
                    </a>
                    <a class="btn btn-sm btn-outline-success" href="<?= $this->Url->build([
                        'prefix' => 'Admin',
                        'controller' => 'BaseballSoftballGameStats',
                        'action' => 'import',
                        $game->id,
                    ]) ?>">Import Box Score</a>
                </div>
            <?php endif; ?>
        </div>

        <?= $this->element('BaseballSoftball/stats_tables', [
            'teamStats' => $teamTeamStats ?? null,
            'opponentStats' => $opponentTeamStats ?? null,
            'teamLabel' => $teamName,
            'opponentLabel' => $opponentName,
        ]) ?>
    </div>
</section>
