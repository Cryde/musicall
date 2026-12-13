<?php declare(strict_types=1);

namespace App\Tests\Unit\Enum\BandSpace;

use App\Enum\BandSpace\TechRiderStagePlotFamily;
use App\Enum\BandSpace\TechRiderStagePlotIcon;
use App\Tests\Double\CatalogueTranslator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The catalogue's names live in the reference catalogues, one key per icon and per family: a key
 * missing from a language shows the key itself in the picker.
 */
class TechRiderStagePlotCatalogueNamesTest extends TestCase
{
    private const string CATALOGUE = __DIR__ . '/../../../../translations/reference+intl-icu.%s.yaml';

    #[DataProvider('locales')]
    public function test_every_icon_and_family_has_its_own_key_in_the_catalogue(string $locale): void
    {
        $keys = array_map(
            static fn (TranslatableInterface $case): string => $case->trans(self::keyReader()),
            [...TechRiderStagePlotIcon::cases(), ...TechRiderStagePlotFamily::cases()],
        );
        $catalogue = array_map(
            static fn (string $key): string => 'reference:' . $key,
            array_keys(Yaml::parseFile(sprintf(self::CATALOGUE, $locale))),
        );

        self::assertSame($keys, array_unique($keys));
        self::assertSame([], array_values(array_diff($keys, $catalogue)));
    }

    /** Two icons, or two sections, sharing a name are indistinguishable in the picker. */
    #[DataProvider('locales')]
    public function test_every_icon_and_family_has_a_distinct_name(string $locale): void
    {
        $translator = CatalogueTranslator::in($locale, 'reference+intl-icu');

        $icons = array_map(static fn (TechRiderStagePlotIcon $icon): string => $icon->trans($translator), TechRiderStagePlotIcon::cases());
        $families = array_map(static fn (TechRiderStagePlotFamily $family): string => $family->trans($translator), TechRiderStagePlotFamily::cases());

        self::assertSame(array_unique($icons), $icons);
        self::assertSame(array_unique($families), $families);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function locales(): iterable
    {
        yield 'fr' => ['fr'];
        yield 'en' => ['en'];
    }

    /** Answers with the domain and the key it is asked for, rather than a translation. */
    private static function keyReader(): TranslatorInterface
    {
        return new class implements TranslatorInterface {
            public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
            {
                return $domain . ':' . $id;
            }

            public function getLocale(): string
            {
                return 'fr';
            }
        };
    }
}
