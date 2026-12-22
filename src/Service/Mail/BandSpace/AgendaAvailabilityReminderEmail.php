<?php declare(strict_types=1);

namespace App\Service\Mail\BandSpace;

use App\Service\Mail\EmailFactory;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Translation\TranslatableMessage;

readonly class AgendaAvailabilityReminderEmail
{
    public function __construct(
        private MailerInterface $mailer,
        private EmailFactory $emailFactory,
    ) {
    }

    public function send(
        string $recipientEmail,
        string $username,
        string $actorUsername,
        string $bandSpaceName,
        string $entryTitle,
        string $occurrenceLabel,
        string $agendaUrl,
        string $locale,
    ): void {
        $this->mailer->send($this->emailFactory->create(
            recipient: new Address($recipientEmail, $username),
            locale: $locale,
            subject: new TranslatableMessage('agenda_availability_reminder.subject', ['actor_username' => $actorUsername], 'emails'),
            template: 'email/agenda_availability_reminder.html.twig',
            context: [
                'username' => $username,
                'actor_username' => $actorUsername,
                'band_space_name' => $bandSpaceName,
                'entry_title' => $entryTitle,
                'occurrence_label' => $occurrenceLabel,
                'agenda_url' => $agendaUrl,
            ],
            tag: 'band-space-agenda-reminder',
        ));
    }
}
