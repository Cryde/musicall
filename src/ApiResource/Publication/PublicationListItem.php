<?php

declare(strict_types=1);

namespace App\ApiResource\Publication;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\OpenApi\Model\Operation;
use App\ApiResource\Publication\PublicationListItem\Author;
use App\ApiResource\Publication\PublicationListItem\SubCategory;
use App\State\Provider\Publication\PublicationCollectionProvider;
use DateTimeInterface;
use Symfony\Component\Validator\Constraints as Assert;

#[ApiResource(
    shortName: 'Publication',
    operations: [
        new GetCollection(
            uriTemplate: '/publications',
            openapi: new Operation(tags: ['Publications']),
            paginationItemsPerPage: 12,
            normalizationContext: ['skip_null_values' => false],
            name: 'api_publication_get_collection',
            provider: PublicationCollectionProvider::class,
            parameters: [
                'sub_category.slug' => new QueryParameter(
                    key: 'sub_category.slug',
                    schema: ['type' => 'string'],
                    property: 'sub_category.slug',
                    description: 'Filter by sub-category slug',
                    required: false,
                    constraints: [new Assert\Type('string')],
                ),
                'sub_category.type' => new QueryParameter(
                    key: 'sub_category.type',
                    schema: ['type' => 'integer'],
                    property: 'sub_category.type',
                    description: 'Filter by sub-category type',
                    required: false,
                    constraints: [new Assert\Type('string')],
                ),
                'order[publication_datetime]' => new QueryParameter(
                    key: 'order[publication_datetime]',
                    schema: ['type' => 'string', 'enum' => ['asc', 'desc'], 'default' => 'desc'],
                    property: 'publication_datetime',
                    description: 'Order by publication datetime',
                    required: false,
                ),
                'tag.slug' => new QueryParameter(
                    key: 'tag.slug',
                    schema: ['type' => 'string'],
                    property: 'tag.slug',
                    description: 'Filter publications carrying this tag slug',
                    required: false,
                    constraints: [new Assert\Type('string')],
                ),
                'author.username' => new QueryParameter(
                    key: 'author.username',
                    schema: ['type' => 'string'],
                    property: 'author.username',
                    description: 'Filter the publications of one member, for their teacher page',
                    required: false,
                    constraints: [new Assert\Type('string')],
                ),
                'page' => new QueryParameter(
                    key: 'page',
                    schema: ['type' => 'integer', 'minimum' => 1, 'default' => 1],
                    property: 'page',
                    description: 'Page number for pagination',
                ),
            ],
        ),
    ],
)]
class PublicationListItem
{
    #[ApiProperty(identifier: false)]
    public int $id;

    public string $title;

    #[ApiProperty(genId: false)]
    public SubCategory $subCategory;

    #[ApiProperty(genId: false)]
    public Author $author;

    #[ApiProperty(identifier: true)]
    public string $slug;

    public DateTimeInterface $publicationDatetime;
    public ?string $cover = null;
    public ?string $description = null;
    /** Null on a video, which is shown in every language. */
    public ?string $language = null;
    public int $upvotes = 0;
    public int $downvotes = 0;
    public ?int $userVote = null;
}
