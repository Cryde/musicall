<?php declare(strict_types=1);

namespace App\Tests\Unit\Translation;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/** An email that can be turned off names its row of the notification settings page, which the front end translates. */
class EmailSettingNameTest extends TestCase
{
    private const string PROJECT_DIR = __DIR__ . '/../../..';
    private const string PREFIX = 'notification_setting.';

    /**
     * @return iterable<string, array{string}>
     */
    public static function locales(): iterable
    {
        yield 'French' => ['fr'];
        yield 'English' => ['en'];
    }

    #[DataProvider('locales')]
    public function test_an_email_names_a_setting_as_the_settings_page_does(string $locale): void
    {
        $emails = Yaml::parseFile(self::PROJECT_DIR . '/translations/emails+intl-icu.' . $locale . '.yaml');
        $profile = json_decode((string) file_get_contents(self::PROJECT_DIR . '/assets/js/i18n/' . $locale . '/profile.json'), true, flags: \JSON_THROW_ON_ERROR);

        $inEmails = array_filter($emails, static fn (string $key): bool => str_starts_with($key, self::PREFIX), \ARRAY_FILTER_USE_KEY);
        $onThePage = [];
        foreach (array_keys($inEmails) as $key) {
            $onThePage[$key] = $profile['settings']['notifications']['rows'][substr($key, strlen(self::PREFIX))]['label'] ?? null;
        }

        self::assertNotEmpty($inEmails);
        self::assertSame($onThePage, $inEmails);
    }
}
