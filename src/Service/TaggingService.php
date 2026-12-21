<?php
declare(strict_types=1);

namespace App\Service;

use App\Model\Entity\Opponent;
use App\Model\Entity\Team;
use App\Model\Table\BlogPostsTable;
use Cake\Http\ServerRequest;
use Cake\ORM\Association\BelongsToMany;
use Cake\ORM\Table;
use Cake\Utility\Inflector;
use Cake\Utility\Text;
use LogicException;

/**
 * TaggingService centralizes the common tagging workflow for different entities.
 *
 * It can drive both image and blog post tagging (and any future taggable context)
 * by configuring the subject table, the tag table, and the association that links them.
 */
class TaggingService
{
    public const BLOG_POST_PRESET_TAGS = [
        'bio' => 'Bio',
        'preview' => 'Preview',
        'recap' => 'Recap',
    ];

    private string $subjectTableName;
    private string $associationName;
    private bool $pruneOrphans;
    private bool $allowContextTags;

    private Table $subjectTable;
    private Table $tagsTable;

    /**
     * @var array<string,\Cake\ORM\Table>
     */
    private array $labelTables;

    private BlogPostsTable $blogPostsTable;
    private PersonService $personService;
    private TeamSeasonService $teamSeasonService;
    private TeamSeasonRosterService $rosterService;
    private TeamSportContextService $teamSportContextService;
    private GameService $gameService;

    /**
     * Initialize a tagging service for the given tables and association.
     *
     * @param \Cake\ORM\Table $subjectTable Table backing the taggable subject.
     * @param \Cake\ORM\Table $tagsTable Table backing the tag storage.
     * @param string $associationName The association name that links the two tables.
     * @param array{pruneOrphans?:bool,allowContextTags?:bool} $options Behavior toggles.
     * @param array<string,\Cake\ORM\Table> $labelTables Tables used to resolve entity labels.
     * @param \App\Model\Table\BlogPostsTable $blogPostsTable The blog posts table.
     * @param \App\Service\PersonService $personService The person service.
     * @param \App\Service\TeamSeasonService $teamSeasonService The team season service.
     * @param \App\Service\TeamSeasonRosterService $rosterService The roster service.
     * @param \App\Service\TeamSportContextService $teamSportContextService The team sport context service.
     * @param \App\Service\GameService $gameService The game service.
     */
    public function __construct(
        Table $subjectTable,
        Table $tagsTable,
        string $associationName,
        array $options,
        array $labelTables,
        BlogPostsTable $blogPostsTable,
        PersonService $personService,
        TeamSeasonService $teamSeasonService,
        TeamSeasonRosterService $rosterService,
        TeamSportContextService $teamSportContextService,
        GameService $gameService,
    ) {
        $this->subjectTable = $subjectTable;
        $this->tagsTable = $tagsTable;
        $this->subjectTableName = $subjectTable->getAlias();
        $this->associationName = $associationName;
        $this->pruneOrphans = (bool)($options['pruneOrphans'] ?? false);
        $this->allowContextTags = (bool)($options['allowContextTags'] ?? false);
        $this->labelTables = $labelTables;
        $this->blogPostsTable = $blogPostsTable;
        $this->personService = $personService;
        $this->teamSeasonService = $teamSeasonService;
        $this->rosterService = $rosterService;
        $this->teamSportContextService = $teamSportContextService;
        $this->gameService = $gameService;
    }

