<?php declare(strict_types=1);

namespace App\Service\Notification;

use App\Entity\Notification\Notification;
use App\Entity\User;
use App\Enum\Notification\NotificationType;
use App\Mercure\MercureTopic;
use App\Service\Notification\Push\PushContent;
use App\Service\Notification\Push\PushContentBuilder;
use App\Service\Notification\Push\PushQueue;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;

/**
 * Persists notifications. Producers (event listeners) build the recipient
 * list and call this; the contract (see epic #689) is that creation is a
 * best-effort side-effect dispatched after the triggering action commits.
 */
readonly class NotificationCreator
{
    /**
     * A tag, not the notification. The browser calls the count endpoint it already calls, so there is
     * no second payload shape to keep in step with the API, no ordering to guarantee, and nothing
     * arriving over SSE that ends up rendered. See decision 4 of epic #948.
     */
    private const string SIGNAL = '{"type":"notification"}';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private HubInterface $hub,
        #[Target('realtime')]
        private LoggerInterface $logger,
        private PushContentBuilder $pushContentBuilder,
        private PushQueue $pushQueue,
        private MercureTopic $mercureTopic,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Persists a single notification and flushes immediately. Like
     * {@see createForRecipients()}, this is a best-effort side-effect and must
     * be called only after the triggering action's transaction has committed
     * (epic #689 contract): it flushes the EntityManager, so calling it from a
     * preFlush/onFlush listener would be unsafe. The caller excludes the actor.
     *
     * @param array<string, mixed> $payload
     */
    public function create(User $recipient, NotificationType $type, array $payload): void
    {
        $this->entityManager->persist($this->build($recipient, $type, $payload));
        $this->entityManager->flush();

        $this->signal([$recipient->id]);
        $this->push([$recipient], $type, $payload);
    }

    /**
     * Gives an existing notification a new payload and brings it back to the top of its recipient's feed,
     * signalled like a new one: for a type that groups repeated events in one row instead of stacking a
     * row each (#1081). Same best-effort contract as {@see create()}.
     *
     * @param array<string, mixed> $payload
     */
    public function resurface(Notification $notification, array $payload): void
    {
        $notification->payload = $payload;
        $notification->creationDatetime = $this->clock->now();
        $this->entityManager->flush();

        $recipient = $notification->recipient;
        $this->signal([$recipient->id]);
        $this->push([$recipient], $notification->type, $payload);
    }

    /**
     * One notification per distinct recipient, single flush. Skips nulls and
     * de-duplicates by user id (callers are responsible for excluding the actor).
     *
     * @param iterable<User|null> $recipients
     * @param array<string, mixed> $payload
     */
    public function createForRecipients(iterable $recipients, NotificationType $type, array $payload): void
    {
        $seen = [];
        $uniqueRecipients = [];
        foreach ($recipients as $recipient) {
            if (!$recipient instanceof User) {
                continue;
            }
            $recipientId = $recipient->id;
            if ($recipientId === '' || isset($seen[$recipientId])) {
                continue;
            }
            // Keyed to de-duplicate, valued so array_values() below returns a list<string> without
            // anything having to assert that array keys are still strings.
            $seen[$recipientId] = $recipientId;
            $uniqueRecipients[] = $recipient;
            $this->entityManager->persist($this->build($recipient, $type, $payload));
        }

        if ($seen === []) {
            return;
        }

        $this->entityManager->flush();

        // The de-duplicated set, so a recipient named twice is still signalled once.
        $this->signal(array_values($seen));
        $this->push($uniqueRecipients, $type, $payload);
    }

    /**
     * The same notification on the recipients' phones (#1110), for a closed or backgrounded app: an
     * open one already heard the signal above. Queued, so FCM never slows the request.
     *
     * @param list<User>           $recipients
     * @param array<string, mixed> $payload
     */
    private function push(array $recipients, NotificationType $type, array $payload): void
    {
        $category = $type->pushCategory();
        if ($category === null) {
            return;
        }

        $this->pushQueue->queue(
            $recipients,
            fn (string $locale): PushContent => $this->pushContentBuilder->forNotification($type, $payload, $locale),
            $category,
        );
    }

    /**
     * Tells the recipients that something changed, after their notifications are already persisted.
     *
     * **One update carrying every topic, not one publish per recipient.** A publish is a blocking
     * HTTP round trip, so per-recipient fan-out would multiply any hub slowness by the size of the
     * recipient list, and some lists are unbounded: a forum reply notifies every participant of the
     * topic. The hub delivers a private update to a subscriber when one of its topics is both asked
     * for and authorized by their token, so N topics reach N recipients and nobody else, and the
     * frame carries only the id and the data, so a recipient never learns who else was on the list.
     * Verified against the hub rather than assumed.
     *
     * **Private**, which is the whole of the authorization: the hub consults a subscriber's topic
     * selectors only for private updates, so a public one here would hand every connected browser
     * every user's signal.
     *
     * **Never throws.** The notifications exist and are flushed by the time this runs, so an
     * unreachable hub costs the live update and nothing else; the browser's fallback poll picks it
     * up within a few minutes, or on its next tab focus. Creation must not fail for a side channel,
     * which is the same line the epic #689 listener contract holds.
     *
     * @param list<string> $recipientIds
     */
    private function signal(array $recipientIds): void
    {
        $topics = array_map($this->mercureTopic->userNotifications(...), $recipientIds);

        try {
            $this->hub->publish(new Update($topics, self::SIGNAL, private: true));
        } catch (\Throwable $throwable) {
            $this->logger->error('Could not publish a notification signal, the bell will fall back to polling', [
                'exception' => $throwable,
                'recipient_ids' => $recipientIds,
            ]);
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function build(User $recipient, NotificationType $type, array $payload): Notification
    {
        $notification = new Notification();
        $notification->recipient = $recipient;
        $notification->type = $type;
        $notification->payload = $payload;

        return $notification;
    }
}
