<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Model\Entity\Image;
use App\Service\ImageBrowseService;
use App\Service\ImagesAdminService;
use App\Service\ImageStorageService;
use App\Service\ImageUrlService;
use App\Service\PersonService;
use App\Service\TaggingServiceFactory;
use App\Service\TeamSeasonRosterService;
use Cake\Controller\ComponentRegistry;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\Log\Log;
use InvalidArgumentException;
use JsonException;
use Laminas\Diactoros\UploadedFile;
use Psr\Http\Message\UploadedFileInterface;
use Throwable;

/**
 * Admin Images Controller
 *
 * Thin HTTP orchestrator for the admin image-management surface.
 *
 * This controller keeps request/response concerns (method checks, auth
 * checks, flash messages, redirects, JSON/HTML response building) and delegates
 * admin data orchestration to ImagesAdminService plus specialized image
 * services.
 *
 * The serve action remains publicly accessible (also exposed via the public
 * images controller route), while mutating actions remain admin-auth guarded.
 *
 * @property \App\Model\Table\ImagesTable $Images
 * @property \App\Service\ImagesAdminService $imagesAdminService
 * @property \Authorization\Controller\Component\AuthorizationComponent $Authorization
 * @property \Cake\Controller\Component\FlashComponent $Flash
 */
class ImagesController extends AppController
{
    /**
     * @var \App\Service\ImagesAdminService
     */
    private ImagesAdminService $imagesAdminService;

    private ImageBrowseService $imageBrowseService;

    private ImageStorageService $imageStorageService;

    private ImageUrlService $imageUrlService;

    private PersonService $personService;

    private TeamSeasonRosterService $teamSeasonRosterService;

    private TaggingServiceFactory $taggingServiceFactory;

    /**
     * Create the controller with its image administration services.
     *
     * @param \Cake\Http\ServerRequest $request The current request.
     * @param \App\Service\ImagesAdminService $imagesAdminService The image administration service.
     * @param \App\Service\ImageBrowseService $imageBrowseService The image browsing service.
     * @param \App\Service\ImageStorageService $imageStorageService The image storage service.
     * @param \App\Service\ImageUrlService $imageUrlService The image URL service.
     * @param \App\Service\PersonService $personService The person service.
     * @param \App\Service\TeamSeasonRosterService $teamSeasonRosterService The roster service.
     * @param \App\Service\TaggingServiceFactory $taggingServiceFactory The tagging service factory.
     * @param \Cake\Controller\ComponentRegistry|null $components The component registry.
     */
    public function __construct(
        ServerRequest $request,
        ImagesAdminService $imagesAdminService,
        ImageBrowseService $imageBrowseService,
        ImageStorageService $imageStorageService,
        ImageUrlService $imageUrlService,
        PersonService $personService,
        TeamSeasonRosterService $teamSeasonRosterService,
        TaggingServiceFactory $taggingServiceFactory,
        ?ComponentRegistry $components = null,
    ) {
        parent::__construct($request, null, null, $components);
        $this->imagesAdminService = $imagesAdminService;
        $this->imageBrowseService = $imageBrowseService;
        $this->imageStorageService = $imageStorageService;
        $this->imageUrlService = $imageUrlService;
        $this->personService = $personService;
        $this->teamSeasonRosterService = $teamSeasonRosterService;
        $this->taggingServiceFactory = $taggingServiceFactory;
    }

    /**
     * Controller initialization: unlock actions from FormProtection when the UI
     * uses custom (non-FormHelper) fields.
     */
    public function initialize(): void
    {
        parent::initialize();
        if ($this->components()->has('FormProtection')) {
            $current = (array)$this->FormProtection->getConfig('unlockedActions');
            $unlockedActions = [
                'upload',
                'bulkUpload',
                'bulkUploadForm',
                'manipulate',
                'tags',
                'cropThumb',
                'cropHero',
            ];
            foreach ($unlockedActions as $action) {
                if (!in_array($action, $current, true)) {
                    $current[] = $action;
                }
            }
            $this->FormProtection->setConfig('unlockedActions', $current);
        }
    }

