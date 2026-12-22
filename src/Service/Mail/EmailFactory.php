<?php declare(strict_types=1);

namespace App\Service\Mail;

use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\Header\TagHeader;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Builds an email from its template in templates/email, in its recipient's language. */
readonly class EmailFactory
{
    public function __construct(private TranslatorInterface $translator)
    {
    }

    /**
     * @param string                    $tag     what Brevo's statistics group the email by
     * @param array<string, int|string> $context serialized into the queue, so never an entity
     */
    public function create(
        Address $recipient,
        string $locale,
        TranslatableInterface $subject,
        string $template,
        array $context,
        string $tag,
    ): TemplatedEmail {
        $email = new TemplatedEmail()
            ->from(new Address('no-reply@musicall.com', 'MusicAll'))
            ->to($recipient)
            // The worker renders the body in the language of locale(), but sends the subject as it is.
            ->subject($subject->trans($this->translator, $locale))
            ->locale($locale)
            ->htmlTemplate($template)
            ->context($context);
        $email->getHeaders()->add(new TagHeader($tag));

        return $email;
    }
}
