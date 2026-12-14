<?php

namespace App\Services\Curves;

/**
 * Adds points that depend on the class average: those of the first rule, from
 * the highest min down, that the average reaches, or otherwise's points when
 * it's below every rule.
 */
class ClassAverageCurve extends Curve
{
    /**
     * @var array<int, array{min: float, points: float}> Highest min first.
     */
    public readonly array $rules;

    /**
     * @param array<int, array{min: float, points: float}> $rules In any order.
     * @param float $otherwise The points below every rule.
     */
    public function __construct(array $rules, public readonly float $otherwise)
    {
        usort($rules, fn ($a, $b) => $b['min'] <=> $a['min']);
        $this->rules = $rules;
    }

    /**
     * The curve the AVERAGE_BASED algorithm stood for: 1 point from a class
     * average of 80, 2 from 75, 3 from 70 and 4 below that.
     */
    public static function averageBased(): self
    {
        return new self([
            ['min' => 80.0, 'points' => 1.0],
            ['min' => 75.0, 'points' => 2.0],
            ['min' => 70.0, 'points' => 3.0],
        ], 4.0);
    }

    public function toArray(): array
    {
        return [
            'type' => self::CLASS_AVERAGE,
            'rules' => array_map(fn ($rule) => [
                'min' => self::number($rule['min']),
                'points' => self::number($rule['points']),
            ], $this->rules),
            'otherwise' => self::number($this->otherwise),
        ];
    }

    public function pointsFor(float $classAverage): float
    {
        foreach ($this->rules as $rule) {
            if ($classAverage >= $rule['min']) {
                return $rule['points'];
            }
        }

        return $this->otherwise;
    }

    /**
     * Nested IFs from the highest min down, like
     * =IF($Q$2>=80,1,IF($Q$2>=75,2,IF($Q$2>=70,3,4))).
     */
    public function pointsCell(string $classAverageCell): int|float|string
    {
        $formula = (string) self::number($this->otherwise);

        foreach (array_reverse($this->rules) as $rule) {
            $formula = sprintf(
                'IF(%s>=%s,%s,%s)',
                $classAverageCell,
                self::number($rule['min']),
                self::number($rule['points']),
                $formula
            );
        }

        return "={$formula}";
    }

    public function describe(): array
    {
        $rows = [['Curve', 'By class average']];

        foreach ($this->rules as $rule) {
            $rows[] = ['Class average ≥ ' . self::number($rule['min']), self::number($rule['points'])];
        }
        $rows[] = ['Otherwise', self::number($this->otherwise)];

        return $rows;
    }
}