    /**
     * Upload an image and persist original + variants.
     * Stores files outside webroot (storage/images) and serves via serve() action.
     * Accepts optional usage context: model, foreign_key, field.
     */
    public function upload(): Response
    {
        $this->getRequest()->allowMethod(['post']);
        if (!$this->isAuthenticated()) {
            return $this->json(['success' => false, 'error' => 'Unauthenticated']);
        }
        try {
            // Prevent stray prior output (warnings) from corrupting JSON response
            if (ob_get_length()) {
                ob_clean();
            }
            $file = $this->extractUploaded();
            if (!$file) {
                return $this->json(['success' => false, 'error' => 'No file uploaded']);
            }

            $tagging = $this->taggingServiceFactory->forImages();
            $tags = $tagging->parseTagsFromRequest($this->getRequest());
            $manipulations = $this->collectManipulations();

            $ownerId = null;
            if ($this->components()->has('Authentication')) {
                try {
                    $identity = $this->Authentication->getIdentity();
                } catch (Throwable $e) {
                    $identity = null;
                }
                if ($identity !== null) {
                    if (method_exists($identity, 'getIdentifier')) {
                        $ownerId = (int)$identity->getIdentifier();
                    } elseif (method_exists($identity, 'getOriginalData')) {
                        $orig = $identity->getOriginalData();
                        if (is_array($orig) && !empty($orig['id'])) {
                            $ownerId = (int)$orig['id'];
                        } elseif (is_object($orig) && property_exists($orig, 'id')) {
                            $ownerId = (int)$orig->id;
                        }
                    }
                }
            }
            if ($ownerId === null) {
                $legacy = $this->getRequest()->getSession()->read('Auth');
                if (is_array($legacy) && !empty($legacy['id'])) {
                    $ownerId = (int)$legacy['id'];
                }
            }

            $result = $this->imageStorageService->upload($file, $tags, $manipulations, $ownerId);

            if (!empty($result['success'])) {
                /** @var \App\Model\Entity\Image $image */
                $image = $result['image'];

                // Apply full tag data coming from the tag form (including select fields)
                // parseTagsFromRequest only handles raw "tags" and context; applyFromData
                // will build tags from person_select/team_select/etc and persist them.
                try {
                    if ($image) {
                        $tagging->applyFromData((int)$image->id, (array)$this->getRequest()->getData());
                    }
                } catch (Throwable $e) {
                    // Log but don't fail the upload response
                    Log::warning('Image upload tagging failed: ' . $e->getMessage());
                }

                return $this->json([
                    'success' => true,
                    'image' => $this->serializeImage($image),
                    'existing' => (bool)($result['existing'] ?? false),
                ]);
            }

            $detail = $result['error']
                ?? $this->imageStorageService->getLastError()
                ?? 'Unable to save image';

            return $this->json(['success' => false, 'error' => $detail]);
        } catch (Throwable $e) {
            Log::error('Image upload exception: ' . $e->getMessage());

            return $this->json(['success' => false, 'error' => 'Exception: ' . $e->getMessage()]);
        }
    }

    /**
     * Compatibility endpoint that delegates image serving to the public
     * controller.
     * Example: /admin/images/serve/123?variant=thumb
     * redirects to /images/serve/123?variant=thumb.
     *
     * @param int $id
     */
    public function serve(int $id): Response
    {
        $request = $this->getRequest();
        $request->allowMethod(['get', 'head']);
        $params = $request->getQueryParams();
        $query = $params === [] ? '' : '?' . http_build_query($params);

        return $this->redirect('/images/serve/' . $id . $query);
    }

    /**
     * Management index view (list images with usage counts).
     */
    public function index(): void
    {
        $this->getRequest()->allowMethod(['get']);
        $this->set(
            'imageCount',
            $this->imagesAdminService->getTotalCount($this->getRequest()->getAttribute('identity')),
        );
        $this->set($this->imagesAdminService->getBulkTagFormData());
        // Let Cake render the template normally (no explicit return of Response which caused blank output)
    }

