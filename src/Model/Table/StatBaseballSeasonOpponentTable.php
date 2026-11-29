<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * @property \App\Model\Table\TeamSeasonsTable&\Cake\ORM\Association\BelongsTo $TeamSeasons
 */
class StatBaseballSeasonOpponentTable extends AbstractBaseballSoftballStatsTable
{
    protected const TABLE_NAME = 'stat_baseball_season_opponent';
    protected const OWNER_FIELD = 'team_season_id';
    protected const OWNER_ASSOCIATION = 'TeamSeasons';
}
