<?php

namespace App\Services\Curves;

/**
 * Adds the same points to every final grade, whatever the class average: for
 * a curve the coordinator sets for the whole course.
 */
class FixedCurve extends Curve
{
    public function __construct(public readonly float $points) {}

    public function toArray(): array
    {
        return [
            'type' => self::FIXED,
            'points' => self::number($this->points),
        ];
    }

    public function pointsFor(float $classAverage): float
    {
        return $this->points;
    }

    public function pointsCell(string $classAverageCell): int|float|string
    {
        return self::number($this->points);
    }

    public function describe(): array
    {
        return [['Curve', 'Same for everyone']];
    }
}
