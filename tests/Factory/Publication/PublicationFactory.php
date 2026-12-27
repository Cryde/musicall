<?php

declare(strict_types=1);

namespace App\Tests\Factory\Publication;

use App\Entity\Publication;
use App\Tests\Factory\User\UserFactory;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

final class PublicationFactory extends PersistentObjectFactory
{
    protected function defaults(): array
    {
        return [
            'author' => UserFactory::new(),
            'content' => self::faker()->text(),
            'creationDatetime' => \DateTimeImmutable::createFromMutable(self::faker()->dateTime()),
            'editionDatetime' => \DateTimeImmutable::createFromMutable(self::faker()->dateTime()),
            'publicationDatetime' => \DateTimeImmutable::createFromMutable(self::faker()->dateTime()),
            'shortDescription' => self::faker()->text(),
            'slug' => self::faker()->text(255),
            'status' => self::faker()->numberBetween(1, 32767),
            'subCategory' => PublicationSubCategoryFactory::new(),
            'title' => self::faker()->text(255),
            'type' => self::faker()->numberBetween(1, 32767),
        ];
    }

    protected function initialize(): static
    {
        // Gives the language the creation paths would, unless the caller pins one.
        return $this->afterInstantiate(static function (Publication $publication, array $parameters): void {
            if (!array_key_exists('language', $parameters) && $publication->type !== null) {
                $publication->assignType($publication->type);
            }
        });
    }

    public static function class(): string
    {
        return Publication::class;
    }
}
