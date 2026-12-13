<?php

/**
 * @var \App\View\AppView $this
 * @var int $imageCount
 * @var array<int,\App\Model\Entity\Team> $teams
 * @var array<int,array<string,mixed>> $teamSeasons
 * @var array<int,array<string,mixed>> $games
 * @var array<int,array<string,mixed>> $sites
 * @var array<int,array<string,mixed>> $opponents
 * @var array<int,array{id:int,label:string}> $sports
 */
$this->assign('title', 'Images');
$datatableUrl = $this->Url->build(['prefix' => 'Admin', 'controller' => 'Images', 'action' => 'datatables']);
$bulkTagsUrl = $this->Url->build(['prefix' => 'Admin', 'controller' => 'Images', 'action' => 'bulkTags']);
?>

<div class="container-fluid py-4" data-controller="admin-index-table">
    <div class="row mb-3">
        <div class="col">
            <h1 class="mb-1">Images</h1>
            <p class="text-muted mb-3">
                All Images: <?= (int)$imageCount ?> total.
            </p>
            <a href="<?= $this->Url->build(['action' => 'bulkUploadForm']) ?>" class="btn btn-success mb-3">
                <i class="bi bi-upload"></i> Upload Images
            </a>
            <button
                type="button"
                class="btn btn-outline-primary mb-3 ms-2"
                data-admin-index-table-target="bulkTagModeButton"
                data-action="click->admin-index-table#toggleImageBulkTagMode"
                aria-expanded="false"
            >Tag Multiple</button>

            <div data-admin-index-table-target="bulkTagPanel" hidden>
                <?= $this->Form->create(null, [
                    'url' => $bulkTagsUrl,
                    'id' => 'images-bulk-tags-form',
                    'class' => 'card mb-3',
                    'data-turbo' => 'false',
                ]) ?>
                <?php $this->Form->unlockField('image_ids'); ?>
                <div class="card-body">
                    <h2 class="h5">Bulk add tags</h2>
                    <p class="form-text mb-3">
                        Choose tags using the same entity selectors as image tagging.
                        Selected tags are added to each selected image. Existing tags are kept unless you resolve a conflict by updating them.
                    </p>
                    <?= $this->Form->hidden('image_ids', [
                        'value' => '',
                        'data-admin-index-table-target' => 'selectedImageIds',
                    ]) ?>
                    <div data-admin-index-table-target="tagForm">
                        <?= $this->element('Admin/tag_selection', [
                            'teams' => $teams,
                            'teamSeasons' => $teamSeasons,
                            'games' => $games,
                            'sites' => $sites,
                            'opponents' => $opponents,
                            'sports' => $sports,
                            'currentTags' => [],
                            'tagString' => '',
                            'idPrefix' => 'bulk-tags',
                            'showRoster' => false,
                            'showTeamId' => true,
                        ]) ?>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span
                            class="small text-muted me-auto"
                            role="status"
                            aria-live="polite"
                            data-admin-index-table-target="selectedCount"
                        >0 images selected</span>
                        <button
                            type="button"
                            class="btn btn-outline-secondary"
                            data-admin-index-table-target="clearSelectionButton"
                            disabled
                        >Clear selection</button>
                        <button
                            type="submit"
                            class="btn btn-primary"
                            data-admin-index-table-target="bulkTagButton"
                            disabled
                        >Apply tags</button>
                    </div>
                </div>
                <?= $this->Form->end() ?>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col">
            <div class="d-flex align-items-center gap-2 mb-2">
                <label for="images-search" class="form-label mb-0 text-nowrap">Search:</label>
                <input type="search" id="images-search" class="form-control form-control-sm" placeholder="Name, mime, status, id..." autocomplete="off" data-admin-index-table-target="searchInput">
            </div>

            <table
                id="images-table"
                class="table table-striped table-bordered table-hover align-middle w-100"
                data-datatables-url="<?= h($datatableUrl) ?>"
                data-admin-index-table-target="table"
            >
                <thead class="table-dark">
                    <tr>
                        <th>Select</th>
                        <th>ID</th>
                        <th style="width: 5rem;">Preview</th>
                        <th>Original Name</th>
                        <th>Tags</th>
                        <th>Mime</th>
                        <th>Size</th>
                        <th>Dimensions</th>
                        <th>Status</th>
                        <th style="width: 8rem;">Actions</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>
