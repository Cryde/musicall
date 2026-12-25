<?php

declare(strict_types=1);

namespace App\Tests\Integration\Procedure\Publication;

use App\Procedure\Publication\PublicationDeleteProcedure;
use App\Tests\Factory\Metric\ViewCacheFactory;
use App\Tests\Factory\Publication\GalleryFactory;
use App\Tests\Factory\Publication\PublicationCoverFactory;
use App\Tests\Factory\Publication\PublicationFactory;
use App\Tests\Factory\Publication\PublicationImageFactory;
use App\Tests\Factory\Publication\PublicationSubCategoryFactory;
use App\Tests\Factory\User\UserFactory;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\FilesystemOperator;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/** Shared by the author's own deletion and the admin's. */
#[ResetDatabase]
class PublicationDeleteProcedureTest extends KernelTestCase
{
    public function test_a_publication_that_cannot_be_deleted_keeps_its_pictures(): void
    {
        self::bootKernel();
        $viewCache = ViewCacheFactory::new()->create();
        $publication = PublicationFactory::new()->create([
            'author' => UserFactory::new()->asBaseUser()->create(),
            'subCategory' => PublicationSubCategoryFactory::new()->asNews()->create(),
            'viewCache' => $viewCache,
        ]);
        $publication->cover = PublicationCoverFactory::new()->create(['publication' => $publication, 'imageName' => 'cover.jpg']);
        PublicationImageFactory::new()->create(['publication' => $publication, 'imageName' => 'image.jpg']);
        // Counted under the same views, which the database then refuses to delete.
        GalleryFactory::new()->create(['viewCache' => $viewCache]);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        /** @var FilesystemOperator $filesystem */
        $filesystem = self::getContainer()->get('oneup_flysystem.musicall_filesystem');
        $filesystem->write('/images/publication/cover/cover.jpg', 'stored');
        $filesystem->write('/images/publication/post/image.jpg', 'stored');

        try {
            self::getContainer()->get(PublicationDeleteProcedure::class)->delete($publication);
            $this->fail('The deletion was expected to fail');
        } catch (ForeignKeyConstraintViolationException) {
        }

        $connection = self::getContainer()->get(Connection::class);
        $this->assertSame(['cover.jpg'], $connection->fetchFirstColumn('SELECT c.image_name FROM publication p INNER JOIN publication_cover c ON c.id = p.cover_id'));
        $this->assertSame(['image.jpg'], $connection->fetchFirstColumn('SELECT i.image_name FROM publication p INNER JOIN publication_image i ON i.publication_id = p.id'));
        $this->assertTrue($filesystem->fileExists('/images/publication/cover/cover.jpg'));
        $this->assertTrue($filesystem->fileExists('/images/publication/post/image.jpg'));
    }
}
