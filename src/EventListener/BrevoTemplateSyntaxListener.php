<?php declare(strict_types=1);

namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mime\Email;

/**
 * Brevo runs its template engine on every email, subject and text included: a band named `{{ contact.EMAIL }}`
 * would show an address, and one with an unclosed `{{` is accepted by the API but never sent (#1557).
 */
#[AsEventListener(priority: self::AFTER_THE_BODY_IS_RENDERED)]
readonly class BrevoTemplateSyntaxListener
{
    /** Symfony's own MessageListener renders the Twig templates at priority 0. */
    private const int AFTER_THE_BODY_IS_RENDERED = -10;

    private const string OPENING_TAG = '/\{(?=[{%#])/';

    /** Splits the tag for Brevo, and shows nothing to the reader. */
    private const string SPLIT_TAG = "{\u{200B}";

    public function __invoke(MessageEvent $event): void
    {
        $email = $event->getMessage();
        if (!$email instanceof Email) {
            return;
        }

        if (($subject = $email->getSubject()) !== null) {
            $email->subject($this->neutralise($subject));
        }
        if (is_string($text = $email->getTextBody())) {
            $email->text($this->neutralise($text));
        }
        if (is_string($html = $email->getHtmlBody())) {
            $email->html($this->neutralise($html));
        }
    }

    private function neutralise(string $content): string
    {
        return (string) preg_replace(self::OPENING_TAG, self::SPLIT_TAG, $content);
    }
}