    /**
     * Attach a list of tags to the given subject.
     *
     * @param int $subjectId Subject entity primary key.
     * @param array $tags Normalized tags to attach.
     * @param array{skipExistingCheck?:bool} $options Additional attachment flags.
     * @return array Slugs of tags that were attached.
     */
    public function attachTags(int $subjectId, array $tags, array $options = []): array
    {
        $table = $this->subjectTable;
        $association = $this->associationName;
        $entity = $table->get($subjectId, contain: [$association]);
        $existingTagIds = [];
        $existingTags = $entity->get(Inflector::underscore($association));
        if (is_iterable($existingTags)) {
            foreach ($existingTags as $tag) {
                $tagId = (int)($tag->get('id') ?? 0);
                if ($tagId > 0) {
                    $existingTagIds[] = $tagId;
                }
            }
        }

        $tagsTable = $this->tagsTable;
        $applied = [];
        $link = [];
        $skipExistingCheck = (bool)($options['skipExistingCheck'] ?? false);

        foreach ($this->normalizeTags($tags) as $tag) {
            $slug = $tag['slug'];
            $name = $tag['name'];

            $existing = $tagsTable->find()->where(['slug' => $slug])->first();
            if (!$existing) {
                $existing = $tagsTable->newEntity(['name' => $name, 'slug' => $slug]);
                $tagsTable->save($existing);
            } else {
                $needsSave = false;
                $existingSlug = (string)($existing->get('slug') ?? '');
                if (
                    $this->subjectTableName === 'BlogPosts'
                    && isset(self::BLOG_POST_PRESET_TAGS[$slug])
                    && strcasecmp($existingSlug, $slug) === 0
                    && $existingSlug !== $slug
                ) {
                    $existing->set('slug', $slug);
                    $needsSave = true;
                }

                $existingName = (string)($existing->get('name') ?? '');
                if ($name !== '' && $this->shouldUpdateName($existingName)) {
                    $existing->set('name', $name);
                    $needsSave = true;
                }

                if ($needsSave) {
                    $tagsTable->save($existing);
                }
            }

            $existingId = (int)($existing->get('id') ?? 0);
            if ($existingId > 0 && ($skipExistingCheck || !in_array($existingId, $existingTagIds, true))) {
                $link[] = $existing;
            }
            $applied[] = (string)($existing->get('slug') ?? '');
        }

        if ($link) {
            $table->{$association}->link($entity, $link);
        }

        return array_values(array_unique($applied));
    }

    /**
     * Remove selected tag links from a subject without replacing its other tags.
     *
     * @param int $subjectId Subject entity primary key.
     * @param array<int,string> $slugs Tag slugs to unlink.
     * @return void
     */
    public function removeTagsBySlugs(int $subjectId, array $slugs): void
    {
        $slugs = array_values(array_unique(array_filter($slugs, static fn(string $slug): bool => $slug !== '')));
        if ($slugs === []) {
            return;
        }

        if (!$this->subjectTable->associations()->has($this->associationName)) {
            return;
        }
        $association = $this->subjectTable->associations()->get($this->associationName);
        if (!$association instanceof BelongsToMany) {
            return;
        }

        $entity = $this->subjectTable->get($subjectId, contain: [$this->associationName]);
        $attachedTags = $entity->get(Inflector::underscore($this->associationName));
        if (!is_iterable($attachedTags)) {
            return;
        }

        $tagsToUnlink = [];
        foreach ($attachedTags as $tag) {
            if (in_array((string)($tag->get('slug') ?? ''), $slugs, true)) {
                $tagsToUnlink[] = $tag;
            }
        }
        if ($tagsToUnlink !== []) {
            $this->subjectTable->{$this->associationName}->unlink($entity, $tagsToUnlink);
        }
    }

    /**
     * Replace all existing tags for the subject with a fresh list.
     *
     * @param int $subjectId Subject primary key.
     * @param array $tags Tags to persist.
     * @return array Applied tag slugs.
     */
    public function replaceTags(int $subjectId, array $tags): array
    {
        $this->deleteExistingAttachments($subjectId);
        $applied = $this->attachTags($subjectId, $tags, ['skipExistingCheck' => true]);
        if ($this->pruneOrphans) {
            $this->pruneOrphanedTags();
        }

        return $applied;
    }

    /**
     * Build tags from incoming data and persist them on the subject.
     *
     * @param int $subjectId Subject primary key.
     * @param array $data Incoming request data.
     * @return array Applied tag slugs.
     */
    public function applyFromData(int $subjectId, array $data): array
    {
        if (!$this->hasTagInput($data)) {
            return [];
        }

        $tags = $this->buildTagsFromData($data);
        if ($tags === [] && $subjectId <= 0) {
            return [];
        }

        return $this->replaceTags($subjectId, $tags);
    }

