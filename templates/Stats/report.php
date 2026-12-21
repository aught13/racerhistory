<?php
declare(strict_types=1);

echo $this->element('Stats/report', [
    'statType' => $this->get('statType'),
    'statTypeLabel' => $this->get('statTypeLabel'),
    'currentSport' => $this->get('currentSport'),
    'statsHeading' => $this->get('statsHeading'),
    'statsIncludeTeamColumn' => $this->get('statsIncludeTeamColumn'),
    'statsHasAdvanced' => $this->get('statsHasAdvanced'),
]);
