<?php declare(strict_types=1);

namespace App\Repository\Message;

use Doctrine\ORM\Query\Expr\Join;
use Doctrine\ORM\NoResultException;
use Doctrine\ORM\NonUniqueResultException;
use App\Entity\BandSpace\BandSpace;
use App\Entity\Message\MessageThread;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<MessageThread>
 */
class MessageThreadRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MessageThread::class);
    }

    /**
     * @param mixed|User[] ...$participants
     *
     * @return int|mixed|string
     * @throws NoResultException
     * @throws NonUniqueResultException
     */
    public function findByParticipants(...$participants): mixed
    {
        return $this->createQueryBuilder('message_thread')
            ->join(
                'message_thread.messageParticipants', 'message_participants_with',
                Join::WITH, 'message_participants_with.participant IN (:participants)')
            ->leftJoin('message_thread.messageParticipants', 'message_participants_without',
                Join::WITH, 'message_participants_without.participant NOT IN (:participants)')
            ->where('message_participants_without.id IS NULL')
            ->groupBy('message_thread.id')
            ->having('count(message_participants_with) = :number_participant')
            ->setParameter('participants', $participants)
            ->setParameter('number_participant', count($participants))
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * One thread with its participants and the users behind them, in a single query.
     *
     * The participants are a collection and the user behind each one is a proxy, so reading anything
     * but an id off one costs a `SELECT FROM fos_user`, and `User` drags three `LEFT JOIN`s of its own
     * with it (#730). `NotDeletedThreadRecipientValidator` reads `isDeleted()` on every participant,
     * so a plain `find()` turned one send into one query per participant (#986).
     *
     * **`leftJoin`, not `innerJoin`**: a Band Space channel has no participant rows at all, its
     * members being derived from BandSpaceMembership (#959), so an inner join would report a channel
     * as not existing. No caller can tell today, since both paths end at the same 404 in
     * MessageThreadItemProvider, but this answers "which thread is this" and must not quietly answer
     * "no such thread" for the one kind of thread that has no participants by design.
     */
    public function findOneByIdWithParticipants(string $id): ?MessageThread
    {
        return $this->createQueryBuilder('thread')
            ->leftJoin('thread.messageParticipants', 'participant')
            ->addSelect('participant')
            ->leftJoin('participant.participant', 'participant_user')
            ->addSelect('participant_user')
            // The two that User cannot lazy load. Joining them here is not premature: without them
            // Doctrine issues one query per association per user, which is strictly worse than the
            // per-participant load this method exists to remove. Delete these two when #730 does.
            ->leftJoin('participant_user.musicianProfile', 'musician_profile')
            ->addSelect('musician_profile')
            ->leftJoin('participant_user.notificationPreference', 'notification_preference')
            ->addSelect('notification_preference')
            ->where('thread.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * The space's chat. Looked up by scope, never through findByParticipants(): that resolves a thread
     * by participant set equality, which is right for a direct message and meaningless for a channel,
     * whose members are derived and who therefore has no participant rows at all.
     */
    public function findChannelForBandSpace(BandSpace $bandSpace): ?MessageThread
    {
        return $this->findOneBy(['bandSpace' => $bandSpace]);
    }

    /** The space's « Général » channel, by name, which stays right once #1013 gives a space several channels. */
    public function findGeneralChannelForBandSpace(BandSpace $bandSpace): ?MessageThread
    {
        return $this->findOneBy(['bandSpace' => $bandSpace, 'name' => MessageThread::DEFAULT_CHANNEL_NAME]);
    }

    /**
     * Deletes a Band Space's channels and everything in them, for app:band-space:purge.
     *
     * The order is the whole method. Every foreign key in the message domain is RESTRICT, and
     * message_thread.last_message_id -> message.id -> message.thread_id -> message_thread.id is a
     * cycle, so the pointer has to be nulled before the messages can go and the messages before the
     * thread. Without this, the ON DELETE CASCADE from band_space cannot delete a channel that holds
     * a single message, and the purge fails on the whole space.
     *
     * A bulk delete, so no lifecycle event fires: anything a message ever gains that lives outside
     * the database, an attachment for instance, has to be removed by the caller. isDeleted on the
     * read-state rows is ignored on purpose, since this is a hard purge and not somebody tidying
     * their own inbox.
     */
    public function deleteByBandSpace(string $bandSpaceId): void
    {
        $entityManager = $this->getEntityManager();

        $statements = [
            'UPDATE App\Entity\Message\MessageThread thread SET thread.lastMessage = NULL WHERE thread.bandSpace = :band_space',
            'DELETE FROM App\Entity\Message\MessageThreadMeta meta WHERE meta.thread IN (SELECT owned.id FROM App\Entity\Message\MessageThread owned WHERE owned.bandSpace = :band_space)',
            // Before the messages, for the same reason the pointer above comes first: the mention rows
            // reference them with a RESTRICT foreign key, so a channel carrying one @-mention would
            // fail the whole purge with error 1451 (#964).
            'DELETE FROM App\Entity\Message\MessageMention mention WHERE mention.message IN (SELECT owned_message.id FROM App\Entity\Message\Message owned_message WHERE owned_message.thread IN (SELECT owned.id FROM App\Entity\Message\MessageThread owned WHERE owned.bandSpace = :band_space))',
            // The same trap one table further along (#968): a reaction references a message with a
            // RESTRICT foreign key too, so a channel holding a single thumbs up would fail the purge.
            'DELETE FROM App\Entity\Message\MessageReaction reaction WHERE reaction.message IN (SELECT owned_message.id FROM App\Entity\Message\Message owned_message WHERE owned_message.thread IN (SELECT owned.id FROM App\Entity\Message\MessageThread owned WHERE owned.bandSpace = :band_space))',
            // And the attachment rows, for exactly the same reason (#970).
            'DELETE FROM App\Entity\Message\MessageAttachment attachment WHERE attachment.message IN (SELECT owned_message.id FROM App\Entity\Message\Message owned_message WHERE owned_message.thread IN (SELECT owned.id FROM App\Entity\Message\MessageThread owned WHERE owned.bandSpace = :band_space))',
            // The polls too (#1644), votes and answers first since they reference each other the same way.
            'DELETE FROM App\Entity\Message\ChatPollVote vote WHERE vote.option IN (SELECT owned_option.id FROM App\Entity\Message\ChatPollOption owned_option JOIN owned_option.poll owned_poll JOIN owned_poll.message owned_message JOIN owned_message.thread owned WHERE owned.bandSpace = :band_space)',
            'DELETE FROM App\Entity\Message\ChatPollOption answer WHERE answer.poll IN (SELECT owned_poll.id FROM App\Entity\Message\ChatPoll owned_poll JOIN owned_poll.message owned_message JOIN owned_message.thread owned WHERE owned.bandSpace = :band_space)',
            'DELETE FROM App\Entity\Message\ChatPoll poll WHERE poll.message IN (SELECT owned_message.id FROM App\Entity\Message\Message owned_message JOIN owned_message.thread owned WHERE owned.bandSpace = :band_space)',
            'DELETE FROM App\Entity\Message\Message message WHERE message.thread IN (SELECT owned.id FROM App\Entity\Message\MessageThread owned WHERE owned.bandSpace = :band_space)',
            'DELETE FROM App\Entity\Message\MessageParticipant participant WHERE participant.thread IN (SELECT owned.id FROM App\Entity\Message\MessageThread owned WHERE owned.bandSpace = :band_space)',
            // The threads themselves go last, and by bandSpace rather than by a subquery over their own
            // table: a DQL DELETE on a table with no inheritance is emitted verbatim, so that subquery
            // would reach MariaDB as error 1093.
            'DELETE FROM App\Entity\Message\MessageThread thread WHERE thread.bandSpace = :band_space',
        ];

        foreach ($statements as $dql) {
            $entityManager->createQuery($dql)->setParameter('band_space', $bandSpaceId)->execute();
        }
    }
}
