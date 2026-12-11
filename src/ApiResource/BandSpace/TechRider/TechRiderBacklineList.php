<?php declare(strict_types=1);

namespace App\ApiResource\BandSpace\TechRider;

use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Put;
use ApiPlatform\OpenApi\Model\Operation;
use App\State\Processor\BandSpace\TechRider\TechRiderBacklineUpdateProcessor;
use App\Validator\BandSpace\TechRider\TechRiderBacklineRows;

/**
 * A whole backline list, sent as one document (#1467). A PUT that replaces every line, for the
 * reasons TechRiderPatchList gives: a retried save must overwrite, and array order is the position.
 */
#[Put(
    uriTemplate: '/band_spaces/{bandSpaceId}/tech_riders/{riderId}/items/{itemId}/backline',
    uriVariables: [
        'bandSpaceId' => new Link(fromClass: TechRiderItemResource::class, identifiers: ['bandSpaceId']),
        'riderId' => new Link(fromClass: TechRiderItemResource::class, identifiers: ['riderId']),
        'itemId' => new Link(fromClass: TechRiderItemResource::class, identifiers: ['id']),
    ],
    openapi: new Operation(tags: ['Band Space Tech Rider']),
    security: "is_granted('ROLE_USER')",
    normalizationContext: ['groups' => [TechRiderItemResource::READ], 'skip_null_values' => false],
    // The processor resolves the item itself, as the patch list's does.
    read: false,
    output: TechRiderItemResource::class,
    name: 'api_band_space_tech_rider_backline_put',
    processor: TechRiderBacklineUpdateProcessor::class,
)]
#[TechRiderBacklineRows]
class TechRiderBacklineList
{
    /**
     * Not typed as a list, as on TechRiderPatchList: a JSON object with numeric keys lands here too.
     *
     * @var array<array-key, mixed>
     */
    public array $rows = [];

    /** The item's `update_datetime` as the client last read it: the plot and the section both write this list. */
    public ?\DateTimeImmutable $updateDatetime = null;
}