    /**
     * Parse tag data from an HTTP request and deduplicate entries.
     *
     * @param \Cake\Http\ServerRequest $request HTTP request containing tags/context payload.
     * @return array Normalized tag list.
     */
    public function parseTagsFromRequest(ServerRequest $request): array
    {
        $tags = [];

        $raw = $request->getData('tags') ?? $request->getQuery('tags') ?? [];
        if (is_string($raw)) {
            $raw = array_map('trim', explode(',', $raw));
        }
        if (is_array($raw)) {
            $tags = array_values(array_filter(array_map(fn($t) => trim((string)$t), $raw), fn($t) => $t !== ''));
        }

        $contextJson = $request->getData('context') ?? $request->getQuery('context');
        if ($this->allowContextTags && $contextJson && is_string($contextJson)) {
            $context = json_decode($contextJson, true);
            if (is_array($context) && isset($context['type'], $context['id'])) {
                $type = strtolower((string)$context['type']);
                $id = (int)$context['id'];

                if ($type === 'person' && $id > 0) {
                    $tags[] = [
                        'slug' => "person-{$id}",
                        'name' => $this->personService->getDisplayLabel($id),
                    ];
                } elseif ($type === 'teamseason' && $id > 0) {
                    $tags[] = [
                        'slug' => "teamseason-{$id}",
                        'name' => $this->teamSeasonService->getDisplayLabel($id),
                    ];
                } elseif (in_array($type, ['blog', 'blogpost', 'post'], true) && $id > 0) {
                    $label = $this->blogPostsTable->getDisplayLabel($id);
                    $tags[] = [
                        'slug' => "blogpost-{$id}",
                        'name' => $label,
                    ];
                } elseif ($type === 'game' && $id > 0) {
                    $tags[] = [
                        'slug' => "game-{$id}",
                        'name' => $this->getGameTagDisplayLabel($id),
                    ];
                }
            }
        }

        $unique = [];
        foreach ($tags as $tag) {
            if (is_array($tag) && isset($tag['slug'])) {
                $unique[(string)$tag['slug']] = $tag;
            } else {
                $slug = (string)$tag;
                $unique[$slug] = $slug;
            }
        }

        return array_values($unique);
    }

    /**
     * Remove tags that are no longer linked to any subject.
     *
     * @return void
     */
    public function pruneOrphanedTags(): void
    {
        if (!$this->pruneOrphans) {
            return;
        }

        $tagsTable = $this->tagsTable;
        if (!$tagsTable->associations()->has($this->subjectTableName)) {
            return;
        }

        $related = $this->subjectTableName;
        $query = $tagsTable->find()
            ->select(['id'])
            ->leftJoinWith($related)
            ->where(["{$related}.id IS" => null]);

        foreach ($query as $tag) {
            $tagsTable->delete($tag);
        }
    }

