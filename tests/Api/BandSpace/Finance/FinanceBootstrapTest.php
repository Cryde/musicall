<?php

declare(strict_types=1);

namespace App\Tests\Api\BandSpace\Finance;

use App\Enum\BandSpace\BandSpaceModule;
use App\Repository\BandSpace\BandSpaceActivityRepository;
use App\Repository\BandSpace\FinanceCategoryRepository;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\BandSpace\FinanceCategoryFactory;
use App\Tests\Factory\User\UserFactory;
use App\Enum\BandSpace\MembershipStatus;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class FinanceBootstrapTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_bootstrap_creates_default_categories(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/finance/bootstrap',
            [],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $categories = self::getContainer()->get(FinanceCategoryRepository::class)->findByBandSpace($bandSpace);
        $this->assertCount(8, $categories);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/FinanceBootstrapRequest',
            // Random on every response: this collection has no address of its own.
            '@id' => $this->getResponseAsArray()['@id'],
            '@type' => 'Collection',
            'totalItems' => 8,
            'member' => array_map(static fn (string $name, int $position): array => [
                '@id' => '/api/band_spaces/' . $bandSpace->id . '/finance/categories/' . $categories[$position]->id,
                '@type' => 'FinanceCategory',
                'id' => $categories[$position]->id,
                'band_space_id' => $bandSpace->id,
                'name' => $name,
                'position' => $position,
                'has_children' => false,
                'entry_count' => 0,
                'creation_datetime' => $categories[$position]->creationDatetime->format(\DateTimeInterface::ATOM),
            ], [
                'Studio / Enregistrement',
                'Mix & Mastering',
                'Clips',
                'Communication & Promo',
                'Live & Concerts',
                'Matériel',
                'Identité visuelle',
                'Distribution & Admin',
            ], range(0, 7)),
        ]);

        $activityRepo = self::getContainer()->get(BandSpaceActivityRepository::class);
        $activities = $activityRepo->findBy(
            ['bandSpace' => $bandSpace, 'module' => BandSpaceModule::Finance],
        );
        $this->assertCount(1, $activities);
        $this->assertSame('categories_bootstrapped', $activities[0]->type);
        $this->assertSame(['count' => 8], $activities[0]->payload);
    }

    public function test_bootstrap_creates_default_categories_in_the_language_of_the_site(): void
    {
        $user = UserFactory::new()->asBaseUser()->create(['locale' => 'fr']);
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/finance/bootstrap',
            [],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json', 'HTTP_X_LOCALE' => 'en']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $categories = self::getContainer()->get(FinanceCategoryRepository::class)->findByBandSpace($bandSpace);
        $this->assertCount(8, $categories);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/FinanceBootstrapRequest',
            // Random on every response: this collection has no address of its own.
            '@id' => $this->getResponseAsArray()['@id'],
            '@type' => 'Collection',
            'totalItems' => 8,
            'member' => array_map(static fn (string $name, int $position): array => [
                '@id' => '/api/band_spaces/' . $bandSpace->id . '/finance/categories/' . $categories[$position]->id,
                '@type' => 'FinanceCategory',
                'id' => $categories[$position]->id,
                'band_space_id' => $bandSpace->id,
                'name' => $name,
                'position' => $position,
                'has_children' => false,
                'entry_count' => 0,
                'creation_datetime' => $categories[$position]->creationDatetime->format(\DateTimeInterface::ATOM),
            ], [
                'Studio / Recording',
                'Mixing & Mastering',
                'Music videos',
                'Communication & Promo',
                'Live & Gigs',
                'Gear',
                'Visual identity',
                'Distribution & Admin',
            ], range(0, 7)),
        ]);
    }

    public function test_bootstrap_creates_default_categories_in_the_language_of_the_account_without_a_site_language(): void
    {
        $user = UserFactory::new()->asBaseUser()->create(['locale' => 'en']);
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();
        // As the mobile app calls it: a real token, no X-Locale, no body. loginUser() would hand the user over
        // before the firewall runs.
        $jwt = self::getContainer()->get(JWTTokenManagerInterface::class)->create($user);

        $this->client->request(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/finance/bootstrap',
            server: [
                'CONTENT_TYPE' => 'application/ld+json',
                'HTTP_ACCEPT' => 'application/ld+json',
                'HTTP_AUTHORIZATION' => 'Bearer ' . $jwt,
            ],
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $categories = self::getContainer()->get(FinanceCategoryRepository::class)->findByBandSpace($bandSpace);
        $this->assertCount(8, $categories);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/FinanceBootstrapRequest',
            // Random on every response: this collection has no address of its own.
            '@id' => $this->getResponseAsArray()['@id'],
            '@type' => 'Collection',
            'totalItems' => 8,
            'member' => array_map(static fn (string $name, int $position): array => [
                '@id' => '/api/band_spaces/' . $bandSpace->id . '/finance/categories/' . $categories[$position]->id,
                '@type' => 'FinanceCategory',
                'id' => $categories[$position]->id,
                'band_space_id' => $bandSpace->id,
                'name' => $name,
                'position' => $position,
                'has_children' => false,
                'entry_count' => 0,
                'creation_datetime' => $categories[$position]->creationDatetime->format(\DateTimeInterface::ATOM),
            ], [
                'Studio / Recording',
                'Mixing & Mastering',
                'Music videos',
                'Communication & Promo',
                'Live & Gigs',
                'Gear',
                'Visual identity',
                'Distribution & Admin',
            ], range(0, 7)),
        ]);
    }

    public function test_bootstrap_accepts_an_empty_body(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        // The mobile app posts this command with no body at all, unlike the web client's `{}`.
        $this->client->loginUser($user);
        $this->client->request(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/finance/bootstrap',
            server: ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $categoryRepository = self::getContainer()->get(FinanceCategoryRepository::class);
        $this->assertCount(8, $categoryRepository->findByBandSpace($bandSpace));
    }

    #[DataProvider('siteLanguages')]
    public function test_bootstrap_returns_existing_categories_unchanged_whatever_the_language(string $siteLanguage): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        // A default name of each language, so either request meets one it would have written differently.
        $clips = FinanceCategoryFactory::new([
            'bandSpace' => $bandSpace,
            'name' => 'Clips',
            'position' => 0,
            'creationDatetime' => new \DateTimeImmutable('2024-01-01 10:00:00'),
        ])->create();
        $gear = FinanceCategoryFactory::new([
            'bandSpace' => $bandSpace,
            'name' => 'Gear',
            'position' => 1,
            'creationDatetime' => new \DateTimeImmutable('2024-01-02 10:00:00'),
        ])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/finance/bootstrap',
            [],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json', 'HTTP_X_LOCALE' => $siteLanguage]
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/FinanceBootstrapRequest',
            // Random on every response: this collection has no address of its own.
            '@id' => $this->getResponseAsArray()['@id'],
            '@type' => 'Collection',
            'totalItems' => 2,
            'member' => [
                [
                    '@id' => '/api/band_spaces/' . $bandSpace->id . '/finance/categories/' . $clips->id,
                    '@type' => 'FinanceCategory',
                    'id' => $clips->id,
                    'band_space_id' => $bandSpace->id,
                    'name' => 'Clips',
                    'position' => 0,
                    'has_children' => false,
                    'entry_count' => 0,
                    'creation_datetime' => '2024-01-01T10:00:00+00:00',
                ],
                [
                    '@id' => '/api/band_spaces/' . $bandSpace->id . '/finance/categories/' . $gear->id,
                    '@type' => 'FinanceCategory',
                    'id' => $gear->id,
                    'band_space_id' => $bandSpace->id,
                    'name' => 'Gear',
                    'position' => 1,
                    'has_children' => false,
                    'entry_count' => 0,
                    'creation_datetime' => '2024-01-02T10:00:00+00:00',
                ],
            ],
        ]);
        $this->assertCount(2, self::getContainer()->get(FinanceCategoryRepository::class)->findByBandSpace($bandSpace));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function siteLanguages(): iterable
    {
        yield 'French' => ['fr'];
        yield 'English' => ['en'];
    }

    public function test_bootstrap_not_member(): void
    {
        $owner = UserFactory::new()->asBaseUser()->create();
        $otherUser = UserFactory::new()->create(['username' => 'other_user', 'email' => 'other@test.com']);
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $owner])->create();

        $this->client->loginUser($otherUser);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/finance/bootstrap',
            [],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function test_bootstrap_inactive_member(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new([
            'bandSpace' => $bandSpace,
            'user' => $user,
            'status' => MembershipStatus::Left,
        ])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/finance/bootstrap',
            [],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }
}