    /**
     * DataTables server-side JSON endpoint for admin images index.
     */
    public function datatables(): Response
    {
        $request = $this->getRequest();
        $request->allowMethod(['get']);

        $orderDir = 'desc';
        $orderColumn = 'id';

        $order = $request->getQuery('order');
        $columns = $request->getQuery('columns');
        if (is_array($order) && !empty($order)) {
            $firstOrder = reset($order);
            if (is_array($firstOrder)) {
                $dir = strtolower((string)($firstOrder['dir'] ?? 'desc'));
                if (in_array($dir, ['asc', 'desc'], true)) {
                    $orderDir = $dir;
                }

                $columnIndex = (int)($firstOrder['column'] ?? 0);
                if (is_array($columns) && isset($columns[$columnIndex]['data'])) {
                    $candidate = $columns[$columnIndex]['data'];
                    if (is_string($candidate) && $candidate !== '') {
                        $orderColumn = $candidate;
                    }
                }
            }
        }

        $result = $this->imagesAdminService->buildIndexDataTablesResponse([
            'draw' => (int)$request->getQuery('draw'),
            'start' => (int)$request->getQuery('start'),
            'length' => (int)$request->getQuery('length'),
            'searchValue' => trim((string)($request->getQuery('search')['value'] ?? '')),
            'orderDir' => $orderDir,
            'orderColumn' => $orderColumn,
            'csrfToken' => (string)$request->getAttribute('csrfToken'),
        ], $request->getAttribute('identity'));

        return $this->json([
            'draw' => $result['draw'],
            'recordsTotal' => $result['total'],
            'recordsFiltered' => $result['filtered'],
            'data' => $result['data'],
        ]);
    }

    /**
     * AJAX endpoint to browse images for modal selection.
     * Optionally filter by tag.
     */
    public function browse(): Response
    {
        $request = $this->getRequest();
        $request->allowMethod(['get']);
        if (!$this->isAuthenticated()) {
            return $this->json(['success' => false, 'error' => 'Unauthenticated']);
        }

        $tag = $request->getQuery('tag');
        $limit = $request->getQuery('limit');
        $search = $request->getQuery('q') ?? $request->getQuery('search');

        $payload = $this->imageBrowseService->browse(
            is_string($tag) ? $tag : null,
            is_string($search) ? $search : null,
            $limit !== null ? (int)$limit : null,
        );

        return $this->json($payload);
    }

    /**
     * Display image upload form with basic manipulation preview.
     */
    public function uploadForm(): void
    {
        $this->getRequest()->allowMethod(['get']);

        $this->viewBuilder()->setTemplate('upload');
    }

    /**
     * Render bulk upload and post-upload tagging controls.
     */
    public function bulkUploadForm(): void
    {
        $this->getRequest()->allowMethod(['get']);

        $this->set($this->imagesAdminService->getBulkTagFormData());

        $this->viewBuilder()->setTemplate('bulk_upload');
    }

    /**
     * Accept multiple uploads in one request.
     */
    public function bulkUpload(): Response
    {
        $request = $this->getRequest();
        $request->allowMethod(['post']);

        // Prevent stray output from corrupting JSON
        if (ob_get_length()) {
            ob_clean();
        }

        if (!$this->isAuthenticated()) {
            return $this->json(['success' => false, 'error' => 'Unauthenticated']);
        }

        try {
            $files = $request->getData('uploads') ?? [];
            if (!is_array($files) || $files === []) {
                return $this->json(['success' => false, 'error' => 'No files uploaded']);
            }

            $photoCredit = $request->getData('photo_credit');
            if ($photoCredit !== null && !is_string($photoCredit)) {
                return $this->json(['success' => false, 'error' => 'Invalid photo credit']);
            }

            $tagsInput = $request->getData('tags') ?? [];
            $contextInput = $request->getData('context') ?? [];

            // Collect common entity tags that will apply to all files
            $commonEntityTags = $this->imagesAdminService->buildCommonEntityTags((array)$request->getData());

            $results = [];
            foreach ($files as $index => $file) {
                // Normalize array-style uploads to PSR-7 UploadedFile
                if (!$file instanceof UploadedFileInterface) {
                    if (is_array($file) && !empty($file['tmp_name'])) {
                        $file = new UploadedFile(
                            $file['tmp_name'],
                            (int)($file['size'] ?? 0),
                            (int)($file['error'] ?? UPLOAD_ERR_OK),
                            $file['name'] ?? null,
                            $file['type'] ?? null,
                        );
                    } else {
                        $results[] = [
                            'index' => $index,
                            'name' => is_array($file) ? ($file['name'] ?? null) : null,
                            'success' => false,
                            'error' => 'Invalid upload payload',
                        ];
                        continue;
                    }
                }

                // Merge per-file tags with common entity tags
                $fileTags = $this->imagesAdminService->buildBulkUploadTags(
                    $tagsInput,
                    $contextInput,
                    (string)$index,
                );
                $allTags = array_merge($commonEntityTags, $fileTags);

                // Determine uploader id (owner) similarly to single upload
                $ownerId = null;
                if ($this->components()->has('Authentication')) {
                    try {
                        $identity = $this->Authentication->getIdentity();
                    } catch (Throwable $e) {
                        $identity = null;
                    }
                    if ($identity !== null) {
                        if (method_exists($identity, 'getIdentifier')) {
                            $ownerId = (int)$identity->getIdentifier();
                        } elseif (method_exists($identity, 'getOriginalData')) {
                            $orig = $identity->getOriginalData();
                            if (is_array($orig) && !empty($orig['id'])) {
                                $ownerId = (int)$orig['id'];
                            } elseif (is_object($orig) && property_exists($orig, 'id')) {
                                $ownerId = (int)$orig->id;
                            }
                        }
                    }
                }
                if ($ownerId === null) {
                    $legacy = $this->getRequest()->getSession()->read('Auth');
                    if (is_array($legacy) && !empty($legacy['id'])) {
                        $ownerId = (int)$legacy['id'];
                    }
                }

                $result = $this->imageStorageService->upload($file, $allTags, [], $ownerId, $photoCredit);

                $results[] = [
                    'index' => $index,
                    'name' => $file->getClientFilename(),
                    'success' => !empty($result['success']),
                    'existing' => $result['existing'] ?? false,
                    'error' => $result['error'] ?? null,
                    'image' => $result['image'] ?? null,
                ];
            }

            $anySuccess = (bool)count(array_filter($results, fn($r) => !empty($r['success'])));

            return $this->json([
                'success' => $anySuccess,
                'results' => $results,
            ]);
        } catch (Throwable $e) {
            Log::error('Bulk upload exception: ' . $e->getMessage());

            return $this->json(['success' => false, 'error' => 'Upload failed: ' . $e->getMessage()]);
        }
    }

