<?php
declare(strict_types=1);

namespace App\Service;

/**
 * Shared team/opponent fields and entry guidance for baseball and softball.
 */
final class BaseballSoftballStatFields
{
    /**
     * @var list<string>
     */
    public const COLUMNS = [
        'GP', 'GS', 'AB', 'R', 'H', 'B2', 'B3', 'HR', 'RBI', 'BB', 'HBP', 'SO',
        'GDP', 'SF', 'SH', 'SB', 'CS', 'LOB', 'IBB', 'DP', 'E', 'PO', 'A',
        'PB', 'CI', 'SBA', 'CSB', 'APP', 'CG', 'SHO', 'SV', 'W', 'L',
        'IP_OUTS', 'P_H', 'P_R', 'ER', 'P_BB', 'P_SO', 'WP', 'BK', 'P_HBP',
        'P_IBB', 'P_AB', 'BF', 'FO', 'GO', 'NP', 'P_2B', 'P_3B', 'P_HR',
        'SFA', 'SHA', 'PICKED_OFF', 'PICKOFFS',
    ];

    /**
     * @var array<string,array<string,array{label:string,help:string,type?:string}>>
     */
    public const INPUT_GROUPS = [
        'batting' => [
            'AB' => ['label' => 'AB', 'help' => 'Enter the team total for at-bats.'],
            'GS' => ['label' => 'GS', 'help' => 'Enter games started for the team totals.'],
            'R' => ['label' => 'R', 'help' => 'Enter the runs scored; this should match the game result.'],
            'H' => ['label' => 'H', 'help' => 'Enter the team total for hits.'],
            'B2' => ['label' => '2B', 'help' => 'Enter the number of doubles.'],
            'B3' => ['label' => '3B', 'help' => 'Enter the number of triples.'],
            'HR' => ['label' => 'HR', 'help' => 'Enter the number of home runs.'],
            'RBI' => ['label' => 'RBI', 'help' => 'Enter the total runs batted in.'],
            'BB' => ['label' => 'BB', 'help' => 'Enter the number of walks drawn by the batters.'],
            'HBP' => ['label' => 'HBP', 'help' => 'Enter the number of batters hit by a pitch.'],
            'SO' => ['label' => 'SO', 'help' => 'Enter the number of times batters struck out.'],
            'GDP' => ['label' => 'GDP', 'help' => 'Enter the number of grounded-into-double-play at-bats.'],
            'SF' => ['label' => 'SF', 'help' => 'Enter the number of sacrifice flies.'],
            'SH' => ['label' => 'SH', 'help' => 'Enter the number of sacrifice hits or bunts.'],
            'SB' => ['label' => 'SB', 'help' => 'Enter successful stolen bases.'],
            'CS' => ['label' => 'CS', 'help' => 'Enter runners caught stealing.'],
            'LOB' => ['label' => 'LOB', 'help' => 'Enter the number of runners left on base.'],
            'IBB' => ['label' => 'IBB', 'help' => 'Enter intentional walks drawn by the batters.'],
            'PICKED_OFF' => ['label' => 'Picked off', 'help' => 'Enter the number of batters picked off.'],
        ],
        'pitching' => [
            'APP' => ['label' => 'APP', 'help' => 'Enter the number of pitcher appearances.'],
            'CG' => ['label' => 'CG', 'help' => 'Enter complete games pitched by the staff.'],
            'SHO' => ['label' => 'SHO', 'help' => 'Enter shutouts recorded by the pitching staff.'],
            'SV' => ['label' => 'SV', 'help' => 'Enter saves recorded by the pitching staff.'],
            'W' => ['label' => 'W', 'help' => 'Enter wins credited to the pitching staff.'],
            'L' => ['label' => 'L', 'help' => 'Enter losses credited to the pitching staff.'],
            'IP_OUTS' => [
                'label' => 'IP',
                'help' => 'Enter innings and outs (for example, 2.1 means 2 innings and 1 out).',
                'type' => 'text',
            ],
            'P_H' => ['label' => 'H', 'help' => 'Enter hits allowed by this pitching staff.'],
            'P_R' => ['label' => 'R', 'help' => 'Enter runs allowed by this pitching staff.'],
            'ER' => ['label' => 'ER', 'help' => 'Enter earned runs allowed.'],
            'P_BB' => ['label' => 'BB', 'help' => 'Enter walks allowed.'],
            'P_SO' => ['label' => 'SO', 'help' => 'Enter strikeouts recorded by the pitchers.'],
            'WP' => ['label' => 'WP', 'help' => 'Enter wild pitches.'],
            'BK' => ['label' => 'BK', 'help' => 'Enter balks.'],
            'P_HBP' => ['label' => 'HBP', 'help' => 'Enter batters hit by a pitch by this pitching staff.'],
            'P_IBB' => ['label' => 'IBB', 'help' => 'Enter intentional walks allowed.'],
            'P_AB' => ['label' => 'AB', 'help' => 'Enter opponent at-bats faced by this pitching staff.'],
            'BF' => ['label' => 'BF', 'help' => 'Enter batters faced.'],
            'FO' => ['label' => 'FO', 'help' => 'Enter fly outs recorded by this pitching staff.'],
            'GO' => ['label' => 'GO', 'help' => 'Enter ground outs recorded by this pitching staff.'],
            'NP' => ['label' => 'NP', 'help' => 'Enter the number of pitches thrown, if reported.'],
            'P_2B' => ['label' => '2B', 'help' => 'Enter doubles allowed.'],
            'P_3B' => ['label' => '3B', 'help' => 'Enter triples allowed.'],
            'P_HR' => ['label' => 'HR', 'help' => 'Enter home runs allowed.'],
            'SFA' => ['label' => 'SFA', 'help' => 'Enter sacrifice flies allowed.'],
            'SHA' => ['label' => 'SHA', 'help' => 'Enter sacrifice hits allowed.'],
            'PICKOFFS' => ['label' => 'Pickoffs', 'help' => 'Enter pickoffs recorded by this pitching staff.'],
        ],
        'fielding' => [
            'DP' => ['label' => 'DP', 'help' => 'Enter double plays turned by the defense.'],
            'E' => ['label' => 'E', 'help' => 'Enter errors committed by the defense.'],
            'PO' => ['label' => 'PO', 'help' => 'Enter putouts, when provided by the source.'],
            'A' => ['label' => 'A', 'help' => 'Enter assists, when provided by the source.'],
            'SBA' => ['label' => 'SBA', 'help' => 'Enter stolen bases allowed by the defense.'],
            'CSB' => ['label' => 'CSB', 'help' => 'Enter runners caught stealing by the defense.'],
            'PB' => ['label' => 'PB', 'help' => 'Enter passed balls.'],
            'CI' => ['label' => 'CI', 'help' => 'Enter catcher interference calls.'],
        ],
    ];

