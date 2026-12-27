<?php declare(strict_types=1);

namespace App\Tests\Unit\Service\BandSpace\TechRider;

use App\ApiResource\BandSpace\TechRider\Translation\RiderTranslations;
use App\Entity\BandSpace\TechRider;
use App\Entity\BandSpace\TechRiderItem;
use App\Enum\BandSpace\TechRiderItemType;
use App\Enum\BandSpace\TechRiderLanguage;
use App\Service\BandSpace\TechRider\TechRiderCopyTranslator;
use App\Service\Text\OptionalText;
use App\Tests\Double\CatalogueTranslator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * « Ajouter une section » titles a section from the front end's own catalogue, so this is what keeps those titles
 * among the ones a duplicate into another language translates (#1521).
 */
class TechRiderCopyTranslatorTitlesTest extends TestCase
{
    #[DataProvider('addedSections')]
    public function test_a_title_given_by_the_section_picker_is_translated(TechRiderItemType $type, TechRiderLanguage $from, TechRiderLanguage $to): void
    {
        $this->assertSame($this->pickerTitle($type, $to), $this->translatedTitle($this->pickerTitle($type, $from), $from, $to));
    }

    /**
     * @return iterable<string, array{TechRiderItemType, TechRiderLanguage, TechRiderLanguage}>
     */
    public static function addedSections(): iterable
    {
        foreach (TechRiderItemType::cases() as $type) {
            yield "$type->value into English" => [$type, TechRiderLanguage::French, TechRiderLanguage::English];
            yield "$type->value into French" => [$type, TechRiderLanguage::English, TechRiderLanguage::French];
        }
    }

    #[DataProvider('bandTitles')]
    public function test_any_other_title_is_the_bands(string $title): void
    {
        $this->assertSame($title, $this->translatedTitle($title, TechRiderLanguage::French, TechRiderLanguage::English));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function bandTitles(): iterable
    {
        yield 'their own words' => ['Loges et horaires'];
        yield 'the title they completed' => ['Plan de scène festival'];
        yield 'another case' => ['PLAN DE SCÈNE'];
    }

    private function translatedTitle(string $title, TechRiderLanguage $from, TechRiderLanguage $to): string
    {
        $itemIn = static function (TechRiderLanguage $language) use ($title): TechRiderItem {
            $item = new TechRiderItem();
            $item->techRider = new TechRider();
            $item->techRider->language = $language;
            $item->title = $title;

            return $item;
        };
        $copy = $itemIn($to);
        new TechRiderCopyTranslator(CatalogueTranslator::in('fr'), new OptionalText())->translate($itemIn($from), $copy, new RiderTranslations());

        return $copy->title;
    }

    private function pickerTitle(TechRiderItemType $type, TechRiderLanguage $language): string
    {
        $path = \dirname(__DIR__, 5) . "/assets/js/i18n/$language->value/band_space_tech_rider.json";
        $catalogue = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

        return $catalogue['section_type'][$type->value];
    }
}
