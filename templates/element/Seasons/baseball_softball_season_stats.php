<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\TeamSeason $teamSeason
 * @var object|null $teamStats
 * @var object|null $opponentStats
 */
$teamName = (string)($teamSeason->team->team_nickname ?? $teamSeason->team->team_name ?? 'Team');
?>
<div class="baseball-softball-season-stats">
    <?= $this->element('BaseballSoftball/stats_tables', [
        'teamStats' => $teamStats ?? null,
        'opponentStats' => $opponentStats ?? null,
        'teamLabel' => $teamName,
        'opponentLabel' => 'Opponents',
    ]) ?>
</div>
