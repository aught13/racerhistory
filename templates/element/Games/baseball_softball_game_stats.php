<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Game $game
 * @var object|null $teamTeamStats
 * @var object|null $opponentTeamStats
 */
$teamName = (string)($game->team_season->team->team_nickname ?? $game->team_season->team->team_name ?? 'Team');
$opponentName = (string)($game->opponent?->getMascotDisplayName() ?? 'Opponent');
?>
<section class="game-section baseball-softball-game-stats">
    <h2 class="h5 mb-3">Team and Opponent Totals</h2>
    <?= $this->element('BaseballSoftball/stats_tables', [
        'teamStats' => $teamTeamStats ?? null,
        'opponentStats' => $opponentTeamStats ?? null,
        'teamLabel' => $teamName,
        'opponentLabel' => $opponentName,
    ]) ?>
</section>
