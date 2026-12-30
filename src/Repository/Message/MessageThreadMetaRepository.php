<?php declare(strict_types=1);

namespace App\Repository\Message;

use App\Entity\BandSpace\BandSpace;
use App\Entity\BandSpace\BandSpaceMembership;
use App\Entity\Message\MessageThread;
use App\Entity\Message\MessageThreadMeta;
use App\Entity\User;
use App\Enum\BandSpace\MembershipStatus;
use App\Repository\User\Relation\UserBlockCondition;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Clock\ClockInterface;

/**
 * @extends ServiceEntityRepository<MessageThreadMeta>
 */
class MessageThreadMetaRepository extends ServiceEntityRepository
{
    public function __construct(
        ManagerRegistry $registry,
        private readonly UserBlockCondition $blocks,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct($registry, MessageThreadMeta::class);
    }

    /**
     * Every read-state row for one thread, keyed by the id of the user it belongs to.
     *
     * One query instead of the `findOneBy` per participant the send path used to run (#957). Invisible
     * at two participants and linear in channel size, which is the point: a Band Space channel is the
     * caller this exists for.
     *
     * Deliberately unfiltered on `isDeleted`, unlike findByUserAndNotDeleted() below. That flag is a
     * user hiding the thread from their own inbox, not a row to be replaced: hiding it from the send
     * path would mean finding no row, inserting a second one, and hitting `UNIQUE (thread_id, user_id)`.
     * Reuse leaves the row hidden, which is the conservative answer rather than the obviously right
     * one, and academic either way since nothing in the application sets the flag today.
     *
     * @return array<string, MessageThreadMeta>
     */
    public function findByThreadIndexedByUserId(MessageThread $thread): array
    {
        $metas = $this->createQueryBuilder('message_thread_meta')
            ->where('message_thread_meta.thread = :thread')
            ->setParameter('thread', $thread)
            ->getQuery()
            ->getResult();

        $indexed = [];
        foreach ($metas as $meta) {
            $indexed[(string) $meta->user->id] = $meta;
        }

        return $indexed;
    }

    /**
     * Moves this member's read position in the space's channels to now, creating the row if they have
     * none.
     *
     * Two callers, one rule: your read position starts when you join, and starts again when you
     * rejoin. Opening the tab uses it to clear the badge, and the invitation paths use it because a
     * rejoining member reuses their old membership row, and its creation date is their *first* join,
     * which the unread count floors at.
     *
     * It has to insert, not just update, and that is the whole reason this is raw SQL: DQL has no
     * INSERT, and a member whose first stint saw no messages at all never got a row, so an update
     * would silently do nothing for exactly the person who needs it most. `ON DUPLICATE KEY UPDATE`
     * against `UNIQUE (thread_id, user_id)` also makes this safe against a send creating the same row
     * concurrently, which a bare insert outside the thread lock would not be.
     *
     * UUID() is MariaDB's version 1 where the application mints version 7. Nothing reads the version,
     * and the same trade was already made for the channel backfill in #959.
     */
    public function markChannelsReadForUser(BandSpace $bandSpace, User $user): void
    {
        $this->getEntityManager()->getConnection()->executeStatement(
            <<<'SQL'
                INSERT INTO message_thread_meta
                    (id, thread_id, user_id, creation_datetime, is_deleted, pending_notification_sent, last_read_datetime)
                SELECT UUID(), thread.id, :user, :now, 0, 0, :now
                FROM message_thread thread
                WHERE thread.band_space_id = :band_space
                ON DUPLICATE KEY UPDATE last_read_datetime = :now
                SQL,
            [
                'user' => (string) $user->id,
                'band_space' => (string) $bandSpace->id,
                'now' => $this->clock->now()->format('Y-m-d H:i:s'),
            ],
        );
    }

    /**
     * Lets the next message email this user again, after the one that set the flag failed to send
     * (#1151), in the request or after its last retry in the worker (#1156), hence ids: the worker
     * has no entity. The flag is set inside the send transaction, before the email is attempted, so a
     * failed email would otherwise leave this thread silent until the recipient reads it.
     *
     * DQL rather than loading the row: it runs after the send's transaction has ended, and an update
     * by key avoids hydrating the meta again just to flip one column. Like any DQL update it skips
     * the identity map, so a meta already loaded in this request still reads `true`; nothing flushes
     * one afterwards.
     *
     * Unconditional, and so racy in one known way: if the recipient reads the thread and a newer
     * message sets the flag again while this email was failing, this clears the newer flag and the
     * next message emails once more within the streak. One extra email, never a lost one.
     */
    public function releasePendingNotification(string $threadId, string $userId): void
    {
        $this->getEntityManager()
            ->createQuery('UPDATE App\Entity\Message\MessageThreadMeta meta SET meta.pendingNotificationSent = false WHERE meta.thread = :thread AND meta.user = :user')
            ->setParameter('thread', $threadId)
            ->setParameter('user', $userId)
            ->execute();
    }

