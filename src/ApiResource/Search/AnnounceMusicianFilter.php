<?php declare(strict_types=1);

namespace App\ApiResource\Search;

use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\OpenApi\Model\Operation;
use App\State\Provider\Search\AnnounceMusicianFilterProvider;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotNull;

#[Get(
    uriTemplate: 'musicians/filters',
    openapi: new Operation(tags: ['Musician announce']),
    description: 'Generate musicians announce filters from a textual search ',
    name: 'api_musician_announces_filters',
    provider: AnnounceMusicianFilterProvider::class,
    parameters: [
        'search'       => new QueryParameter(
            key: 'search',
            description: 'The textual search that will be converted as filters',
            required: true,
            constraints: [
                new NotNull(message: 'search.term_required'),
                new Length(
                    min: 10,
                    max: 200,
                    minMessage: 'search.musician.query_too_short',
                    maxMessage: 'search.musician.query_too_long'
                )
            ],
        ),
    ],
)]
class AnnounceMusicianFilter
{
    public int $type;
    /**
     * Optional: plenty of searches name no instrument at all ("je veux rejoindre un groupe de métal").
     * The announce search filters on the instrument only when one is set, so a null here means
     * "no instrument filter", not "no result".
     */
    public ?string $instrument = null;
    /** @var string[] */
    public array $styles = [];
    public ?float $latitude = null;
    public ?float $longitude = null;
}