    /**
     * Normalize submitted form data into raw tag payloads.
     *
     * @param array $data Input array containing select values and raw tag strings.
     * @return array Structured tag data ready for persistence.
     */
    public function buildTagsFromData(array $data): array
    {
        $tagsToApply = [];
        $displayNames = [];
        $map = $this->entityTagMap();
        $hasRoster = !empty($data['roster_select']) && (int)$data['roster_select'] > 0;

        // Multi-person support: allow person_select to be a scalar, CSV string, or array of ids.
        $personIds = [];
        if (!$hasRoster && array_key_exists('person_select', $data)) {
            $personIds = $this->parseIdList($data['person_select']);
        }

        // Handle persons first (and remove from the generic map loop).
        if ($personIds) {
            foreach ($personIds as $pid) {
                $slug = 'person-' . $pid;
                $display = $this->personService->getDisplayLabel($pid);
                $tagsToApply[$slug] = ['slug' => $slug, 'name' => (string)$display];
                $displayNames[] = (string)$display;
            }
        }

        // Ensure generic loop doesn't treat person_select as scalar.
        if (isset($map['person_select'])) {
            unset($map['person_select']);
        }

        foreach ($map as $field => $meta) {
            if ($hasRoster && $field === 'teamseason_select') {
                continue;
            }
            $skipWhenRoster = ['game_select', 'site_select', 'opponent_select', 'team_select', 'sport_select'];
            if ($hasRoster && in_array($field, $skipWhenRoster, true)) {
                continue;
            }

            if (!empty($data[$field])) {
                $id = (int)$data[$field];
                if ($id > 0) {
                    $display = '';
                    if (isset($meta['service'])) {
                        if ($meta['service'] === 'person') {
                            $display = $this->personService->getDisplayLabel($id);
                        } elseif ($meta['service'] === 'sport') {
                            $display = $this->teamSportContextService->resolveSportNameFromTeam(
                                (object)['sport_id' => $id],
                            ) ?? 'sport';
                        } else {
                            $display = $this->teamSeasonService->getDisplayLabel($id);
                        }
                    } else {
                        $table = $this->labelTables[$meta['table']]
                            ?? throw new LogicException('Tag label table dependency is missing.');
                        $alias = $table->getAlias();
                        $query = $table->find()->select()->where([$alias . '.id' => $id]);
                        if (!empty($meta['contain']) && is_array($meta['contain'])) {
                            $query->contain($meta['contain']);
                        }
                        $row = $query->first();
                        $display = $meta['label']($row);
                    }

                    $slug = $meta['prefix'] . $id;
                    $tagsToApply[$slug] = ['slug' => $slug, 'name' => (string)$display];
                    $displayNames[] = (string)$display;
                }
            }
        }

        if ($hasRoster) {
            $rosterId = (int)$data['roster_select'];
            $rosterData = $this->rosterService->getRosterDisplayData($rosterId);

            $personTag = 'person-' . $rosterData['person_id'];
            if (!isset($tagsToApply[$personTag])) {
                $tagsToApply[$personTag] = [
                    'slug' => $personTag,
                    'name' => $rosterData['person_label'],
                ];
                $displayNames[] = $rosterData['person_label'];
            }

            $rosterSlug = 'team_season_roster-' . $rosterId;
            $tagsToApply[$rosterSlug] = [
                'slug' => $rosterSlug,
                'name' => $rosterData['team_season_label'],
            ];
        }

        $raw = $data['tags'] ?? [];
        if (is_string($raw)) {
            $raw = array_map('trim', explode(',', $raw));
        }
        if (is_array($raw)) {
            foreach ($raw as $value) {
                $value = trim((string)$value);
                if ($value === '') {
                    continue;
                }
                $matched = false;
                foreach ($displayNames as $dn) {
                    if (strcasecmp($dn, $value) === 0) {
                        $matched = true;
                        break;
                    }
                }
                if ($matched) {
                    continue;
                }
                $tagsToApply[$value] = $value;
            }
        }

        if ($this->subjectTableName === 'BlogPosts') {
            $presetTags = $data['preset_tags'] ?? [];
            if (!is_array($presetTags)) {
                $presetTags = [$presetTags];
            }
            foreach ($presetTags as $presetTag) {
                if (!is_scalar($presetTag)) {
                    continue;
                }

                $slug = trim((string)$presetTag);
                if (!isset(self::BLOG_POST_PRESET_TAGS[$slug])) {
                    continue;
                }

                foreach ($tagsToApply as $key => $tag) {
                    if (is_string($tag) && Text::slug($tag) === $slug) {
                        unset($tagsToApply[$key]);
                    }
                }
                $tagsToApply[$slug] = [
                    'slug' => $slug,
                    'name' => self::BLOG_POST_PRESET_TAGS[$slug],
                ];
            }
        }

        $final = [];
        foreach ($tagsToApply as $val) {
            $final[] = is_array($val) ? $val : (string)$val;
        }

        return $final;
    }

    /**
     * Normalize an incoming id list value (scalar, CSV, or array) into unique positive ints.
     *
     * @param mixed $value
     * @return array<int,int>
     */
    private function parseIdList(mixed $value): array
    {
        $raw = [];

        if (is_array($value)) {
            $raw = $value;
        } elseif (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '') {
                $raw = [];
            } elseif (str_contains($trimmed, ',')) {
                $raw = array_map('trim', explode(',', $trimmed));
            } else {
                $raw = [$trimmed];
            }
        } elseif ($value !== null) {
            $raw = [$value];
        }

        $ids = [];
        foreach ($raw as $item) {
            $id = (int)$item;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }

