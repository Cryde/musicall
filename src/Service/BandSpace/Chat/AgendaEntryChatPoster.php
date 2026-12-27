<?php declare(strict_types=1);

namespace App\Service\BandSpace\Chat;

use App\Entity\BandSpace\AgendaEntry;
use App\Entity\Message\Message;
use App\Entity\Message\MessageAttachment;
use App\Entity\Message\MessageThread;
use App\Entity\User;
use App\Enum\BandSpace\BandSpaceSearchResultType;
use App\Repository\Message\MessageThreadRepository;
use App\Service\BandSpace\AgendaDateRules;
use App\Service\Procedure\Message\MessageSenderProcedure;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * « Envoyer dans la discussion » on a new agenda entry (#1548): its card, from its creator, with no text.
 */
readonly class AgendaEntryChatPoster
{
    public function __construct(
        private MessageThreadRepository $messageThreadRepository,
        private MessageSenderProcedure $messageSenderProcedure,
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger,
        private AgendaDateRules $dateRules,
    ) {
    }

    /**
     * Best effort, like a listener: the entry is committed already, and a failed post must not report it
     * as failed. No chat push, the entry's own push is the members' notice.
     */
    public function post(AgendaEntry $entry, User $creator): void
    {
        try {
            $channel = $this->messageThreadRepository->findGeneralChannelForBandSpace($entry->bandSpace);
            if (!$channel instanceof MessageThread) {
                $this->logger->error('A Band Space has no general channel, the agenda entry was not posted to it', [
                    'band_space_id' => (string) $entry->bandSpace->id,
                    'agenda_entry_id' => (string) $entry->id,
                ]);

                return;
            }

            $this->messageSenderProcedure->processByThread(
                $channel,
                $creator,
                '',
                // In the message's own flush, so a member refetching on the live signal never reads an empty message.
                function (Message $message) use ($entry): void {
                    $this->entityManager->persist(new MessageAttachment(
                        $message,
                        BandSpaceSearchResultType::Agenda,
                        (string) $entry->id,
                        $entry->title,
                        $this->firstOccurrenceDateOf($entry),
                    ));
                },
                pushesRecipients: false,
            );
        } catch (\Throwable $e) {
            $this->logger->error('Could not post a new agenda entry to the chat', [
                'agenda_entry_id' => (string) $entry->id,
                'exception' => $e,
            ]);
        }
    }

    /** A series' card names its first date, as the chat picker would; a one-off's date is read live. */
    private function firstOccurrenceDateOf(AgendaEntry $entry): ?DateTimeImmutable
    {
        return $entry->recurrenceFrequency !== null
            ? new DateTimeImmutable($this->dateRules->occurrenceDateOf($entry->eventDatetime))
            : null;
    }
}
