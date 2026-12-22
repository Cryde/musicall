<?php declare(strict_types=1);

namespace App\Tests\Api\BandSpace\TechRider;

use App\Entity\BandSpace\BandSpace;
use App\Entity\BandSpace\TechRider;
use App\Entity\User;
use App\Enum\BandSpace\TechRiderItemType;
use App\Enum\BandSpace\TechRiderLanguage;
use App\Enum\BandSpace\TechRiderPatchDirection;
use App\Repository\BandSpace\TechRiderBacklineRowRepository;
use App\Repository\BandSpace\TechRiderItemRepository;
use App\Repository\BandSpace\TechRiderPatchRowRepository;
use App\Repository\BandSpace\TechRiderRepository;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\BandSpace\TechRiderBacklineRowFactory;
use App\Tests\Factory\BandSpace\TechRiderFactory;
use App\Tests\Factory\BandSpace\TechRiderItemFactory;
use App\Tests\Factory\BandSpace\TechRiderPatchRowFactory;
use App\Tests\Factory\User\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/**
 * A rider duplicated into another language (#1521): what the app wrote is translated, what the band wrote is copied
 * as it is, and the source is never touched.
 *
 * The rider and the payload are the fixture riderTranslation.test.js writes, so what the server reads is what the web
 * sends. Its ids start with « @ » and stand for the stored ones.
 */
