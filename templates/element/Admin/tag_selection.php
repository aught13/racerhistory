<?php
declare(strict_types=1);

use App\Service\PersonService;
use App\Service\TeamSeasonRosterService;

/**
 * @var \App\View\AppView $this
 * @var mixed $idPrefix
 * @var mixed $tagSelection
 * @var mixed $tagString
 * @var mixed $showRoster
 * @var array<string,string> $presetTags
 * @var array<\App\Model\Entity\Team> $teams <-- Add these
 * @var array<\App\Model\Entity\TeamSeason> $teamSeasons
 * @var array<\App\Model\Entity\Game> $games
 * @var array<\App\Model\Entity\Site> $sites
 * @var array<\App\Model\Entity\Opponent> $opponents
 * @var array<\App\Model\Entity\Sport> $sports
 * @var array<\App\Model\Entity\Tag> $currentTags
 */

$idPrefixBase = (string)($idPrefix ?? '');
$idPrefixNormalized = $idPrefixBase !== '' ? rtrim($idPrefixBase, '_') . '_' : '';
$id = fn(string $name): string => $idPrefixNormalized . $name;

$teams = is_iterable($teams ?? []) ? $teams : [];
$teamSeasons = is_iterable($teamSeasons ?? []) ? $teamSeasons : [];
$games = is_iterable($games ?? []) ? $games : [];
$sites = is_iterable($sites ?? []) ? $sites : [];
$opponents = is_iterable($opponents ?? []) ? $opponents : [];
$sports = is_iterable($sports ?? []) ? $sports : [];
$currentTags = is_iterable($currentTags ?? []) ? $currentTags : [];
$presetTags = is_array($presetTags ?? null) ? $presetTags : [];
$tagStringValue = (string)($tagString ?? '');
$showTeamId = !empty($showTeamId);
$showRoster = !isset($showRoster) || (bool)$showRoster;
$selectedPresetTags = [];
foreach ($currentTags as $tag) {
    $slug = (string)($tag->slug ?? $tag['slug'] ?? '');
    $presetSlug = strtolower($slug);
    if (isset($presetTags[$presetSlug])) {
        $selectedPresetTags[$presetSlug] = true;
    }
}

$freeform = array_merge([
    'type' => 'textarea',
    'name' => 'tags',
    'value' => $tagStringValue,
    'label' => 'Additional Tags (comma-separated)',
    'help' => 'Freeform tags will be included along with entity tags.',
    'attributes' => [
        'rows' => 3,
        'id' => 'tagsInput',
    ],
], (array)($freeform ?? []));
if (empty($freeform['attributes']['class'])) {
    $freeform['attributes']['class'] = 'form-control';
}
$freeform['value'] = (string)($freeform['value'] ?? '');
$freeformId = $freeform['attributes']['id'] ?? 'tagsInput';
$freeform['attributes']['id'] = $id($freeformId);

$selectionOverrides = (array)($tagSelection ?? []);
$selectedPersonIds = $selectionOverrides['selectedPersonIds'] ?? null;
$selectedTeamId = $selectionOverrides['selectedTeamId'] ?? null;
$selectedTeamSeasonId = $selectionOverrides['selectedTeamSeasonId'] ?? null;
$selectedGameId = $selectionOverrides['selectedGameId'] ?? null;
$selectedSiteId = $selectionOverrides['selectedSiteId'] ?? null;
$selectedOpponentId = $selectionOverrides['selectedOpponentId'] ?? null;
$selectedSportId = $selectionOverrides['selectedSportId'] ?? null;
$selectedRosterId = $selectionOverrides['selectedRosterId'] ?? null;

if ($selectedPersonIds !== null && !is_array($selectedPersonIds)) {
    $selectedPersonIds = [(int)$selectedPersonIds];
}
if ($selectedPersonIds === null) {
    $selectedPersonIds = [];
}