    /**
     * Remove prior tag links for the provided subject.
     *
     * @param int $subjectId Subject primary key.
     */
    private function deleteExistingAttachments(int $subjectId): void
    {
        $table = $this->subjectTable;
        if (!$table->associations()->has($this->associationName)) {
            return;
        }
        $association = $table->associations()->get($this->associationName);
        if (!$association instanceof BelongsToMany) {
            return;
        }

        $entity = $table->get($subjectId, contain: [$this->associationName]);
        $linked = $entity->{$this->associationName} ?? [];
        if ($linked) {
            $table->{$this->associationName}->unlink($entity, $linked);
        }

        $junctionTable = $association->junction();
        $foreignKey = $association->getForeignKey();
        if ($foreignKey) {
            $junctionTable->deleteAll([$foreignKey => $subjectId]);
        }
    }

    /**
     * Define the metadata used to turn select fields into tags.
     *
     * @return array Metadata keyed by select element name.
     */
    private function entityTagMap(): array
    {
        return [
            'person_select' => [
                'prefix' => 'person-',
                'service' => 'person',
            ],
            'teamseason_select' => [
                'prefix' => 'teamseason-',
                'service' => 'teamseason',
            ],
            'game_select' => [
                'prefix' => 'game-',
                'table' => 'Games',
                'contain' => ['Opponents'],
                'label' => function ($row): string {
                    $id = (int)($row->id ?? 0);
                    if ($id <= 0) {
                        return 'game';
                    }

                    $opponentName = '';
                    if ($row->opponent instanceof Opponent) {
                        $opponentName = $row->opponent->getDisplayName();
                    }

                    return $this->gameService->formatGameTagLabelFromRow(
                        $row->game_date ?? null,
                        $opponentName,
                        (int)($row->hrn ?? 0),
                        $id,
                    );
                },
            ],
            'site_select' => [
                'prefix' => 'site-',
                'table' => 'Sites',
                'label' => fn($row) => $row->site_name ?? 'site',
            ],
            'opponent_select' => [
                'prefix' => 'opponent-',
                'table' => 'Opponents',
                'label' => static fn($row): string => $row instanceof Opponent
                    ? $row->getDisplayName()
                    : 'opponent',
            ],
            'team_select' => [
                'prefix' => 'team-',
                'table' => 'Teams',
                'label' => static fn($row): string => $row instanceof Team ? $row->getDisplayName() : 'team',
            ],
            'sport_select' => [
                'prefix' => 'sport-',
                'service' => 'sport',
            ],
        ];
    }

    /**
     * Determine whether a submitted payload contains tag fields.
     *
     * @param array $data Incoming request data.
     * @return bool
     */
    private function hasTagInput(array $data): bool
    {
        foreach (array_keys($this->entityTagMap()) as $field) {
            if (array_key_exists($field, $data)) {
                return true;
            }
        }

        if (array_key_exists('roster_select', $data) || array_key_exists('tags', $data)) {
            return true;
        }

        return $this->subjectTableName === 'BlogPosts' && array_key_exists('preset_tags', $data);
    }

    /**
     * Ensure tags contain both slug and human label.
     *
     * @param array<int,mixed> $tags Raw tag inputs (strings or arrays).
     * @return array<int,array{slug:string,name:string}> Normalized tags.
     */
    public function normalizeTags(array $tags): array
    {
        $normalized = [];
        foreach ($tags as $tag) {
            if (is_array($tag) && isset($tag['slug'])) {
                $slug = (string)$tag['slug'];
                $name = isset($tag['name']) ? (string)$tag['name'] : $slug;
            } else {
                $name = trim((string)$tag);
                if ($name === '') {
                    continue;
                }
                $slug = Text::slug($name) ?: strtolower($name);
            }
            $normalized[$slug] = ['slug' => $slug, 'name' => $name];
        }

        return array_values($normalized);
    }

    /**
     * Determine whether the name should be synced when saving a tag.
     *
     * @param string $existingName
     */
    private function shouldUpdateName(string $existingName): bool
    {
        if ($existingName === '') {
            return true;
        }
        if ($existingName === strtolower($existingName)) {
            return true;
        }
        if (preg_match('/^(?:roster|team ?season|team_season_roster|person)[\s_-]*\d+$/i', $existingName)) {
            return true;
        }

        return false;
    }

    /**
     * Resolve a display label for a game id used by context tagging.
     *
     * @param int $gameId
     */
    private function getGameTagDisplayLabel(int $gameId): string
    {
        return $this->gameService->getGameTagDisplayLabel($gameId);
    }
}
