<?php declare(strict_types=1);

namespace App\Fixtures\Factory\Publication;

use App\Entity\Publication;
use App\Tests\Factory\Publication\PublicationSubCategoryFactory;
use App\Tests\Factory\User\UserFactory;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Zenstruck\Foundry\Factory;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;
use function Symfony\Component\String\u;

/**
 * @codeCoverageIgnore
 *
 * @extends PersistentObjectFactory<Publication>
 */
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

    public function asBaseTextPublicationOnline(): static
    {
        $title = self::faker()->sentence();
        /** @var string $paragraphs */
        $paragraphs = self::faker()->paragraphs(random_int(5, 20), true);

        return $this->with([
            'content' => nl2br($paragraphs),
            'creationDatetime' => \DateTimeImmutable::createFromMutable(self::faker()->dateTime()),
            'editionDatetime' => \DateTimeImmutable::createFromMutable(self::faker()->dateTime()),
            'publicationDatetime' => \DateTimeImmutable::createFromMutable(self::faker()->dateTimeBetween('-3 years', 'now')),
            'shortDescription' => self::faker()->sentence(),
            'slug' => u(new AsciiSlugger()->slug($title)->toString())->lower(),
            'status' => Publication::STATUS_ONLINE,
            'title' => $title,
            'type' => Publication::TYPE_TEXT,
            'cover' => PublicationCoverFactory::new()
        ]);
    }

    public static function class(): string
    {
        return Publication::class;
    }
}
