<?php
/**
 * @var \App\View\AppView $this
 * @var array<int,array{
 *     imageId:int,
 *     imageName:string,
 *     categories:array<string,array{
 *         existing:array<int,array{slug:string,name:string}>,
 *         incoming:array<int,array{slug:string,name:string}>
 *     }>
 * }> $conflicts
 * @var string $imageIdValue
 * @var string $tagDataJson
 * @var bool $isAjax
 */
$this->assign('title', 'Resolve Image Tag Conflicts');
$isAjax = $isAjax ?? false;
$singleTagChoices = [
    'keep_existing' => 'Keep existing',
    'update' => 'Update to selected tag',
];
$personChoices = [
    'add' => 'Add to existing people',
    'keep_existing' => 'Keep existing people',
    'replace' => 'Replace existing people',
];
$categoryLabels = [
    'team' => 'Team',
    'teamseason' => 'Team season',
    'game' => 'Game',
    'person' => 'People',
];
$helpText = [
    'team' => 'Choose whether this image keeps its current team or uses the selected team.',
    'teamseason' => 'Choose whether this image keeps its current team season or uses the selected team season.',
    'game' => 'Choose whether this image keeps its current game or uses the selected game.',
    'person' => 'Choose whether to add the selected people, keep current people, or replace them.',
];
$tagLabels = static fn(array $tags): array => array_map(
    static function (array $tag): string {
        $name = trim($tag['name']);

        return $name !== '' ? $name : $tag['slug'];
    },
    $tags,
);
$formOptions = [
    'url' => ['prefix' => 'Admin', 'controller' => 'Images', 'action' => 'bulkTags'],
    'id' => 'image-bulk-tag-conflicts-form',
    'data-turbo' => 'false',
];
if ($isAjax) {
    $formOptions['data-action'] = 'submit->admin-image-bulk-upload#applyBulkTagConflicts';
}
?>

<div class="<?= $isAjax ? 'bulk-tag-conflict-review' : 'container-fluid py-4' ?>">
    <h1 class="mb-2">Resolve image tag conflicts</h1>
    <p class="text-muted mb-4">
        Choose how to handle each conflict. No images will be changed until you apply the resolved tags.
    </p>

    <?= $this->Form->create(null, $formOptions) ?>
    <?= $this->Form->hidden('image_ids', ['value' => $imageIdValue]) ?>
    <?= $this->Form->hidden('tag_data', ['value' => $tagDataJson]) ?>
    <?= $this->Form->hidden('confirm_conflicts', ['value' => '1']) ?>

    <?php foreach ($conflicts as $conflict) : ?>
        <section class="card mb-3">
            <div class="card-header">
                <h2 class="h5 mb-0">
                    Image #<?= (int)$conflict['imageId'] ?> — <?= h($conflict['imageName']) ?>
                </h2>
            </div>
            <div class="card-body">
                <?php foreach ($conflict['categories'] as $category => $details) :
                    $currentLabels = $tagLabels($details['existing']);
                    $incomingLabels = $tagLabels($details['incoming']);
                    $options = $category === 'person' ? $personChoices : $singleTagChoices;
                    ?>
                    <div class="mb-3">
                        <?= $this->Form->control(
                            'resolutions.' . (int)$conflict['imageId'] . '.' . $category,
                            [
                                'type' => 'select',
                                'options' => $options,
                                'empty' => 'Choose a resolution',
                                'label' => ($categoryLabels[$category] ?? ucfirst($category)) . ' conflict',
                                'class' => 'form-select',
                                'required' => true,
                            ],
                        ) ?>
                        <div class="form-text"><?= h($helpText[$category] ?? '') ?></div>
                        <div class="small mt-2">
                            <strong>Current:</strong> <?= h(implode(', ', $currentLabels)) ?>
                        </div>
                        <div class="small">
                            <strong>Selected:</strong> <?= h(implode(', ', $incomingLabels)) ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>

    <div class="d-flex gap-2">
        <?= $this->Form->button('Apply resolved tags', ['class' => 'btn btn-primary']) ?>
        <?php if ($isAjax) : ?>
            <button type="button" class="btn btn-outline-secondary" data-action="click->admin-image-bulk-upload#cancelBulkTagConflicts">Cancel</button>
        <?php else : ?>
            <?= $this->Html->link('Cancel', ['action' => 'index'], ['class' => 'btn btn-outline-secondary']) ?>
        <?php endif; ?>
    </div>
    <?= $this->Form->end() ?>
</div>
