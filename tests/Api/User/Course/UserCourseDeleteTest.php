<?php

declare(strict_types=1);

namespace App\Tests\Api\User\Course;

use App\Entity\Image\PublicationCover;
use App\Entity\Image\PublicationImage;
use App\Entity\Publication;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\Publication\PublicationCoverFactory;
use App\Tests\Factory\Publication\PublicationFactory;
use App\Tests\Factory\Publication\PublicationImageFactory;
use App\Tests\Factory\Publication\PublicationSubCategoryFactory;
use App\Tests\Factory\User\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\FilesystemOperator;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class UserCourseDeleteTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_not_logged(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $category = PublicationSubCategoryFactory::new()->asCourseCategory()->create();

        $course = PublicationFactory::new()->create([
            'author' => $user,
            'subCategory' => $category,
            'title' => 'Course to delete',
            'slug' => 'course-to-delete',
            'status' => Publication::STATUS_DRAFT,
            'type' => Publication::TYPE_TEXT,
        ]);

        $this->client->request('DELETE', '/api/user/courses/' . $course->id);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertJsonEquals([
            'code' => 401,
            'message' => 'JWT Token not found',
        ]);
    }

    public function test_delete_own_draft_course(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $category = PublicationSubCategoryFactory::new()->asCourseCategory()->create();

        $course = PublicationFactory::new()->create([
            'author' => $user,
            'subCategory' => $category,
            'title' => 'Draft Course',
            'slug' => 'draft-course',
            'status' => Publication::STATUS_DRAFT,
            'type' => Publication::TYPE_TEXT,
        ]);

        $courseId = $course->id;

        $this->client->loginUser($user);
        $this->client->request('DELETE', '/api/user/courses/' . $courseId);
        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
    }

    public function test_cannot_delete_other_user_course(): void
    {
        $user1 = UserFactory::new()->asBaseUser()->create(['username' => 'user1', 'email' => 'user1@test.com']);
        $user2 = UserFactory::new()->asBaseUser()->create(['username' => 'user2', 'email' => 'user2@test.com']);
        $category = PublicationSubCategoryFactory::new()->asCourseCategory()->create();

        $course = PublicationFactory::new()->create([
            'author' => $user1,
            'subCategory' => $category,
            'title' => 'User 1 Course',
            'slug' => 'user-1-course',
            'status' => Publication::STATUS_DRAFT,
            'type' => Publication::TYPE_TEXT,
        ]);

        $this->client->loginUser($user2);
        $this->client->request('DELETE', '/api/user/courses/' . $course->id);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/403',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'You are not the owner of this course',
            'status' => 403,
            'type' => '/errors/403',
            'description' => 'You are not the owner of this course',
        ]);
    }

    public function test_cannot_delete_online_course(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $category = PublicationSubCategoryFactory::new()->asCourseCategory()->create();

        $course = PublicationFactory::new()->create([
            'author' => $user,
            'subCategory' => $category,
            'title' => 'Online Course',
            'slug' => 'online-course',
            'status' => Publication::STATUS_ONLINE,
            'type' => Publication::TYPE_TEXT,
        ]);

        $this->client->loginUser($user);
        $this->client->request('DELETE', '/api/user/courses/' . $course->id);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/403',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'You can only delete draft courses',
            'status' => 403,
            'type' => '/errors/403',
            'description' => 'You can only delete draft courses',
        ]);
    }

    public function test_cannot_delete_pending_course(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $category = PublicationSubCategoryFactory::new()->asCourseCategory()->create();

        $course = PublicationFactory::new()->create([
            'author' => $user,
            'subCategory' => $category,
            'title' => 'Pending Course',
            'slug' => 'pending-course',
            'status' => Publication::STATUS_PENDING,
            'type' => Publication::TYPE_TEXT,
        ]);

        $this->client->loginUser($user);
        $this->client->request('DELETE', '/api/user/courses/' . $course->id);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/403',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'You can only delete draft courses',
            'status' => 403,
            'type' => '/errors/403',
            'description' => 'You can only delete draft courses',
        ]);
    }

    public function test_delete_not_found_course(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();

        $this->client->loginUser($user);
        $this->client->request('DELETE', '/api/user/courses/999999');
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Course not found',
            'status' => 404,
            'type' => '/errors/404',
            'description' => 'Course not found',
        ]);
    }

    /**
     * @param list<string> $imageNames
     */
    #[DataProvider('coursePictures')]
    public function test_a_draft_goes_with_its_pictures(?string $coverName, array $imageNames): void
    {
        $this->client->disableReboot();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        /** @var FilesystemOperator $filesystem */
        $filesystem = self::getContainer()->get('oneup_flysystem.musicall_filesystem');
        $user = UserFactory::new()->asBaseUser()->create();
        $course = PublicationFactory::new()->create([
            'author' => $user,
            'subCategory' => PublicationSubCategoryFactory::new()->asCourseCategory()->create(),
            'slug' => 'draft-with-pictures',
            'status' => Publication::STATUS_DRAFT,
            'type' => Publication::TYPE_TEXT,
        ]);
        $courseId = $course->id;
        if ($coverName !== null) {
            $course->cover = PublicationCoverFactory::new()->create(['publication' => $course, 'imageName' => $coverName]);
            $filesystem->write('/images/publication/cover/' . $coverName, 'stored');
        }
        foreach ($imageNames as $imageName) {
            PublicationImageFactory::new()->create(['publication' => $course, 'imageName' => $imageName]);
            $filesystem->write('/images/publication/post/' . $imageName, 'stored');
        }
        $entityManager->flush();
        $entityManager->clear();

        $this->client->loginUser($user);
        $this->client->request('DELETE', '/api/user/courses/' . $courseId);

        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->assertSame('', $this->client->getResponse()->getContent());
        $entityManager->clear();
        $this->assertSame(0, $entityManager->getRepository(Publication::class)->count());
        $this->assertSame(0, $entityManager->getRepository(PublicationCover::class)->count());
        $this->assertSame(0, $entityManager->getRepository(PublicationImage::class)->count());
        $this->assertSame([], $filesystem->listContents('/', true)->toArray());
    }

    /**
     * @return iterable<string, array{?string, list<string>}>
     */
    public static function coursePictures(): iterable
    {
        yield 'a cover' => ['cover.jpg', []];
        yield 'images' => [null, ['first.jpg', 'second.jpg']];
        yield 'a cover and images' => ['cover.jpg', ['first.jpg', 'second.jpg']];
    }
}
