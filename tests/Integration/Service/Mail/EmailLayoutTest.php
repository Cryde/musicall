<?php declare(strict_types=1);

namespace App\Tests\Integration\Service\Mail;

use App\Service\Mail\User\WelcomeEmail;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Mime\Address;

class EmailLayoutTest extends EmailTestCase
{
    public function test_every_email_comes_from_the_site(): void
    {
        self::getContainer()->get(WelcomeEmail::class)->send('to@example.com', 'jane', 'fr');

        self::assertEquals([new Address('no-reply@musicall.com', 'MusicAll')], $this->sentEmail()->getFrom());
    }

    /** By the site's own origin: the worker that renders an email has no request to read a host from. */
    #[TestWith(['fr', 'http://localhost/images/email/banner.fr.jpeg'])]
    #[TestWith(['en', 'http://localhost/images/email/banner.en.jpeg'])]
    public function test_the_banner_is_in_the_language_of_the_email(string $locale, string $bannerUrl): void
    {
        self::getContainer()->get(WelcomeEmail::class)->send('to@example.com', 'jane', $locale);

        self::assertSame($bannerUrl, new Crawler((string) $this->sentEmail()->getHtmlBody())->filter('img')->attr('src'));
    }

    public function test_every_language_of_the_site_has_its_banner(): void
    {
        foreach (self::getContainer()->getParameter('kernel.enabled_locales') as $locale) {
            self::assertFileExists(__DIR__ . "/../../../../public/images/email/banner.$locale.jpeg");
        }
    }
}
