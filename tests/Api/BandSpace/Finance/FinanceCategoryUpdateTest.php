<?php

declare(strict_types=1);

namespace App\Tests\Api\BandSpace\Finance;

use App\Enum\BandSpace\BandSpaceModule;
use App\Repository\BandSpace\BandSpaceActivityRepository;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\BandSpace\FinanceCategoryFactory;
use App\Tests\Factory\User\UserFactory;
use App\Validator\BandSpace\ListPosition;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Validator\Constraints\LessThanOrEqual;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class FinanceCategoryUpdateTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_update_category_name(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $category = FinanceCategoryFactory::new([
            'bandSpace' => $bandSpace,
            'name' => 'Clips',
            'position' => 0,
            'creationDatetime' => new \DateTime('2024-01-01 10:00:00'),
        ])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'PATCH',
            '/api/band_spaces/' . $bandSpace->id . '/finance/categories/' . $category->id,
            ['name' => 'Concerts'],
            ['CONTENT_TYPE' => 'application/merge-patch+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/FinanceCategory',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/finance/categories/' . $category->id,
            '@type' => 'FinanceCategory',
            'id' => $category->id,
            'band_space_id' => $bandSpace->id,
            'name' => 'Concerts',
            'parent_id' => null,
            'position' => 0,
            'has_children' => false,
            'entry_count' => 0,
            'creation_datetime' => '2024-01-01T10:00:00+00:00',
            'update_datetime' => $category->updateDatetime->format(\DateTimeInterface::ATOM),
        ]);

        $activityRepo = self::getContainer()->get(BandSpaceActivityRepository::class);
        $activities = $activityRepo->findForResource($bandSpace, BandSpaceModule::Finance, $category->id);
        $this->assertCount(1, $activities);
        $this->assertSame('category_renamed', $activities[0]->type);
        $this->assertSame(['from' => 'Clips', 'to' => 'Concerts'], $activities[0]->payload);
    }

    public function test_update_category_position(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $category = FinanceCategoryFactory::new([
            'bandSpace' => $bandSpace,
            'name' => 'Clips',
            'position' => 0,
        ])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'PATCH',
            '/api/band_spaces/' . $bandSpace->id . '/finance/categories/' . $category->id,
            ['position' => 5],
            ['CONTENT_TYPE' => 'application/merge-patch+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/FinanceCategory',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/finance/categories/' . $category->id,
            '@type' => 'FinanceCategory',
            'id' => $category->id,
            'band_space_id' => $bandSpace->id,
            'name' => 'Clips',
            'parent_id' => null,
            'position' => 5,
            'has_children' => false,
            'entry_count' => 0,
            'creation_datetime' => $category->creationDatetime->format(\DateTimeInterface::ATOM),
            'update_datetime' => $category->updateDatetime->format(\DateTimeInterface::ATOM),
        ]);
    }

    public function test_update_category_position_too_high(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();
        $category = FinanceCategoryFactory::new(['bandSpace' => $bandSpace, 'name' => 'Clips', 'position' => 0])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'PATCH',
            '/api/band_spaces/' . $bandSpace->id . '/finance/categories/' . $category->id,
            ['position' => ListPosition::MAX + 1],
            ['CONTENT_TYPE' => 'application/merge-patch+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . LessThanOrEqual::TOO_HIGH_ERROR,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                ['propertyPath' => 'position', 'message' => 'La position est trop élevée', 'code' => LessThanOrEqual::TOO_HIGH_ERROR],
            ],
            'detail' => 'position: La position est trop élevée',
            'description' => 'position: La position est trop élevée',
            'type' => '/validation_errors/' . LessThanOrEqual::TOO_HIGH_ERROR,
            'title' => 'An error occurred',
        ]);
    }
}
