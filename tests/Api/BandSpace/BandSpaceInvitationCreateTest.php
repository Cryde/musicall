<?php declare(strict_types=1);

namespace App\Tests\Api\BandSpace;

use App\Entity\User;
use App\Enum\BandSpace\BandSpaceModule;
use App\Enum\BandSpace\Role;
use App\Enum\Notification\NotificationType;
use App\Repository\BandSpace\BandSpaceActivityRepository;
use App\Repository\BandSpace\BandSpaceInvitationRepository;
use App\Repository\Notification\NotificationRepository;
use App\Service\Mail\BandSpace\BandSpaceInvitationExistingUserEmail;
use App\Service\Mail\BandSpace\BandSpaceInvitationNewUserEmail;
use App\Service\Notification\NotificationCreator;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceInvitationFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\User\UserBlockFactory;
use App\Tests\Factory\User\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class BandSpaceInvitationCreateTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_create_invitation_by_email_for_new_user(): void
    {
        $admin = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new(['name' => 'The Rockers'])->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $admin, 'role' => Role::Admin])->create();

        $this->client->loginUser($admin);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/invitations',
            ['identifier' => 'newuser@example.com'],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $invitationRepo = self::getContainer()->get(BandSpaceInvitationRepository::class);
        $invitation = $invitationRepo->findPendingByEmailAndBandSpace('newuser@example.com', $bandSpace);
        $this->assertNotNull($invitation);
        $this->assertNull($invitation->existingUser);

        $this->assertJsonEquals([
            '@context' => '/api/contexts/BandSpaceInvitation',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/invitations/' . $invitation->id,
            '@type' => 'BandSpaceInvitation',
            'id' => $invitation->id,
            'band_space_id' => $bandSpace->id,
            'email' => 'newuser@example.com',
            'status' => 'pending',
            'creation_datetime' => $invitation->creationDatetime->format(\DateTimeInterface::ATOM),
            'expiration_datetime' => $invitation->expirationDatetime->format(\DateTimeInterface::ATOM),
        ]);

        $activityRepo = self::getContainer()->get(BandSpaceActivityRepository::class);
        $activities = $activityRepo->findForResource($bandSpace, BandSpaceModule::Settings, $invitation->id);
        $this->assertCount(1, $activities);
        $this->assertSame('invitation_sent', $activities[0]->type);
        $this->assertSame(
            ['email' => 'newuser@example.com'],
            $activities[0]->payload,
        );
        $this->assertSame($admin->id, $activities[0]->actor?->id);
    }

    public function test_create_invitation_by_email_for_existing_user(): void
    {
        $admin = UserFactory::new()->asBaseUser()->create();
        $existingUser = UserFactory::new()->create(['username' => 'existing', 'email' => 'existing@example.com']);
        $bandSpace = BandSpaceFactory::new(['name' => 'The Rockers'])->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $admin, 'role' => Role::Admin])->create();

        $this->client->loginUser($admin);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/invitations',
            ['identifier' => 'existing@example.com'],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $invitationRepo = self::getContainer()->get(BandSpaceInvitationRepository::class);
        $invitation = $invitationRepo->findPendingByEmailAndBandSpace('existing@example.com', $bandSpace);
        $this->assertNotNull($invitation);
        $this->assertNotNull($invitation->existingUser);
        $this->assertSame($existingUser->id, $invitation->existingUser->id);

        $this->assertJsonEquals([
            '@context' => '/api/contexts/BandSpaceInvitation',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/invitations/' . $invitation->id,
            '@type' => 'BandSpaceInvitation',
            'id' => $invitation->id,
            'band_space_id' => $bandSpace->id,
            'email' => 'existing@example.com',
            'status' => 'pending',
            'creation_datetime' => $invitation->creationDatetime->format(\DateTimeInterface::ATOM),
            'expiration_datetime' => $invitation->expirationDatetime->format(\DateTimeInterface::ATOM),
        ]);
    }

    public function test_create_invitation_by_username(): void
    {
        $admin = UserFactory::new()->asBaseUser()->create();
        $targetUser = UserFactory::new()->create(['username' => 'guitarist42', 'email' => 'guitarist@example.com']);
        $bandSpace = BandSpaceFactory::new(['name' => 'The Rockers'])->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $admin, 'role' => Role::Admin])->create();

        $this->client->loginUser($admin);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/invitations',
            ['identifier' => 'guitarist42'],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $invitationRepo = self::getContainer()->get(BandSpaceInvitationRepository::class);
        $invitation = $invitationRepo->findPendingByEmailAndBandSpace('guitarist@example.com', $bandSpace);
        $this->assertNotNull($invitation);
        $this->assertSame($targetUser->id, $invitation->existingUser->id);

        $this->assertJsonEquals([
            '@context' => '/api/contexts/BandSpaceInvitation',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/invitations/' . $invitation->id,
            '@type' => 'BandSpaceInvitation',
            'id' => $invitation->id,
            'band_space_id' => $bandSpace->id,
            // The account's email is never disclosed to whoever typed the username (#1119).
            'invited_username' => 'guitarist42',
            'status' => 'pending',
            'creation_datetime' => $invitation->creationDatetime->format(\DateTimeInterface::ATOM),
            'expiration_datetime' => $invitation->expirationDatetime->format(\DateTimeInterface::ATOM),
        ]);
        $this->assertTrue($invitation->invitedByUsername);

        $activities = self::getContainer()->get(BandSpaceActivityRepository::class)
            ->findForResource($bandSpace, BandSpaceModule::Settings, $invitation->id);
        $this->assertSame(['invited_username' => 'guitarist42'], $activities[0]->payload);
    }

    public function test_invite_by_username_not_found(): void
    {
        $admin = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $admin, 'role' => Role::Admin])->create();

        $this->client->loginUser($admin);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/invitations',
            ['identifier' => 'nonexistent_user'],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/music_all_c2d3e4f5-6a7b-8c9d-0e1f-2a3b4c5d6e7f',
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'identifier',
                    'message' => 'Aucun utilisateur trouvé avec ce nom d\'utilisateur',
                    'code' => 'music_all_c2d3e4f5-6a7b-8c9d-0e1f-2a3b4c5d6e7f',
                ],
            ],
            'detail' => 'identifier: Aucun utilisateur trouvé avec ce nom d\'utilisateur',
            'description' => 'identifier: Aucun utilisateur trouvé avec ce nom d\'utilisateur',
            'type' => '/validation_errors/music_all_c2d3e4f5-6a7b-8c9d-0e1f-2a3b4c5d6e7f',
            'title' => 'An error occurred',
        ]);
    }

    /**
     * Blocked either way reads exactly like an unknown username, so the inviter cannot learn about
     * the block from the answer (#1117).
     */
    #[DataProvider('blockDirections')]
    public function test_invite_by_username_blocked_either_way_reads_as_not_found(bool $inviterPlacedTheBlock): void
    {
        $admin = UserFactory::new()->asBaseUser()->create();
        $invitee = UserFactory::new()->create(['username' => 'blocked_drummer', 'email' => 'blocked.drummer@example.com']);
        UserBlockFactory::new()->create($inviterPlacedTheBlock
            ? ['blocker' => $admin, 'blocked' => $invitee]
            : ['blocker' => $invitee, 'blocked' => $admin]);
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $admin, 'role' => Role::Admin])->create();

        $this->client->loginUser($admin);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/invitations',
            ['identifier' => 'blocked_drummer'],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/music_all_c2d3e4f5-6a7b-8c9d-0e1f-2a3b4c5d6e7f',
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'identifier',
                    'message' => 'Aucun utilisateur trouvé avec ce nom d\'utilisateur',
                    'code' => 'music_all_c2d3e4f5-6a7b-8c9d-0e1f-2a3b4c5d6e7f',
                ],
            ],
            'detail' => 'identifier: Aucun utilisateur trouvé avec ce nom d\'utilisateur',
            'description' => 'identifier: Aucun utilisateur trouvé avec ce nom d\'utilisateur',
            'type' => '/validation_errors/music_all_c2d3e4f5-6a7b-8c9d-0e1f-2a3b4c5d6e7f',
            'title' => 'An error occurred',
        ]);
    }

    /** @return iterable<string, array{bool}> */
    public static function blockDirections(): iterable
    {
        yield 'the inviter blocked them' => [true];
        yield 'they blocked the inviter' => [false];
    }

    public function test_invite_by_username_already_member(): void
    {
        $admin = UserFactory::new()->asBaseUser()->create();
        $member = UserFactory::new()->create(['username' => 'member', 'email' => 'member@example.com']);
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $admin, 'role' => Role::Admin])->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $member, 'role' => Role::User])->create();

        $this->client->loginUser($admin);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/invitations',
            ['identifier' => 'member'],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/409',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Cet utilisateur est déjà membre de ce Band Space',
            'status' => 409,
            'type' => '/errors/409',
            'description' => 'Cet utilisateur est déjà membre de ce Band Space',
        ]);
    }

    public function test_cannot_invite_existing_member_by_email(): void
    {
        $admin = UserFactory::new()->asBaseUser()->create();
        $member = UserFactory::new()->create(['username' => 'member', 'email' => 'member@example.com']);
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $admin, 'role' => Role::Admin])->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $member, 'role' => Role::User])->create();

        $this->client->loginUser($admin);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/invitations',
            ['identifier' => 'member@example.com'],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/409',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Cet utilisateur est déjà membre de ce Band Space',
            'status' => 409,
            'type' => '/errors/409',
            'description' => 'Cet utilisateur est déjà membre de ce Band Space',
        ]);
    }

    public function test_cannot_invite_duplicate_pending(): void
    {
        $admin = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $admin, 'role' => Role::Admin])->create();

        BandSpaceInvitationFactory::new([
            'bandSpace' => $bandSpace,
            'invitedBy' => $admin,
            'email' => 'invited@example.com',
            'expirationDatetime' => (new \DateTime())->modify('+7 days'),
        ])->create();

        $this->client->loginUser($admin);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/invitations',
            ['identifier' => 'invited@example.com'],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/409',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Une invitation est déjà en attente pour cet utilisateur',
            'status' => 409,
            'type' => '/errors/409',
            'description' => 'Une invitation est déjà en attente pour cet utilisateur',
        ]);
    }

    public function test_non_admin_cannot_invite(): void
    {
        $admin = UserFactory::new()->asBaseUser()->create();
        $member = UserFactory::new()->create(['username' => 'member', 'email' => 'member@example.com']);
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $admin, 'role' => Role::Admin])->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $member, 'role' => Role::User])->create();

        $this->client->loginUser($member);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/invitations',
            ['identifier' => 'newuser@example.com'],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/403',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Tu dois être administrateur pour effectuer cette action',
            'status' => 403,
            'type' => '/errors/403',
            'description' => 'Tu dois être administrateur pour effectuer cette action',
        ]);
    }

    public function test_empty_identifier_returns_validation_error(): void
    {
        $admin = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $admin, 'role' => Role::Admin])->create();

        $this->client->loginUser($admin);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/invitations',
            ['identifier' => ''],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/c1051bb4-d103-4f74-8988-acbcafc7fdc3',
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'identifier',
                    'message' => 'Indique une adresse email ou un nom d\'utilisateur',
                    'code' => 'c1051bb4-d103-4f74-8988-acbcafc7fdc3',
                ],
            ],
            'detail' => 'identifier: Indique une adresse email ou un nom d\'utilisateur',
            'description' => 'identifier: Indique une adresse email ou un nom d\'utilisateur',
            'type' => '/validation_errors/c1051bb4-d103-4f74-8988-acbcafc7fdc3',
            'title' => 'An error occurred',
        ]);
    }

    public function test_admin_cannot_invite_self_by_email(): void
    {
        $admin = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $admin, 'role' => Role::Admin])->create();

        $this->client->loginUser($admin);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/invitations',
            ['identifier' => $admin->email],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/409',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Cet utilisateur est déjà membre de ce Band Space',
            'status' => 409,
            'type' => '/errors/409',
            'description' => 'Cet utilisateur est déjà membre de ce Band Space',
        ]);
    }

    public function test_admin_cannot_invite_self_by_username(): void
    {
        $admin = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $admin, 'role' => Role::Admin])->create();

        $this->client->loginUser($admin);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/invitations',
            ['identifier' => $admin->username],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/409',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Cet utilisateur est déjà membre de ce Band Space',
            'status' => 409,
            'type' => '/errors/409',
            'description' => 'Cet utilisateur est déjà membre de ce Band Space',
        ]);
    }

    public function test_invalid_email_returns_error(): void
    {
        $admin = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $admin, 'role' => Role::Admin])->create();

        $this->client->loginUser($admin);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/invitations',
            ['identifier' => 'not-a-valid@'],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/music_all_b1c2d3e4-5f6a-7b8c-9d0e-1f2a3b4c5d6e',
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'identifier',
                    'message' => 'L\'adresse email n\'est pas valide',
                    'code' => 'music_all_b1c2d3e4-5f6a-7b8c-9d0e-1f2a3b4c5d6e',
                ],
            ],
            'detail' => 'identifier: L\'adresse email n\'est pas valide',
            'description' => 'identifier: L\'adresse email n\'est pas valide',
            'type' => '/validation_errors/music_all_b1c2d3e4-5f6a-7b8c-9d0e-1f2a3b4c5d6e',
            'title' => 'An error occurred',
        ]);
    }

    public function test_inviting_an_existing_user_creates_a_notification(): void
    {
        $admin = UserFactory::new()->asBaseUser()->create();
        $invitee = UserFactory::new()->create(['username' => 'invitee', 'email' => 'invitee@example.com']);
        $bandSpace = BandSpaceFactory::new(['name' => 'The Rockers'])->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $admin, 'role' => Role::Admin])->create();

        $this->client->loginUser($admin);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/invitations',
            ['identifier' => 'invitee@example.com'],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $invitation = self::getContainer()->get(BandSpaceInvitationRepository::class)
            ->findPendingByEmailAndBandSpace('invitee@example.com', $bandSpace);
        $this->assertNotNull($invitation);

        $notifications = self::getContainer()->get(NotificationRepository::class)->findForRecipient($invitee, 10, 0);
        $this->assertCount(1, $notifications);
        $this->assertSame(NotificationType::BandSpaceInvitation, $notifications[0]->type);
        $this->assertSame([
            'band_space_id' => (string) $bandSpace->id,
            'band_space_name' => 'The Rockers',
            'invitation_token' => $invitation->token,
            'invited_by_username' => $admin->username,
        ], $notifications[0]->payload);

        // Actor exclusion: the inviting admin is never notified of their own invite.
        $this->assertCount(0, self::getContainer()->get(NotificationRepository::class)->findForRecipient($admin, 10, 0));
    }

    public function test_inviting_a_new_email_creates_no_notification(): void
    {
        $admin = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new(['name' => 'The Rockers'])->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $admin, 'role' => Role::Admin])->create();

        $this->client->loginUser($admin);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/invitations',
            ['identifier' => 'brand-new@example.com'],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertSame(0, self::getContainer()->get(NotificationRepository::class)->count([]));
    }

    public function test_an_invitation_without_an_account_from_an_english_inviter_gets_the_english_template(): void
    {
        $admin = UserFactory::new()->asBaseUser()->create(['username' => 'jimmy', 'locale' => 'en']);
        $bandSpace = BandSpaceFactory::new(['name' => 'The Rockers'])->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $admin, 'role' => Role::Admin])->create();

        $this->client->loginUser($admin);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/invitations',
            ['identifier' => 'newuser@example.com'],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $invitation = self::getContainer()->get(BandSpaceInvitationRepository::class)
            ->findPendingByEmailAndBandSpace('newuser@example.com', $bandSpace);
        $this->assertNotNull($invitation);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/BandSpaceInvitation',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/invitations/' . $invitation->id,
            '@type' => 'BandSpaceInvitation',
            'id' => $invitation->id,
            'band_space_id' => $bandSpace->id,
            'email' => 'newuser@example.com',
            'status' => 'pending',
            'creation_datetime' => $invitation->creationDatetime->format(\DateTimeInterface::ATOM),
            'expiration_datetime' => $invitation->expirationDatetime->format(\DateTimeInterface::ATOM),
        ]);

        $this->assertEmailCount(1);
        $email = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $email);
        $this->assertSame("You've been invited to join The Rockers 🎸", $email->getSubject());
        $this->assertStringContainsString('jimmy has invited you to join The Rockers on MusicAll', (string) $email->getTextBody());
        $this->assertStringContainsString('(http://musicall.test/register?invitation_token=' . $invitation->token . ')', (string) $email->getTextBody());
        $this->assertEmailAddressContains($email, 'To', 'newuser@example.com');
    }

    public function test_an_invitation_without_an_account_uses_the_request_locale_not_the_inviter_one(): void
    {
        // A French page sends `X-Locale: fr`, so the request resolves to `fr` while the inviter's own locale says `en`.
        $admin = UserFactory::new()->asBaseUser()->create(['username' => 'jimmy', 'locale' => 'en']);
        $bandSpace = BandSpaceFactory::new(['name' => 'The Rockers'])->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $admin, 'role' => Role::Admin])->create();
        $newUserEmail = $this->createMock(BandSpaceInvitationNewUserEmail::class);
        $newUserEmail->expects($this->once())->method('send')
            ->with('newuser@example.com', 'jimmy', 'The Rockers', $this->anything(), 'fr');
        self::getContainer()->set(BandSpaceInvitationNewUserEmail::class, $newUserEmail);

        $this->client->loginUser($admin);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/invitations',
            ['identifier' => 'newuser@example.com'],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json', 'HTTP_X_LOCALE' => 'fr']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $invitation = self::getContainer()->get(BandSpaceInvitationRepository::class)
            ->findPendingByEmailAndBandSpace('newuser@example.com', $bandSpace);
        $this->assertNotNull($invitation);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/BandSpaceInvitation',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/invitations/' . $invitation->id,
            '@type' => 'BandSpaceInvitation',
            'id' => $invitation->id,
            'band_space_id' => $bandSpace->id,
            'email' => 'newuser@example.com',
            'status' => 'pending',
            'creation_datetime' => $invitation->creationDatetime->format(\DateTimeInterface::ATOM),
            'expiration_datetime' => $invitation->expirationDatetime->format(\DateTimeInterface::ATOM),
        ]);
    }

    public function test_an_invitation_to_an_existing_user_uses_the_invitee_locale(): void
    {
        $admin = UserFactory::new()->asBaseUser()->create(['username' => 'jimmy', 'locale' => 'fr']);
        UserFactory::new()->create(['username' => 'existing', 'email' => 'existing@example.com', 'locale' => 'en']);
        $bandSpace = BandSpaceFactory::new(['name' => 'The Rockers'])->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $admin, 'role' => Role::Admin])->create();
        $existingUserEmail = $this->createMock(BandSpaceInvitationExistingUserEmail::class);
        $existingUserEmail->expects($this->once())->method('send')
            ->with('existing@example.com', 'existing', 'jimmy', 'The Rockers', $this->anything(), 'en');
        self::getContainer()->set(BandSpaceInvitationExistingUserEmail::class, $existingUserEmail);

        $this->client->loginUser($admin);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/invitations',
            ['identifier' => 'existing@example.com'],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $invitation = self::getContainer()->get(BandSpaceInvitationRepository::class)
            ->findPendingByEmailAndBandSpace('existing@example.com', $bandSpace);
        $this->assertNotNull($invitation);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/BandSpaceInvitation',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/invitations/' . $invitation->id,
            '@type' => 'BandSpaceInvitation',
            'id' => $invitation->id,
            'band_space_id' => $bandSpace->id,
            'email' => 'existing@example.com',
            'status' => 'pending',
            'creation_datetime' => $invitation->creationDatetime->format(\DateTimeInterface::ATOM),
            'expiration_datetime' => $invitation->expirationDatetime->format(\DateTimeInterface::ATOM),
        ]);
    }

    public function test_notification_failure_does_not_break_the_invitation(): void
    {
        $admin = UserFactory::new()->asBaseUser()->create();
        UserFactory::new()->create(['username' => 'invitee', 'email' => 'invitee@example.com']);
        $bandSpace = BandSpaceFactory::new(['name' => 'The Rockers'])->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $admin, 'role' => Role::Admin])->create();

        // A notification failure must never roll back or 500 the invite (epic #689 contract item 1).
        self::getContainer()->set(NotificationCreator::class, $this->throwingNotificationCreator());

        $this->client->loginUser($admin);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/invitations',
            ['identifier' => 'invitee@example.com'],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertNotNull(
            self::getContainer()->get(BandSpaceInvitationRepository::class)
                ->findPendingByEmailAndBandSpace('invitee@example.com', $bandSpace)
        );
    }

    private function throwingNotificationCreator(): NotificationCreator
    {
        return new readonly class extends NotificationCreator {
            public function __construct()
            {
            }

            public function create(User $recipient, NotificationType $type, array $payload): void
            {
                throw new \RuntimeException('Notification creation failed');
            }

            public function createForRecipients(iterable $recipients, NotificationType $type, array $payload): void
            {
                throw new \RuntimeException('Notification creation failed');
            }
        };
    }
}