    /**
     * Where each active member of a channel has read up to, for the « Vu par » line (#977).
     *
     * One query for a whole page, not one per message: a read position belongs to a member rather
     * than to a message, so the builder compares these few rows against each message itself. Bounded
     * to $notBefore, the oldest message on the page, since an older position has read none of it.
     *
     * The membership join is what keeps a former member out of « Vu par »: their read-state row
     * survives a leave or a kick (#948 concern 3), like MessageRepository's unread counts allow for.
     * A direct message thread matches no membership and comes back empty.
     *
     * @return list<array{userId: string, username: string, lastReadDatetime: \DateTimeImmutable}>
     */
    public function findReadPositionsForChannel(MessageThread $channel, \DateTimeInterface $notBefore): array
    {
        /** @var list<array{userId: mixed, username: string, lastReadDatetime: \DateTimeImmutable}> $rows */
        $rows = $this->createQueryBuilder('message_thread_meta')
            ->select(
                'reader.id AS userId',
                'reader.username AS username',
                'message_thread_meta.lastReadDatetime AS lastReadDatetime',
            )
            ->join('message_thread_meta.thread', 'thread')
            // Projected, never hydrated: a `User` drags its three profile tables along (#730), and a
            // roster of them on every page of the chat is the cost this whole read path avoids.
            ->join('message_thread_meta.user', 'reader')
            ->join(
                BandSpaceMembership::class,
                'membership',
                Join::WITH,
                'membership.bandSpace = thread.bandSpace AND membership.user = message_thread_meta.user'
                . ' AND membership.status = :active'
            )
            ->where('message_thread_meta.thread = :thread')
            ->andWhere('message_thread_meta.lastReadDatetime >= :not_before')
            // Deterministic, so two identical requests name the readers in the same order.
            ->orderBy('reader.username', 'ASC')
            ->setParameter('thread', $channel)
            ->setParameter('active', MembershipStatus::Active)
            ->setParameter('not_before', $notBefore)
            ->getQuery()
            ->getArrayResult();

        return array_map(
            static fn (array $row): array => [
                'userId' => (string) $row['userId'],
                'username' => $row['username'],
                'lastReadDatetime' => $row['lastReadDatetime'],
            ],
            $rows,
        );
    }

    /**
     * Scoped to the owner, so there is no way to load somebody else's row through this method.
     */
    public function findOneByIdAndUser(string $id, User $user): ?MessageThreadMeta
    {
        return $this->findOneBy(['id' => $id, 'user' => $user]);
    }

    public function findByUserAndNotDeleted(User $user): mixed
    {
        return $this->createQueryBuilder('message_thread_meta')
            ->select('message_thread_meta, thread, band_space, last_message, author, author_profile, author_picture, message_participants, participant, participant_profile, participant_picture')
            ->addSelect('author_musician_profile, author_preference, participant_musician_profile, participant_preference')
            ->join('message_thread_meta.thread', 'thread')
            // Left, because a Band Space channel has no participant rows at all: its members are
            // derived from the space (#959). These two joins being inner is what kept channels out of
            // this listing even before the filter below existed.
            ->leftJoin('thread.messageParticipants', 'message_participants')
            ->leftJoin('message_participants.participant', 'participant')
            // Both profiles because the inbox names the other participant and the last author (#1118).
            ->leftJoin('participant.profile', 'participant_profile')
            ->leftJoin('participant.profilePicture', 'participant_picture')
            ->leftJoin('thread.bandSpace', 'band_space')
            // Still inner, deliberately: a conversation with nothing said in it has nothing to show
            // and nothing to sort by, so an empty channel stays out until somebody writes in it.
            ->join('thread.lastMessage', 'last_message')
            ->join('last_message.author', 'author')
            ->join('author.profile', 'author_profile')
            ->leftJoin('author.profilePicture', 'author_picture')
            // The two that User cannot lazy load: without them, two queries for each person of the inbox (#1678).
            // Delete these four when #730 does.
            ->leftJoin('author.musicianProfile', 'author_musician_profile')
            ->leftJoin('author.notificationPreference', 'author_preference')
            ->leftJoin('participant.musicianProfile', 'participant_musician_profile')
            ->leftJoin('participant.notificationPreference', 'participant_preference')
            // A channel only belongs to somebody still in the band. The read-state row survives a
            // leave or a kick (#948 concerns 1 and 3), so without this a former member keeps the
            // channel in their inbox, unread count and last message preview included.
            ->leftJoin(
                BandSpaceMembership::class,
                'membership',
                Join::WITH,
                'membership.bandSpace = thread.bandSpace AND membership.user = :user AND membership.status = :active'
            )
            ->where('message_thread_meta.user = :user')
            ->andWhere('message_thread_meta.isDeleted = 0')
            ->andWhere('thread.bandSpace IS NULL OR membership.id IS NOT NULL')
            // A conversation with somebody this user blocked is hidden, not deleted: unblocking
            // brings it back, and a report can still point at it (#1117).
            ->andWhere($this->blocks->threadNotHiddenBy('thread', 'user'))
            ->orderBy('last_message.creationDatetime', 'DESC')
            // The tiebreak, and it has to be something every conversation has: `participant.username`
            // alone is null for a channel, which leaves the database to order those rows however it
            // likes and makes the listing unstable between requests.
            ->addOrderBy('thread.id', 'ASC')
            ->addOrderBy('participant.username', 'ASC')
            ->setParameter('user', $user)
            ->setParameter('active', MembershipStatus::Active)
            ->getQuery()
            ->getResult();
    }
}
