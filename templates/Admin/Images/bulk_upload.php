<?php
/**
 * @var \App\View\AppView $this
 * @var array<int,\App\Model\Entity\Team> $teams
 * @var array<int,array<string,mixed>> $teamSeasons
 * @var array<int,array<string,mixed>> $games
 * @var array<int,array<string,mixed>> $sites
 * @var array<int,array<string,mixed>> $opponents
 * @var array<int,array{id:int,label:string}> $sports
 * @var array<int,\App\Model\Entity\Tag> $currentTags
 * @var string $tagString
 */
$this->assign('title', 'Bulk Upload Images');
$bulkTagsUrl = $this->Url->build(['prefix' => 'Admin', 'controller' => 'Images', 'action' => 'bulkTags']);
?>

<div
    class="container py-4"
    data-controller="admin-image-bulk-upload"
    data-admin-image-bulk-upload-csrf-token-value="<?= h((string)$this->request->getAttribute('csrfToken')) ?>"
>
    <h1 class="mb-3">Bulk Upload Images</h1>
    <p class="text-muted mb-4">
        Upload images first. After upload, you can edit tags individually or use Tag Multiple to add tags to selected images.
    </p>

    <?= $this->Form->create(null, [
        'type' => 'file',
        'id' => 'bulkUploadForm',
        'data-admin-image-bulk-upload-target' => 'form',
        'url' => ['action' => 'bulkUpload'],
    ]) ?>
    <div class="card shadow-sm">
        <div class="card-header bg-light">
            <h2 class="h5 mb-0">Select Files</h2>
        </div>
        <div class="card-body">
            <div class="mb-3">
                <label for="uploads" class="form-label">Image files</label>
                <input type="file" class="form-control" id="uploads" name="uploads[]" accept="image/*" multiple aria-describedby="uploadsHelp"
                    data-admin-image-bulk-upload-target="uploadsInput"
                    data-action="change->admin-image-bulk-upload#fileSelectionChanged">
                <div id="uploadsHelp" class="form-text">You can pick multiple files; supported types: JPG, PNG, GIF, WebP.</div>
            </div>

            <div class="mb-3">
                <label for="photoCredit" class="form-label">Photo Credit (applies to all images)</label>
                <input type="text" class="form-control" id="photoCredit" name="photo_credit" maxlength="255"
                    aria-describedby="photoCreditHelp">
                <div id="photoCreditHelp" class="form-text">
                    Enter the photographer or rights holder to credit on every image in this upload.
                    Leave blank to leave credits unchanged or unset.
                </div>
            </div>

            <div id="fileList" class="row g-3" data-admin-image-bulk-upload-target="fileList"></div>

            <div class="d-flex gap-2 mt-3">
                <button id="uploadAll" class="btn btn-primary" type="button" disabled
                    data-admin-image-bulk-upload-target="uploadButton"
                    data-action="click->admin-image-bulk-upload#uploadAll">
                    <span class="label" data-admin-image-bulk-upload-target="buttonLabel">Upload Selected</span>
                    <span class="spinner-border spinner-border-sm d-none" role="status" aria-hidden="true"
                        data-admin-image-bulk-upload-target="buttonSpinner"></span>
                </button>
                <a class="btn btn-outline-secondary" href="<?= $this->Url->build(['action' => 'index']) ?>">Back to Images</a>
            </div>

            <div id="uploadStatus" class="mt-3" data-admin-image-bulk-upload-target="uploadStatus"></div>
        </div>
    </div>
    <?= $this->Form->end() ?>

    <section class="mt-4" hidden data-admin-image-bulk-upload-target="postUploadSection">
        <div class="d-flex align-items-center gap-2">
            <h2 class="h4 mb-0">Tag uploaded images</h2>
            <button
                type="button"
                class="btn btn-outline-primary"
                data-admin-image-bulk-upload-target="bulkTagModeButton"
                data-action="click->admin-image-bulk-upload#toggleBulkTagMode"
                aria-expanded="false"
            >Tag Multiple</button>
        </div>

        <div class="card mt-3" hidden data-admin-image-bulk-upload-target="bulkTagPanel">
            <div class="card-header bg-light">
                <h3 class="h5 mb-0">Bulk add tags</h3>
            </div>
            <?= $this->Form->create(null, [
                'url' => $bulkTagsUrl,
                'id' => 'bulk-upload-tags-form',
                'class' => 'card-body',
                'data-turbo' => 'false',
                'data-admin-image-bulk-upload-target' => 'bulkTagForm',
                'data-action' => 'submit->admin-image-bulk-upload#applyBulkTags',
            ]) ?>
            <?php $this->Form->unlockField('image_ids'); ?>
            <?= $this->Form->hidden('image_ids', [
                'value' => '',
                'data-admin-image-bulk-upload-target' => 'selectedImageIds',
            ]) ?>
            <p class="form-text mb-3">
                Choose tags using the same selectors as individual image tagging. Selected tags are added to each image; existing tags are preserved unless you resolve a conflict by updating them.
            </p>
            <?= $this->element('Admin/tag_selection', [
                'teams' => $teams,
                'teamSeasons' => $teamSeasons,
                'games' => $games,
                'sites' => $sites,
                'opponents' => $opponents,
                'sports' => $sports,
                'currentTags' => $currentTags,
                'tagString' => $tagString,
                'idPrefix' => 'uploaded-bulk-tags',
                'showRoster' => false,
                'showTeamId' => true,
            ]) ?>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span
                    class="small text-muted me-auto"
                    role="status"
                    aria-live="polite"
                    data-admin-image-bulk-upload-target="selectedCount"
                >0 images selected</span>
                <button
                    type="button"
                    class="btn btn-outline-secondary"
                    data-admin-image-bulk-upload-target="clearSelectionButton"
                    data-action="click->admin-image-bulk-upload#clearBulkTagSelection"
                    disabled
                >Clear selection</button>
                <button
                    type="submit"
                    class="btn btn-primary"
                    data-admin-image-bulk-upload-target="applyBulkTagsButton"
                    disabled
                >Apply tags</button>
            </div>
            <?= $this->Form->end() ?>
            <div class="card-body border-top">
                <div role="status" aria-live="polite" data-admin-image-bulk-upload-target="bulkTagStatus"></div>
                <div hidden data-admin-image-bulk-upload-target="bulkTagConflictContainer"></div>
            </div>
        </div>
    </section>
</div>