$personService = new PersonService();
$rosterService = new TeamSeasonRosterService();
$selectedGameLabelFromTag = '';
$selectedSiteLabelFromTag = '';
$selectedOpponentLabelFromTag = '';
$selectedRosterLabelFromTag = '';
foreach ($currentTags as $tag) {
    $slug = (string)($tag->slug ?? $tag['slug'] ?? '');
    if ($slug === '') {
        continue;
    }
    if (str_starts_with($slug, 'person-')) {
        $selectedPersonIds[] = (int)substr($slug, strlen('person-'));
    } elseif (str_starts_with($slug, 'teamseason-')) {
        $selectedTeamSeasonId = (int)substr($slug, strlen('teamseason-'));
    } elseif (str_starts_with($slug, 'game-')) {
        $selectedGameId = (int)substr($slug, strlen('game-'));
        if ($selectedGameLabelFromTag === '') {
            $selectedGameLabelFromTag = (string)($tag->name ?? $tag['name'] ?? '');
        }
    } elseif (str_starts_with($slug, 'site-')) {
        $selectedSiteId = (int)substr($slug, strlen('site-'));
        if ($selectedSiteLabelFromTag === '') {
            $selectedSiteLabelFromTag = (string)($tag->name ?? $tag['name'] ?? '');
        }
    } elseif (str_starts_with($slug, 'opponent-')) {
        $selectedOpponentId = (int)substr($slug, strlen('opponent-'));
        if ($selectedOpponentLabelFromTag === '') {
            $selectedOpponentLabelFromTag = (string)($tag->name ?? $tag['name'] ?? '');
        }
    } elseif (str_starts_with($slug, 'team-')) {
        $selectedTeamId = (int)substr($slug, strlen('team-'));
    } elseif (str_starts_with($slug, 'sport-')) {
        $selectedSportId = (int)substr($slug, strlen('sport-'));
    } elseif (str_starts_with($slug, 'team_season_roster-')) {
        $selectedRosterId = (int)substr($slug, strlen('team_season_roster-'));
        if ($selectedRosterLabelFromTag === '') {
            $selectedRosterLabelFromTag = (string)($tag->name ?? $tag['name'] ?? '');
        }
        if (!$selectedPersonIds && $selectedRosterId) {
            $rosterData = $rosterService->getRosterDisplayData($selectedRosterId);
            $selectedPersonIds = [(int)($rosterData['person_id'] ?? 0)];
            if ($selectedRosterLabelFromTag === '') {
                $selectedRosterLabelFromTag = (string)($rosterData['team_season_label'] ?? '');
            }
        }
    }
}

$selectedPersonIds = array_values(array_unique(array_map('intval', $selectedPersonIds)));
$selectedPersons = [];
foreach ($selectedPersonIds as $pid) {
    if ($pid <= 0) {
        continue;
    }
    $selectedPersons[] = ['id' => $pid, 'label' => $personService->getDisplayLabel($pid)];
}

$selectedGameLabel = '';
if ($selectedGameId) {
    foreach ($games as $g) {
        if ((int)($g['id'] ?? 0) === (int)$selectedGameId) {
            $selectedGameLabel = (string)($g['label'] ?? '');
            break;
        }
    }
}
$selectedGameLabel = $selectedGameLabel !== '' ? $selectedGameLabel : $selectedGameLabelFromTag;
$selectedSiteLabel = '';
if ($selectedSiteId) {
    foreach ($sites as $s) {
        if ((int)($s['id'] ?? 0) === (int)$selectedSiteId) {
            $selectedSiteLabel = (string)($s['label'] ?? '');
            break;
        }
    }
}
$selectedSiteLabel = $selectedSiteLabel !== '' ? $selectedSiteLabel : $selectedSiteLabelFromTag;
$selectedOpponentLabel = '';
if ($selectedOpponentId) {
    foreach ($opponents as $o) {
        if ((int)($o['id'] ?? 0) === (int)$selectedOpponentId) {
            $selectedOpponentLabel = (string)($o['label'] ?? '');
            break;
        }
    }
}
$selectedOpponentLabel = $selectedOpponentLabel !== '' ? $selectedOpponentLabel : $selectedOpponentLabelFromTag;

$selectedRosterLabel = $selectedRosterLabelFromTag;

$initialPersonCount = count($selectedPersons);
$initialRosterId = (int)($selectedRosterId ?? 0);
$unlockedFields = [
    'person_search',
    'person_select',
    'team_select',
    'teamseason_select',
    'game_search',
    'game_select',
    'site_search',
    'site_select',
    'opponent_search',
    'opponent_select',
    'sport_select',
    'roster_select',
    'tags',
];
foreach ($unlockedFields as $field) {
    $this->Form->unlockField($field);
}
?>

