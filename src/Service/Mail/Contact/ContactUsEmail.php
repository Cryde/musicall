<?php declare(strict_types=1);

namespace App\Service\Mail\Contact;

use App\Service\Mail\EmailFactory;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Translation\StaticMessage;

readonly class ContactUsEmail
{
    // Sent to the team, and the admin side stays French (#1199): its words are in the template, not in the catalogue.
    private const string TEAM_LOCALE = 'fr';

    public function __construct(
        private string $email,
        private MailerInterface $mailer,
        private EmailFactory $emailFactory,
    ) {
    }

    public function send(string $name, string $emailAddress, string $message): void
    {
        $this->mailer->send($this->emailFactory->create(
            recipient: new Address($this->email),
            locale: self::TEAM_LOCALE,
            subject: new StaticMessage('[ADMIN] Contact reçu depuis MusicAll'),
            template: 'email/contact_us.html.twig',
            context: [
                'name' => $name,
                'sender_email' => $emailAddress,
                'message' => $message,
            ],
            tag: 'contact',
        ));
    }
}
