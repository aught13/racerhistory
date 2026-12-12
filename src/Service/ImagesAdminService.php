<?php
declare(strict_types=1);

namespace App\Service;

use App\Model\Entity\Image;
use App\Model\Table\ImagesTable;
use App\Model\Table\UsersTable;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\I18n\Number;
use Cake\Log\Log;
use Cake\ORM\Query\SelectQuery as OrmSelectQuery;
use Cake\Utility\Text;
use InvalidArgumentException;

/**
 * ImagesAdminService
 *
 * Owns admin-side orchestration for image management pages.
 *
 * Responsibilities:
 * - Load index and edit/tag page data.
 * - Apply metadata edits and tag updates.
 * - Build bulk-upload lookup lists and common entity tag payloads.
 * - Delegate deletion and manipulation flows to specialized image services.
 *
 * HTTP concerns (request method checks, flash messages, redirects, JSON
 * response creation) remain in Admin/ImagesController.
 */
class ImagesAdminService
{
    /**
     * Tag prefixes that represent single- or multi-value entity categories.
     *
     * @var array<string,array<int,string>>
     */
    private const BULK_TAG_CATEGORY_PREFIXES = [
        'team' => ['team-'],
        'teamseason' => ['teamseason-', 'team_season_roster-'],
        'game' => ['game-'],
        'person' => ['person-'],
    ];

    /**
     * @var \App\Model\Table\ImagesTable
     */
    private ImagesTable $imagesTable;

    /**
     * @var \App\Service\ImageDeleteService
     */
    private ImageDeleteService $imageDeleteService;

    /**
     * @var \App\Service\ImageEditService
     */
    private ImageEditService $imageEditService;

    private RbacPermissionService $rbacPermissionService;
    private TaggingServiceFactory $taggingServiceFactory;
    private UsersTable $usersTable;
    private TeamService $teamService;
    private TeamSeasonService $teamSeasonService;
    private GameService $gameService;
    private SiteService $siteService;
    private OpponentService $opponentService;
    private TeamSportContextService $teamSportContextService;
    private ImageTagUiService $imageTagUiService;

    /**
     * @param \App\Model\Table\ImagesTable $imagesTable
     * @param \App\Service\ImageDeleteService $imageDeleteService
     * @param \App\Service\ImageEditService $imageEditService
     * @param \App\Service\RbacPermissionService $rbacPermissionService
     * @param \App\Service\TaggingServiceFactory $taggingServiceFactory
     * @param \App\Model\Table\UsersTable $usersTable
     * @param \App\Service\TeamService $teamService
     * @param \App\Service\TeamSeasonService $teamSeasonService
     * @param \App\Service\GameService $gameService
     * @param \App\Service\SiteService $siteService
     * @param \App\Service\OpponentService $opponentService
     * @param \App\Service\TeamSportContextService $teamSportContextService
     * @param \App\Service\ImageTagUiService $imageTagUiService
     */
    public function __construct(
        ImagesTable $imagesTable,
        ImageDeleteService $imageDeleteService,
        ImageEditService $imageEditService,
        RbacPermissionService $rbacPermissionService,
        TaggingServiceFactory $taggingServiceFactory,
        UsersTable $usersTable,
        TeamService $teamService,
        TeamSeasonService $teamSeasonService,
        GameService $gameService,
        SiteService $siteService,
        OpponentService $opponentService,
        TeamSportContextService $teamSportContextService,
        ImageTagUiService $imageTagUiService,
    ) {
        $this->imagesTable = $imagesTable;
        $this->imageDeleteService = $imageDeleteService;
        $this->imageEditService = $imageEditService;
        $this->rbacPermissionService = $rbacPermissionService;
        $this->taggingServiceFactory = $taggingServiceFactory;
        $this->usersTable = $usersTable;
        $this->teamService = $teamService;
        $this->teamSeasonService = $teamSeasonService;
        $this->gameService = $gameService;
        $this->siteService = $siteService;
        $this->opponentService = $opponentService;
        $this->teamSportContextService = $teamSportContextService;
        $this->imageTagUiService = $imageTagUiService;
    }

    /**
     * Total images count for index heading text.
     *
     * @param mixed $identity Current authenticated identity.
     * @return int
     */
    public function getTotalCount(mixed $identity = null): int
    {
        $query = $this->applyScope($identity, 'index', $this->imagesTable->find(), 'Images');

        return (int)$query->count();
    }