    /**
     * Edit image metadata (status or original_name only for now).
     *
     * @param int $id
     */
    public function edit(int $id): ?Response
    {
        $identity = $this->getRequest()->getAttribute('identity');
        $pageData = $this->imagesAdminService->getEditPageData($id, $identity);

        // Handle basic image updates (original_name, status) only
        $request = $this->getRequest();
        if ($request->is(['post', 'put', 'patch'])) {
            $result = $this->imagesAdminService->updateMetadata($id, (array)$request->getData(), $identity);
            if ($result['success']) {
                $this->Flash->success('Image updated');
            } else {
                $this->Flash->error('Failed to update image');
            }

            return $this->redirect(['action' => 'edit', $id]);
        }

        $this->set($pageData);

        return null;
    }

    /**
     * Manage tags for an image.
     *
     * @param int $id
     */
    public function tags(int $id): ?Response
    {
        $request = $this->getRequest();
        $request->allowMethod(['get', 'post']);

        if ($request->is(['post'])) {
            $this->imagesAdminService->applyTags($id, (array)$request->getData(), $request->getAttribute('identity'));
            $this->Flash->success('Tags updated');

            return $this->redirect(['action' => 'tags', $id]);
        }

        $this->set($this->imagesAdminService->getTagsPageData($id, $request->getAttribute('identity')));

        $this->viewBuilder()->setTemplate('tags');

        return null;
    }