<?php
// Provide both legacy attributes (used by inline fallback script) and
// Stimulus-compatible value attributes so dynamic insertion via AJAX
// still supplies initial data to the `tag-selection` controller.
$initialPersonsJson = h(json_encode($selectedPersons, JSON_THROW_ON_ERROR | JSON_HEX_QUOT));
$initialRosterIdVal = h((int)($initialRosterId ?? 0));
?>
<div
    data-controller="tag-selection"
    data-initial-persons-json="<?= $initialPersonsJson ?>"
    data-initial-roster-id="<?= $initialRosterIdVal ?>"
    data-tag-selection-initial-persons-json-value="<?= $initialPersonsJson ?>"
    data-tag-selection-initial-roster-id-value="<?= $initialRosterIdVal ?>"
>
<div class="row">
    <div class="col-md-6 mb-3">
        <label class="form-label">Person</label>
        <div id="<?= h($id('selectedPersons')) ?>" class="d-flex flex-wrap gap-2 mb-2" data-tag-selection-target="selectedPersons"></div>
        <input
            type="text"
            name="person_search"
            id="<?= h($id('person_search')) ?>"
            data-tag-selection-target="personSearch"
            list="<?= h($id('personsList')) ?>"
            class="form-control"
            placeholder="Search person by name"
            autocomplete="off"
        />
        <div class="d-flex gap-2 mt-2">
            <button type="button" class="btn btn-outline-secondary btn-sm" id="<?= h($id('add_person_btn')) ?>" data-tag-selection-target="addPersonButton">Add Person</button>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="<?= h($id('clear_persons_btn')) ?>" data-tag-selection-target="clearPersonsButton">Clear</button>
        </div>
        <datalist id="<?= h($id('personsList')) ?>" data-tag-selection-target="personsList"></datalist>
        <div id="<?= h($id('person_hidden_inputs')) ?>" data-tag-selection-target="personHiddenInputs">
            <?php foreach ($selectedPersons as $p) : ?>
                <input type="hidden" name="person_select[]" value="<?= h((int)$p['id']) ?>" />
            <?php endforeach; ?>
        </div>
        <div class="form-text">You can tag multiple people. If a roster entry is selected, only one person may be tagged.</div>
    </div>

    <div class="col-md-6 mb-3">
        <label class="form-label">Team</label>
        <select name="team_select" id="<?= h($id('team_select')) ?>" class="form-select">
            <option value="">-- select team --</option>
            <?= $this->element('Admin/team_select_options', [
                'teams' => $teams,
                'selectedValue' => $selectedTeamId,
                'showId' => $showTeamId,
            ]) ?>
        </select>
    </div>
</div>

