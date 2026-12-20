<?php declare(strict_types=1);

namespace App\Validator\BandSpace\TechRider;

use Symfony\Component\Validator\Constraint;

/**
 * Whole-document check on a stage plot.
 *
 * The plot is raw JSON authored by a canvas editor, so this is a real boundary: every number is
 * something a dragging bug could put out of range, and the document is read back by an export
 * that has no opportunity to ask questions. Unknown keys are refused rather than ignored, so a
 * client sending `posX` gets a 422 instead of a plot that silently lost its positions.
 */
#[\Attribute]
class TechRiderStagePlot extends Constraint
{
    public const string ERROR_CODE = 'music_all_4c1e7a92-3b58-4d0f-9e14-2a6f8b35d7c0';

    /**
     * Present from the first document written. A later schema change is then a migration over
     * known shapes rather than a guess about what an old plot meant.
     */
    public const int SCHEMA_VERSION = 1;

    public const int MAX_ELEMENTS = 120;
    public const int MAX_LEGEND_ENTRIES = 20;
    public const int MAX_LABEL_LENGTH = 60;

    /** Element groups (#1536): each has two members or more, so MAX_ELEMENTS can never fill more. */
    public const int MAX_GROUPS = 60;

    /**
     * The element id is a short client generated key, not content. Bounded because this constraint
     * is the only one on the plot: unlike a generic content write there is no byte ceiling behind
     * it, so 120 unbounded strings would be 120 unbounded strings.
     */
    public const int MAX_ELEMENT_ID_LENGTH = 64;

    /**
     * `scale` sized an element before #1463 drew everything to scale. It stays accepted, so a plot
     * saved before still validates, and is ignored except as a riser's fallback size.
     */
    public const float MIN_SCALE = 0.25;
    public const float MAX_SCALE = 4.0;

    public const float MIN_ASPECT_RATIO = 0.5;
    public const float MAX_ASPECT_RATIO = 3.0;

    /** `stage.width`, in metres. The depth follows from the aspect ratio. */
    public const float MIN_STAGE_WIDTH = 2.0;
    public const float MAX_STAGE_WIDTH = 40.0;

    /** What a plot saved before `stage.width` existed reads as. */
    public const float DEFAULT_STAGE_WIDTH = 8.0;

    /** What a plot saved before `stage` existed reads as, and a new plot starts with. */
    public const float DEFAULT_ASPECT_RATIO = 1.4;

    /** The step of every size the editor offers, in metres, and of every size a plot may store. */
    public const float SIZE_STEP = 0.1;

    /**
     * A riser saved with only `scale` reads as a square of this share of the stage width per unit of
     * scale, which is how wide the editor drew it before #1463.
     */
    public const float LEGACY_RISER_PERCENT = 6.0;

    /**
     * Any whole degree. A stage is not built on a grid: wedges angle in towards a performer and a
     * riser sits across a corner, so quarter turns produced a diagram that read as approximate.
     *
     * Whole degrees rather than fractions, and 0 to 359 rather than any integer, for the same
     * reason: one representation per angle. 360 and 0 are the same rotation, so allowing both would
     * mean two documents that draw identically no longer compare identically.
     */
    public const int MIN_ROTATION = 0;
    public const int MAX_ROTATION = 359;

    public string $invalidDocumentMessage = 'band_space.tech_rider.stage_plot.not_an_object';
    public string $unknownKeyMessage = 'band_space.tech_rider.stage_plot.unknown_field';
    public string $wrongVersionMessage = 'band_space.tech_rider.stage_plot.version_unsupported';
    public string $invalidListMessage = 'band_space.tech_rider.stage_plot.not_a_list';
    public string $tooManyElementsMessage = 'band_space.tech_rider.stage_plot.too_many_elements';
    public string $tooManyLegendEntriesMessage = 'band_space.tech_rider.stage_plot.too_many_legend_entries';
    public string $invalidEntryMessage = 'band_space.tech_rider.stage_plot.entry_malformed';
    public string $tooLongIdMessage = 'band_space.tech_rider.stage_plot.id_too_long';
    public string $duplicateIdMessage = 'band_space.tech_rider.stage_plot.id_duplicate';
    public string $coordinateOutOfRangeMessage = 'band_space.tech_rider.stage_plot.position_out_of_range';
    public string $scaleOutOfRangeMessage = 'band_space.tech_rider.stage_plot.scale_out_of_range';
    public string $invalidRotationMessage = 'band_space.tech_rider.stage_plot.rotation_invalid';
    public string $tooLongLabelMessage = 'common.label.too_long';
    public string $unknownIconMessage = 'band_space.tech_rider.stage_plot.icon_unknown';
    public string $unknownColourMessage = 'band_space.tech_rider.stage_plot.colour_unknown';
    public string $aspectRatioOutOfRangeMessage = 'band_space.tech_rider.stage_plot.aspect_ratio_out_of_range';
    public string $stageWidthOutOfRangeMessage = 'band_space.tech_rider.stage_plot.stage_width_out_of_range';
    public string $sizeOutOfRangeMessage = 'band_space.tech_rider.stage_plot.size_out_of_range';
    public string $sizeOffStepMessage = 'band_space.tech_rider.stage_plot.size_off_step';
    public string $unknownLabelSideMessage = 'band_space.tech_rider.stage_plot.label_side_unknown';
    public string $unknownVariantMessage = 'band_space.tech_rider.stage_plot.variant_unknown';
    public string $unknownPropertyMessage = 'band_space.tech_rider.stage_plot.property_unknown';
    public string $propertyOutOfRangeMessage = 'band_space.tech_rider.stage_plot.property_out_of_range';
    public string $propertyOffStepMessage = 'band_space.tech_rider.stage_plot.property_off_step';
    public string $unknownPropertyValueMessage = 'band_space.tech_rider.stage_plot.property_value_unknown';
    public string $tooManyGroupsMessage = 'band_space.tech_rider.stage_plot.too_many_groups';
    public string $duplicateGroupIdMessage = 'band_space.tech_rider.stage_plot.group_id_duplicate';
    public string $unknownGroupMessage = 'band_space.tech_rider.stage_plot.group_unknown';
    public string $tooSmallGroupMessage = 'band_space.tech_rider.stage_plot.group_too_small';

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}
