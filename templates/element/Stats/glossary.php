<?php
declare(strict_types=1);

/**
 * Basketball advanced stats glossary popover.
 *
 * @var \App\View\AppView $this
 */
?>
<div class="stats-glossary" data-controller="stats-glossary">
    <button
        class="btn btn-sm btn-outline-secondary"
        type="button"
        data-stats-glossary-target="trigger"
        data-bs-title="Basketball Advanced Stats Glossary"
        data-bs-trigger="focus"
        data-bs-placement="auto"
        data-bs-custom-class="rh-stat-glossary-popover"
        data-bs-html="true"
        data-bs-sanitize="true"
        aria-label="Open basketball advanced stats glossary"
    >
        <i class="bi bi-info-circle" aria-hidden="true"></i>
        Stat glossary
    </button>
    <div class="d-none" data-stats-glossary-target="content">
        <div class="stats-glossary-content">
            <p>
                These are the formulas currently used by RacerHistory for college basketball.
                Percentage rates are calculated as ratios and displayed as the ratio multiplied
                by 100. A dash means required inputs are missing or a denominator is not positive.
                <strong>Team MP/5</strong> means team minutes divided by five; when stored team
                minutes are unavailable, the calculation estimates it from player minutes or
                regulation minutes.
            </p>
            <p>
                <strong>Notation:</strong> 3PM/3PA are stored as TPM/TPA, turnovers as TRN, and
                blocks as BS. Opponent refers to the opposing side's totals.
            </p>

            <h6>Scoring and shooting</h6>
            <ul>
                <li><strong>PPG — Points per game.</strong> Average points over the row's games. Formula: <code>PTS / GP</code>.</li>
                <li><strong>2PM — Two-pointers made.</strong> Field goals made excluding three-pointers. Formula: <code>FGM - 3PM</code>.</li>
                <li><strong>2PA — Two-point attempts.</strong> Field-goal attempts excluding three-point attempts. Formula: <code>FGA - 3PA</code>.</li>
                <li><strong>FG% — Field-goal percentage.</strong> Made field goals per field-goal attempt. Formula: <code>FGM / FGA</code>.</li>
                <li><strong>2P% — Two-point percentage.</strong> Made two-pointers per two-point attempt. Formula: <code>(FGM - 3PM) / (FGA - 3PA)</code>.</li>
                <li><strong>3P% — Three-point percentage.</strong> Made threes per three-point attempt. Formula: <code>3PM / 3PA</code>.</li>
                <li><strong>FT% — Free-throw percentage.</strong> Made free throws per free-throw attempt. Formula: <code>FTM / FTA</code>. A recorded 0-for-0 line is shown as 0%.</li>
                <li><strong>FT/FGA — Free throws made per field-goal attempt.</strong> Formula: <code>FTM / FGA</code>.</li>
                <li><strong>TS% — True shooting percentage.</strong> Estimates scoring efficiency from field goals and free throws, weighting a free-throw attempt by 0.475. Formula: <code>PTS / (2 * (FGA + 0.475 * FTA))</code>.</li>
                <li><strong>eFG% — Effective field-goal percentage.</strong> Adjusts field-goal percentage for the extra point from a three. Formula: <code>(FGM + 0.5 * 3PM) / FGA</code>.</li>
                <li><strong>3PAr — Three-point attempt rate.</strong> Share of field-goal attempts taken from three-point range. Formula: <code>3PA / FGA</code>.</li>
                <li><strong>FTr — Free-throw attempt rate.</strong> Free-throw attempts relative to field-goal attempts. Formula: <code>FTA / FGA</code>.</li>
            </ul>

            <h6>Rebounding and player rates</h6>
            <ul>
                <li><strong>ORB% — Offensive rebound percentage.</strong> Estimated share of available offensive rebounds collected, adjusted for playing time. Formula: <code>(Player ORB * Team MP/5) / (Player MIN * (Team ORB + Opponent DRB))</code>.</li>
                <li><strong>DRB% — Defensive rebound percentage.</strong> Estimated share of available defensive rebounds collected, adjusted for playing time. Formula: <code>(Player DRB * Team MP/5) / (Player MIN * (Team DRB + Opponent ORB))</code>.</li>
                <li><strong>TRB% — Total rebound percentage.</strong> Estimated share of available rebounds collected, adjusted for playing time. Formula: <code>(Player RB * Team MP/5) / (Player MIN * (Team RB + Opponent RB))</code>.</li>
                <li><strong>AST% — Assist percentage.</strong> Estimated share of teammate field goals assisted while the player is on the floor, excluding the player's own makes. Formula: <code>AST / ((Player MIN / (Team MP/5) * Team FGM) - Player FGM)</code>.</li>
                <li><strong>STL% — Steal percentage.</strong> Steals per estimated possession while on the floor. Formula: <code>(Player STL * Team MP/5) / (Player MIN * Estimated Possessions)</code>, where <code>Estimated Possessions</code> is the average of both sides' <code>FGA + 0.475 * FTA - ORB + TOV</code>.</li>
                <li><strong>BLK% — Block percentage.</strong> Blocks per opponent two-point attempt while on the floor. Formula: <code>(Player BLK * Team MP/5) / (Player MIN * (Opponent FGA - Opponent 3PA))</code>.</li>
                <li><strong>TOV% — Turnover percentage.</strong> Share of the player's used plays that end in a turnover. Formula: <code>TOV / (FGA + 0.475 * FTA + TOV)</code>.</li>
                <li><strong>USG% — Usage percentage.</strong> Estimated share of team plays used by the player while on the floor. Formula: <code>((FGA + 0.475 * FTA + TOV) * Team MP/5) / (Player MIN * (Team FGA + 0.475 * Team FTA + Team TOV))</code>.</li>
            </ul>

            <h6>PProd — Points Produced</h6>
            <p>
                PProd estimates points created by a player's field goals, assists, free throws,
                and offensive rebounds, adjusted by team scoring and rebound rates. It is an
                estimate over the row's sample (game, season, or career), not just points scored.
            </p>
            <ul>
                <li><strong>qAST</strong> estimates the assisted share of the player's field goals. Let <code>m = Player MIN / (Team MP/5)</code>; then <code>qAST = m * 1.14 * (Team AST - Player AST) / Team FGM + ((Team AST * m - Player AST) / (Team FGM * m - Player FGM)) * (1 - m)</code>.</li>
                <li><strong>FGPart</strong> credits field goals, giving extra value to threes: <code>2 * (FGM + 0.5 * 3PM) * (1 - 0.5 * ((PTS - FTM) / (2 * FGA)) * qAST)</code>.</li>
                <li><strong>ASTPart</strong> credits assists using teammate field-goal and point ratios: <code>2 * (((Team FGM - FGM) + 0.5 * (Team 3PM - 3PM)) / (Team FGM - FGM)) * 0.5 * ((Team PTS - Team FTM - (PTS - FTM)) / (2 * (Team FGA - FGA))) * AST</code>.</li>
                <li><strong>TeamPlay%</strong> is team scoring possessions divided by team plays. Team scoring possessions are <code>Team FGM + (1 - (1 - Team FT%)^2) * c * Team FTA</code>; team plays are <code>Team FGA + 0.4 * Team FTA + Team TOV</code>. PProd uses <code>c = 0.4</code> for this adjustment.</li>
                <li><strong>TeamORBWeight</strong> weights the value of an offensive rebound: <code>((1 - Team ORB%) * TeamPlay%) / (((1 - Team ORB%) * TeamPlay%) + (Team ORB% * (1 - TeamPlay%)))</code>, where <code>Team ORB% = Team ORB / (Team ORB + Opponent DRB)</code>.</li>
                <li><strong>ORBPart</strong> is <code>Player ORB * TeamORBWeight * TeamPlay% * (Team PTS / Team scoring possessions)</code>. This scoring-possession denominator uses <code>c = 0.475</code>; the other PProd possession adjustments use <code>c = 0.4</code>.</li>
            </ul>
            <p class="mb-0">
                Final formula: <code>PProd = (FGPart + ASTPart + FTM) * (1 - TeamORBShare * TeamORBWeight * TeamPlay%) + ORBPart</code>,
                where <code>TeamORBShare = Team ORB / Team scoring possessions</code> using <code>c = 0.4</code>.
            </p>
        </div>
    </div>
</div>
