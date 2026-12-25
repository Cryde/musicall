<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Service\Slugifier;
use App\Tests\Factory\Forum\ForumTopicFactory;
use App\Tests\Factory\Publication\GalleryFactory;
use App\Tests\Factory\Publication\PublicationFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/** One service for the slug of a topic, a publication and a gallery (#1579): never empty, unique, and within its column. */
#[ResetDatabase]
class SlugifierTest extends KernelTestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function titles(): iterable
    {
        yield 'a usual title' => ['Quel ampli pour débuter ?', 'quel-ampli-pour-debuter'];
        yield 'digits only' => ['000', '000'];
        yield 'another alphabet' => ['Привет всем', 'privet-vsem'];
        yield 'as long as the column' => [str_repeat('a', 255), str_repeat('a', 255)];
        yield 'longer once written in ASCII' => [str_repeat('œ', 200), substr(str_repeat('oe', 200), 0, 255)];
        yield 'cut right after a dash' => [str_repeat('a', 254) . ' suite', str_repeat('a', 254)];
    }

    #[DataProvider('titles')]
    public function test_the_slug_comes_from_the_title(string $title, string $slug): void
    {
        $slugifier = self::getContainer()->get(Slugifier::class);

        $this->assertSame([$slug, $slug, $slug], [
            $slugifier->forTopic($title),
            $slugifier->forPublication($title),
            $slugifier->forGallery($title),
        ]);
    }

    /** @return iterable<string, array{string}> */
    public static function titlesWithoutASlug(): iterable
    {
        yield 'punctuation' => ['???'];
        yield 'emoji' => ['🎸🎸🎸'];
        yield 'spaces' => ['   '];
    }

    #[DataProvider('titlesWithoutASlug')]
    public function test_a_title_with_no_letter_nor_digit_takes_the_word_of_its_kind(string $title): void
    {
        $slugifier = self::getContainer()->get(Slugifier::class);

        $this->assertSame(['sujet', 'article', 'article-', 'galerie'], [
            $slugifier->forTopic($title),
            $slugifier->forPublication($title),
            $slugifier->forPublicationDraft($title),
            $slugifier->forGallery($title),
        ]);
    }

    public function test_a_taken_slug_gets_the_next_number(): void
    {
        $slugifier = self::getContainer()->get(Slugifier::class);
        foreach (['mon-titre', 'mon-titre-1'] as $taken) {
            ForumTopicFactory::new()->create(['slug' => $taken]);
            GalleryFactory::new()->create(['slug' => $taken]);
        }
        foreach (['mon-titre', 'mon-titre-', 'mon-titre-1-'] as $taken) {
            PublicationFactory::new()->create(['slug' => $taken]);
        }

        $this->assertSame(['mon-titre-2', 'mon-titre-1', 'mon-titre-2-', 'mon-titre-2'], [
            $slugifier->forTopic('Mon titre'),
            $slugifier->forPublication('Mon titre'),
            $slugifier->forPublicationDraft('Mon titre'),
            $slugifier->forGallery('Mon titre'),
        ]);
    }

    public function test_the_number_and_the_dash_of_a_draft_fit_in_the_column(): void
    {
        $slugifier = self::getContainer()->get(Slugifier::class);
        $title = str_repeat('a', 255);
        PublicationFactory::new()->create(['slug' => $title]);
        PublicationFactory::new()->create(['slug' => str_repeat('a', 254) . '-']);

        $this->assertSame([str_repeat('a', 253) . '-1', str_repeat('a', 252) . '-1-'], [
            $slugifier->forPublication($title),
            $slugifier->forPublicationDraft($title),
        ]);
    }
}