    /**
     * Delete an image and all its references.
     *
     * @param int $id
     */
    public function delete(int $id): Response
    {
        $this->getRequest()->allowMethod(['post', 'delete']);

        $result = $this->imagesAdminService->deleteImage($id, $this->getRequest()->getAttribute('identity'));

        if (!empty($result['deleted'])) {
            $this->Flash->success('Image deleted');
        } else {
            $this->Flash->error('Could not delete image');
        }

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Bulk delete images.
     */
    public function bulkDelete(): Response
    {
        $request = $this->getRequest();
        $request->allowMethod(['post']);

        $ids = $request->getData('ids') ?? [];
        if (!is_array($ids)) {
            $ids = [];
        }

        $result = $this->imagesAdminService->bulkDelete($ids, $request->getAttribute('identity'));
        $deleted = (int)($result['deleted'] ?? 0);

        $this->Flash->success("Deleted {$deleted} image(s)");

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Add tags to selected images or render a per-image conflict resolution step.
     */
    public function bulkTags(): ?Response
    {
        $request = $this->getRequest();
        $request->allowMethod(['post']);
        $expectsJson = str_contains(
            strtolower($request->getHeaderLine('Accept')),
            'application/json',
        );

        $submitted = (array)$request->getData();
        $rawImageIds = $submitted['image_ids'] ?? null;
        $imageIdValue = is_string($rawImageIds) ? $rawImageIds : '';
        $imageIds = $imageIdValue !== '' ? explode(',', $imageIdValue) : [];
        $confirmConflicts = (string)($submitted['confirm_conflicts'] ?? '') === '1';
        $resolutions = $submitted['resolutions'] ?? [];
        if (!is_array($resolutions)) {
            $resolutions = [];
        }
        unset($submitted['image_ids'], $submitted['confirm_conflicts'], $submitted['resolutions']);

        try {
            if ($confirmConflicts) {
                $rawTagData = $submitted['tag_data'] ?? null;
                unset($submitted['tag_data']);
                if (!is_string($rawTagData)) {
                    throw new InvalidArgumentException('The tag selection could not be restored. Please try again.');
                }
                $tagData = json_decode($rawTagData, true, 512, JSON_THROW_ON_ERROR);
                if (!is_array($tagData)) {
                    throw new InvalidArgumentException('The tag selection could not be restored. Please try again.');
                }
            } else {
                $tagFields = [
                    'person_select',
                    'team_select',
                    'teamseason_select',
                    'game_select',
                    'site_select',
                    'opponent_select',
                    'sport_select',
                    'roster_select',
                    'tags',
                    'preset_tags',
                ];
                $tagData = array_intersect_key($submitted, array_flip($tagFields));

                $conflicts = $this->imagesAdminService->getBulkTagConflicts(
                    $imageIds,
                    $tagData,
                    $request->getAttribute('identity'),
                );
                if ($conflicts !== []) {
                    $tagDataJson = json_encode(
                        $tagData,
                        JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT,
                    );
                    $isAjax = $expectsJson;
                    $this->set(compact('conflicts', 'tagDataJson', 'imageIdValue', 'isAjax'));
                    $this->viewBuilder()->setTemplate('bulk_tag_conflicts');
                    if ($expectsJson) {
                        $this->viewBuilder()->disableAutoLayout();
                        $this->response = $this->getResponse()
                            ->withStatus(409)
                            ->withType('text/html');
                    }

                    return null;
                }
            }

            $updatedCount = $this->imagesAdminService->applyTagsToImages(
                $imageIds,
                $tagData,
                $request->getAttribute('identity'),
                $resolutions,
            );
        } catch (JsonException) {
            if ($expectsJson) {
                return $this->json([
                    'success' => false,
                    'error' => 'The tag selection could not be restored. Please try again.',
                ])->withStatus(400);
            }
            $this->Flash->error('The tag selection could not be restored. Please try again.');

            return $this->redirect(['action' => 'index']);
        } catch (InvalidArgumentException $exception) {
            if ($expectsJson) {
                return $this->json([
                    'success' => false,
                    'error' => $exception->getMessage(),
                ])->withStatus(422);
            }
            $this->Flash->error($exception->getMessage());

            return $this->redirect(['action' => 'index']);
        } catch (RecordNotFoundException) {
            if ($expectsJson) {
                return $this->json([
                    'success' => false,
                    'error' => 'One or more selected images or tags are unavailable. No tags were changed.',
                ])->withStatus(404);
            }
            $this->Flash->error('One or more selected images or tags are unavailable. No tags were changed.');

            return $this->redirect(['action' => 'index']);
        }

        if ($expectsJson) {
            return $this->json([
                'success' => true,
                'updatedCount' => $updatedCount,
            ]);
        }

        $this->Flash->success(sprintf(
            'Bulk tags applied to %d image(s).',
            $updatedCount,
        ));

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Manipulate (crop, rotate, adjust) existing image.
     * GET: Display manipulation form with preview
     * POST: Apply manipulations and save
     *
     * @param int $id
     * @return \Cake\Http\Response
     */
    public function manipulate(int $id): Response
    {
        $image = $this->imagesAdminService->getImageById($id, $this->getRequest()->getAttribute('identity'), 'update');
        /** @var \App\Model\Entity\Image $image */

        $request = $this->getRequest();

        Log::debug("Manipulate action called for image ID: {$id}");
        Log::debug('Image entity: ' . json_encode($image->toArray()));
        $baseDir = WWW_ROOT . 'img' . DS . 'storage' . DS;
        $originalPath = $baseDir . $image->storage_path;

        Log::debug("Original path: {$originalPath}");

        if ($request->is('post')) {
            $mode = (string)($request->getData('mode') ?? 'apply');

            // Apply manipulations
            // Verify file existence
            if (!is_file($originalPath)) {
                Log::error("Image file not found: {$originalPath}");
                $this->Flash->error('Original image file not found');

                return $this->redirect(['action' => 'index']);
            }

            // Get manipulations from request
            $manipulations = $this->collectManipulations();
            if (empty($manipulations)) {
                $this->Flash->warning('No manipulations specified');

                return $this->redirect(['action' => 'manipulate', $id]);
            }

            // Check for custom thumbnail crop
            $thumbCrop = $request->getData('thumb_crop');
            try {
                $result = $this->imagesAdminService->manipulateImage(
                    $id,
                    $manipulations,
                    $mode,
                    is_array($thumbCrop) ? $thumbCrop : null,
                    $this->getRequest()->getAttribute('identity'),
                );

                if (empty($result['success']) && ($result['status'] ?? null) === 'missing_library') {
                    $this->Flash->error(
                        'Server-side image manipulation is unavailable (missing PHP GD/Imagick). '
                        . 'Install `php-gd` (recommended) or `php-imagick`, then restart PHP/Apache.',
                    );

                    return $this->redirect(['action' => 'manipulate', $id]);
                }

                if (!empty($result['success']) && ($result['status'] ?? null) === 'copied') {
                    $this->Flash->success('Saved manipulated image as a new copy');

                    return $this->redirect(['action' => 'edit', (int)$result['new_image_id']]);
                }

                $this->Flash->success('Image manipulations applied successfully');

                return $this->redirect(['action' => 'edit', $id]);
            } catch (Throwable $e) {
                Log::error('Failed to save manipulated image: ' . $e->getMessage());
                $this->Flash->error('Failed to save manipulated image: ' . $e->getMessage());

                return $this->redirect(['action' => 'manipulate', $id]);
            }
        }

        // GET: Display form with preview
        $this->set(compact('image'));

        return $this->render();
    }

    /**
     * Crop the thumbnail variant with custom crop coordinates.
     * Only regenerates the thumb variant without touching the original or other variants.
     * GET: Display crop editor form
     * POST: Apply crop and regenerate thumb variant
     *
     * @param int $id
     */
    public function cropThumb(int $id): Response
    {
        $image = $this->imagesAdminService->getImageById($id, $this->getRequest()->getAttribute('identity'), 'update');
        /** @var \App\Model\Entity\Image $image */

        $request = $this->getRequest();

        $baseDir = WWW_ROOT . 'img' . DS . 'storage' . DS;
        $originalPath = $baseDir . $image->storage_path;

        if ($request->is('post')) {
            // Verify file exists
            if (!is_file($originalPath)) {
                Log::error("Image file not found: {$originalPath}");
                $this->Flash->error('Original image file not found');

                return $this->redirect(['action' => 'edit', $id]);
            }

            // Get crop coordinates
            $crop = $request->getData('crop');
            if (!is_array($crop) || empty($crop['width']) || empty($crop['height'])) {
                $this->Flash->warning('No valid crop area specified');

                return $this->redirect(['action' => 'cropThumb', $id]);
            }

            $cropX = (int)($crop['x'] ?? 0);
            $cropY = (int)($crop['y'] ?? 0);
            $cropWidth = (int)($crop['width'] ?? 0);
            $cropHeight = (int)($crop['height'] ?? 0);

            if ($cropWidth <= 0 || $cropHeight <= 0) {
                $this->Flash->error('Invalid crop dimensions');

                return $this->redirect(['action' => 'cropThumb', $id]);
            }

            try {
                $this->imagesAdminService->cropThumb($id, [
                    'x' => $cropX,
                    'y' => $cropY,
                    'width' => $cropWidth,
                    'height' => $cropHeight,
                ], $this->getRequest()->getAttribute('identity'));

                $this->Flash->success('Thumbnail crop updated successfully');

                return $this->redirect(['action' => 'edit', $id]);
            } catch (Throwable $e) {
                Log::error('Failed to crop thumbnail: ' . $e->getMessage());
                $this->Flash->error('Failed to crop thumbnail: ' . $e->getMessage());

                return $this->redirect(['action' => 'cropThumb', $id]);
            }
        }

        // GET: Display crop editor form
        $this->set(compact('image'));

        return $this->render();
    }

    /**
     * Crop the hero variant with custom crop coordinates.
     * Only regenerates the hero variant without touching the original or other variants.
     * GET: Display crop editor form
     * POST: Apply crop and regenerate hero variant
     *
     * @param int $id
     */
    public function cropHero(int $id): Response
    {
        $image = $this->imagesAdminService->getImageById($id, $this->getRequest()->getAttribute('identity'), 'update');
        /** @var \App\Model\Entity\Image $image */

        $request = $this->getRequest();

        $baseDir = WWW_ROOT . 'img' . DS . 'storage' . DS;
        $originalPath = $baseDir . $image->storage_path;

        if ($request->is('post')) {
            if (!is_file($originalPath)) {
                Log::error("Image file not found: {$originalPath}");
                $this->Flash->error('Original image file not found');

                return $this->redirect(['action' => 'edit', $id]);
            }

            $crop = $request->getData('crop');
            if (!is_array($crop) || empty($crop['width']) || empty($crop['height'])) {
                $this->Flash->warning('No valid crop area specified');

                return $this->redirect(['action' => 'cropHero', $id]);
            }

            $cropX = (int)($crop['x'] ?? 0);
            $cropY = (int)($crop['y'] ?? 0);
            $cropWidth = (int)($crop['width'] ?? 0);
            $cropHeight = (int)($crop['height'] ?? 0);

            if ($cropWidth <= 0 || $cropHeight <= 0) {
                $this->Flash->error('Invalid crop dimensions');

                return $this->redirect(['action' => 'cropHero', $id]);
            }

            try {
                $this->imagesAdminService->cropHero($id, [
                    'x' => $cropX,
                    'y' => $cropY,
                    'width' => $cropWidth,
                    'height' => $cropHeight,
                ], $this->getRequest()->getAttribute('identity'));

                $this->Flash->success('Hero crop updated successfully');

                return $this->redirect(['action' => 'edit', $id]);
            } catch (Throwable $e) {
                Log::error('Failed to crop hero variant: ' . $e->getMessage());
                $this->Flash->error('Failed to crop hero variant: ' . $e->getMessage());

                return $this->redirect(['action' => 'cropHero', $id]);
            }
        }

        $this->set(compact('image'));

        return $this->render();
    }

    /**
     * Return roster entries for a given person as JSON (used by AJAX in tag UI).
     * Query param: person_id
     */
    public function rosters(): Response
    {
        $request = $this->getRequest();
        $request->allowMethod(['get']);
        $personId = (int)$request->getQuery('person_id');
        if ($personId <= 0) {
            return $this->json(['success' => true, 'rosters' => []]);
        }

        $out = $this->teamSeasonRosterService->getRostersForPersonLookup($personId, 200);

        return $this->json(['success' => true, 'rosters' => $out]);
    }

    /**
     * Return person search results for a given query as JSON (used by AJAX in tag UI).
     * Query param: q
     */
    public function persons(): Response
    {
        $request = $this->getRequest();
        $request->allowMethod(['get']);
        $q = trim((string)$request->getQuery('q'));
        if ($q === '') {
            return $this->json(['success' => true, 'persons' => []]);
        }

        $out = $this->personService->searchPersonsForImageTagging($q, 25);

        return $this->json(['success' => true, 'persons' => $out]);
    }

    /**
     * Determine if the current request is authenticated.
     * If the Authentication component is not available we assume this is
     * controlled elsewhere and return true to avoid blocking internal
     * operations during CLI/test runs.
     *
     * @return bool
     */
    private function isAuthenticated(): bool
    {
        // Prefer the Authentication plugin's identity when available (real app use).
        if ($this->components()->has('Authentication')) {
            try {
                $identity = $this->Authentication->getIdentity();
            } catch (Throwable $e) {
                $identity = null;
            }
            if ($identity !== null) {
                // IdentityInterface in CakePHP provides getIdentifier(). Use it when present.
                if (method_exists($identity, 'getIdentifier')) {
                    $id = $identity->getIdentifier();
                    if (!empty($id)) {
                        return true;
                    }
                }

                // Fallback: try to inspect original data for an 'id' field (entities, arrays, etc).
                if (method_exists($identity, 'getOriginalData')) {
                    $orig = $identity->getOriginalData();
                    if (is_array($orig) && !empty($orig['id'])) {
                        return true;
                    }
                    if (is_object($orig)) {
                        if (property_exists($orig, 'id') && !empty($orig->id)) {
                            return true;
                        }
                        if (method_exists($orig, 'getId') && !empty($orig->getId())) {
                            return true;
                        }
                    }
                }

                return false;
            }
        }

        // Rely exclusively on legacy Auth session by default (test harness uses AuthTestTrait to inject).
        $legacy = $this->getRequest()->getSession()->read('Auth');

        return is_array($legacy) && !empty($legacy['id']);
    }

    /**
     * Extract uploaded file from request and normalize to PSR-7 UploadedFile.
     *
     * @return \Psr\Http\Message\UploadedFileInterface|null
     */
    private function extractUploaded()
    {
        $request = $this->getRequest();
        $file = $request->getData('upload') ?? $request->getData('file');
        if (is_array($file) && isset($file['tmp_name'])) {
            $file = new UploadedFile(
                $file['tmp_name'],
                (int)($file['size'] ?? 0),
                (int)($file['error'] ?? UPLOAD_ERR_OK),
                (string)($file['name'] ?? ''),
                (string)($file['type'] ?? ''),
            );
        }

        return $file;
    }

    /**
     * Collect image manipulations from request (crop, rotate, brightness, contrast).
     */
    private function collectManipulations(): array
    {
        $manipulations = [];

        $request = $this->getRequest();

        // Crop coordinates
        $crop = $request->getData('crop');
        if (is_array($crop) && isset($crop['x'], $crop['y'], $crop['width'], $crop['height'])) {
            $manipulations['crop'] = [
                'x' => (int)$crop['x'],
                'y' => (int)$crop['y'],
                'width' => (int)$crop['width'],
                'height' => (int)$crop['height'],
            ];
        }

        // Rotation angle (allow negatives for straightening)
        $rotate = $request->getData('rotate');
        if ($rotate !== null && $rotate !== '') {
            $angle = (int)$rotate;
            // Accept a reasonable range including negatives; server will normalize
            if ($angle >= -180 && $angle <= 180) {
                $manipulations['rotate'] = $angle;
            }
        }

        // Brightness adjustment
        $brightness = $request->getData('brightness');
        if ($brightness !== null && $brightness !== '') {
            $value = (int)$brightness;
            if ($value >= -100 && $value <= 100) {
                $manipulations['brightness'] = $value;
            }
        }

        // Contrast adjustment
        $contrast = $request->getData('contrast');
        if ($contrast !== null && $contrast !== '') {
            $value = (int)$contrast;
            if ($value >= -100 && $value <= 100) {
                $manipulations['contrast'] = $value;
            }
        }

        // Blur
        $blur = $request->getData('blur');
        if ($blur !== null && $blur !== '') {
            $value = (int)$blur;
            if ($value > 0 && $value <= 100) {
                $manipulations['blur'] = $value;
            }
        }

        return $manipulations;
    }

    /**
     * Serialize image entity for JSON response.
     *
     * @param \App\Model\Entity\Image $image
     * @return array<string,mixed>
     */
    private function serializeImage(Image $image): array
    {
        $variants = [];
        $raw = $image->variants;
        if (is_string($raw)) {
            $raw = json_decode($raw, true) ?: [];
        }
        if (is_array($raw)) {
            $variants = $raw;
        }
        $baseUrl = $this->imageUrlService->urlForImage($image);
        $thumbnailUrl = $this->imageUrlService->urlForImage($image, ['variant' => 'thumb']);
        $heroUrl = $this->imageUrlService->urlForImage($image, ['variant' => 'hero']);
        $directUrl = $baseUrl;

        return [
            'id' => $image->id,
            'filename' => $image->filename,
            'url' => $baseUrl,
            'thumbnail_url' => $thumbnailUrl,
            'hero_url' => $heroUrl,
            'variants' => $variants,
            'direct_url' => $directUrl,
        ];
    }

    /**
     * Return JSON response helper.
     *
     * @param array $payload
     */
    private function json(array $payload): Response
    {
        return $this->getResponse()->withType('application/json')->withStringBody(json_encode($payload));
    }
}
