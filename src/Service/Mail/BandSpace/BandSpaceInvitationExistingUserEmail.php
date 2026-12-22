<?php declare(strict_types=1);

namespace App\Service\Mail\BandSpace;

use App\Entity\BandSpace\BandSpaceInvitation;
use App\Service\Mail\EmailFactory;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Translation\TranslatableMessage;

readonly class BandSpaceInvitationExistingUserEmail
{
    public function __construct(
        private MailerInterface $mailer,
        private EmailFactory $emailFactory,
    ) {
    }

    public function send(
        string $recipientEmail,
        string $username,
        string $inviterUsername,
        string $bandSpaceName,
        string $invitationUrl,
        string $locale,
    ): void {
        $this->mailer->send($this->emailFactory->create(
            recipient: new Address($recipientEmail, $username),
            locale: $locale,
            subject: new TranslatableMessage('band_space_invitation.subject', ['band_space_name' => $bandSpaceName], 'emails'),
            template: 'email/band_space_invitation_existing_user.html.twig',
            context: [
                'username' => $username,
                'inviter_username' => $inviterUsername,
                'band_space_name' => $bandSpaceName,
                'invitation_url' => $invitationUrl,
                'lifetime_days' => BandSpaceInvitation::LIFETIME_DAYS,
            ],
            tag: 'band-space-invitation-existing-user',
        ));
    }
}