    /**
     * Build DataTables server-side payload for admin images index.
     *
     * @param array<string,mixed> $params
     * @param mixed $identity Current authenticated identity.
     * @return array{draw:int,total:int,filtered:int,data:array<int,array<string,mixed>>}
     */
    public function buildIndexDataTablesResponse(array $params, mixed $identity = null): array
    {
        $draw = max(0, (int)($params['draw'] ?? 0));
        $start = max(0, (int)($params['start'] ?? 0));
        $length = (int)($params['length'] ?? 15);
        if ($length <= 0) {
            $length = 15;
        }
        // Clamp aggressive scroller batch sizes to reduce origin spikes.
        $length = min($length, 45);

        $searchValue = trim((string)($params['searchValue'] ?? ''));
        $orderDir = strtolower((string)($params['orderDir'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
        $orderColumn = (string)($params['orderColumn'] ?? 'id');
        $sortField = $this->resolveIndexSortField($orderColumn);

        $baseQuery = $this->applyScope($identity, 'index', $this->imagesTable->find(), 'Images');
        $total = (int)(clone $baseQuery)->count();

        $query = clone $baseQuery;
        if ($searchValue !== '') {
            $conditions = [
                'Images.original_name LIKE' => '%' . $searchValue . '%',
                'Images.filename LIKE' => '%' . $searchValue . '%',
                'Images.mime LIKE' => '%' . $searchValue . '%',
                'Images.status LIKE' => '%' . $searchValue . '%',
            ];
            if (ctype_digit($searchValue)) {
                $conditions[] = ['Images.id' => (int)$searchValue];
            }
            $query->where(['OR' => $conditions]);
        }

        $filtered = (int)(clone $query)->count();

        $rows = $query
            ->contain(['ImageTags'])
            ->order([$sortField => $orderDir])
            ->offset($start)
            ->limit($length)
            ->all();

        $data = [];
        foreach ($rows as $row) {
            $rowData = is_array($row) ? $row : $row->toArray();

            // 1. Decode the JSON string into a PHP array
            $variantsArray = json_decode($rowData['variants'], true);

            // 2. Extract the 'thumb' value
            $thumbData = (string)($variantsArray['thumb']['file'] ?? '');

            $id = (int)($rowData['id'] ?? 0);
            $path = (string)($rowData['storage_subdir'] ?? '');
            $originalName = (string)($rowData['original_name'] ?? '');
            $filename = (string)($rowData['filename'] ?? '');
            $name = $originalName !== '' ? $originalName : $filename;
            $mime = (string)($rowData['mime'] ?? '');
            $byteSize = (int)($rowData['byte_size'] ?? 0);
            $width = (int)($rowData['width'] ?? 0);
            $height = (int)($rowData['height'] ?? 0);
            $dimensions = $width > 0 && $height > 0 ? ($width . 'x' . $height) : '-';

            $status = (string)($rowData['status'] ?? 'unknown');
            $statusClass = strtolower($status) === 'active' ? 'bg-success' : 'bg-secondary';

            $tagLabels = [];
            $imageTags = $rowData['image_tags'] ?? [];
            if (is_array($imageTags)) {
                foreach ($imageTags as $imageTag) {
                    if (!is_array($imageTag)) {
                        continue;
                    }

                    $slug = trim((string)($imageTag['slug'] ?? ''));
                    $label = trim((string)($imageTag['name'] ?? ''));
                    if ($label === '') {
                        $label = $slug;
                    }
                    if ($label !== '') {
                        $tagLabels[$slug !== '' ? $slug : $label] = $label;
                    }
                }
            }
            ksort($tagLabels);

            $tagBadges = [];
            foreach ($tagLabels as $slug => $label) {
                $tagBadges[] = sprintf(
                    '<span class="badge bg-light text-dark border me-1 mb-1" title="%s">%s</span>',
                    $this->escapeHtml((string)$slug),
                    $this->escapeHtml($label),
                );
            }
            $tagsHtml = $tagBadges !== []
                ? implode(' ', $tagBadges)
                : '<span class="text-muted">No tags</span>';

            $thumbUrl = '/img/storage/' . $path . '/' . $thumbData;
            $editUrl = '/admin/images/edit/' . $id;
            $csrfToken = (string)($params['csrfToken'] ?? '');
            $actions = sprintf(
                '<div class="d-flex gap-1">'
                . '<a href="%s" class="btn btn-sm btn-primary">Edit</a>'
                . '<div class="tag-modal-trigger d-inline-block" '
                . 'data-controller="tag-modal" data-tag-modal-subject-value="images" '
                . 'data-tag-modal-subject-id-value="%d" data-tag-modal-csrf-token-value="%s">'
                . '<button type="button" class="btn btn-sm btn-outline-primary" '
                . 'data-action="click->tag-modal#open">Tag</button>'
                . '<div id="tag-modal-host-images-%d" class="tag-modal-host" '
                . 'data-tag-modal-target="host" aria-hidden="true"></div>'
                . '</div></div>',
                $this->escapeHtml($editUrl),
                $id,
                $this->escapeHtml($csrfToken),
                $id,
            );

            $data[] = [
                'id' => $id,
                'select' => sprintf(
                    '<input type="checkbox" class="form-check-input js-admin-image-select" ' .
                    'value="%d" aria-label="Select image #%d">',
                    $id,
                    $id,
                ),
                'preview' => sprintf(
                    '<img src="%s" alt="" ' .
                    'class="img-thumbnail js-admin-image-thumb" width="60" height="60" ' .
                    'style="width:60px; height:60px; object-fit:cover;" ' .
                    'loading="lazy" decoding="async">',
                    $this->escapeHtml($thumbUrl),
                ),
                'original_name' => $this->escapeHtml($name),
                'tags' => $tagsHtml,
                'mime' => '<code>' . $this->escapeHtml($mime) . '</code>',
                'size' => $this->escapeHtml((string)Number::toReadableSize($byteSize)),
                'dimensions' => $this->escapeHtml($dimensions),
                'status' => sprintf(
                    '<span class="badge %s">%s</span>',
                    $statusClass,
                    $this->escapeHtml($status),
                ),
                'actions' => $actions,
            ];
        }

        return [
            'draw' => $draw,
            'total' => $total,
            'filtered' => $filtered,
            'data' => $data,
        ];
    }

    /**
     * Resolve DataTables column key to a sortable database field.
     *
     * @param string $column
     * @return string
     */
    private function resolveIndexSortField(string $column): string
    {
        return match ($column) {
            'original_name' => 'Images.original_name',
            'mime' => 'Images.mime',
            'size' => 'Images.byte_size',
            'dimensions' => 'Images.width',
            'status' => 'Images.status',
            default => 'Images.id',
        };
    }

    /**
     * Escape helper for HTML fragments returned to DataTables.
     *
     * @param string $value
     * @return string
     */
    private function escapeHtml(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }

    /**
     * Build select-list data required by the bulk upload form.
     *
     * @return array<string,mixed>
     */
    public function getBulkUploadFormData(): array
    {
        $tagSelectionData = $this->getTagSelectionData();

        return [
            'teamSeasonLabels' => $tagSelectionData['teamSeasons'],
            'gameLabels' => $tagSelectionData['games'],
            'siteLabels' => $tagSelectionData['sites'],
            'opponents' => $tagSelectionData['opponents'],
            'teams' => $tagSelectionData['teams'],
            'sports' => $tagSelectionData['sports'],
        ];
    }

    /**
     * Build the data required by the shared image-tag selection form.
     *
     * @return array<string,mixed>
     */
    public function getBulkTagFormData(): array
    {
        return $this->getTagSelectionData() + [
            'currentTags' => [],
            'tagString' => '',
        ];
    }

    /**
     * Build common entity tags from bulk-upload form data.
     *
     * @param array<string,mixed> $data
     * @return array<int,array<string,string>|string>
     */
    public function buildCommonEntityTags(array $data): array
    {
        $data['tags'] = is_string($data['common_tags'] ?? null) ? $data['common_tags'] : [];

        return $this->taggingServiceFactory->forImages()->buildTagsFromData($data);
    }

    /**
     * Normalize per-file bulk-upload tags and optional context labels.
     *
     * @param array|string|null $tagsInput
     * @param array|string|null $contextInput
     * @param string $index
     * @return array<int,string|array{slug:string,name:string}>
     */
    public function buildBulkUploadTags(
        array|string|null $tagsInput,
        array|string|null $contextInput,
        string $index,
    ): array {
        $tags = [];

        $rawTags = null;
        if (is_array($tagsInput)) {
            if (array_key_exists($index, $tagsInput)) {
                $rawTags = $tagsInput[$index];
            } elseif (array_key_exists((int)$index, $tagsInput)) {
                $rawTags = $tagsInput[(int)$index];
            }
        } elseif (is_string($tagsInput)) {
            $rawTags = $tagsInput;
        }

        if (is_string($rawTags)) {
            $tags = array_values(array_filter(array_map('trim', explode(',', $rawTags)), fn($tag) => $tag !== ''));
        } elseif (is_array($rawTags)) {
            $tags = array_values(array_filter(
                array_map(static fn($tag): string => trim((string)$tag), $rawTags),
                static fn(string $tag): bool => $tag !== '',
            ));
        }

        $contextValue = null;
        if (is_array($contextInput)) {
            if (array_key_exists($index, $contextInput)) {
                $contextValue = $contextInput[$index];
            } elseif (array_key_exists((int)$index, $contextInput)) {
                $contextValue = $contextInput[(int)$index];
            }
        } elseif (is_string($contextInput)) {
            $contextValue = $contextInput;
        }

        if (is_string($contextValue)) {
            $contextValue = trim($contextValue);
            if ($contextValue !== '') {
                $slug = strtolower(Text::slug($contextValue, '-'));
                if ($slug === '') {
                    $slug = strtolower(trim((string)preg_replace('/[^a-z0-9]+/i', '-', $contextValue), '-'));
                }

                $tags[] = [
                    'slug' => 'context-' . ($slug ?: 'context'),
                    'name' => $contextValue,
                ];
            }
        }

        return $tags;
    }

    /**
     * Load image edit page data.
     *
     * @param int $id
     * @param mixed $identity Current authenticated identity.
     * @return array{image:\App\Model\Entity\Image,currentTags:array<int,mixed>}
     */
    public function getEditPageData(int $id, mixed $identity = null): array
    {
        $image = $this->getImageWithTags($id, $identity, 'update');
        $currentTags = $image->image_tags ?? [];

        // Provide a users list for owner selection in the admin edit UI
        $users = $this->usersTable->find('list', ['keyField' => 'id', 'valueField' => 'username'])
            ->order(['username' => 'ASC'])
            ->toArray();

        $canManageImageOwner = $this->rbacPermissionService->isAdmin($identity);
        $ownerLabel = $image->user_id && isset($users[(int)$image->user_id])
            ? $users[(int)$image->user_id]
            : 'Unassigned';

        return compact('image', 'currentTags', 'users', 'canManageImageOwner', 'ownerLabel');
    }

    /**
     * Save editable metadata fields for an image.
     *
     * @param int $id
     * @param array<string,mixed> $data
     * @param mixed $identity Current authenticated identity.
     * @return array{success:bool,image:\App\Model\Entity\Image}
     */
    public function updateMetadata(int $id, array $data, mixed $identity = null): array
    {
        $image = $this->getImageWithTags($id, $identity, 'update');
        $patchData = [];
        if (array_key_exists('original_name', $data)) {
            $patchData['original_name'] = (string)$data['original_name'];
        }
        if (array_key_exists('status', $data)) {
            $patchData['status'] = (string)$data['status'];
        }
        if (array_key_exists('photo_credit', $data)) {
            $patchData['photo_credit'] = $data['photo_credit'] === null ? null : (string)$data['photo_credit'];
        }
        if (array_key_exists('user_id', $data)) {
            $uid = (int)$data['user_id'];
            $patchData['user_id'] = $uid > 0 ? $uid : null;
        }

        if (!$this->rbacPermissionService->isAdmin($identity)) {
            unset($patchData['user_id']);
        }

        if ($patchData === []) {
            return ['success' => true, 'image' => $image];
        }

        $image = $this->imagesTable->patchEntity($image, $patchData);
        $success = (bool)$this->imagesTable->save($image);

        return ['success' => $success, 'image' => $image];
    }

    /**
     * Build all view data required by the tags UI.
     *
     * @param int $id
     * @param mixed $identity Current authenticated identity.
     * @return array<string,mixed>
     */
    public function getTagsPageData(int $id, mixed $identity = null): array
    {
        $image = $this->getImageWithTags($id, $identity, 'update');
        $ui = $this->imageTagUiService->formatTagsForUi($image->image_tags ?? []);
        $currentTags = $ui['currentTags'];
        $tagString = $ui['tagString'];

        return ['image' => $image, 'currentTags' => $currentTags]
            + $this->getTagSelectionData()
            + ['tagString' => $tagString];
    }

    /**
     * @return array<int,array{id:int,label:string}>
     */
    private function getSportsForSelect(): array
    {
        $sports = [];
        foreach ($this->teamSportContextService->getLegacySportOptions() as $sportId => $label) {
            $sports[] = [
                'id' => (int)$sportId,
                'label' => (string)$label,
            ];
        }

        return $sports;
    }

    /**
     * Load the shared entity-selection options used by image tagging forms.
     *
     * @return array<string,mixed>
     */
    private function getTagSelectionData(): array
    {
        return [
            'teams' => $this->teamService->getTeamsForSelect(),
            'teamSeasons' => $this->teamSeasonService->getTeamSeasonsForSelect(),
            'games' => $this->gameService->getRecentGamesForSelect(200),
            'sites' => $this->siteService->getSitesForSelect(),
            'opponents' => $this->opponentService->getOpponentsForSelect(),
            'sports' => $this->getSportsForSelect(),
        ];
    }

    /**
     * Apply image tags from request payload.
     *
     * @param int $id
     * @param array<string,mixed> $data
     * @param mixed $identity Current authenticated identity.
     * @return void
     */
    public function applyTags(int $id, array $data, mixed $identity = null): void
    {
        $image = $this->getImageWithTags($id, $identity, 'update');
        $existingTagCount = count($image->image_tags ?? []);
        $selectionCounts = [];
        foreach (
            [
                'person_select',
                'team_select',
                'teamseason_select',
                'game_select',
                'site_select',
                'opponent_select',
                'sport_select',
                'roster_select',
                'preset_tags',
            ] as $field
        ) {
            $value = $data[$field] ?? null;
            $count = is_array($value)
                ? count($value)
                : (is_scalar($value) && (string)$value !== '' ? 1 : 0);
            $selectionCounts[] = $field . '=' . $count;
        }

        $searchLengths = [];
        foreach (['person_search', 'game_search', 'site_search', 'opponent_search'] as $field) {
            $value = $data[$field] ?? null;
            $searchLengths[] = $field . '=' . (is_string($value) ? strlen($value) : 0);
        }

        $freeformTags = $data['tags'] ?? null;
        $freeformTagBytes = is_string($freeformTags) ? strlen($freeformTags) : 0;
        Log::debug(sprintf(
            'Image tag update started: image_id=%d existing_tag_count=%d submitted_field_count=%d '
            . 'selection_counts=%s search_lengths=%s freeform_tag_type=%s freeform_tag_bytes=%d',
            $id,
            $existingTagCount,
            count($data),
            implode(',', $selectionCounts),
            implode(',', $searchLengths),
            get_debug_type($freeformTags),
            $freeformTagBytes,
        ));

        $appliedTags = $this->taggingServiceFactory->forImages()->applyFromData($id, $data);
        Log::debug(sprintf(
            'Image tag update completed: image_id=%d existing_tag_count=%d applied_tag_count=%d',
            $id,
            $existingTagCount,
            count($appliedTags),
        ));
    }

    /**
     * Find per-image tag conflicts before changing any image.
     *
     * @param array<int,mixed> $imageIds Image IDs selected for the action.
     * @param array<string,mixed> $data Tag-selection form data.
     * @param mixed $identity Current authenticated identity.
     * @return array<int,array{imageId:int,imageName:string,categories:array<string,array{existing:array<int,array{slug:string,name:string}>,incoming:array<int,array{slug:string,name:string}>}>}>
     */
    public function getBulkTagConflicts(array $imageIds, array $data, mixed $identity = null): array
    {
        return $this->prepareBulkTagOperation($imageIds, $data, $identity)['conflicts'];
    }

    /**
     * Add selected tags, applying explicit per-image resolutions for conflicts.
     *
     * @param array<int,mixed> $imageIds Image IDs selected for the action.
     * @param array<string,mixed> $data Tag-selection form data.
     * @param mixed $identity Current authenticated identity.
     * @param array<int|string,array<string,string>> $resolutions Per-image conflict choices.
     * @return int Number of images processed.
     */
    public function applyTagsToImages(
        array $imageIds,
        array $data,
        mixed $identity = null,
        array $resolutions = [],
    ): int {
        $operation = $this->prepareBulkTagOperation($imageIds, $data, $identity);
        $this->validateBulkTagResolutions($operation['conflicts'], $resolutions);

        $conflictsByImage = [];
        foreach ($operation['conflicts'] as $conflict) {
            $conflictsByImage[$conflict['imageId']] = $conflict['categories'];
        }

        $tagging = $this->taggingServiceFactory->forImages();

        return $this->imagesTable->getConnection()->transactional(
            function () use ($operation, $conflictsByImage, $resolutions, $tagging): int {
                foreach ($operation['imageIds'] as $imageId) {
                    $tagsToApply = $operation['tags'];
                    $slugsToRemove = [];
                    foreach ($conflictsByImage[$imageId] ?? [] as $category => $conflict) {
                        $resolution = $resolutions[$imageId][$category];
                        if ($category === 'person') {
                            if ($resolution === 'keep_existing') {
                                $tagsToApply = $this->filterBulkTagsForCategory($tagsToApply, 'person');
                            } elseif ($resolution === 'replace') {
                                $slugsToRemove = array_merge(
                                    $slugsToRemove,
                                    array_column($conflict['existing'], 'slug'),
                                );
                                foreach ($operation['imagesById'][$imageId]->image_tags ?? [] as $existingTag) {
                                    $existingSlug = (string)($existingTag->get('slug') ?? '');
                                    if (str_starts_with(strtolower($existingSlug), 'team_season_roster-')) {
                                        $slugsToRemove[] = $existingSlug;
                                    }
                                }
                            }

                            continue;
                        }

                        if ($resolution === 'keep_existing') {
                            $tagsToApply = $this->filterBulkTagsForCategory($tagsToApply, $category);
                        } else {
                            $slugsToRemove = array_merge(
                                $slugsToRemove,
                                array_column($conflict['existing'], 'slug'),
                            );
                        }
                    }

                    if ($slugsToRemove !== []) {
                        $tagging->removeTagsBySlugs($imageId, array_values(array_unique($slugsToRemove)));
                    }
                    $tagging->attachTags($imageId, $tagsToApply);
                }

                $tagging->pruneOrphanedTags();

                return count($operation['imageIds']);
            },
        );
    }

    /**
     * Delete a single image and attached references.
     *
     * @param int $id
     * @param mixed $identity Current authenticated identity.
     * @return array<string,mixed>
     */
    public function deleteImage(int $id, mixed $identity = null): array
    {
        $this->getImageById($id, $identity, 'delete');

        return $this->imageDeleteService->deleteImageById($id);
    }

    /**
     * Delete multiple images and return summary.
     *
     * @param array<int|string,mixed> $ids
     * @param mixed $identity Current authenticated identity.
     * @return array<string,mixed>
     */
    public function bulkDelete(array $ids, mixed $identity = null): array
    {
        if ($this->rbacPermissionService->isAdmin($identity)) {
            return $this->imageDeleteService->bulkDeleteImages($ids);
        }

        $normalizedIds = array_values(array_filter(array_map('intval', $ids), fn($id) => $id > 0));
        if ($normalizedIds === []) {
            return ['deleted' => 0];
        }

        $query = $this->applyScope($identity, 'delete', $this->imagesTable->find(), 'Images')
            ->select(['id'])
            ->where(['Images.id IN' => $normalizedIds])
            ->disableHydration();

        $allowedIds = [];
        foreach ($query->all() as $row) {
            if (is_array($row) && !empty($row['id'])) {
                $allowedIds[] = (int)$row['id'];
            }
        }

        return $this->imageDeleteService->bulkDeleteImages($allowedIds);
    }

    /**
     * Load an image entity for manipulation flows.
     *
     * @param int $id Image id.
     * @param mixed $identity Current authenticated identity.
     * @param string $ability Scope ability to apply when loading the image.
     * @return \App\Model\Entity\Image
     */
    public function getImageById(int $id, mixed $identity = null, string $ability = 'read'): Image
    {
        /** @var \App\Model\Entity\Image|null $image */
        $image = $this->applyScope($identity, $ability, $this->imagesTable->find(), 'Images')
            ->where(['Images.id' => $id])
            ->first();
        if (!$image instanceof Image) {
            throw new RecordNotFoundException('Image not found or not accessible.');
        }

        return $image;
    }

    /**
     * Apply manipulations to an image by id.
     *
     * @param int $id
     * @param array<string,mixed> $manipulations
     * @param string $mode
     * @param array<string,mixed>|null $thumbCrop
     * @param mixed $identity Current authenticated identity.
     * @return array<string,mixed>
     */
    public function manipulateImage(
        int $id,
        array $manipulations,
        string $mode = 'apply',
        ?array $thumbCrop = null,
        mixed $identity = null,
    ): array {
        $image = $this->getImageById($id, $identity, 'update');

        return $this->imageEditService->manipulateImage(
            $this->imagesTable,
            $image,
            $manipulations,
            $mode,
            $thumbCrop,
        );
    }

    /**
     * Apply a thumb crop by image id.
     *
     * @param int $id Image id.
     * @param array<string,int> $crop Crop coordinates.
     * @param mixed $identity Current authenticated identity.
     * @return array<string,mixed>
     */
    public function cropThumb(int $id, array $crop, mixed $identity = null): array
    {
        $image = $this->getImageById($id, $identity, 'update');

        return $this->imageEditService->cropThumbVariant($this->imagesTable, $image, $crop);
    }

    /**
     * Apply a hero crop by image id.
     *
     * @param int $id Image id.
     * @param array<string,int> $crop Crop coordinates.
     * @param mixed $identity Current authenticated identity.
     * @return array<string,mixed>
     */
    public function cropHero(int $id, array $crop, mixed $identity = null): array
    {
        $image = $this->getImageById($id, $identity, 'update');

        return $this->imageEditService->cropHeroVariant($this->imagesTable, $image, $crop);
    }

    /**
     * Load image with tag associations.
     *
     * @param int $id Image id.
     * @param mixed $identity Current authenticated identity.
     * @param string $ability Scope ability to apply when loading the image.
     * @return \App\Model\Entity\Image
     */
    private function getImageWithTags(int $id, mixed $identity = null, string $ability = 'read'): Image
    {
        /** @var \App\Model\Entity\Image|null $image */
        $image = $this->applyScope(
            $identity,
            $ability,
            $this->imagesTable->find()->contain(['ImageTags']),
            'Images',
        )
            ->where(['Images.id' => $id])
            ->first();
        if (!$image instanceof Image) {
            throw new RecordNotFoundException('Image not found or not accessible.');
        }

        return $image;
    }

    /**
     * Prepare the validated bulk-tag payload and identify per-image conflicts.
     *
     * @param array<int,mixed> $imageIds Submitted image IDs.
     * @param array<string,mixed> $data Tag-selection form data.
     * @param mixed $identity Current authenticated identity.
     * @return array{
     *     imageIds:array<int,int>,
     *     tags:array<int,array{slug:string,name:string}>,
     *     imagesById:array<int,\App\Model\Entity\Image>,
     *     conflicts:array<int,array{
     *         imageId:int,
     *         imageName:string,
     *         categories:array<string,array{
     *             existing:array<int,array{slug:string,name:string}>,
     *             incoming:array<int,array{slug:string,name:string}>
     *         }>
     *     }>
     * }
     */
    private function prepareBulkTagOperation(array $imageIds, array $data, mixed $identity): array
    {
        $imageIds = $this->normalizePositiveIdList($imageIds, 'image');
        if ($imageIds === []) {
            throw new InvalidArgumentException('Select at least one image.');
        }
        if (!empty($data['roster_select'])) {
            throw new InvalidArgumentException('Roster entries cannot be bulk tagged.');
        }

        $tagging = $this->taggingServiceFactory->forImages();
        $tags = $tagging->normalizeTags($tagging->buildTagsFromData($data));
        if ($tags === []) {
            throw new InvalidArgumentException('Select at least one tag to add.');
        }
        foreach ($tags as $tag) {
            if (str_starts_with(strtolower($tag['slug']), 'team_season_roster-')) {
                throw new InvalidArgumentException('Roster entries cannot be bulk tagged.');
            }
        }

        $incomingByCategory = $this->groupBulkTagCategories($tags);
        foreach (['team', 'teamseason', 'game'] as $category) {
            if (count($incomingByCategory[$category] ?? []) > 1) {
                throw new InvalidArgumentException('Select at most one team, team season, and game tag.');
            }
        }

        $query = $this->applyScope(
            $identity,
            'update',
            $this->imagesTable->find(),
            'Images',
        )
            ->where(['Images.id IN' => $imageIds])
            ->contain(['ImageTags']);
        $imagesById = [];
        foreach ($query->all() as $image) {
            if ($image instanceof Image) {
                $imagesById[(int)$image->id] = $image;
            }
        }
        if (count($imagesById) !== count($imageIds)) {
            throw new RecordNotFoundException('One or more selected images could not be found or accessed.');
        }

        $conflicts = [];
        foreach ($imageIds as $imageId) {
            $image = $imagesById[$imageId];
            $existingByCategory = $this->groupImageTagsByBulkCategory($image->image_tags ?? []);
            $imageConflicts = [];
            foreach (array_keys(self::BULK_TAG_CATEGORY_PREFIXES) as $category) {
                $existing = $existingByCategory[$category] ?? [];
                $incoming = $incomingByCategory[$category] ?? [];
                if ($this->hasBulkTagConflict($existing, $incoming)) {
                    $imageConflicts[$category] = [
                        'existing' => $existing,
                        'incoming' => $incoming,
                    ];
                }
            }

            if ($imageConflicts !== []) {
                $imageName = trim((string)($image->get('original_name') ?? ''));
                if ($imageName === '') {
                    $imageName = (string)($image->get('filename') ?? '');
                }
                $conflicts[] = [
                    'imageId' => $imageId,
                    'imageName' => $imageName,
                    'categories' => $imageConflicts,
                ];
            }
        }

        return compact('imageIds', 'tags', 'imagesById', 'conflicts');
    }

    /**
     * Group tag payloads by conflict category and unique slug.
     *
     * @param array<int,array{slug:string,name:string}> $tags Normalized tag payloads.
     * @return array<string,array<int,array{slug:string,name:string}>>
     */
    private function groupBulkTagCategories(array $tags): array
    {
        $groups = [];
        foreach ($tags as $tag) {
            $category = $this->getBulkTagCategory($tag['slug']);
            if ($category === null) {
                continue;
            }
            $groups[$category][$tag['slug']] ??= $tag;
        }

        foreach ($groups as $category => $tagsInCategory) {
            $groups[$category] = array_values($tagsInCategory);
        }

        return $groups;
    }

    /**
     * Group current image tags, including roster slugs in the team-season category.
     *
     * @param iterable<int,object> $imageTags Current image tag entities.
     * @return array<string,array<int,array{slug:string,name:string}>>
     */
    private function groupImageTagsByBulkCategory(iterable $imageTags): array
    {
        $tags = [];
        foreach ($imageTags as $imageTag) {
            $tags[] = [
                'slug' => (string)($imageTag->get('slug') ?? ''),
                'name' => (string)($imageTag->get('name') ?? ''),
            ];
        }

        return $this->groupBulkTagCategories($tags);
    }

    /**
     * Resolve a normalized slug to the entity category it represents.
     *
     * @param string $slug Tag slug.
     * @return string|null
     */
    private function getBulkTagCategory(string $slug): ?string
    {
        $slug = strtolower($slug);
        foreach (self::BULK_TAG_CATEGORY_PREFIXES as $category => $prefixes) {
            foreach ($prefixes as $prefix) {
                if (str_starts_with($slug, $prefix)) {
                    return $category;
                }
            }
        }

        return null;
    }

    /**
     * Determine whether a proposed category tag conflicts with current image tags.
     *
     * @param string $category Tag category.
     * @param array<int,array{slug:string,name:string}> $existing Current tags.
     * @param array<int,array{slug:string,name:string}> $incoming Proposed tags.
     * @return bool
     */
    private function hasBulkTagConflict(array $existing, array $incoming): bool
    {
        if ($existing === [] || $incoming === []) {
            return false;
        }

        foreach ($incoming as $incomingTag) {
            $matchesExisting = false;
            foreach ($existing as $existingTag) {
                if ($existingTag['slug'] === $incomingTag['slug']) {
                    $matchesExisting = true;
                    break;
                }
            }
            if (!$matchesExisting) {
                return true;
            }
        }

        return false;
    }

    /**
     * Remove tags in the selected category from a proposed payload.
     *
     * @param array<int,array{slug:string,name:string}> $tags Tag payloads.
     * @param string $category Category to remove.
     * @return array<int,array{slug:string,name:string}>
     */
    private function filterBulkTagsForCategory(array $tags, string $category): array
    {
        return array_values(array_filter(
            $tags,
            fn(array $tag): bool => $this->getBulkTagCategory($tag['slug']) !== $category,
        ));
    }

    /**
     * Validate that a resolution was supplied for every detected conflict.
     *
     * @param array<int,array{imageId:int,imageName:string,categories:array<string,mixed>}> $conflicts
     * @param array<int|string,array<string,string>> $resolutions
     * @return void
     */
    private function validateBulkTagResolutions(array $conflicts, array $resolutions): void
    {
        foreach ($conflicts as $conflict) {
            $imageId = $conflict['imageId'];
            $imageResolutions = $resolutions[$imageId] ?? [];
            if (!is_array($imageResolutions)) {
                throw new InvalidArgumentException('Choose a resolution for each image tag conflict.');
            }

            foreach (array_keys($conflict['categories']) as $category) {
                $choice = $imageResolutions[$category] ?? null;
                $allowedChoices = $category === 'person'
                    ? ['add', 'keep_existing', 'replace']
                    : ['keep_existing', 'update'];
                if (!is_string($choice) || !in_array($choice, $allowedChoices, true)) {
                    throw new InvalidArgumentException('Choose a resolution for each image tag conflict.');
                }
            }
        }
    }

    /**
     * Normalize ID values into unique positive integers.
     *
     * @param array<int,mixed> $values Submitted ID values.
     * @param string $label Input name for validation messages.
     * @return array<int,int>
     */
    private function normalizePositiveIdList(array $values, string $label): array
    {
        $ids = [];
        foreach ($values as $value) {
            if (!is_int($value) && !is_string($value)) {
                throw new InvalidArgumentException(ucfirst($label) . ' IDs must be positive integers.');
            }

            $rawId = trim((string)$value);
            if ($rawId === '') {
                continue;
            }

            $id = filter_var($rawId, FILTER_VALIDATE_INT);
            if (!is_int($id) || $id <= 0) {
                throw new InvalidArgumentException(ucfirst($label) . ' IDs must be positive integers.');
            }

            $ids[$id] = $id;
        }

        return array_values($ids);
    }

    /**
     * Apply either the framework policy scope or the RBAC service fallback to a query.
     *
     * @param mixed $identity Current authenticated identity.
     * @param string $action Scope action name.
     * @param \Cake\ORM\Query\SelectQuery $query Query to scope.
     * @param string $modelName Canonical RBAC model name.
     * @return \Cake\ORM\Query\SelectQuery
     */
    private function applyScope(
        mixed $identity,
        string $action,
        OrmSelectQuery $query,
        string $modelName,
    ): OrmSelectQuery {
        if (is_object($identity) && method_exists($identity, 'applyScope')) {
            return $identity->applyScope($action, $query);
        }

        return $this->rbacPermissionService->scopeQuery($identity, $modelName, $query, $action, 'user_id');
    }
}
