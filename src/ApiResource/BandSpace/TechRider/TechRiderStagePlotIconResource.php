<?php declare(strict_types=1);

namespace App\ApiResource\BandSpace\TechRider;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\OpenApi\Model\Operation;
use App\Enum\BandSpace\TechRiderStagePlotIcon;
use App\State\Provider\BandSpace\TechRider\TechRiderStagePlotIconProvider;

/**
 * The stage plot icon catalogue.
 *
 * Not band space scoped, because it is static application data rather than anybody's content, and
 * gated only on being logged in.
 *
 * It exists so the picker has one source of truth. Shipping the same list as a JS constant would
 * be two lists that drift the first time an icon is added, and unlike the colour palette there is
 * no synchronous client need that would justify the copy: the picker is a screen the user opens,
 * so it can wait for a request.
 *
 * @phpstan-import-type StagePlotProperty from TechRiderStagePlotIcon
 *
 * @phpstan-type StagePlotIconVariant array{value: string, label: string, image_url: string, dark_image_url: string, ink_mask_url: string, footprint_width: float, footprint_depth: float, picture_width: float, picture_depth: float, top_height: float|null, properties: list<StagePlotProperty>|null}
 */
#[ApiResource(
    shortName: 'TechRiderStagePlotIcon',
    operations: [
        // Declared so the @id each entry carries is a real URL. Without an item operation API
        // Platform derives a fallback IRI from the short name that routes nowhere, which is a
        // 404 shipped inside every response.
        new Get(
            uriTemplate: '/band_space_tech_rider_stage_plot_icons/{slug}',
            openapi: new Operation(tags: ['Band Space Tech Rider']),
            security: "is_granted('ROLE_USER')",
            name: 'api_band_space_tech_rider_stage_plot_icons_get_item',
            provider: TechRiderStagePlotIconProvider::class,
        ),
        new GetCollection(
            uriTemplate: '/band_space_tech_rider_stage_plot_icons',
            openapi: new Operation(tags: ['Band Space Tech Rider']),
            paginationEnabled: false,
            security: "is_granted('ROLE_USER')",
            name: 'api_band_space_tech_rider_stage_plot_icons_get_collection',
            provider: TechRiderStagePlotIconProvider::class,
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
)]
class TechRiderStagePlotIconResource
{
    /** The enum value, which is also the filename. One string to get right per icon. */
    #[ApiProperty(identifier: true)]
    public string $slug;

    public string $label;

    /**
     * The name in each language a rider is written in, by language: placing the icon on an English
     * rider labels it in English whatever the interface reads in (#1498).
     *
     * @var array<string, string>
     */
    public array $documentLabels;

    public string $category;

    /** Served rather than mapped in the browser so the four values live in one place. */
    public string $categoryColour;

    /** The catalogue's section: the instrument's family, or the category of anything else. */
    public string $family;

    public string $familyLabel;

    /** Where the section comes in the catalogue, from 0. */
    public int $familyPosition;

    /**
     * The light Plan's fill picture. Unhashed and under public/, so this URL is stable across builds,
     * as are the other three pictures.
     */
    public string $imageUrl;

    public string $darkImageUrl;

    /** An alpha mask, filled with the element's colour, or the theme's ink, where it is drawn. */
    public string $inkMaskUrl;

    public string $thumbnailUrl;

    /** The real size of the thing, in metres, so the Plan and the PDF draw it to scale. */
    public float $footprintWidth;

    public float $footprintDepth;

    /** The plan pictures' size in metres, centred on the footprint and wider than it by their shadow. */
    public float $pictureWidth;

    public float $pictureDepth;

    /** Sized by the plot: the element stores the sides `sizeRanges` names. */
    public bool $isResizable;

    /**
     * The sides the plot sizes, each from `min` to `max` metres, or null when the model sizes it all.
     * A side left out (a backdrop's depth) is its model's.
     *
     * @var array<string, array{min: float, max: float}>|null
     */
    public ?array $sizeRanges;

    /**
     * A resizable picture's border kept at its size, in metres, or null: its shadow, and the ends of
     * its model that are not stretched (a backdrop's stands). The Plan cuts its nine slices there.
     */
    public ?float $sliceWidth;

    public ?float $sliceDepth;

    /** Drawn under every other element. */
    public bool $isFloor;

    /** How high its top is, in metres, for one that carries what stands on it (a table, an amp), or null. */
    public ?float $topHeight;

    /**
     * The versions an element may come in as its `variant` (#1528), each with its name and its own
     * pictures and size, or null for an entry in one version. The entry's own fields, its tile
     * included, are its default model's.
     *
     * @var list<StagePlotIconVariant>|null
     */
    public ?array $variants;

    /**
     * What an element of its default model may store in `props` (#1537), in the order « Propriétés »
     * shows it, or null for an entry without any. Each version carries its own.
     *
     * @var list<StagePlotProperty>|null
     */
    public ?array $properties;
}
