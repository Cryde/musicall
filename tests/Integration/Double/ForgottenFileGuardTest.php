<?php

declare(strict_types=1);

namespace App\Tests\Integration\Double;

use App\Entity\Image\PublicationImage;
use App\Service\File\StoredFileRemover;
use App\Tests\Factory\Publication\PublicationImageFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/** What stands in for a listener deleting the files on its own (#1576): a request that forgets one fails its test. */
#[ResetDatabase]
class ForgottenFileGuardTest extends KernelTestCase
{
    public function test_a_row_removed_without_asking_for_its_file_fails_the_request(): void
    {
        $this->remove($this->image());

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('StoredFileRemover has to delete: ' . PublicationImage::class);
        $this->endRequest(Response::HTTP_NO_CONTENT);
    }

    public function test_a_file_located_and_never_deleted_fails_the_request(): void
    {
        $image = $this->image();
        $this->remover()->pathsOf($image);
        $this->remove($image);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('StoredFileRemover has to delete: /images/publication/post/forgotten.jpg');
        $this->endRequest(Response::HTTP_NO_CONTENT);
    }

    public function test_a_file_deleted_after_its_row_passes(): void
    {
        $image = $this->image();
        $files = $this->remover()->pathsOf($image);
        $this->remove($image);
        $this->remover()->removeOrLog($files);

        $this->expectNotToPerformAssertions();
        $this->endRequest(Response::HTTP_NO_CONTENT);
    }

    public function test_a_file_deleted_before_its_row_passes(): void
    {
        $image = $this->image();
        $this->remover()->removeFilesOf($image);
        $this->remove($image);

        $this->expectNotToPerformAssertions();
        $this->endRequest(Response::HTTP_NO_CONTENT);
    }

    public function test_a_failed_request_may_keep_its_files(): void
    {
        $this->remove($this->image());

        $this->expectNotToPerformAssertions();
        $this->endRequest(Response::HTTP_INTERNAL_SERVER_ERROR);
    }

    private function image(): PublicationImage
    {
        return PublicationImageFactory::new()->create(['imageName' => 'forgotten.jpg']);
    }

    private function remove(PublicationImage $image): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->remove($image);
        $entityManager->flush();
    }

    private function remover(): StoredFileRemover
    {
        return self::getContainer()->get(StoredFileRemover::class);
    }

    private function endRequest(int $status): void
    {
        self::$kernel->terminate(new Request(), new Response(status: $status));
    }
}
