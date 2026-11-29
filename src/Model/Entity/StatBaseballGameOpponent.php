<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * @property int $id
 * @property int $game_id
 * @property bool $season_totals_applied
 */
class StatBaseballGameOpponent extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'game_id' => true,
        'season_totals_applied' => true,
        'GP' => true,
        'GS' => true,
        'AB' => true,
        'R' => true,
        'H' => true,
        'B2' => true,
        'B3' => true,
        'HR' => true,
        'RBI' => true,
        'BB' => true,
        'HBP' => true,
        'SO' => true,
        'GDP' => true,
        'SF' => true,
        'SH' => true,
        'SB' => true,
        'CS' => true,
        'LOB' => true,
        'IBB' => true,
        'DP' => true,
        'E' => true,
        'PO' => true,
        'A' => true,
        'PB' => true,
        'CI' => true,
        'SBA' => true,
        'CSB' => true,
        'APP' => true,
        'CG' => true,
        'SHO' => true,
        'SV' => true,
        'W' => true,
        'L' => true,
        'IP_OUTS' => true,
        'P_H' => true,
        'P_R' => true,
        'ER' => true,
        'P_BB' => true,
        'P_SO' => true,
        'WP' => true,
        'BK' => true,
        'P_HBP' => true,
        'P_IBB' => true,
        'P_AB' => true,
        'BF' => true,
        'FO' => true,
        'GO' => true,
        'NP' => true,
        'P_2B' => true,
        'P_3B' => true,
        'P_HR' => true,
        'SFA' => true,
        'SHA' => true,
        'PICKED_OFF' => true,
        'PICKOFFS' => true,
    ];
}
