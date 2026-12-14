<?php

namespace App\Services\Curves;

use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * A course section's curve: the points it adds to each final grade, which can
 * depend on the class average.
 *
 * A section keeps its curve as settings, or null for no curve:
 * - {"type": "FIXED", "points": 2} adds the same points to everyone.
 * - {"type": "CLASS_AVERAGE", "rules": [{"min": 80, "points": 1}, ...], "otherwise": 4}
 *   adds the points of the first rule, from the highest min down, that the
 *   class average reaches, or otherwise's points when it's below them all.
 */
abstract class Curve
{
    public const FIXED = 'FIXED';
    public const CLASS_AVERAGE = 'CLASS_AVERAGE';

    public const TYPES = [self::FIXED, self::CLASS_AVERAGE];

    /**
     * The most rules a CLASS_AVERAGE curve can have.
     */
    public const MAX_RULES = 10;

    /**
     * The curve for some settings, or null when there are none.
     *
     * @param array|null $settings Settings that passed validationRules(), or a
     *        section's saved curve.
     * @return Curve|null
     * @throws InvalidArgumentException for an unknown type.
     */
    public static function fromArray(?array $settings): ?self
    {
        if (empty($settings)) {
            return null;
        }

        return match ($settings['type'] ?? null) {
            self::FIXED => new FixedCurve((float) $settings['points']),
            self::CLASS_AVERAGE => new ClassAverageCurve(
                array_map(fn ($rule) => [
                    'min' => (float) $rule['min'],
                    'points' => (float) $rule['points'],
                ], $settings['rules']),
                (float) $settings['otherwise']
            ),
            default => throw new InvalidArgumentException('Unknown curve type: ' . ($settings['type'] ?? 'none')),
        };
    }

    /**
     * The settings, as the section saves them and the API returns them.
     */
    abstract public function toArray(): array;

    /**
     * The points the curve adds at a class average.
     */
    abstract public function pointsFor(float $classAverage): float;

    /**
     * What the Excel export puts in the cell of the points the curve adds: the
     * points, or a formula over the cell that holds the class average.
     *
     * @param string $classAverageCell An absolute reference, like $Q$2.
     * @return int|float|string
     */
    abstract public function pointsCell(string $classAverageCell): int|float|string;

    /**
     * The curve in rows of a label and a value, for the Excel export: its kind,
     * then its rules.
     *
     * @return array<int, array{0: string, 1: int|float|string}>
     */
    abstract public function describe(): array;

    /**
     * A final grade after the curve, at a class average: rounded to a whole
     * number like the final grade, at most 100 and never below the final grade.
     */
    public function apply(float $finalGrade, float $classAverage): float
    {
        return max($finalGrade, min(100.0, round($finalGrade + $this->pointsFor($classAverage), 0)));
    }

    /**
     * Validation rules for curve settings sent as $field. Null, or the field
     * left out, means no curve.
     */
    public static function validationRules(string $field = 'curve'): array
    {
        $number = ['numeric', 'min:0', 'max:100', 'decimal:0,2'];

        return [
            $field => ['nullable', 'array', 'required_array_keys:type'],
            "{$field}.type" => ['string', Rule::in(self::TYPES)],
            "{$field}.points" => ["required_if:{$field}.type," . self::FIXED, ...$number],
            "{$field}.rules" => ["required_if:{$field}.type," . self::CLASS_AVERAGE, 'array', 'min:1', 'max:' . self::MAX_RULES],
            "{$field}.rules.*.min" => ['required', ...$number, 'distinct'],
            "{$field}.rules.*.points" => ['required', ...$number],
            "{$field}.otherwise" => ["required_if:{$field}.type," . self::CLASS_AVERAGE, ...$number],
        ];
    }

    /**
     * Messages for validationRules().
     */
    public static function validationMessages(string $field = 'curve'): array
    {
        return [
            "{$field}.required_array_keys" => 'Choose a curve type.',
            "{$field}.type.in" => 'The curve type must be ' . implode(' or ', self::TYPES) . '.',
            "{$field}.points.required_if" => 'Enter the points to add.',
            "{$field}.rules.required_if" => 'Add at least one rule.',
            "{$field}.rules.min" => 'Add at least one rule.',
            "{$field}.rules.max" => 'A curve can have at most ' . self::MAX_RULES . ' rules.',
            "{$field}.rules.*.min.distinct" => 'Each rule needs a different class average.',
            "{$field}.otherwise.required_if" => 'Enter the points to add below every rule.',
        ];
    }

    /**
     * Attribute names for validationRules()'s other messages.
     */
    public static function validationAttributes(string $field = 'curve'): array
    {
        return [
            "{$field}.points" => 'points',
            "{$field}.rules.*.min" => 'class average',
            "{$field}.rules.*.points" => 'points',
            "{$field}.otherwise" => 'points',
        ];
    }

    /**
     * A number as the settings and the export show it: 80 rather than 80.0.
     */
    protected static function number(float $value): int|float
    {
        return floor($value) === $value ? (int) $value : $value;
    }
}
