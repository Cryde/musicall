<?php declare(strict_types=1);

namespace App\Tests\Api\BandSpace\TechRider;

use App\Enum\BandSpace\TechRiderItemType;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\BandSpace\TechRiderFactory;
use App\Tests\Factory\BandSpace\TechRiderItemFactory;
use App\Tests\Factory\User\UserFactory;
use DateTimeImmutable;
use DateTimeInterface;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;

#[ResetDatabase]
class TechRiderGetItemTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_get_tech_rider(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $rider = TechRiderFactory::new([
            'bandSpace' => $bandSpace,
            'name' => 'Technical rider 2026',
            'createdBy' => $user,
            'creationDatetime' => new DateTimeImmutable('2026-01-15T10:00:00+00:00'),
        ])->create();

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/band_spaces/' . $bandSpace->id . '/tech_riders/' . $rider->id);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRider',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/tech_riders/' . $rider->id,
            '@type' => 'TechRider',
            'id' => $rider->id,
            'band_space_id' => $bandSpace->id,
            'name' => 'Technical rider 2026',
            'language' => 'fr',
            'created_by_username' => $user->username,
            'archive_datetime' => null,
            'creation_datetime' => $rider->creationDatetime->format(DateTimeInterface::ATOM),
            'update_datetime' => null,
            'items' => [],
            'item_count' => 0,
        ]);
    }

    /**
     * An archived rider stays readable so it can be restored or, later, duplicated
     * into the next tour's rider.
     */
    public function test_get_archived_tech_rider_is_readable(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $rider = TechRiderFactory::new([
            'bandSpace' => $bandSpace,
            'name' => 'Technical rider 2025',
            'createdBy' => $user,
            'creationDatetime' => new DateTimeImmutable('2025-01-15T10:00:00+00:00'),
            'archiveDatetime' => new DateTimeImmutable('2026-01-05T09:00:00+00:00'),
        ])->create();

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/band_spaces/' . $bandSpace->id . '/tech_riders/' . $rider->id);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRider',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/tech_riders/' . $rider->id,
            '@type' => 'TechRider',
            'id' => $rider->id,
            'band_space_id' => $bandSpace->id,
            'name' => 'Technical rider 2025',
            'language' => 'fr',
            'created_by_username' => $user->username,
            'archive_datetime' => $rider->archiveDatetime?->format(DateTimeInterface::ATOM),
            'creation_datetime' => $rider->creationDatetime->format(DateTimeInterface::ATOM),
            'update_datetime' => null,
            'items' => [],
            'item_count' => 0,
        ]);
    }

    /**
     * New riders start with a backline grid since #1491, with no migration: a rider seeded before
     * keeps its « Backline et instruments » as the text section it was, along with what was written in it.
     */
    public function test_rider_seeded_with_the_old_text_backline_keeps_it(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $rider = TechRiderFactory::new([
            'bandSpace' => $bandSpace,
            'name' => 'Technical rider 2026',
            'createdBy' => $user,
            'creationDatetime' => new DateTimeImmutable('2026-01-15T10:00:00+00:00'),
        ])->create();
        $content = [
            'type' => 'doc',
            'content' => [
                ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Ampli basse fourni par la salle.']]],
            ],
        ];
        $item = TechRiderItemFactory::new([
            'techRider' => $rider,
            'type' => TechRiderItemType::Text,
            'title' => 'Backline et instruments',
            'content' => $content,
            'position' => 3,
            'creationDatetime' => new DateTimeImmutable('2026-01-15T10:00:00+00:00'),
        ])->create();

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/band_spaces/' . $bandSpace->id . '/tech_riders/' . $rider->id);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRider',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/tech_riders/' . $rider->id,
            '@type' => 'TechRider',
            'id' => $rider->id,
            'band_space_id' => $bandSpace->id,
            'name' => 'Technical rider 2026',
            'language' => 'fr',
            'created_by_username' => $user->username,
            'archive_datetime' => null,
            'creation_datetime' => '2026-01-15T10:00:00+00:00',
            'update_datetime' => null,
            'items' => [
                [
                    '@id' => '/api/band_spaces/' . $bandSpace->id . '/tech_riders/' . $rider->id . '/items/' . $item->id,
                    '@type' => 'TechRiderItem',
                    'id' => $item->id,
                    'band_space_id' => $bandSpace->id,
                    'rider_id' => $rider->id,
                    'type' => 'text',
                    'is_included' => true,
                    'title' => 'Backline et instruments',
                    'content' => $content,
                    'position' => 3,
                    'creation_datetime' => '2026-01-15T10:00:00+00:00',
                    'update_datetime' => null,
                    'file' => null,
                    'patch_list' => null,
                    'backline' => null,
                    'contacts' => null,
                    'is_empty' => false,
                ],
            ],
            'item_count' => 1,
        ]);
    }

    public function test_get_tech_rider_from_another_band_space_is_not_found(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $myBand = BandSpaceFactory::new()->create();
        $otherBand = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $myBand, 'user' => $user])->create();

        $theirs = TechRiderFactory::new(['bandSpace' => $otherBand, 'name' => 'Theirs'])->create();

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/band_spaces/' . $myBand->id . '/tech_riders/' . $theirs->id);

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Tech rider introuvable',
            'status' => 404,
            'type' => '/errors/404',
            'description' => 'Tech rider introuvable',
        ]);
    }

    public function test_get_tech_rider_with_a_non_uuid_id_is_not_found(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/band_spaces/' . $bandSpace->id . '/tech_riders/not-a-uuid');

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Tech rider introuvable',
            'status' => 404,
            'type' => '/errors/404',
            'description' => 'Tech rider introuvable',
        ]);
    }
}
