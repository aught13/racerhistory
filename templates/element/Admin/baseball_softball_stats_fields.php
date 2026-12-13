<?php
/**
 * @var \App\View\AppView $this
 * @var array<string,array<string,array{label:string,help:string,type?:string}>> $inputGroups
 * @var object|array<string,mixed>|null $teamStats
 * @var object|array<string,mixed>|null $opponentStats
 * @var array<string,mixed> $postedData
 * @var string $teamLabel
 * @var string $opponentLabel
 */
use Cake\Datasource\EntityInterface;

$postedData = $postedData ?? [];
$readValue = static function (object|array|null $stats, string $field): mixed {
    if (is_array($stats)) {
        return $stats[$field] ?? null;
    }

    if ($stats instanceof EntityInterface) {
        return $stats->get($field);
    }

    return $stats?->$field ?? null;
};
$sides = [
    'team' => ['label' => $teamLabel ?? 'Team', 'stats' => $teamStats ?? null],
    'opponent' => ['label' => $opponentLabel ?? 'Opponent', 'stats' => $opponentStats ?? null],
];
?>
<div class="row g-3">
    <?php foreach ($sides as $side => $sideData) : ?>
        <div class="col-12">
            <section class="card">
                <div class="card-header">
                    <h2 class="h5 mb-0"><?= h($sideData['label']) ?> totals</h2>
                </div>
                <div class="card-body">
                    <?php foreach ($inputGroups as $groupName => $fields) : ?>
                        <fieldset class="mb-4">
                            <legend class="h6 text-capitalize"><?= h($groupName) ?></legend>
                            <div class="row g-3">
                                <?php foreach ($fields as $field => $fieldConfig) : ?>
                                    <?php
                                    $inputField = $field === 'IP_OUTS' ? 'IP' : $field;
                                    $postedSide = (array)($postedData[$side] ?? []);
                                    $value = array_key_exists($inputField, $postedSide)
                                        ? $postedSide[$inputField]
                                        : $readValue($sideData['stats'], $inputField);
                                    if ($value === null && $inputField !== $field) {
                                        $value = $readValue($sideData['stats'], $field);
                                    }
                                    $controlOptions = [
                                        'label' => $fieldConfig['label'],
                                        'type' => $fieldConfig['type'] ?? 'number',
                                        'value' => $value,
                                        'min' => 0,
                                        'step' => 1,
                                        'class' => 'form-control',
                                    ];
                                    if ($inputField === 'IP') {
                                        $controlOptions['inputmode'] = 'decimal';
                                        $controlOptions['placeholder'] = '2.1';
                                    }
                                    ?>
                                    <div class="col-6 col-md-4 col-xl-3">
                                        <?= $this->Form->control($side . '.' . $inputField, $controlOptions) ?>
                                        <div class="form-text"><?= h($fieldConfig['help']) ?></div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>
                    <?php endforeach; ?>
                </div>
            </section>
        </div>
    <?php endforeach; ?>
</div>