<div class="row">
    <div class="col-md-6 mb-3">
        <label class="form-label">Team Season</label>
        <select name="teamseason_select" id="<?= h($id('teamseason_select')) ?>" class="form-select" data-tag-selection-target="teamSeasonSelect">
            <option value="">-- select team season --</option>
            <?php foreach ($teamSeasons as $ts) : ?>
                <option value="<?= h($ts['id']) ?>" <?= $selectedTeamSeasonId === (int)$ts['id'] ? 'selected' : '' ?>><?= h($ts['label']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="col-md-6 mb-3">
        <label class="form-label">Game</label>
        <div id="<?= h($id('selectedGame')) ?>" class="d-flex flex-wrap gap-2 mb-2" data-tag-selection-target="selectedGame"></div>
        <input
            type="text"
            name="game_search"
            id="<?= h($id('game_search')) ?>"
            data-tag-selection-target="gameSearch"
            list="<?= h($id('gamesList')) ?>"
            class="form-control"
            placeholder="Search game"
            autocomplete="off"
            value="<?= h($selectedGameLabel) ?>"
            <?= $selectedTeamSeasonId ? '' : 'disabled' ?>
        />
        <datalist id="<?= h($id('gamesList')) ?>" data-tag-selection-target="gamesList"></datalist>
        <input type="hidden" name="game_select" id="<?= h($id('game_select')) ?>" value="<?= h((int)$selectedGameId) ?>" data-tag-selection-target="gameSelect" />
        <div class="form-text">Must select a Team Season first.</div>
    </div>
</div>

<div class="row">
    <div class="col-md-6 mb-3">
        <label class="form-label">Site</label>
        <input
            type="text"
            name="site_search"
            id="<?= h($id('site_search')) ?>"
            data-tag-selection-target="siteSearch"
            list="<?= h($id('sitesList')) ?>"
            class="form-control"
            placeholder="Search site"
            autocomplete="off"
            value="<?= h($selectedSiteLabel) ?>"
        />
        <datalist id="<?= h($id('sitesList')) ?>" data-tag-selection-target="sitesList"></datalist>
        <input type="hidden" name="site_select" id="<?= h($id('site_select')) ?>" value="<?= h((int)$selectedSiteId) ?>" data-tag-selection-target="siteSelect" />
    </div>

    <div class="col-md-6 mb-3">
        <label class="form-label">Opponent</label>
        <input
            type="text"
            name="opponent_search"
            id="<?= h($id('opponent_search')) ?>"
            data-tag-selection-target="opponentSearch"
            list="<?= h($id('opponentsList')) ?>"
            class="form-control"
            placeholder="Search opponent"
            autocomplete="off"
            value="<?= h($selectedOpponentLabel) ?>"
        />
        <datalist id="<?= h($id('opponentsList')) ?>" data-tag-selection-target="opponentsList"></datalist>
        <input type="hidden" name="opponent_select" id="<?= h($id('opponent_select')) ?>" value="<?= h((int)$selectedOpponentId) ?>" data-tag-selection-target="opponentSelect" />
    </div>
</div>

<div class="row">
    <div class="col-md-6 mb-3">
        <label class="form-label">Sport</label>
        <select name="sport_select" id="<?= h($id('sport_select')) ?>" class="form-select">
            <option value="">-- select sport --</option>
            <?php foreach ($sports as $sp) : ?>
                <option value="<?= h($sp['id']) ?>" <?= $selectedSportId === (int)$sp['id'] ? 'selected' : '' ?>><?= h($sp['label']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="col-md-6 mb-3">
        <label class="form-label">Team Season Roster Entry</label>
        <div id="<?= h($id('selectedRoster')) ?>" class="d-flex flex-wrap gap-2 mb-2" data-initial-label="<?= h($selectedRosterLabel) ?>"></div>
        <select name="roster_select" id="<?= h($id('roster_select')) ?>" class="form-select" data-tag-selection-target="rosterSelect" <?= $showRoster && $initialPersonCount === 1 ? '' : 'disabled' ?> >
            <option value="">-- select roster entry --</option>
        </select>
        <div class="form-text">
            <?= $showRoster
                ? 'Must select a Person first. Other tags cannot be set when a Roster entry is selected.'
                : 'Roster entries cannot be bulk tagged. Select people and team seasons separately.' ?>
        </div>
    </div>
</div>

<div class="mb-3">
    <?php if ($presetTags !== []) : ?>
        <fieldset class="mb-3">
            <legend class="form-label">Preset tags</legend>
            <div class="d-flex flex-wrap gap-3">
                <?php foreach ($presetTags as $presetSlug => $presetLabel) :
                    $presetId = $id('preset-tag-' . $presetSlug);
                    ?>
                    <div class="form-check">
                        <input
                            class="form-check-input"
                            type="checkbox"
                            name="preset_tags[]"
                            id="<?= h($presetId) ?>"
                            value="<?= h($presetSlug) ?>"
                            <?= isset($selectedPresetTags[$presetSlug]) ? 'checked' : '' ?>
                        />
                        <label class="form-check-label" for="<?= h($presetId) ?>"><?= h($presetLabel) ?></label>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="form-text">Select any standard category that applies; preset tags are saved alongside additional tags below.</div>
        </fieldset>
    <?php endif; ?>
    <label class="form-label" for="<?= h($freeform['attributes']['id']) ?>"><?= h($freeform['label']) ?></label>
    <?php if ($freeform['type'] === 'textarea') : ?>
        <textarea name="<?= h($freeform['name']) ?>" <?php foreach ($freeform['attributes'] as $attr => $value) :
            ?> <?= h($attr) ?>="<?= h($value) ?>"<?php
                        endforeach; ?>><?= h($freeform['value']) ?></textarea>
    <?php else : ?>
        <input type="<?= h($freeform['type']) ?>" name="<?= h($freeform['name']) ?>" value="<?= h($freeform['value']) ?>" <?php foreach ($freeform['attributes'] as $attr => $value) :
            ?> <?= h($attr) ?>="<?= h($value) ?>"<?php
                     endforeach; ?> />
    <?php endif; ?>
    <?php if (!empty($freeform['help'])) : ?>
        <div class="form-text"><?= h($freeform['help']) ?></div>
    <?php endif; ?>
</div>
</div>
