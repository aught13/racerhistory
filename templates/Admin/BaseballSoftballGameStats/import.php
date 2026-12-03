<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Game $game
 * @var object|array<string,mixed> $teamStats
 * @var object|array<string,mixed> $opponentStats
 * @var array<string,array<string,array{label:string,help:string,type?:string}>> $inputGroups
 * @var array<string,mixed> $gameResults
 * @var array<int,string> $warnings
 * @var string $sourceUrl
 * @var string $sourceType
 * @var array<string,mixed> $postedData
 */
$teamName = (string)($game->team_season->team->team_nickname ?? $game->team_season->team->team_name ?? 'Team');
$opponentName = (string)($game->opponent?->getMascotDisplayName() ?? 'Opponent');
$gameResults = $gameResults ?? [];
$warnings = $warnings ?? [];
$sourceUrl = $sourceUrl ?? '';
$sourceType = $sourceType ?? '';
$postedData = $postedData ?? [];
$gameResultsSelected = (array)($postedData['game_results_selected'] ?? $gameResultsSelected ?? []);
$gameResultsValues = (array)($postedData['game_results'] ?? $gameResults);
$hasPreview = in_array($sourceType, ['csv', 'url'], true);
$applyTotalsChecked = isset($postedData['intent']) && $postedData['intent'] === 'save'
    ? !empty($postedData['apply_to_season_totals'])
    : !empty($applyToSeasonTotals);
