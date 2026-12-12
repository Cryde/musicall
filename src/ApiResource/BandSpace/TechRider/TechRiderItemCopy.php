<?php declare(strict_types=1);

namespace App\ApiResource\BandSpace\TechRider;

use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation;
use App\State\Processor\BandSpace\TechRider\TechRiderItemCopyProcessor;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * « Copier depuis un autre rider » (#1497): one section of any rider of the space, archived ones
 * included, copied to the end of this one.
 */
#[Post(
    uriTemplate: '/band_spaces/{bandSpaceId}/tech_riders/{riderId}/items/copy',
    uriVariables: [
        'bandSpaceId' => new Link(fromClass: TechRiderItemResource::class, identifiers: ['bandSpaceId']),
        'riderId' => new Link(fromClass: TechRiderItemResource::class, identifiers: ['riderId']),
    ],
    openapi: new Operation(tags: ['Band Space Tech Rider']),
    security: "is_granted('ROLE_USER')",
    normalizationContext: ['groups' => [TechRiderItemResource::READ], 'skip_null_values' => false],
    output: TechRiderItemResource::class,
    name: 'api_band_space_tech_rider_items_copy',
    processor: TechRiderItemCopyProcessor::class,
)]
class TechRiderItemCopy
{
    #[Assert\NotBlank(message: 'band_space.tech_rider.item.copy_source_required')]
    #[Assert\Uuid(message: 'common.invalid_identifier')]
    public ?string $sourceItemId = null;
}
