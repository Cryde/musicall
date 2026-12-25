<?php

declare(strict_types=1);

namespace App\Tests\Api\Teacher;

use App\Repository\Service\ServiceRepository;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\Service\ServiceFactory;
use App\Tests\Factory\Service\ServiceMediaFactory;
use App\Tests\Factory\User\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\FilesystemOperator;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class TeacherProfileDeleteTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_delete_teacher_profile(): void
    {
        $teacherProfileRepository = self::getContainer()->get(ServiceRepository::class);
        $user = UserFactory::new()->asBaseUser()->create();

        ServiceFactory::new()->teaching()->create(['user' => $user]);

        $this->assertNotNull($teacherProfileRepository->findOneBy(['user' => $user]));

        $this->client->loginUser($user);
        $this->client->request('DELETE', '/api/user/teacher-profile');

        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->assertNull($teacherProfileRepository->findOneBy(['user' => $user]));
    }

    public function test_the_thumbnails_go_with_the_profile(): void
    {
        $this->client->disableReboot();
        /** @var FilesystemOperator $filesystem */
        $filesystem = self::getContainer()->get('oneup_flysystem.musicall_filesystem');
        $user = UserFactory::new()->asBaseUser()->create();
        ServiceMediaFactory::new()->create(['service' => ServiceFactory::new()->teaching()->create(['user' => $user]), 'thumbnailImageName' => 'thumbnail.jpg']);
        $filesystem->write('/images/musician/media/thumbnail.jpg', 'stored');
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        $this->client->loginUser($user);
        $this->client->request('DELETE', '/api/user/teacher-profile');

        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->assertSame('', $this->client->getResponse()->getContent());
        $this->assertSame([], $filesystem->listContents('/', true)->toArray());
    }

    public function test_delete_teacher_profile_not_logged_in(): void
    {
        $this->client->request('DELETE', '/api/user/teacher-profile');
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function test_delete_teacher_profile_no_profile(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();

        $this->client->loginUser($user);
        $this->client->request('DELETE', '/api/user/teacher-profile');

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }
}