$gameResultHelp = static function (string $field): string {
    if ($field === 'attendance') {
        return 'Enter the reported attendance number.';
    }
    if (str_starts_with($field, 'official_')) {
        return 'Enter the name of the official listed on the box score.';
    }

    return 'Enter the runs scored in this inning. Use X when the half-inning was not played; do not enter zero.';
};
?>
<?php $this->assign('title', 'Import Baseball/Softball Box Score'); ?>
<div class="container-fluid">
    <div class="mb-3">
        <h1 class="h3 mb-1">Import Box Score</h1>
        <p class="text-muted mb-0">
            <?= h($teamName) ?> vs <?= h($opponentName) ?>
            · <?= h($game->game_date?->format('M j, Y') ?? '') ?>
        </p>
    </div>

    <section class="card mb-4">
        <div class="card-header">
            <h2 class="h5 mb-0">Choose an import source</h2>
        </div>
        <div class="card-body">
            <?= $this->Form->create(null, ['type' => 'file', 'data-turbo' => 'false']) ?>
                <?= $this->Form->hidden('intent', ['value' => 'preview']) ?>
                <?= $this->Form->control('source_url', [
                    'type' => 'url',
                    'label' => 'goracers.com box-score URL',
                    'value' => $sourceUrl,
                    'class' => 'form-control',
                    'placeholder' => 'https://goracers.com/...',
                ]) ?>
                <div class="form-text mb-3">
                    Paste the public NCAA LiveStats box-score URL on goracers.com.
                </div>

                <?= $this->Form->control('csv_file', [
                    'type' => 'file',
                    'label' => 'CSV box score',
                    'class' => 'form-control',
                    'accept' => '.csv,text/csv',
                ]) ?>
                <div class="form-text mb-3">
                    Upload a completed totals CSV. Use one source at a time; inning rows may use X for an unplayed half-inning.
                </div>

                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <button type="submit" class="btn btn-primary">
                        Preview Import
                    </button>
                    <a class="btn btn-outline-secondary" href="<?= $this->Url->build([
                        'prefix' => 'Admin',
                        'controller' => 'BaseballSoftballGameStats',
                        'action' => 'csvTemplate',
                        $game->id,
                    ]) ?>">
                        Download CSV Template
                    </a>
                    <a class="btn btn-link" href="<?= $this->Url->build([
                        'prefix' => 'Admin',
                        'controller' => 'Games',
                        'action' => 'view',
                        $game->id,
                    ]) ?>">Cancel</a>
                </div>
                <details class="mt-3">
                    <summary>CSV column guide</summary>
                    <p class="mt-2 mb-2">
                        Use one totals row for each side, one period row for each side and inning, and game rows for attendance or officials.
                        Enter X for an unplayed half-inning; do not enter zero for an X.
                    </p>
                    <dl class="row mb-0">
                        <dt class="col-sm-2">row_type</dt>
                        <dd class="col-sm-10">Enter totals, period, or game to identify the row.</dd>
                        <dt class="col-sm-2">side</dt>
                        <dd class="col-sm-10">Enter team, opponent, or game to identify whose value is on the row.</dd>
                        <dt class="col-sm-2">period</dt>
                        <dd class="col-sm-10">Enter the inning number, or OT for an extra inning.</dd>
                        <dt class="col-sm-2">score</dt>
                        <dd class="col-sm-10">Enter runs scored in that inning, or X when the half-inning was not played.</dd>
                        <dt class="col-sm-2">field / value</dt>
                        <dd class="col-sm-10">For game rows, enter attendance or official_1 through official_4 and its value.</dd>
                        <?php foreach ($inputGroups as $groupName => $fields) : ?>
                            <?php foreach ($fields as $field => $fieldConfig) : ?>
                                <?php
                                $csvField = match ($field) {
                                    'IP_OUTS' => 'IP',
                                    'B2' => '2B',
                                    'B3' => '3B',
                                    default => $field,
                                };
    ?>
                                <dt class="col-sm-2"><?= h($csvField) ?> <span class="text-muted">(<?= h($groupName) ?>)</span></dt>
                                <dd class="col-sm-10"><?= h($fieldConfig['help']) ?></dd>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    </dl>
                </details>
            <?= $this->Form->end() ?>
        </div>
    </section>

    <?php if ($hasPreview) : ?>
        <?php if ($warnings !== []) : ?>
            <div class="alert alert-warning">
                <strong>Review these items before saving:</strong>
                <ul class="mb-0">
                    <?php foreach ($warnings as $warning) : ?>
                        <li><?= h($warning) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?= $this->Form->create(null, ['data-turbo' => 'false']) ?>
            <?= $this->Form->hidden('intent', ['value' => 'save']) ?>
            <?= $this->Form->hidden('source_type', ['value' => $sourceType]) ?>
            <?= $this->element('Admin/baseball_softball_stats_fields', [
                'inputGroups' => $inputGroups,
                'teamStats' => $teamStats,
                'opponentStats' => $opponentStats,
                'postedData' => [],
                'teamLabel' => $teamName,
                'opponentLabel' => $opponentName,
            ]) ?>

            <?php if ($gameResultsValues !== []) : ?>
                <section class="card mt-3">
                    <div class="card-header">
                        <h2 class="h5 mb-0">Game details from the source</h2>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <?php foreach ($gameResultsValues as $field => $value) : ?>
                                <?php
                                $field = (string)$field;
                                $isAttendance = $field === 'attendance';
                                $fieldLabel = match (true) {
                                    $isAttendance => 'Attendance',
                                    str_starts_with($field, 'official_') => 'Official ' . substr($field, 9),
                                    preg_match('/^period_(\d+)_(team|opponent)$/', $field, $matches) === 1 =>
                                        'Inning ' . $matches[1] . ' - ' . ucfirst($matches[2]),
                                    preg_match('/^overtime_(\d+)_(team|opponent)$/', $field, $matches) === 1 =>
                                        'Extra inning ' . $matches[1] . ' - ' . ucfirst($matches[2]),
                                    default => $field,
                                };
                                $isScore = str_starts_with($field, 'period_')
                                    || str_starts_with($field, 'overtime_');
                                $inputType = $isAttendance || $isScore ? 'number' : 'text';
    if ($isScore && strtoupper((string)$value) === 'X') {
        $inputType = 'text';
    }
    ?>
                                <div class="col-12 col-md-6 col-xl-4">
                                    <?= $this->Form->control('game_results.' . $field, [
                                        'label' => $fieldLabel,
                                        'type' => $inputType,
                                        'min' => 0,
                                        'step' => 1,
                                        'value' => $value,
                                        'class' => 'form-control',
                                    ]) ?>
                                    <div class="form-text"><?= h($gameResultHelp($field)) ?></div>
                                    <?= $this->Form->control('game_results_selected.' . $field, [
                                        'type' => 'checkbox',
                                        'label' => 'Import this value',
                                        'checked' => array_key_exists($field, $gameResultsSelected)
                                            ? (bool)$gameResultsSelected[$field]
                                            : true,
                                        'class' => 'form-check-input mt-2',
                                    ]) ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </section>
            <?php endif; ?>

            <div class="form-check mt-3">
                <?= $this->Form->control('apply_to_season_totals', [
                    'type' => 'checkbox',
                    'label' => 'Apply this game to cumulative season totals',
                    'checked' => $applyTotalsChecked,
                    'class' => 'form-check-input',
                ]) ?>
                <div class="form-text">
                    Select only if this game is not already included in the season totals.
                    Re-saving an applied game replaces its contribution; clearing the option removes it.
                </div>
            </div>

            <div class="d-flex justify-content-end gap-2 mt-4">
                <a class="btn btn-secondary" href="<?= $this->Url->build([
                    'prefix' => 'Admin',
                    'controller' => 'Games',
                    'action' => 'view',
                    $game->id,
                ]) ?>">Cancel</a>
                <button type="submit" class="btn btn-success">Save Imported Totals</button>
            </div>
        <?= $this->Form->end() ?>
    <?php endif; ?>
</div>