    /**
     * @var array<string,array<string,string>>
     */
    public const DISPLAY_GROUPS = [
        'batting' => [
            'GP' => 'GP',
            'GS' => 'GS',
            'AVG' => 'AVG',
            'AB' => 'AB',
            'R' => 'R',
            'H' => 'H',
            'B2' => '2B',
            'B3' => '3B',
            'HR' => 'HR',
            'RBI' => 'RBI',
            'TB' => 'TB',
            'SLG' => 'SLG%',
            'BB' => 'BB',
            'HBP' => 'HBP',
            'SO' => 'SO',
            'GDP' => 'GDP',
            'OBP' => 'OBP%',
            'SF' => 'SF',
            'SH' => 'SH',
            'SB_ATT' => 'SB-ATT',
            'LOB' => 'LOB',
            'IBB' => 'IBB',
            'PICKED_OFF' => 'POff',
        ],
        'pitching' => [
            'ERA' => 'ERA',
            'W_L' => 'W-L',
            'APP' => 'APP',
            'GS' => 'GS',
            'CG' => 'CG',
            'SHO' => 'SHO',
            'SV' => 'SV',
            'IP' => 'IP',
            'P_H' => 'H',
            'P_R' => 'R',
            'ER' => 'ER',
            'P_BB' => 'BB',
            'P_SO' => 'SO',
            'P_2B' => '2B',
            'P_3B' => '3B',
            'P_HR' => 'HR',
            'B_AVG' => 'B/AVG',
            'WP' => 'WP',
            'P_HBP' => 'HP',
            'BK' => 'BK',
            'SFA' => 'SFA',
            'SHA' => 'SHA',
            'P_IBB' => 'IBB',
            'P_AB' => 'AB',
            'BF' => 'BF',
            'FO' => 'FO',
            'GO' => 'GO',
            'NP' => 'NP',
            'PICKOFFS' => 'Pickoffs',
        ],
        'fielding' => [
            'C' => 'C',
            'PO' => 'PO',
            'A' => 'A',
            'E' => 'E',
            'FLD' => 'FLD%',
            'DP' => 'DP',
            'SBA' => 'SBA',
            'CSB' => 'CSB',
            'SBA_PCT' => 'SBA%',
            'PB' => 'PB',
            'CI' => 'CI',
        ],
    ];

    /**
     * @return array<string,array<string,array{label:string,help:string,type?:string}>>
     */
    public static function seasonInputGroups(): array
    {
        $groups = self::INPUT_GROUPS;
        $groups['batting'] = [
            'GP' => ['label' => 'GP', 'help' => 'Enter the number of team games played.'],
        ] + $groups['batting'];

        return $groups;
    }

    /**
     * @return list<string>
     */
    public static function inputFields(): array
    {
        return array_merge(...array_values(array_map('array_keys', self::INPUT_GROUPS)));
    }

    /**
     * @return list<string>
     */
    public static function additiveFields(): array
    {
        return self::COLUMNS;
    }
}
