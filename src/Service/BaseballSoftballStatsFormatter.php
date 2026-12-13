<?php
declare(strict_types=1);

namespace App\Service;

use InvalidArgumentException;

final class BaseballSoftballStatsFormatter
{
    /**
     * Convert NCAA innings notation into integer outs.
     *
     * @param mixed $value Innings value such as 2, 2.1, or 2.2.
     * @return int|null
     */
    public function inningsToOuts(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value)) {
            if ($value < 0) {
                throw new InvalidArgumentException('Innings pitched cannot be negative.');
            }

            return $value * 3;
        }

        if (!is_string($value) && !is_float($value)) {
            throw new InvalidArgumentException('Innings pitched must be entered as innings and outs.');
        }

        $notation = trim((string)$value);
        if (preg_match('/^(\d+)(?:\.([0-2]))?$/', $notation, $matches) !== 1) {
            throw new InvalidArgumentException('Innings pitched must use .0, .1, or .2 for outs.');
        }

        return ((int)$matches[1] * 3) + (int)($matches[2] ?? 0);
    }

    /**
     * Format integer outs using NCAA innings notation.
     *
     * @param mixed $outs Stored number of outs.
     * @return string|null
     */
    public function outsToInnings(mixed $outs): ?string
    {
        if ($outs === null || $outs === '') {
            return null;
        }

        if (!is_numeric($outs) || (int)$outs < 0 || (float)$outs !== (float)(int)$outs) {
            throw new InvalidArgumentException('Stored innings pitched must be a non-negative whole number of outs.');
        }

        $outs = (int)$outs;

        return intdiv($outs, 3) . '.' . ($outs % 3);
    }

    /**
     * Add derived box-score values without changing stored totals.
     *
     * @param array<string,mixed> $values Stored statistics.
     * @param int $regulationInnings Sport regulation length.
     * @return array<string,mixed>
     */
    public function withCalculatedValues(array $values, int $regulationInnings): array
    {
        $values['IP'] = $this->outsToInnings($values['IP_OUTS'] ?? null);
        $hits = $this->number($values['H'] ?? null);
        $atBats = $this->number($values['AB'] ?? null);
        $doubles = $this->number($values['B2'] ?? null);
        $triples = $this->number($values['B3'] ?? null);
        $homeRuns = $this->number($values['HR'] ?? null);
        $walks = $this->number($values['BB'] ?? null);
        $hitByPitch = $this->number($values['HBP'] ?? null);
        $sacrificeFlies = $this->number($values['SF'] ?? null);
        $putouts = $this->number($values['PO'] ?? null);
        $assists = $this->number($values['A'] ?? null);
        $errors = $this->number($values['E'] ?? null);
        $stolenBases = $this->number($values['SB'] ?? null);
        $caughtStealing = $this->number($values['CS'] ?? null);
        $allowedStolenBases = $this->number($values['SBA'] ?? null);
        $caughtStealingByDefense = $this->number($values['CSB'] ?? null);
        $inningsOuts = $this->number($values['IP_OUTS'] ?? null);
        $earnedRuns = $this->number($values['ER'] ?? null);
        $allowedHits = $this->number($values['P_H'] ?? null);
        $opponentAtBats = $this->number($values['P_AB'] ?? null);

        $totalBases = null;
        if ($hits !== null && $doubles !== null && $triples !== null && $homeRuns !== null) {
            $totalBases = $hits + $doubles + (2 * $triples) + (3 * $homeRuns);
        }

        $onBaseNumerator = null;
        $onBaseDenominator = null;
        if (
            $hits !== null && $walks !== null && $hitByPitch !== null
            && $atBats !== null && $sacrificeFlies !== null
        ) {
            $onBaseNumerator = $hits + $walks + $hitByPitch;
            $onBaseDenominator = $atBats + $walks + $hitByPitch + $sacrificeFlies;
        }

        $chances = $putouts !== null && $assists !== null && $errors !== null
            ? $putouts + $assists + $errors
            : null;
        $stolenBaseAttempts = $stolenBases !== null && $caughtStealing !== null
            ? $stolenBases + $caughtStealing
            : null;
        $allowedStolenBaseAttempts = $allowedStolenBases !== null && $caughtStealingByDefense !== null
            ? $allowedStolenBases + $caughtStealingByDefense
            : null;

        $values['AVG'] = $this->rate($hits, $atBats, 3);
        $values['TB'] = $totalBases;
        $values['SLG'] = $this->rate($totalBases, $atBats, 3);
        $values['OBP'] = $this->rate($onBaseNumerator, $onBaseDenominator, 3);
        $values['C'] = $chances;
        $values['FLD'] = $this->rate(
            $putouts !== null && $assists !== null ? $putouts + $assists : null,
            $chances,
            3,
        );
        $values['SB_ATT'] = $stolenBaseAttempts;
        $values['SBA_ATT'] = $allowedStolenBaseAttempts;
        $values['SBA_PCT'] = $this->rate($allowedStolenBases, $allowedStolenBaseAttempts, 3);
        $values['B_AVG'] = $this->rate($allowedHits, $opponentAtBats, 3);
        $values['ERA'] = $inningsOuts !== null && $inningsOuts > 0 && $earnedRuns !== null
            ? number_format(($earnedRuns * $regulationInnings * 3) / $inningsOuts, 2, '.', '')
            : null;
        $values['W_L'] = $this->record($values['W'] ?? null, $values['L'] ?? null);

        return $values;
    }

    /**
     * @param mixed $value Numeric stat value.
     * @return float|null
     */
    private function number(mixed $value): ?float
    {
        return $value !== null && $value !== '' && is_numeric($value) ? (float)$value : null;
    }

    /**
     * @param float|null $numerator
     * @param float|null $denominator
     * @param int $precision
     * @return string|null
     */
    private function rate(?float $numerator, ?float $denominator, int $precision): ?string
    {
        if ($numerator === null || $denominator === null || $denominator <= 0) {
            return null;
        }

        return number_format($numerator / $denominator, $precision, '.', '');
    }

    /**
     * @param mixed $wins
     * @param mixed $losses
     * @return string|null
     */
    private function record(mixed $wins, mixed $losses): ?string
    {
        if ($wins === null && $losses === null) {
            return null;
        }

        return (int)($wins ?? 0) . '-' . (int)($losses ?? 0);
    }
}
