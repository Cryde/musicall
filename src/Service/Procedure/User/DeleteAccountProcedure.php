<?php

declare(strict_types=1);

namespace App\Service\Procedure\User;

use App\Entity\User;
use App\Event\BandSpaceMemberRoleChangedEvent;
use App\Repository\BandSpace\BandSpaceMembershipRepository;
use App\Repository\Message\MessageFileRepository;
use App\Repository\Profile\ProfilePostCommentLikeRepository;
use App\Repository\Profile\ProfilePostLikeRepository;
use App\Repository\Profile\ProfilePostRepository;
use App\Repository\Service\ServiceRepository;
use App\Repository\User\DeviceTokenRepository;
use App\Repository\User\Relation\UserBlockRepository;
use App\Repository\User\UserDailyActivityRepository;
use App\Service\File\StoredFileRemover;
use App\Service\OAuth\Apple\AppleTokenRevoker;
use App\Service\BandSpace\Chat\ChatPollVoteRevoker;
use App\Service\Procedure\BandSpace\WithdrawUserFromBandSpacesProcedure;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

readonly class DeleteAccountProcedure
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private Connection $connection,
        private WithdrawUserFromBandSpacesProcedure $withdrawUserFromBandSpacesProcedure,
        private BandSpaceMembershipRepository $bandSpaceMembershipRepository,
        private ChatPollVoteRevoker $chatPollVoteRevoker,
        private EventDispatcherInterface $eventDispatcher,
        private DeviceTokenRepository $deviceTokenRepository,
        private UserBlockRepository $userBlockRepository,
        private MessageFileRepository $messageFileRepository,
        private AppleTokenRevoker $appleTokenRevoker,
        private ProfilePostRepository $profilePostRepository,
        private ProfilePostLikeRepository $profilePostLikeRepository,
        private ProfilePostCommentLikeRepository $profilePostCommentLikeRepository,
        private UserDailyActivityRepository $userDailyActivityRepository,
        private ServiceRepository $serviceRepository,
        private StoredFileRemover $storedFileRemover,
        private ClockInterface $clock,
    ) {
    }

    public function process(User $user): void
    {
        // Read before the anonymization clears the social accounts that hold them.
        $appleRefreshTokens = $this->appleTokenRevoker->refreshTokensOf($user);
        // And these before the withdrawal ends them.
        $endedMemberships = $this->bandSpaceMembershipRepository->findActiveByUser($user);

        // One transaction, because not every step below waits for the flush: the band space
        // withdrawal deletes future planned finance entries with a bulk DQL query and the refresh
        // tokens go out through the connection, so both reach the database straight away. Without
        // this, a flush that failed would leave a member's finance rows deleted for good while the
        // account they belong to is still standing.
        [$promotions, $files] = $this->entityManager->wrapInTransaction(
            fn(): array => $this->anonymize($user),
        );
        // Only once committed: a deletion that fails leaves the account its files.
        $this->storedFileRemover->removeOrLog($files);

        // Best-effort notifications dispatched after the commit (epic #689 contract).
        foreach ($promotions as $promotion) {
            $this->eventDispatcher->dispatch($promotion);
        }
        foreach ($endedMemberships as $endedMembership) {
            $this->chatPollVoteRevoker->revokeForMember($endedMembership);
        }

        // Revoked only once the deletion is committed, and last, so a slow Apple delays nothing else (#1270).
        $this->appleTokenRevoker->revoke($appleRefreshTokens, $user->id);
    }

    /**
     * @return array{list<BandSpaceMemberRoleChangedEvent>, list<string>} the promotions to announce and the files to
     *                                                                    delete, once committed
     */
    private function anonymize(User $user): array
    {
        $oldUsername = $user->username;
        $uuid = $user->id;
        $files = [];

        // Anonymize user data
        $user->username = 'deleted_' . $uuid;
        $user->email = 'deleted_' . $uuid . '@deleted.local';
        $user->password = null;
        $user->roles = [];
        $user->token = null;
        $user->resetRequestDatetime = null;
        $user->confirmationDatetime = null;
        $user->lastLoginDatetime = null;
        $user->lastPlatform = null;
        $user->lastAppVersion = null;
        $user->usernameChangedDatetime = null;
        $user->deletionDatetime = $this->clock->now();

        // Unlink the profile picture
        $user->profilePicture = null;

        // Clear social accounts (orphanRemoval)
        $user->socialAccounts->clear();

        // Remove notification preference
        $user->notificationPreference = null;

        // Remove musician profile
        $user->musicianProfile = null;

        // Remove the services, teaching included
        foreach ($this->serviceRepository->findBy(['user' => $user]) as $service) {
            array_push($files, ...$this->storedFileRemover->pathsOf(...$service->rowsWithFiles()));
            $this->entityManager->remove($service);
        }

        // Anonymize user profile
        $profile = $user->profile;
        $profile->bio = null;
        $profile->displayName = null;
        $profile->location = null;
        $profile->latitude = null;
        $profile->longitude = null;
        $profile->isPublic = false;
        $profile->coverPicture = null;
        $profile->socialLinks->clear();

        // The images and voice notes sent in direct conversations go with the account (#1247): the
        // messages stay, and the other person's bubble reads « Image supprimée ».
        foreach ($this->messageFileRepository->findByUploader($user) as $messageFile) {
            array_push($files, ...$this->storedFileRemover->pathsOf($messageFile));
            $this->entityManager->remove($messageFile);
        }

        // The wall goes with the account (#1316).
        // Their posts' comments and likes follow in the database. Their likes elsewhere go too, on posts and on
        // comments (#1331), whose counts drop with them; their comments stay, signed « Utilisateur supprimé », as
        // on publications.
        foreach ($this->profilePostRepository->findByAuthor($user) as $post) {
            array_push($files, ...$this->storedFileRemover->pathsOf(...$post->images));
            $this->entityManager->remove($post);
        }
        $this->profilePostLikeRepository->deleteByUser($user);
        $this->profilePostCommentLikeRepository->deleteByUser($user);

        // Take the account out of its band spaces. Runs after the anonymization so the memberships it
        // closes and the notification it triggers carry the anonymized handle, not the old username.
        $promotions = $this->withdrawUserFromBandSpacesProcedure->process($user);

        // Delete refresh tokens (stored by username string, not FK)
        $this->connection->executeStatement(
            'DELETE FROM refresh_tokens WHERE username = :oldUsername',
            ['oldUsername' => $oldUsername]
        );

        // Stop pushing to the phones of an account that no longer exists
        $this->deviceTokenRepository->deleteForUser($user);
        $this->userBlockRepository->deleteForUser($user);
        // Kept by day and platform for statistics (#1370): an anonymized account keeps none of it.
        $this->userDailyActivityRepository->deleteForUser($user);

        // wrapInTransaction() flushes before it commits, so the caller gets one atomic unit.
        return [$promotions, $files];
    }
}
