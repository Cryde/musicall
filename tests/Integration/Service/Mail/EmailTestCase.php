<?php declare(strict_types=1);

namespace App\Tests\Integration\Service\Mail;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mime\Email;

/**
 * An email as its recipient gets it, once the worker has rendered it. The text version is made from the HTML and
 * keeps where the links go, so asserting it in full covers the words, the values and the addresses at once.
 */
abstract class EmailTestCase extends KernelTestCase
{
    protected function sentEmail(): Email
    {
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);

        return $email;
    }
}
