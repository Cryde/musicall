<?php declare(strict_types=1);

namespace App\Validator\BandSpace\TechRider;

use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * The text fields of a patch list or backline row: each one optional, but text, and within its length.
 */
final class TechRiderRowTextFields
{
    public const string NOT_TEXT_MESSAGE = 'band_space.tech_rider.row.field_not_text';
    public const string TOO_LONG_MESSAGE = 'band_space.tech_rider.row.field_too_long';

    /**
     * @param array<mixed>       $row
     * @param array<string, int> $limits each text field's length, in characters
     */
    public static function validate(ExecutionContextInterface $context, array $row, string $rowPath, array $limits, string $code): void
    {
        foreach ($limits as $field => $limit) {
            $value = $row[$field] ?? null;
            if ($value === null) {
                continue;
            }

            if (!is_string($value)) {
                $context->buildViolation(self::NOT_TEXT_MESSAGE)->atPath("{$rowPath}.{$field}")->setCode($code)->addViolation();

                continue;
            }

            // mb_strlen, not strlen: the accents of « Retour côté batterie » must cost one each.
            if (mb_strlen($value) > $limit) {
                $context->buildViolation(self::TOO_LONG_MESSAGE)
                    ->atPath("{$rowPath}.{$field}")
                    ->setCode($code)
                    ->setParameter('{{ limit }}', (string) $limit)
                    ->addViolation();
            }
        }
    }
}
