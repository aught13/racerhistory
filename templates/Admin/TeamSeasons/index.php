<?php
/**
 * @var \App\View\AppView $this
 * @var \Cake\Collection\CollectionInterface|array<\App\Model\Entity\TeamSeason> $teamSeasons
 * @var array<int,array{
 *     roster_count:int,games_count:int,
 *     team_totals_applicable:bool,has_team_totals:bool,
 *     opponent_totals_applicable:bool,has_opponent_totals:bool
 * }> $teamSeasonCounts
 * @var array<int,string> $teams
 * @var array<string,string> $sportOptions
 * @var string $currentSportKey
 * @var int $currentTeamId
 */

$canReadTeamSeasons = $this->Rbac->can('TeamSeasons', 'read');
$canCreateTeamSeasons = $this->Rbac->can('TeamSeasons', 'create');
$canUpdateTeamSeasons = $this->Rbac->can('TeamSeasons', 'update');
$canDeleteTeamSeasons = $this->Rbac->can('TeamSeasons', 'delete');
$canCreateRosters = $this->Rbac->can('TeamSeasonRosters', 'create');
?>
<?php $this->assign('title', 'Manage Team Seasons'); ?>
<div class="container py-4" data-controller="admin-index-table">
    <div class="row mb-3">
        <div class="col">
            <h1 class="mb-3">Team Seasons Management</h1>
            <p class="text-muted mb-3">
                Manage team participation in specific seasons. Team seasons link teams to seasons and contain detailed
                competition information including league participation, tournament results, and season-specific data.
            </p>
            <?php if ($canCreateTeamSeasons) : ?>
                <a href="<?= $this->Url->build(['prefix' => 'Admin', 'controller' => 'TeamSeasons', 'action' => 'add']) ?>"
                    class="btn btn-success mb-3">
                    <i class="bi bi-plus-circle"></i> Add New Team Season
                </a>
            <?php endif; ?>
        </div>
    </div>

    <form method="get" action="<?= $this->Url->build(['prefix' => 'Admin', 'controller' => 'TeamSeasons', 'action' => 'index']) ?>" class="row g-2 align-items-end mb-3">
        <div class="col-sm-5 col-md-3">
            <label class="form-label" for="team-seasons-filter-sport">Sport</label>
            <select class="form-select form-select-sm" id="team-seasons-filter-sport" name="sport_key">
                <option value="">All sports</option>
                <?php foreach ($sportOptions as $sportKey => $sportName) : ?>
                    <option value="<?= h($sportKey) ?>"<?= $currentSportKey === $sportKey ? ' selected' : '' ?>><?= h($sportName) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-5 col-md-3">
            <label class="form-label" for="team-seasons-filter-team">Team</label>
            <select class="form-select form-select-sm" id="team-seasons-filter-team" name="team_id">
                <option value="">All teams</option>
                <?php foreach ($teams as $teamId => $teamName) : ?>
                    <option value="<?= (int)$teamId ?>"<?= $currentTeamId === (int)$teamId ? ' selected' : '' ?>><?= h($teamName) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-auto">
            <button type="submit" class="btn btn-primary btn-sm">Filter</button>
        </div>
    </form>

    <div class="row">
        <div class="col">
            <h2 class="mb-3">All Team Seasons</h2>
            <?php if (!$teamSeasons->isEmpty()) : ?>
            <div class="d-flex align-items-center gap-2 mb-2">
                <label for="team-seasons-search" class="form-label mb-0 text-nowrap">Search:</label>
                <input
                    type="search"
                    id="team-seasons-search"
                    class="form-control form-control-sm"
                    placeholder="Team, season, semester, league..."
                    autocomplete="off"
                    data-admin-index-table-target="searchInput"
                >
            </div>

                <table class="table table-striped table-bordered" id="team-seasons-table" data-admin-index-table-target="table">
                    <thead class="table-dark">
                        <tr>
                            <th>Team</th>
                            <th>Season</th>
                            <th>Semester</th>
                            <th>League</th>
                            <th>Roster Entries</th>
                            <th>Games</th>
                            <th>Team Totals</th>
                            <th>Opponent Totals</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($teamSeasons as $teamSeason) : ?>
                        <tr>
                            <td>
                                <div class="d-flex align-items-center">
                                    <div class="me-2">
                                        <?= $this->element('team_season_image', ['teamSeason' => $teamSeason, 'size' => 'small', 'deferred' => false]) ?>
                                    </div>
                                    <div>
                                    <?php if (isset($teamSeason->team)) : ?>
                                        <?= h($teamSeason->team->getDisplayName()) ?>
                                        <br><small class="text-muted"><?= h($teamSeason->team->abbr) ?></small>
                                    <?php else : ?>
                                        <em>Team not loaded</em>
                                    <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <?php if (isset($teamSeason->season)) : ?>
                                    <?= h($teamSeason->season->start . '-' . $teamSeason->season->end) ?>
                                <?php else : ?>
                                    <em>Season not loaded</em>
                                <?php endif; ?>
                            </td>
                            <td><?= h($teamSeason->semester) ?></td>
                            <td>
                                <?= h($teamSeason->league ?: '-') ?>
                                <?php if ($teamSeason->league_abbr) : ?>
                                    <br><small class="text-muted"><?= h($teamSeason->league_abbr) ?></small>
                                <?php endif; ?>
                            </td>
                            <?php $counts = $teamSeasonCounts[(int)$teamSeason->id]; ?>
                            <td>
                                <?= $counts['roster_count'] ?>
                            </td>
                            <td><?= $counts['games_count'] ?></td>
                            <td>
                                <?php if ($counts['team_totals_applicable']) : ?>
                                    <span class="badge <?= $counts['has_team_totals'] ? 'bg-success' : 'bg-warning text-dark' ?>">
                                        <?= $counts['has_team_totals'] ? 'Yes' : 'No' ?>
                                    </span>
                                <?php else : ?>
                                    <span class="badge bg-secondary">Not tracked</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($counts['opponent_totals_applicable']) : ?>
                                    <span class="badge <?= $counts['has_opponent_totals'] ? 'bg-success' : 'bg-warning text-dark' ?>">
                                        <?= $counts['has_opponent_totals'] ? 'Yes' : 'No' ?>
                                    </span>
                                <?php else : ?>
                                    <span class="badge bg-secondary">Not tracked</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($canReadTeamSeasons) : ?>
                                    <a href="<?= $this->Url->build(['prefix' => 'Admin', 'controller' => 'TeamSeasons', 'action' => 'view', $teamSeason->id]) ?>"
                                        class="btn btn-sm btn-info">View</a>
                                <?php endif; ?>
                                <?php if ($canUpdateTeamSeasons) : ?>
                                    <a href="<?= $this->Url->build(['prefix' => 'Admin', 'controller' => 'TeamSeasons', 'action' => 'edit', $teamSeason->id]) ?>"
                                        class="btn btn-sm btn-primary">Edit</a>
                                <?php endif; ?>
                                <?php if ($canCreateRosters) : ?>
                                    <a href="<?= $this->Url->build(['prefix' => 'Admin', 'controller' => 'TeamSeasonRosters', 'action' => 'add', '?' => ['team_season_id' => $teamSeason->id]]) ?>"
                                        class="btn btn-sm btn-success">Add Roster</a>
                                <?php endif; ?>
                                <?php if ($canDeleteTeamSeasons) : ?>
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-danger"
                                        data-bs-toggle="modal"
                                        data-bs-target="#confirm-delete-modal"
                                        data-delete-url="<?= $this->Url->build([
                                            'prefix' => 'Admin',
                                            'controller' => 'TeamSeasons',
                                            'action' => 'delete',
                                            $teamSeason->id,
                                        ]) ?>"
                                        data-item-type="team season"
                                        data-item-name="<?= h($teamSeason->team->getDisplayName() . ' (' . $teamSeason->season->start . '-' . $teamSeason->season->end . ')') ?>"
                                        aria-label="Delete team season for <?= h($teamSeason->team->getDisplayName()) ?>">Delete</button>
                                <?php endif; ?>
                                <?php if (!$canReadTeamSeasons && !$canUpdateTeamSeasons && !$canCreateRosters && !$canDeleteTeamSeasons) : ?>
                                    <span class="text-muted">No actions</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else : ?>
            <div class="alert alert-info">No team seasons have been created yet.</div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?= $this->element('Admin/confirm_delete', ['modalId' => 'confirm-delete-modal', 'itemType' => 'team season']) ?>
