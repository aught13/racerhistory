<?php
/**
 * @var \App\View\AppView $this
 * @var object|array<string,mixed>|null $teamStats
 * @var object|array<string,mixed>|null $opponentStats
 * @var string $teamLabel
 * @var string $opponentLabel
 */

use App\Service\BaseballSoftballStatFields;
use Cake\Datasource\EntityInterface;

$teamStats = $teamStats ?? null;
$opponentStats = $opponentStats ?? null;
$readValue = static function (object|array|null $stats, string $field): mixed {
    if (is_array($stats)) {
        return $stats[$field] ?? null;
    }
    if ($stats instanceof EntityInterface) {
        return $stats->get($field);
    }

    return $stats?->$field ?? null;
};
$hasAnyStats = false;
?>
<?php foreach (BaseballSoftballStatFields::DISPLAY_GROUPS as $groupName => $fields) : ?>
    <?php
    $visibleFields = [];
    foreach ($fields as $field => $label) {
        $teamValue = $readValue($teamStats, $field);
        $opponentValue = $readValue($opponentStats, $field);
        if (
            ($teamValue !== null && $teamValue !== '')
            || ($opponentValue !== null && $opponentValue !== '')
        ) {
            $visibleFields[$field] = $label;
        }
    }
    if ($visibleFields !== []) {
        $hasAnyStats = true;
    }
    ?>
    <?php if ($visibleFields !== []) : ?>
        <div class="table-responsive mb-4">
            <table class="table table-sm table-striped baseball-softball-stats-table">
                <thead>
                    <tr>
                        <th scope="col"><?= h(ucfirst($groupName)) ?></th>
                        <th scope="col" class="text-end"><?= h($teamLabel ?? 'Team') ?></th>
                        <th scope="col" class="text-end"><?= h($opponentLabel ?? 'Opponent') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($visibleFields as $field => $label) : ?>
                        <?php
                        $teamValue = $readValue($teamStats, $field);
                        $opponentValue = $readValue($opponentStats, $field);
                        ?>
                        <tr>
                            <th scope="row" class="text-muted"><?= h($label) ?></th>
                            <td class="text-end"><?= h($teamValue === null || $teamValue === '' ? '-' : (string)$teamValue) ?></td>
                            <td class="text-end"><?= h($opponentValue === null || $opponentValue === '' ? '-' : (string)$opponentValue) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
<?php endforeach; ?>

<?php if (!$hasAnyStats) : ?>
    <div class="alert alert-info mb-0">No baseball/softball totals are available yet.</div>
<?php endif; ?>
