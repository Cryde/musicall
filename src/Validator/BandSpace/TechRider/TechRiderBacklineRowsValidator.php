<?php declare(strict_types=1);

namespace App\Validator\BandSpace\TechRider;

use App\ApiResource\BandSpace\TechRider\TechRiderBacklineList;
use App\Enum\BandSpace\TechRiderBacklineProvider;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Violation\ConstraintViolationBuilderInterface;

class TechRiderBacklineRowsValidator extends ConstraintValidator
{
    /** Anything else is refused rather than dropped, so a misspelt field never saves as an empty one. */
    private const array ALLOWED_FIELDS = ['name', 'quantity', 'provided_by', 'note', 'element_id', 'suggestion'];

    private const array TEXT_FIELD_LIMITS = [
        'name' => TechRiderBacklineRows::MAX_NAME_LENGTH,
        'note' => TechRiderBacklineRows::MAX_NOTE_LENGTH,
        'element_id' => TechRiderBacklineRows::MAX_ELEMENT_ID_LENGTH,
        'suggestion' => TechRiderBacklineRows::MAX_SUGGESTION_LENGTH,
    ];

    public function __construct(
        private readonly TechRiderRowTextFields $rowTextFields,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof TechRiderBacklineRows) {
            throw new UnexpectedTypeException($constraint, TechRiderBacklineRows::class);
        }

        if (!$value instanceof TechRiderBacklineList) {
            return;
        }

        // An empty list is a legitimate save: it is how a band clears a backline it no longer needs.
        if (count($value->rows) > TechRiderBacklineRows::MAX_ROWS) {
            $this->violation($constraint->tooManyRowsMessage, 'rows')
                ->setParameter('{{ limit }}', (string) TechRiderBacklineRows::MAX_ROWS)
                ->addViolation();

            return;
        }

        foreach ($value->rows as $index => $row) {
            $path = "rows[{$index}]";
            if (!is_array($row) || array_diff(array_keys($row), self::ALLOWED_FIELDS) !== []) {
                $this->violation($constraint->invalidRowMessage, $path)->addViolation();

                continue;
            }

            $this->rowTextFields->validate($this->context, $row, $path, self::TEXT_FIELD_LIMITS, TechRiderBacklineRows::ERROR_CODE);
            $this->validateName($row, $path, $constraint);
            $this->validateQuantity($row, $path, $constraint);
            $this->validateProvider($row, $path, $constraint);
        }
    }

    /**
     * A line without a name prints as an empty row, which tells the venue nothing. Only checked here
     * when it is text, since TechRiderRowTextFields already reports any other type.
     *
     * @param array<mixed> $row
     */
    private function validateName(array $row, string $path, TechRiderBacklineRows $constraint): void
    {
        $name = $row['name'] ?? null;
        if ($name === null || (is_string($name) && trim($name) === '')) {
            $this->violation($constraint->nameRequiredMessage, "{$path}.name")->addViolation();
        }
    }

    /** @param array<mixed> $row */
    private function validateQuantity(array $row, string $path, TechRiderBacklineRows $constraint): void
    {
        if (!array_key_exists('quantity', $row)) {
            return;
        }

        $quantity = $row['quantity'];
        if (!is_int($quantity) || $quantity < TechRiderBacklineRows::MIN_QUANTITY || $quantity > TechRiderBacklineRows::MAX_QUANTITY) {
            $this->violation($constraint->quantityOutOfRangeMessage, "{$path}.quantity")
                ->setParameter('{{ min }}', (string) TechRiderBacklineRows::MIN_QUANTITY)
                ->setParameter('{{ max }}', (string) TechRiderBacklineRows::MAX_QUANTITY)
                ->addViolation();
        }
    }

    /** @param array<mixed> $row */
    private function validateProvider(array $row, string $path, TechRiderBacklineRows $constraint): void
    {
        $provider = $row['provided_by'] ?? null;
        if ($provider === null) {
            return;
        }

        if (!is_string($provider) || TechRiderBacklineProvider::tryFrom($provider) === null) {
            $this->violation($constraint->unknownProviderMessage, "{$path}.provided_by")->addViolation();
        }
    }

    private function violation(string $message, string $path): ConstraintViolationBuilderInterface
    {
        return $this->context->buildViolation($message)
            ->atPath($path)
            ->setCode(TechRiderBacklineRows::ERROR_CODE);
    }
}
