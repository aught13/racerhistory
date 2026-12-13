<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * @property \App\Model\Table\GamesTable&\Cake\ORM\Association\BelongsTo $Games
 */
class StatBaseballGameOpponentTable extends AbstractBaseballSoftballStatsTable
{
    protected const TABLE_NAME = 'stat_baseball_game_opponent';
    protected const OWNER_FIELD = 'game_id';
    protected const OWNER_ASSOCIATION = 'Games';
    protected const HAS_ROLLUP_FLAG = true;
}