#[ResetDatabase]
class TechRiderDuplicateTranslationTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    private const array HEADERS = [
        'CONTENT_TYPE' => 'application/ld+json',
        'HTTP_ACCEPT' => 'application/ld+json',
    ];

    private const string UNKNOWN_ID = '0199aaaa-0000-7000-8000-000000000000';

    public function test_what_the_app_wrote_is_translated_and_what_the_band_wrote_is_not(): void
    {
        [$user, $bandSpace, $source, $ids] = $this->seedFrenchRider();

        $this->client->loginUser($user);
        $this->client->jsonRequest('POST', $this->duplicateUrl($bandSpace, $source), [
            'language' => 'en',
            'translations' => $this->withStoredIds($this->fixture()['translations'], $ids),
        ], self::HEADERS);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $copy = $this->copyOf($source);
        $items = self::getContainer()->get(TechRiderItemRepository::class)->findByRider($copy);
        $patchRowIds = array_column(self::getContainer()->get(TechRiderPatchRowRepository::class)->findByItem($items[1]), 'id');
        $backlineRowIds = array_column(self::getContainer()->get(TechRiderBacklineRowRepository::class)->findByItem($items[2]), 'id');
        $itemBase = static fn (int $index, string $type, string $title): array => [
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/tech_riders/' . $copy->id . '/items/' . $items[$index]->id,
            '@type' => 'TechRiderItem',
            'id' => $items[$index]->id,
            'band_space_id' => $bandSpace->id,
            'rider_id' => $copy->id,
            'type' => $type,
            'is_included' => true,
            'is_empty' => false,
            'title' => $title,
            'content' => null,
            'file' => null,
            'patch_list' => null,
            'backline' => null,
            'contacts' => null,
            'position' => $index,
            'creation_datetime' => $items[$index]->creationDatetime->format(\DateTimeInterface::ATOM),
            'update_datetime' => null,
        ];
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRider',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/tech_riders/' . $copy->id,
            '@type' => 'TechRider',
            'id' => $copy->id,
            'band_space_id' => $bandSpace->id,
            'name' => 'Rider 2026 (copy)',
            'language' => 'en',
            'created_by_username' => $user->username,
            'archive_datetime' => null,
            'creation_datetime' => $copy->creationDatetime->format(\DateTimeInterface::ATOM),
            'update_datetime' => null,
            'items' => [
                [
                    ...$itemBase(0, 'stage_plot', 'Stage plot'),
                    'content' => [
                        'version' => 1,
                        'stage' => ['aspect_ratio' => 1.4, 'width' => 8],
                        'elements' => [
                            ['id' => 'kick', 'icon' => 'kick_drum', 'x' => 0.5, 'y' => 0.3, 'rotation' => 0, 'label' => 'Kick drum', 'colour' => null, 'group' => 'kit'],
                            ['id' => 'snare', 'icon' => 'snare_drum', 'x' => 0.55, 'y' => 0.25, 'rotation' => 0, 'label' => 'La caisse claire de Léa', 'colour' => 'red', 'group' => 'kit'],
                            ['id' => 'backing', 'icon' => 'vocal_mic', 'x' => 0.4, 'y' => 0.6, 'rotation' => 0, 'label' => 'Backing vocal', 'colour' => null, 'label_side' => 'below'],
                            ['id' => 'lead', 'icon' => 'vocal_mic', 'x' => 0.5, 'y' => 0.6, 'rotation' => 0, 'label' => 'Chant de Léa et Tom', 'colour' => null, 'label_side' => 'above'],
                            ['id' => 'wedge', 'icon' => 'wedge_monitor', 'x' => 0.5, 'y' => 0.85, 'rotation' => 0, 'label' => 'Mon 1', 'colour' => null, 'label_side' => 'below'],
                        ],
                        'groups' => [['id' => 'kit', 'label' => 'Drum kit', 'label_side' => 'below']],
                        'legend' => [['icon' => 'vocal_mic', 'label' => 'Prise 16A'], ['icon' => 'snare_drum', 'label' => 'Snare on stand']],
                    ],
                ],
                [
                    ...$itemBase(1, 'patch_list', 'Input list'),
                    'patch_list' => [
                        'inputs' => [
                            ['id' => $patchRowIds[0], 'channel' => 1, 'name' => 'KICK IN', 'microphone' => 'Beta 91A', 'routing' => null, 'stereo' => false, 'colour' => null, 'element_id' => 'kick', 'suggestion' => 'kick-in', 'stand' => 'None', 'phantom_power' => false, 'monitor_type' => null, 'position' => 0, 'colour_hex' => null],
                            ['id' => $patchRowIds[1], 'channel' => 2, 'name' => 'Banjo de Tom', 'microphone' => 'Active DI', 'routing' => null, 'stereo' => false, 'colour' => null, 'element_id' => null, 'suggestion' => null, 'stand' => 'Pied du groupe', 'phantom_power' => false, 'monitor_type' => null, 'position' => 1, 'colour_hex' => null],
                        ],
                        'outputs' => [
                            ['id' => $patchRowIds[2], 'channel' => 1, 'name' => 'MON 1', 'microphone' => null, 'routing' => null, 'stereo' => false, 'colour' => null, 'element_id' => 'wedge', 'suggestion' => 'monitor', 'stand' => null, 'phantom_power' => false, 'monitor_type' => 'Wireless in-ear, stereo', 'position' => 0, 'colour_hex' => null],
                        ],
                        'revision' => 0,
                    ],
                ],
                [
                    ...$itemBase(2, 'backline', 'Backline and instruments'),
                    'backline' => [
                        'rows' => [
                            ['id' => $backlineRowIds[0], 'name' => '22" kick drum and pedal', 'quantity' => 1, 'provided_by' => 'venue', 'note' => null, 'element_id' => 'kick', 'suggestion' => 'kick', 'position' => 0],
                            ['id' => $backlineRowIds[1], 'name' => 'Grosse caisse 20"', 'quantity' => 1, 'provided_by' => 'venue', 'note' => null, 'element_id' => null, 'suggestion' => null, 'position' => 1],
                        ],
                        'revision' => 0,
                    ],
                ],
                [...$itemBase(3, 'text', 'Loges et horaires'), 'is_empty' => true],
                [...$itemBase(4, 'text', 'Free text'), 'is_empty' => true],
            ],
            'item_count' => 5,
        ]);
    }

    public function test_the_source_is_left_as_it_was(): void
    {
        [$user, $bandSpace, $source, $ids] = $this->seedFrenchRider();
        $before = $this->textsOf($source);

        $this->client->loginUser($user);
        $this->client->jsonRequest('POST', $this->duplicateUrl($bandSpace, $source), [
            'language' => 'en',
            'translations' => $this->withStoredIds($this->fixture()['translations'], $ids),
        ], self::HEADERS);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        // Read back from the database rather than from the identity map.
        $entityManager = self::getContainer()->get('doctrine')->getManager();
        $entityManager->clear();
        $reloaded = $entityManager->find(TechRider::class, $source->id);
        $this->assertInstanceOf(TechRider::class, $reloaded);
        $this->assertSame(TechRiderLanguage::French, $reloaded->language);
        $this->assertSame($before, $this->textsOf($reloaded));
    }

    /**
     * @param array<string, string> $language
     */
    #[DataProvider('sameLanguages')]
    public function test_nothing_is_translated_without_another_language(array $language): void
    {
        [$user, $bandSpace, $source, $ids] = $this->seedFrenchRider();

        $this->client->loginUser($user);
        $this->client->jsonRequest('POST', $this->duplicateUrl($bandSpace, $source), [
            ...$language,
            'translations' => $this->withStoredIds($this->fixture()['translations'], $ids),
        ], self::HEADERS);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $copy = $this->copyOf($source);
        $items = self::getContainer()->get(TechRiderItemRepository::class)->findByRider($copy);
        $patchRowIds = array_column(self::getContainer()->get(TechRiderPatchRowRepository::class)->findByItem($items[1]), 'id');
        $backlineRowIds = array_column(self::getContainer()->get(TechRiderBacklineRowRepository::class)->findByItem($items[2]), 'id');
        $itemBase = static fn (int $index, string $type, string $title): array => [
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/tech_riders/' . $copy->id . '/items/' . $items[$index]->id,
            '@type' => 'TechRiderItem',
            'id' => $items[$index]->id,
            'band_space_id' => $bandSpace->id,
            'rider_id' => $copy->id,
            'type' => $type,
            'is_included' => true,
            'is_empty' => false,
            'title' => $title,
            'content' => null,
            'file' => null,
            'patch_list' => null,
            'backline' => null,
            'contacts' => null,
            'position' => $index,
            'creation_datetime' => $items[$index]->creationDatetime->format(\DateTimeInterface::ATOM),
            'update_datetime' => null,
        ];
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRider',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/tech_riders/' . $copy->id,
            '@type' => 'TechRider',
            'id' => $copy->id,
            'band_space_id' => $bandSpace->id,
            'name' => 'Rider 2026 (copie)',
            'language' => 'fr',
            'created_by_username' => $user->username,
            'archive_datetime' => null,
            'creation_datetime' => $copy->creationDatetime->format(\DateTimeInterface::ATOM),
            'update_datetime' => null,
            'items' => [
                [
                    ...$itemBase(0, 'stage_plot', 'Plan de scène'),
                    'content' => [
                        'version' => 1,
                        'stage' => ['aspect_ratio' => 1.4, 'width' => 8],
                        'elements' => [
                            ['id' => 'kick', 'icon' => 'kick_drum', 'x' => 0.5, 'y' => 0.3, 'rotation' => 0, 'label' => 'Grosse caisse', 'colour' => null, 'group' => 'kit'],
                            ['id' => 'snare', 'icon' => 'snare_drum', 'x' => 0.55, 'y' => 0.25, 'rotation' => 0, 'label' => 'La caisse claire de Léa', 'colour' => 'red', 'group' => 'kit'],
                            ['id' => 'backing', 'icon' => 'vocal_mic', 'x' => 0.4, 'y' => 0.6, 'rotation' => 0, 'label' => 'Chœurs', 'colour' => null, 'label_side' => 'below'],
                            ['id' => 'lead', 'icon' => 'vocal_mic', 'x' => 0.5, 'y' => 0.6, 'rotation' => 0, 'label' => 'Chant de Léa et Tom', 'colour' => null, 'label_side' => 'below'],
                            ['id' => 'wedge', 'icon' => 'wedge_monitor', 'x' => 0.5, 'y' => 0.85, 'rotation' => 0, 'label' => 'Retour 1', 'colour' => null],
                        ],
                        'groups' => [['id' => 'kit', 'label' => 'Batterie']],
                        'legend' => [['icon' => 'vocal_mic', 'label' => 'Prise 16A'], ['icon' => 'snare_drum', 'label' => 'Caisse claire sur pied']],
                    ],
                ],
                [
                    ...$itemBase(1, 'patch_list', 'Patch list'),
                    'patch_list' => [
                        'inputs' => [
                            ['id' => $patchRowIds[0], 'channel' => 1, 'name' => 'KICK IN', 'microphone' => 'Beta 91A', 'routing' => null, 'stereo' => false, 'colour' => null, 'element_id' => 'kick', 'suggestion' => 'kick-in', 'stand' => 'Aucun', 'phantom_power' => false, 'monitor_type' => null, 'position' => 0, 'colour_hex' => null],
                            ['id' => $patchRowIds[1], 'channel' => 2, 'name' => 'Banjo de Tom', 'microphone' => 'DI active', 'routing' => null, 'stereo' => false, 'colour' => null, 'element_id' => null, 'suggestion' => null, 'stand' => 'Pied du groupe', 'phantom_power' => false, 'monitor_type' => null, 'position' => 1, 'colour_hex' => null],
                        ],
                        'outputs' => [
                            ['id' => $patchRowIds[2], 'channel' => 1, 'name' => 'RETOUR 1', 'microphone' => null, 'routing' => null, 'stereo' => false, 'colour' => null, 'element_id' => 'wedge', 'suggestion' => 'monitor', 'stand' => null, 'phantom_power' => false, 'monitor_type' => 'In-ear HF stéréo', 'position' => 0, 'colour_hex' => null],
                        ],
                        'revision' => 0,
                    ],
                ],
                [
                    ...$itemBase(2, 'backline', 'Backline et instruments'),
                    'backline' => [
                        'rows' => [
                            ['id' => $backlineRowIds[0], 'name' => 'Grosse caisse 22" et sa pédale', 'quantity' => 1, 'provided_by' => 'venue', 'note' => null, 'element_id' => 'kick', 'suggestion' => 'kick', 'position' => 0],
                            ['id' => $backlineRowIds[1], 'name' => 'Grosse caisse 20"', 'quantity' => 1, 'provided_by' => 'venue', 'note' => null, 'element_id' => null, 'suggestion' => null, 'position' => 1],
                        ],
                        'revision' => 0,
                    ],
                ],
                [...$itemBase(3, 'text', 'Loges et horaires'), 'is_empty' => true],
                [...$itemBase(4, 'text', 'Texte libre'), 'is_empty' => true],
            ],
            'item_count' => 5,
        ]);
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function sameLanguages(): iterable
    {
        yield 'left out' => [[]];
        yield 'the language of the source' => [['language' => 'fr']];
    }

    /** What the server writes itself needs no translations: the titles and the default name. */
    public function test_the_titles_are_translated_without_translations(): void
    {
        [$user, $bandSpace] = $this->seedMember();
        $source = TechRiderFactory::new(['bandSpace' => $bandSpace, 'name' => 'UK tour', 'language' => TechRiderLanguage::English, 'createdBy' => $user])->create();
        TechRiderItemFactory::new(['techRider' => $source, 'type' => TechRiderItemType::Text, 'title' => 'Free text', 'position' => 0])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest('POST', $this->duplicateUrl($bandSpace, $source), ['language' => 'fr'], self::HEADERS);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $copy = $this->copyOf($source);
        [$item] = self::getContainer()->get(TechRiderItemRepository::class)->findByRider($copy);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRider',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/tech_riders/' . $copy->id,
            '@type' => 'TechRider',
            'id' => $copy->id,
            'band_space_id' => $bandSpace->id,
            'name' => 'UK tour (copie)',
            'language' => 'fr',
            'created_by_username' => $user->username,
            'archive_datetime' => null,
            'creation_datetime' => $copy->creationDatetime->format(\DateTimeInterface::ATOM),
            'update_datetime' => null,
            'items' => [[
                '@id' => '/api/band_spaces/' . $bandSpace->id . '/tech_riders/' . $copy->id . '/items/' . $item->id,
                '@type' => 'TechRiderItem',
                'id' => $item->id,
                'band_space_id' => $bandSpace->id,
                'rider_id' => $copy->id,
                'type' => 'text',
                'is_included' => true,
                'is_empty' => true,
                'title' => 'Texte libre',
                'content' => null,
                'file' => null,
                'patch_list' => null,
                'backline' => null,
                'contacts' => null,
                'position' => 0,
                'creation_datetime' => $item->creationDatetime->format(\DateTimeInterface::ATOM),
                'update_datetime' => null,
            ]],
            'item_count' => 1,
        ]);
    }

    public function test_an_english_rider_is_copied_in_english(): void
    {
        [$user, $bandSpace] = $this->seedMember();
        $source = TechRiderFactory::new(['bandSpace' => $bandSpace, 'name' => 'UK tour', 'language' => TechRiderLanguage::English, 'createdBy' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest('POST', $this->duplicateUrl($bandSpace, $source), [], self::HEADERS);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $copy = $this->copyOf($source);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRider',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/tech_riders/' . $copy->id,
            '@type' => 'TechRider',
            'id' => $copy->id,
            'band_space_id' => $bandSpace->id,
            'name' => 'UK tour (copy)',
            'language' => 'en',
            'created_by_username' => $user->username,
            'archive_datetime' => null,
            'creation_datetime' => $copy->creationDatetime->format(\DateTimeInterface::ATOM),
            'update_datetime' => null,
            'items' => [],
            'item_count' => 0,
        ]);
    }

    /** As saving the lists by hand does: a blank cell says nothing, so the source's text stays. */
    public function test_translated_rows_are_stored_trimmed(): void
    {
        [$user, $bandSpace, $source, $ids] = $this->seedFrenchRider();

        $this->client->loginUser($user);
        $this->client->jsonRequest('POST', $this->duplicateUrl($bandSpace, $source), [
            'language' => 'en',
            'translations' => [
                'patch_rows' => [['id' => $ids['@banjo'], 'name' => ' ', 'microphone' => ' Active DI ']],
                'backline_rows' => [['id' => $ids['@kick'], 'name' => ' Kick drum ']],
            ],
        ], self::HEADERS);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $texts = $this->textsOf($this->copyOf($source));
        $this->assertSame([
            ['KICK IN', 'Beta 91A', 'Aucun', null],
            ['Banjo de Tom', 'Active DI', 'Pied du groupe', null],
            ['RETOUR 1', null, null, 'In-ear HF stéréo'],
        ], $texts['patch_rows']);
        $this->assertSame(['Kick drum', 'Grosse caisse 20"'], $texts['backline_rows']);
    }

    public function test_an_unknown_language_is_refused(): void
    {
        [$user, $bandSpace, $source] = $this->seedFrenchRider();

        $this->client->loginUser($user);
        $this->client->jsonRequest('POST', $this->duplicateUrl($bandSpace, $source), ['language' => 'de'], self::HEADERS);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/8e179f1b-97aa-4560-a02f-2a8b42e49df7',
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'language',
                    'message' => "Choisis le français ou l'anglais",
                    'code' => '8e179f1b-97aa-4560-a02f-2a8b42e49df7',
                ],
            ],
            'detail' => "language: Choisis le français ou l'anglais",
            'type' => '/validation_errors/8e179f1b-97aa-4560-a02f-2a8b42e49df7',
            'title' => 'An error occurred',
            'description' => "language: Choisis le français ou l'anglais",
        ]);
    }

    /**
     * @param array<string, mixed> $translations
     */
    #[DataProvider('invalidTranslations')]
    public function test_a_translation_that_cannot_be_stored_is_refused(array $translations, string $propertyPath, string $message, string $code): void
    {
        [$user, $bandSpace, $source, $ids] = $this->seedFrenchRider();

        $this->client->loginUser($user);
        $this->client->jsonRequest('POST', $this->duplicateUrl($bandSpace, $source), [
            'language' => 'en',
            'translations' => $this->withStoredIds($translations, $ids),
        ], self::HEADERS);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . $code,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [['propertyPath' => $propertyPath, 'message' => $message, 'code' => $code]],
            'detail' => $propertyPath . ': ' . $message,
            'type' => '/validation_errors/' . $code,
            'title' => 'An error occurred',
            'description' => $propertyPath . ': ' . $message,
        ]);
        $this->assertCount(1, self::getContainer()->get(TechRiderRepository::class)->findAll());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, string, string}>
     */
    public static function invalidTranslations(): iterable
    {
        $tooLong = 'd94b19cc-114f-4f44-9cc4-4138e80a87b9';
        $plot = static fn (array $labels): array => ['stage_plots' => [['item_id' => '@plot', ...$labels]]];
        $label = str_repeat('é', 61);
        $message = 'Le libellé ne peut pas dépasser 60 caractères';

        yield 'an element label too long' => [$plot(['elements' => [['id' => 'kick', 'label' => $label]]]), 'translations.stage_plots[0].elements[0].label', $message, $tooLong];
        yield 'a group label too long' => [$plot(['groups' => [['id' => 'kit', 'label' => $label]]]), 'translations.stage_plots[0].groups[0].label', $message, $tooLong];
        yield 'a legend label too long' => [$plot(['legend' => [['index' => 0, 'label' => $label]]]), 'translations.stage_plots[0].legend[0].label', $message, $tooLong];
        foreach (['name' => 120, 'microphone' => 120, 'stand' => 60, 'monitor_type' => 60] as $field => $limit) {
            yield "a patch row's $field too long" => [['patch_rows' => [['id' => '@banjo', $field => str_repeat('é', $limit + 1)]]], "translations.patch_rows[0].$field", "Ce champ ne peut pas dépasser $limit caractères", $tooLong];
        }
        yield 'a line of backline too long' => [['backline_rows' => [['id' => '@kick', 'name' => str_repeat('é', 121)]]], 'translations.backline_rows[0].name', 'Ce champ ne peut pas dépasser 120 caractères', $tooLong];
        yield 'a blank line of backline' => [['backline_rows' => [['id' => '@kick', 'name' => ' ']]], 'translations.backline_rows[0].name', 'La désignation est obligatoire', 'c1051bb4-d103-4f74-8988-acbcafc7fdc3'];
    }

    public function test_an_unknown_label_side_is_refused(): void
    {
        [$user, $bandSpace, $source, $ids] = $this->seedFrenchRider();

        $this->client->loginUser($user);
        $this->client->jsonRequest('POST', $this->duplicateUrl($bandSpace, $source), [
            'language' => 'en',
            'translations' => $this->withStoredIds(['stage_plots' => [[
                'item_id' => '@plot',
                'elements' => [['id' => 'kick', 'label_side' => 'middle']],
            ]]], $ids),
        ], self::HEADERS);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $message = 'The data must be one of the following values: "below", "above", "right", "left"';
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/ba785a8c-82cb-4283-967c-3cf342181b40',
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'translations.stage_plots[0].elements[0].label_side',
                    'message' => $message,
                    'code' => 'ba785a8c-82cb-4283-967c-3cf342181b40',
                    'hint' => $message,
                ],
            ],
            'detail' => 'translations.stage_plots[0].elements[0].label_side: ' . $message,
            'type' => '/validation_errors/ba785a8c-82cb-4283-967c-3cf342181b40',
            'title' => 'An error occurred',
            'description' => 'translations.stage_plots[0].elements[0].label_side: ' . $message,
        ]);
    }

    /**
     * Rows get new ids on every save, so a translation of one the rider no longer holds was worked out before
     * somebody's edit.
     *
     * @param array<string, mixed> $translations
     */
    #[DataProvider('staleTranslations')]
    public function test_a_translation_of_something_the_rider_does_not_hold_is_refused(array $translations): void
    {
        [$user, $bandSpace, $source, $ids] = $this->seedFrenchRider();

        $this->client->loginUser($user);
        $this->client->jsonRequest('POST', $this->duplicateUrl($bandSpace, $source), [
            'language' => 'en',
            'translations' => $this->withStoredIds($translations, $ids),
        ], self::HEADERS);

        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/409',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => "Ce tech rider vient d'être modifié par un autre membre. Relance la duplication.",
            'status' => 409,
            'type' => '/errors/409',
            'description' => "Ce tech rider vient d'être modifié par un autre membre. Relance la duplication.",
        ]);
        $this->assertCount(1, self::getContainer()->get(TechRiderRepository::class)->findAll());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function staleTranslations(): iterable
    {
        yield 'a patch row' => [['patch_rows' => [['id' => self::UNKNOWN_ID, 'name' => 'MON']]]];
        yield 'a patch row with no id' => [['patch_rows' => [['name' => 'MON']]]];
        // Of the other list, so its id alone is not enough.
        yield 'a patch row named as a line of backline' => [['backline_rows' => [['id' => '@kick-in', 'name' => 'Riser']]]];
        yield 'a line of backline' => [['backline_rows' => [['id' => self::UNKNOWN_ID, 'name' => 'Riser']]]];
        yield 'a stage plot' => [['stage_plots' => [['item_id' => self::UNKNOWN_ID, 'elements' => [['id' => 'kick', 'label' => 'Kick drum']]]]]];
        yield 'a section that is no stage plot' => [['stage_plots' => [['item_id' => '@patch']]]];
        yield 'an element' => [['stage_plots' => [['item_id' => '@plot', 'elements' => [['id' => 'gone', 'label' => 'Kick drum']]]]]];
        yield 'a group' => [['stage_plots' => [['item_id' => '@plot', 'groups' => [['id' => 'gone', 'label' => 'Drum kit']]]]]];
        yield 'a legend entry' => [['stage_plots' => [['item_id' => '@plot', 'legend' => [['index' => 2, 'label' => 'Riser']]]]]];
    }

    /**
     * The fixture's rider, as the app writes it with here and there the band's own words, and its stored ids by the
     * fixture's.
     *
     * @return array{User, BandSpace, TechRider, array<string, string>}
     */
    private function seedFrenchRider(): array
    {
        [$user, $bandSpace] = $this->seedMember();
        $source = TechRiderFactory::new(['bandSpace' => $bandSpace, 'name' => 'Rider 2026', 'createdBy' => $user])->create();
        $ids = [];
        foreach ($this->fixture()['rider']['items'] as $position => $section) {
            $item = TechRiderItemFactory::new([
                'techRider' => $source,
                'type' => TechRiderItemType::from($section['type']),
                'title' => $section['title'],
                'content' => $section['content'],
                'position' => $position,
            ])->create();
            $ids[$section['id']] = (string) $item->id;

            $patchList = $section['patch_list'] ?? ['inputs' => [], 'outputs' => []];
            foreach (['inputs' => TechRiderPatchDirection::Input, 'outputs' => TechRiderPatchDirection::Output] as $list => $direction) {
                foreach ($patchList[$list] as $index => $row) {
                    $ids[$row['id']] = (string) TechRiderPatchRowFactory::new([
                        'item' => $item,
                        'direction' => $direction,
                        'channel' => $index + 1,
                        'name' => $row['name'],
                        'microphone' => $row['microphone'],
                        'stand' => $row['stand'],
                        'monitorType' => $row['monitor_type'],
                        'elementId' => $row['element_id'],
                        'suggestion' => $row['suggestion'],
                        'position' => $index,
                    ])->create()->id;
                }
            }
            foreach ($section['backline']['rows'] ?? [] as $index => $row) {
                $ids[$row['id']] = (string) TechRiderBacklineRowFactory::new([
                    'item' => $item,
                    'name' => $row['name'],
                    'elementId' => $row['element_id'],
                    'suggestion' => $row['suggestion'],
                    'position' => $index,
                ])->create()->id;
            }
        }

        return [$user, $bandSpace, $source, $ids];
    }

    /**
     * @return array{User, BandSpace}
     */
    private function seedMember(): array
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        return [$user, $bandSpace];
    }

    /**
     * @return array{rider: array<string, mixed>, translations: array<string, mixed>}
     */
    private function fixture(): array
    {
        return json_decode((string) file_get_contents(__DIR__ . '/../../../Fixtures/TechRider/duplicate-into-english.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, mixed>  $translations
     * @param array<string, string> $ids
     *
     * @return array<string, mixed>
     */
    private function withStoredIds(array $translations, array $ids): array
    {
        array_walk_recursive($translations, static function (mixed &$value) use ($ids): void {
            $value = is_string($value) ? $ids[$value] ?? $value : $value;
        });

        return $translations;
    }

    /**
     * Every text of a rider the duplication could have written over.
     *
     * @return array<string, mixed>
     */
    private function textsOf(TechRider $rider): array
    {
        $items = self::getContainer()->get(TechRiderItemRepository::class)->findByRider($rider);
        $texts = ['name' => $rider->name, 'titles' => array_column($items, 'title'), 'plot' => $items[0]->content];
        foreach (self::getContainer()->get(TechRiderPatchRowRepository::class)->findByItem($items[1]) as $row) {
            $texts['patch_rows'][] = [$row->name, $row->microphone, $row->stand, $row->monitorType];
        }
        foreach (self::getContainer()->get(TechRiderBacklineRowRepository::class)->findByItem($items[2]) as $row) {
            $texts['backline_rows'][] = $row->name;
        }

        return $texts;
    }

    private function copyOf(TechRider $source): TechRider
    {
        $copies = array_filter(
            self::getContainer()->get(TechRiderRepository::class)->findAll(),
            static fn (TechRider $rider): bool => $rider->id !== $source->id,
        );
        $this->assertCount(1, $copies);

        return array_values($copies)[0];
    }

    private function duplicateUrl(BandSpace $bandSpace, TechRider $rider): string
    {
        return '/api/band_spaces/' . $bandSpace->id . '/tech_riders/' . $rider->id . '/duplicate';
    }
}
