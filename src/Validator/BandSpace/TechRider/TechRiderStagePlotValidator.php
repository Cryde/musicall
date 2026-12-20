<?php declare(strict_types=1);

namespace App\Validator\BandSpace\TechRider;

use App\ApiResource\BandSpace\TechRider\TechRiderStagePlotInput;
use App\Enum\BandSpace\TechRiderColour;
use App\Enum\BandSpace\TechRiderStagePlotIcon;
use App\Enum\BandSpace\TechRiderStagePlotLabelSide;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Violation\ConstraintViolationBuilderInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class TechRiderStagePlotValidator extends ConstraintValidator
{
    private const array DOCUMENT_KEYS = ['version', 'stage', 'elements', 'legend', 'groups'];
    private const array ELEMENT_KEYS = ['id', 'icon', 'x', 'y', 'scale', 'rotation', 'label', 'colour', 'label_side', 'variant', 'locked', 'group', 'props'];
    private const array LEGEND_KEYS = ['icon', 'label'];
    private const array GROUP_KEYS = ['id', 'label', 'label_side'];
    private const array STAGE_KEYS = ['aspect_ratio', 'width'];

    /** How far from a whole number of steps a size may fall: in binary, 2.3 m is 22.999999999999996 steps. */
    private const float STEP_TOLERANCE = 1e-9;

    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof TechRiderStagePlot) {
            throw new UnexpectedTypeException($constraint, TechRiderStagePlot::class);
        }

        if (!$value instanceof TechRiderStagePlotInput) {
            return;
        }

        // Null clears the plot, which is how an item goes back to empty without being deleted.
        $plot = $value->plot;
        if ($plot === null) {
            return;
        }

        if (!$this->isMap($plot)) {
            $this->violation($constraint->invalidDocumentMessage, 'plot', $constraint)->addViolation();

            return;
        }

        if (!$this->rejectUnknownKeys($plot, self::DOCUMENT_KEYS, 'plot', $constraint)) {
            return;
        }

        // Refused rather than defaulted. A document with no version is one whose shape nobody can
        // vouch for, and accepting it would put exactly that in the column.
        if (($plot['version'] ?? null) !== TechRiderStagePlot::SCHEMA_VERSION) {
            $this->violation($constraint->wrongVersionMessage, 'plot.version', $constraint)->addViolation();

            return;
        }

        $this->validateStage($plot['stage'] ?? null, $constraint);
        $this->validateElements($plot['elements'] ?? null, $constraint);
        $this->validateLegend($plot['legend'] ?? null, $constraint);
        $this->validateGroups($plot['groups'] ?? null, $plot['elements'] ?? null, $constraint);
    }

    private function validateStage(mixed $stage, TechRiderStagePlot $constraint): void
    {
        if ($stage === null) {
            return;
        }

        if (!$this->isMap($stage)) {
            $this->violation($constraint->invalidEntryMessage, 'plot.stage', $constraint)->addViolation();

            return;
        }

        if (!$this->rejectUnknownKeys($stage, self::STAGE_KEYS, 'plot.stage', $constraint)) {
            return;
        }

        $this->validateRange(
            $stage,
            'aspect_ratio',
            TechRiderStagePlot::MIN_ASPECT_RATIO,
            TechRiderStagePlot::MAX_ASPECT_RATIO,
            $constraint->aspectRatioOutOfRangeMessage,
            'plot.stage',
            $constraint,
        );

        // Optional, so a plot saved before it existed still validates: it then reads as
        // DEFAULT_STAGE_WIDTH wide.
        $this->validateSize(
            $stage,
            'width',
            TechRiderStagePlot::MIN_STAGE_WIDTH,
            TechRiderStagePlot::MAX_STAGE_WIDTH,
            $constraint->stageWidthOutOfRangeMessage,
            'plot.stage',
            $constraint,
        );
    }

    private function validateElements(mixed $elements, TechRiderStagePlot $constraint): void
    {
        if ($elements === null) {
            return;
        }

        if (!$this->isList($elements)) {
            $this->violation($constraint->invalidListMessage, 'plot.elements', $constraint)->addViolation();

            return;
        }

        if (count($elements) > TechRiderStagePlot::MAX_ELEMENTS) {
            $this->violation($constraint->tooManyElementsMessage, 'plot.elements', $constraint)
                ->setParameter('{{ limit }}', (string) TechRiderStagePlot::MAX_ELEMENTS)
                ->addViolation();

            return;
        }

        foreach ($elements as $index => $element) {
            $this->validateElement($element, "plot.elements[$index]", $constraint);
        }

        // Checked across the list, not per element, so it cannot be expressed on a single one.
        // An editor keying its canvas by id, or an export correlating elements with a legend,
        // would silently drop one of a duplicated pair.
        $ids = array_filter(
            array_map(static fn (mixed $element): mixed => is_array($element) ? ($element['id'] ?? null) : null, $elements),
            static fn (mixed $id): bool => is_string($id),
        );
        if (count(array_unique($ids)) !== count($ids)) {
            $this->violation($constraint->duplicateIdMessage, 'plot.elements', $constraint)->addViolation();
        }
    }

    private function validateElement(mixed $element, string $path, TechRiderStagePlot $constraint): void
    {
        if (!$this->isMap($element)) {
            $this->violation($constraint->invalidEntryMessage, $path, $constraint)->addViolation();

            return;
        }

        // Only the sides the plot sizes may be stored: every other element takes its size from its model.
        $icon = TechRiderStagePlotIcon::tryFrom(is_string($element['icon'] ?? null) ? $element['icon'] : '');
        $sizeRanges = $icon?->sizeRanges() ?? [];
        if (!$this->rejectUnknownKeys($element, [...self::ELEMENT_KEYS, ...array_keys($sizeRanges)], $path, $constraint)) {
            return;
        }

        $this->validateId($element['id'] ?? null, "$path.id", $constraint);

        $this->validateIcon($element['icon'] ?? null, "$path.icon", $constraint);

        foreach (['x', 'y'] as $axis) {
            $coordinate = $this->toFloat($element[$axis] ?? null);
            if ($coordinate === null || $coordinate < 0.0 || $coordinate > 1.0) {
                $this->violation($constraint->coordinateOutOfRangeMessage, "$path.$axis", $constraint)->addViolation();
            }
        }

        $this->validateRange(
            $element,
            'scale',
            TechRiderStagePlot::MIN_SCALE,
            TechRiderStagePlot::MAX_SCALE,
            $constraint->scaleOutOfRangeMessage,
            $path,
            $constraint,
        );

        if ($icon !== null && $sizeRanges !== []) {
            // Named by the catalogue rather than its label, which can say anything.
            $named = ['{{ element }}' => $icon->trans($this->translator)];
            foreach ($sizeRanges as $side => ['min' => $min, 'max' => $max]) {
                $this->validateSize($element, $side, $min, $max, $constraint->sizeOutOfRangeMessage, $path, $constraint, $named);
            }
        }

        // Deliberately not through toFloat(), unlike every other numeric rule here: an integer keeps
        // one representation per angle, so 90 and 90.0 cannot both be stored for the same rotation
        // and two plots that draw identically compare identically. Nothing normalises this
        // afterwards either, because the document is written back verbatim.
        if (array_key_exists('rotation', $element)
            && (!is_int($element['rotation'])
                || $element['rotation'] < TechRiderStagePlot::MIN_ROTATION
                || $element['rotation'] > TechRiderStagePlot::MAX_ROTATION)
        ) {
            $this->violation($constraint->invalidRotationMessage, "$path.rotation", $constraint)->addViolation();
        }

        $knownVersion = true;
        if ($icon !== null && array_key_exists('variant', $element)) {
            $knownVersion = $this->validateVariant($element['variant'], $icon, "$path.variant", $constraint);
        }

        // Checked against the version's own properties, so a version refused above is not reported twice.
        if ($icon !== null && $knownVersion && array_key_exists('props', $element)) {
            $this->validateProps($element['props'], $icon, $icon->variantOf($element['variant'] ?? null), "$path.props", $constraint);
        }

        // Pins the element in the editor (#1535). The editor leaves it out when false; the PDF ignores it.
        if (array_key_exists('locked', $element) && !is_bool($element['locked'])) {
            $this->violation($constraint->invalidEntryMessage, "$path.locked", $constraint)->addViolation();
        }

        $this->validateLabel($element['label'] ?? null, "$path.label", $constraint);
        $this->validateColour($element['colour'] ?? null, "$path.colour", $constraint);

        $this->validateLabelSide($element['label_side'] ?? null, "$path.label_side", $constraint);
    }

    private function validateLegend(mixed $legend, TechRiderStagePlot $constraint): void
    {
        if ($legend === null) {
            return;
        }

        if (!$this->isList($legend)) {
            $this->violation($constraint->invalidListMessage, 'plot.legend', $constraint)->addViolation();

            return;
        }

        if (count($legend) > TechRiderStagePlot::MAX_LEGEND_ENTRIES) {
            $this->violation($constraint->tooManyLegendEntriesMessage, 'plot.legend', $constraint)
                ->setParameter('{{ limit }}', (string) TechRiderStagePlot::MAX_LEGEND_ENTRIES)
                ->addViolation();

            return;
        }

        foreach ($legend as $index => $entry) {
            $path = "plot.legend[$index]";
            if (!$this->isMap($entry)) {
                $this->violation($constraint->invalidEntryMessage, $path, $constraint)->addViolation();

                continue;
            }

            if (!$this->rejectUnknownKeys($entry, self::LEGEND_KEYS, $path, $constraint)) {
                continue;
            }

            $this->validateIcon($entry['icon'] ?? null, "$path.icon", $constraint);
            $this->validateLabel($entry['label'] ?? null, "$path.label", $constraint);
        }
    }

    /**
     * Element groups (#1536), each `{id, label, label_side}` and named by its members' `group`. A
     * group of one is refused: the editor undoes it, so no plot ever means one.
     */
    private function validateGroups(mixed $groups, mixed $elements, TechRiderStagePlot $constraint): void
    {
        $groupIds = $this->validateGroupList($groups, $constraint);
        $elements ??= [];
        // A refused element list is not walked again: its own violation is the one to report.
        if ($groupIds === null || !is_array($elements) || count($elements) > TechRiderStagePlot::MAX_ELEMENTS) {
            return;
        }

        $memberCounts = array_fill_keys($groupIds, 0);
        foreach ($elements as $index => $element) {
            if (!is_array($element) || !array_key_exists('group', $element)) {
                continue;
            }

            $group = $element['group'];
            if (!is_string($group) || !array_key_exists($group, $memberCounts)) {
                $this->violation($constraint->unknownGroupMessage, "plot.elements[$index].group", $constraint)->addViolation();

                continue;
            }

            ++$memberCounts[$group];
        }

        foreach ($groupIds as $index => $id) {
            if ($memberCounts[$id] < 2) {
                $this->violation($constraint->tooSmallGroupMessage, "plot.groups[$index]", $constraint)->addViolation();
            }
        }
    }

    /**
     * @return array<int, string>|null each well formed group's id by its index, or null when the list
     *                                 itself is refused, so its members are not reported as well
     */
    private function validateGroupList(mixed $groups, TechRiderStagePlot $constraint): ?array
    {
        if ($groups === null) {
            return [];
        }

        if (!$this->isList($groups)) {
            $this->violation($constraint->invalidListMessage, 'plot.groups', $constraint)->addViolation();

            return null;
        }

        if (count($groups) > TechRiderStagePlot::MAX_GROUPS) {
            $this->violation($constraint->tooManyGroupsMessage, 'plot.groups', $constraint)
                ->setParameter('{{ limit }}', (string) TechRiderStagePlot::MAX_GROUPS)
                ->addViolation();

            return null;
        }

        $groupIds = [];
        foreach ($groups as $index => $group) {
            $path = "plot.groups[$index]";
            if (!$this->isMap($group)) {
                $this->violation($constraint->invalidEntryMessage, $path, $constraint)->addViolation();

                continue;
            }

            if (!$this->rejectUnknownKeys($group, self::GROUP_KEYS, $path, $constraint)) {
                continue;
            }

            $id = $this->validateId($group['id'] ?? null, "$path.id", $constraint);
            if ($id !== null) {
                $groupIds[$index] = $id;
            }

            $this->validateLabel($group['label'] ?? null, "$path.label", $constraint);
            $this->validateLabelSide($group['label_side'] ?? null, "$path.label_side", $constraint);
        }

        // Members name their group by id, so two groups sharing one could not be told apart.
        if (count(array_unique($groupIds)) !== count($groupIds)) {
            $this->violation($constraint->duplicateGroupIdMessage, 'plot.groups', $constraint)->addViolation();

            return null;
        }

        return $groupIds;
    }

    /** The id of an element or a group when it is well formed, else null and the violation that says why. */
    private function validateId(mixed $id, string $path, TechRiderStagePlot $constraint): ?string
    {
        if (!$this->isNonEmptyString($id)) {
            $this->violation($constraint->invalidEntryMessage, $path, $constraint)->addViolation();

            return null;
        }

        if (mb_strlen($id) > TechRiderStagePlot::MAX_ELEMENT_ID_LENGTH) {
            $this->violation($constraint->tooLongIdMessage, $path, $constraint)
                ->setParameter('{{ limit }}', (string) TechRiderStagePlot::MAX_ELEMENT_ID_LENGTH)
                ->addViolation();

            return null;
        }

        return $id;
    }

    private function validateIcon(mixed $icon, string $path, TechRiderStagePlot $constraint): void
    {
        if (!is_string($icon) || TechRiderStagePlotIcon::tryFrom($icon) === null) {
            $this->violation($constraint->unknownIconMessage, $path, $constraint)->addViolation();
        }
    }

    /**
     * One of the versions its entry comes in (#1528), never null: the default model has no key, so
     * each model is written one way, and an entry in one version takes none.
     */
    private function validateVariant(mixed $variant, TechRiderStagePlotIcon $icon, string $path, TechRiderStagePlot $constraint): bool
    {
        if ($icon->variantOf($variant) !== null) {
            return true;
        }

        $this->violation($constraint->unknownVariantMessage, $path, $constraint)
            ->setParameter('{{ element }}', $icon->trans($this->translator))
            ->addViolation();

        return false;
    }

    /**
     * An element's properties (#1537), a map of name to value checked against its version's schema.
     * Only what differs from a default is stored, but a default sent anyway is no error. An empty map
     * passes, since PHP decodes `{}` as `[]`; the editor never writes one.
     */
    private function validateProps(mixed $props, TechRiderStagePlotIcon $icon, ?string $variant, string $path, TechRiderStagePlot $constraint): void
    {
        if (!$this->isMap($props)) {
            $this->violation($constraint->invalidEntryMessage, $path, $constraint)->addViolation();

            return;
        }

        $element = ['{{ element }}' => $icon->trans($this->translator)];
        $schema = array_column($icon->properties($variant), null, 'name');
        foreach ($props as $name => $value) {
            $property = $schema[$name] ?? null;
            if ($property === null) {
                $this->violation($constraint->unknownPropertyMessage, "$path.$name", $constraint)
                    ->setParameters($element)
                    ->addViolation();

                continue;
            }

            if ($property['kind'] === 'number') {
                $this->validateSize($props, (string) $name, $property['min'], $property['max'], $constraint->propertyOutOfRangeMessage, $path, $constraint, step: $property['step'], stepMessage: $constraint->propertyOffStepMessage);
            } elseif (!in_array($value, $property['values'], true)) {
                $this->violation($constraint->unknownPropertyValueMessage, "$path.$name", $constraint)->addViolation();
            }
        }
    }

    private function validateLabel(mixed $label, string $path, TechRiderStagePlot $constraint): void
    {
        if ($label === null) {
            return;
        }

        if (!is_string($label)) {
            $this->violation($constraint->invalidEntryMessage, $path, $constraint)->addViolation();

            return;
        }

        // Characters, not bytes: a label reading « Ampli côté jardin » must not be measured with
        // its accents costing double.
        if (mb_strlen($label) > TechRiderStagePlot::MAX_LABEL_LENGTH) {
            $this->violation($constraint->tooLongLabelMessage, $path, $constraint)
                ->setParameter('{{ limit }}', (string) TechRiderStagePlot::MAX_LABEL_LENGTH)
                ->addViolation();
        }
    }

    private function validateLabelSide(mixed $labelSide, string $path, TechRiderStagePlot $constraint): void
    {
        if ($labelSide !== null && (!is_string($labelSide) || TechRiderStagePlotLabelSide::tryFrom($labelSide) === null)) {
            $this->violation($constraint->unknownLabelSideMessage, $path, $constraint)->addViolation();
        }
    }

    private function validateColour(mixed $colour, string $path, TechRiderStagePlot $constraint): void
    {
        if ($colour === null) {
            return;
        }

        if (!is_string($colour) || TechRiderColour::tryFrom($colour) === null) {
            $this->violation($constraint->unknownColourMessage, $path, $constraint)->addViolation();
        }
    }

    /**
     * A number from min to max, when the key is present at all: every bounded key of the plot is
     * optional.
     *
     * @param array<array-key, mixed> $subject
     * @param array<string, string>   $parameters what else the message names
     *
     * @return float|null the value when present and accepted
     */
    private function validateRange(
        array $subject,
        string $key,
        float $min,
        float $max,
        string $message,
        string $path,
        TechRiderStagePlot $constraint,
        array $parameters = [],
    ): ?float {
        if (!array_key_exists($key, $subject)) {
            return null;
        }

        $value = $this->toFloat($subject[$key]);
        if ($value === null || $value < $min || $value > $max) {
            $this->violation($message, "$path.$key", $constraint)
                ->setParameters(['{{ min }}' => (string) $min, '{{ max }}' => (string) $max, ...$parameters])
                ->addViolation();

            return null;
        }

        return $value;
    }

    /**
     * A size in range and on its step, the editor's SIZE_STEP for a length in metres, so a hand-made
     * PUT cannot store a 2.37 m riser. A value out of range is not reported off the step as well.
     *
     * @param array<array-key, mixed> $subject
     * @param array<string, string>   $parameters  what else the range message names
     * @param string|null             $stepMessage the size's own, sizeOffStepMessage when null
     */
    private function validateSize(
        array $subject,
        string $key,
        float $min,
        float $max,
        string $rangeMessage,
        string $path,
        TechRiderStagePlot $constraint,
        array $parameters = [],
        float $step = TechRiderStagePlot::SIZE_STEP,
        ?string $stepMessage = null,
    ): void {
        $value = $this->validateRange($subject, $key, $min, $max, $rangeMessage, $path, $constraint, $parameters);
        if ($value === null) {
            return;
        }

        $steps = $value / $step;
        if (abs($steps - round($steps)) > self::STEP_TOLERANCE) {
            $this->violation($stepMessage ?? $constraint->sizeOffStepMessage, "$path.$key", $constraint)
                ->setParameter('{{ step }}', (string) $step)
                ->addViolation();
        }
    }

    /**
     * @param array<array-key, mixed> $subject
     * @param list<string> $allowed
     * @return bool false when a key was refused, so the caller stops rather than reporting the
     *              same entry twice
     */
    private function rejectUnknownKeys(
        array $subject,
        array $allowed,
        string $path,
        TechRiderStagePlot $constraint,
    ): bool {
        $unknown = array_diff(array_keys($subject), $allowed);
        if ($unknown === []) {
            return true;
        }

        $this->violation($constraint->unknownKeyMessage, $path, $constraint)->addViolation();

        return false;
    }

    /**
     * A JSON object, as opposed to a JSON array. json_decode turns both into PHP arrays, so this
     * is the only way to tell `{}` from `[]` once the payload is decoded.
     *
     * An empty array satisfies both this and isList, because `{}` and `[]` decode identically and
     * neither reading is wrong when there is nothing inside.
     */
    private function isMap(mixed $value): bool
    {
        return is_array($value) && (($value === []) || !array_is_list($value));
    }

    /** A JSON array. Empty counts: a plot with no elements yet is a normal document. */
    private function isList(mixed $value): bool
    {
        return is_array($value) && array_is_list($value);
    }

    /** Ints are accepted for floats, because JSON writes 1 rather than 1.0. */
    private function toFloat(mixed $value): ?float
    {
        return is_int($value) || is_float($value) ? (float) $value : null;
    }

    private function isNonEmptyString(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '';
    }

    private function violation(
        string $message,
        string $path,
        TechRiderStagePlot $constraint,
    ): ConstraintViolationBuilderInterface {
        return $this->context->buildViolation($message)
            ->atPath($path)
            ->setCode(TechRiderStagePlot::ERROR_CODE);
    }
}
