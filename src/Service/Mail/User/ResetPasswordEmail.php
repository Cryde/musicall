<?php declare(strict_types=1);

namespace App\Service\Mail\User;

use App\Entity\User;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\Header\TagHeader;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Translation\TranslatorInterface;

readonly class ResetPasswordEmail
{
    public function __construct(
        private MailerInterface $mailer,
        private TranslatorInterface $translator,
    ) {
    }

    public function send(string $recipientEmail, string $username, string $changePasswordLink, string $locale): void
    {
        $email = new TemplatedEmail()
            ->from(new Address('no-reply@musicall.com', 'MusicAll'))
            ->to(new Address($recipientEmail, $username))
            // locale() only sets the language of the body, rendered later in the worker.
            ->subject($this->translator->trans('reset_password.subject', [], 'emails', $locale))
            ->locale($locale)
            ->htmlTemplate('email/reset_password.html.twig')
            ->context([
                'username' => $username,
                'change_password_link' => $changePasswordLink,
                'lifetime_minutes' => User::PASSWORD_RESET_LIFETIME_MINUTES,
            ]);
        $email->getHeaders()->add(new TagHeader('user-reset-password'));
        $this->mailer->send($email);
    }
}
