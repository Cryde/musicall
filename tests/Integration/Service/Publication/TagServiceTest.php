<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\Publication;

use App\Entity\Publication\Tag;
use App\Repository\Publication\TagRepository;
use App\Service\Publication\TagService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

#[ResetDatabase]
class TagServiceTest extends KernelTestCase
{
    protected function setUp(): void
    {
        self::bootKernel();
        parent::setUp();
    }

    public function test_upsert_by_labels_dedupes_by_slug(): void
    {
        $this->getService()->upsertByLabels(['Metal', 'Interview']);
        $this->getEntityManager()->flush();
        $this->getService()->upsertByLabels(['metal', 'Interview', 'Tour']);
        $this->getEntityManager()->flush();

        $this->assertCount(3, $this->getRepository()->findAll(), 'Same slug (metal/Metal) must not create a duplicate row');
    }

    /** @return iterable<string, array{string, string}> */
    public static function longLabels(): iterable
    {
        yield 'letters that take two characters in a slug' => [str_repeat('œ', 100), str_repeat('oe', 60)];
        yield 'a cut that falls on a dash' => [str_repeat('œ', 59) . 'a ' . str_repeat('œ', 39), str_repeat('oe', 59) . 'a'];
    }

    #[DataProvider('longLabels')]
    public function test_a_slug_longer_than_its_column_is_cut(string $label, string $slug): void
    {
        $this->getService()->upsertByLabels([$label]);
        $this->getEntityManager()->flush();
        $this->getEntityManager()->clear();

        $tags = $this->getRepository()->findAll();
        $this->assertSame([[$label, $slug]], array_map(static fn (Tag $tag): array => [$tag->label, $tag->slug], $tags));
    }

    private function getService(): TagService
    {
        return self::getContainer()->get(TagService::class);
    }

    private function getRepository(): TagRepository
    {
        return self::getContainer()->get(TagRepository::class);
    }

    private function getEntityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
