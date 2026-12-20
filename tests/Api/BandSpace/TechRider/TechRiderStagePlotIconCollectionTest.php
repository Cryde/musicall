<?php declare(strict_types=1);

namespace App\Tests\Api\BandSpace\TechRider;

use App\Enum\BandSpace\TechRiderStagePlotIcon;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\User\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/**
 * The catalogue exists so the icon picker has one source of truth rather than a JS constant that
 * drifts the first time an icon is added. It is static application data, so it is not band space
 * scoped and only asks that you are logged in.
 */
#[ResetDatabase]
class TechRiderStagePlotIconCollectionTest extends ApiTestCase
{
    private const string URL = '/api/band_space_tech_rider_stage_plot_icons';

    use ApiTestAssertionsTrait;

    public function test_the_catalogue_lists_every_icon_once(): void
    {
        $this->client->loginUser(UserFactory::new()->asBaseUser()->create());
        $this->client->request('GET', self::URL, [], [], ['HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();

        $body = json_decode((string) $this->client->getResponse()->getContent(), true);
        $slugs = array_column($body['member'], 'slug');

        $this->assertSame(TechRiderStagePlotIcon::values(), $slugs);
        $this->assertSame(count($slugs), count(array_unique($slugs)));
        $this->assertSame(count(TechRiderStagePlotIcon::cases()), $body['totalItems']);
    }

    /** The picker builds one section per family: every icon names its own, with its title and place. */
    public function test_every_icon_is_in_its_family(): void
    {
        $this->client->loginUser(UserFactory::new()->asBaseUser()->create());
        $this->client->request('GET', self::URL, [], [], ['HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();

        $body = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertCount(135, $body['member']);
        $sections = [];
        foreach ($body['member'] as $entry) {
            $sections[$entry['family']] ??= ['label' => $entry['family_label'], 'position' => $entry['family_position'], 'icons' => 0];
            ++$sections[$entry['family']]['icons'];
            // One family, one title and one place, whichever of its icons serves them.
            $this->assertSame($sections[$entry['family']]['label'], $entry['family_label']);
            $this->assertSame($sections[$entry['family']]['position'], $entry['family_position']);
        }

        $this->assertSame([
            'drums' => ['label' => 'Batterie', 'position' => 0, 'icons' => 17],
            'percussion' => ['label' => 'Percussions', 'position' => 1, 'icons' => 15],
            'guitars' => ['label' => 'Guitares et basses', 'position' => 2, 'icons' => 11],
            'strings' => ['label' => 'Cordes', 'position' => 3, 'icons' => 10],
            'keys' => ['label' => 'Claviers', 'position' => 4, 'icons' => 9],
            'winds' => ['label' => 'Vents', 'position' => 5, 'icons' => 13],
            'amps' => ['label' => 'Amplis et effets', 'position' => 6, 'icons' => 10],
            'machines' => ['label' => 'Machines et DJ', 'position' => 7, 'icons' => 4],
            'audio' => ['label' => 'Son', 'position' => 8, 'icons' => 9],
            'lighting' => ['label' => 'Lumière', 'position' => 9, 'icons' => 19],
            'other' => ['label' => 'Divers', 'position' => 10, 'icons' => 18],
        ], $sections);
    }

    /** The full shape of one entry, so a renamed field shows up here. */
    public function test_an_entry_carries_its_label_category_pictures_and_size(): void
    {
        $this->client->loginUser(UserFactory::new()->asBaseUser()->create());
        $this->client->request('GET', self::URL, [], [], ['HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();

        $body = json_decode((string) $this->client->getResponse()->getContent(), true);
        $drumKit = array_values(array_filter(
            $body['member'],
            static fn (array $entry): bool => $entry['slug'] === 'drum_kit',
        ));

        $this->assertSame([
            '@id' => '/api/band_space_tech_rider_stage_plot_icons/drum_kit',
            '@type' => 'TechRiderStagePlotIcon',
            'slug' => 'drum_kit',
            'label' => 'Batterie',
            'document_labels' => ['fr' => 'Batterie', 'en' => 'Drum kit'],
            'category' => 'instrument',
            'category_colour' => '#059669',
            'family' => 'drums',
            'family_label' => 'Batterie',
            'family_position' => 0,
            'image_url' => '/images/band_space/stage_plot/plan/light/drum_kit.webp',
            'dark_image_url' => '/images/band_space/stage_plot/plan/dark/drum_kit.webp',
            'ink_mask_url' => '/images/band_space/stage_plot/plan/ink/drum_kit.webp',
            'thumbnail_url' => '/images/band_space/stage_plot/thumb/drum_kit.webp',
            // The kit's real size, from the manifest, and its pictures' size, shadow included.
            'footprint_width' => 2,
            'footprint_depth' => 1.8,
            'picture_width' => 3.313,
            'picture_depth' => 3.113,
            'is_resizable' => false,
            'size_ranges' => null,
            'slice_width' => null,
            'slice_depth' => null,
            'is_floor' => false,
            'top_height' => null,
            'variants' => null,
            'properties' => null,
        ], $drumKit[0]);
    }

    /**
     * Every advertised picture resolves to a file that exists. A slug added without artwork would
     * otherwise reach the picker as a broken image and nothing would fail.
     */
    public function test_every_advertised_picture_exists_on_disk(): void
    {
        $this->client->loginUser(UserFactory::new()->asBaseUser()->create());
        $this->client->request('GET', self::URL, [], [], ['HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();

        $body = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertNotEmpty($body['member']);

        $missing = [];
        foreach ($body['member'] as $entry) {
            foreach (['image_url', 'dark_image_url', 'ink_mask_url', 'thumbnail_url'] as $field) {
                // tests/Api/BandSpace/TechRider -> project root
                if (!is_file(\dirname(__DIR__, 4) . '/public' . $entry[$field])) {
                    $missing[] = $entry[$field];
                }
            }
        }

        $this->assertSame([], $missing);
    }

    /**
     * The collection's own envelope. The per-entry assertions above deliberately compare against
     * the enum rather than a hardcoded list, so nothing else here would notice the wrapper
     * changing shape.
     */
    public function test_the_collection_envelope_is_well_formed(): void
    {
        $this->client->loginUser(UserFactory::new()->asBaseUser()->create());
        $this->client->request('GET', self::URL, [], [], ['HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();

        $body = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertSame('/api/contexts/TechRiderStagePlotIcon', $body['@context']);
        $this->assertSame(self::URL, $body['@id']);
        $this->assertSame('Collection', $body['@type']);
        $this->assertSame(count(TechRiderStagePlotIcon::cases()), $body['totalItems']);
        // Unpaginated on purpose: a static catalogue split across pages would make the picker
        // fetch twice to show one list.
        $this->assertArrayNotHasKey('view', $body);
    }

    /** The @id advertised on every entry resolves, which is the reason the item route exists. */
    public function test_the_advertised_item_url_resolves(): void
    {
        $this->client->loginUser(UserFactory::new()->asBaseUser()->create());
        $this->client->request(
            'GET',
            self::URL . '/drum_kit',
            [],
            [],
            ['HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderStagePlotIcon',
            '@id' => self::URL . '/drum_kit',
            '@type' => 'TechRiderStagePlotIcon',
            'slug' => 'drum_kit',
            'label' => 'Batterie',
            'document_labels' => ['fr' => 'Batterie', 'en' => 'Drum kit'],
            'category' => 'instrument',
            'category_colour' => '#059669',
            'family' => 'drums',
            'family_label' => 'Batterie',
            'family_position' => 0,
            'image_url' => '/images/band_space/stage_plot/plan/light/drum_kit.webp',
            'dark_image_url' => '/images/band_space/stage_plot/plan/dark/drum_kit.webp',
            'ink_mask_url' => '/images/band_space/stage_plot/plan/ink/drum_kit.webp',
            'thumbnail_url' => '/images/band_space/stage_plot/thumb/drum_kit.webp',
            'footprint_width' => 2,
            'footprint_depth' => 1.8,
            'picture_width' => 3.313,
            'picture_depth' => 3.113,
            'is_resizable' => false,
            'size_ranges' => null,
            'slice_width' => null,
            'slice_depth' => null,
            'is_floor' => false,
            'top_height' => null,
            'variants' => null,
            'properties' => null,
        ]);
    }

    /** The web app sends its interface language with every call, and it wins over the account's French. */
    public function test_an_entry_is_named_in_the_request_language(): void
    {
        $this->client->loginUser(UserFactory::new()->asBaseUser()->create(['locale' => 'fr']));
        $this->client->request(
            'GET',
            self::URL . '/drum_kit',
            [],
            [],
            ['HTTP_ACCEPT' => 'application/ld+json', 'HTTP_X_LOCALE' => 'en'],
        );

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderStagePlotIcon',
            '@id' => self::URL . '/drum_kit',
            '@type' => 'TechRiderStagePlotIcon',
            'slug' => 'drum_kit',
            'label' => 'Drum kit',
            // Whatever the interface reads in: an element placed on a rider is labelled in the rider's language (#1498).
            'document_labels' => ['fr' => 'Batterie', 'en' => 'Drum kit'],
            'category' => 'instrument',
            'category_colour' => '#059669',
            'family' => 'drums',
            'family_label' => 'Drums',
            'family_position' => 0,
            'image_url' => '/images/band_space/stage_plot/plan/light/drum_kit.webp',
            'dark_image_url' => '/images/band_space/stage_plot/plan/dark/drum_kit.webp',
            'ink_mask_url' => '/images/band_space/stage_plot/plan/ink/drum_kit.webp',
            'thumbnail_url' => '/images/band_space/stage_plot/thumb/drum_kit.webp',
            'footprint_width' => 2,
            'footprint_depth' => 1.8,
            'picture_width' => 3.313,
            'picture_depth' => 3.113,
            'is_resizable' => false,
            'size_ranges' => null,
            'slice_width' => null,
            'slice_depth' => null,
            'is_floor' => false,
            'top_height' => null,
            'variants' => null,
            'properties' => null,
        ]);
    }

    /** Every section's title in English, each icon still in its family. */
    public function test_the_families_are_titled_in_the_request_language(): void
    {
        $this->client->loginUser(UserFactory::new()->asBaseUser()->create(['locale' => 'fr']));
        $this->client->request('GET', self::URL, [], [], ['HTTP_ACCEPT' => 'application/ld+json', 'HTTP_X_LOCALE' => 'en']);

        $this->assertResponseIsSuccessful();

        $body = json_decode((string) $this->client->getResponse()->getContent(), true);
        $titles = array_column($body['member'], 'family_label', 'family');

        $this->assertSame([
            'drums' => 'Drums',
            'percussion' => 'Percussion',
            'guitars' => 'Guitars and basses',
            'strings' => 'Strings',
            'keys' => 'Keys',
            'winds' => 'Winds',
            'amps' => 'Amps and effects',
            'machines' => 'Machines and DJ',
            'audio' => 'Audio',
            'lighting' => 'Lighting',
            'other' => 'Other',
        ], $titles);
    }

    /** The language header picks the copy, so a cache in front must not hand the English one to a French page. */
    public function test_the_catalogue_names_the_request_language_header_in_vary(): void
    {
        $this->client->loginUser(UserFactory::new()->asBaseUser()->create(['locale' => 'fr']));
        $this->client->request('GET', self::URL, [], [], ['HTTP_ACCEPT' => 'application/ld+json', 'HTTP_X_LOCALE' => 'en']);

        $this->assertResponseIsSuccessful();
        $this->assertSame(['Accept', 'Content-Type', 'Authorization', 'Origin', 'X-Locale'], $this->client->getResponse()->getVary());
    }

    /** The riser is sized by the plot and lies under everything else: the Plan and the PDF read both here. */
    public function test_the_riser_is_resizable_and_on_the_floor(): void
    {
        $this->client->loginUser(UserFactory::new()->asBaseUser()->create());
        $this->client->request('GET', self::URL . '/riser', [], [], ['HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderStagePlotIcon',
            '@id' => self::URL . '/riser',
            '@type' => 'TechRiderStagePlotIcon',
            'slug' => 'riser',
            'label' => 'Praticable',
            'document_labels' => ['fr' => 'Praticable', 'en' => 'Riser'],
            'category' => 'other',
            'category_colour' => '#64748b',
            'family' => 'other',
            'family_label' => 'Divers',
            'family_position' => 10,
            'image_url' => '/images/band_space/stage_plot/plan/light/riser.webp',
            'dark_image_url' => '/images/band_space/stage_plot/plan/dark/riser.webp',
            'ink_mask_url' => '/images/band_space/stage_plot/plan/ink/riser.webp',
            'thumbnail_url' => '/images/band_space/stage_plot/thumb/riser.webp',
            'footprint_width' => 1,
            'footprint_depth' => 1,
            'picture_width' => 1.821,
            'picture_depth' => 1.821,
            'is_resizable' => true,
            'size_ranges' => ['width' => ['min' => 0.5, 'max' => 12], 'depth' => ['min' => 0.5, 'max' => 12]],
            // Its shadow, in whole pixels of its picture.
            'slice_width' => 0.409,
            'slice_depth' => 0.409,
            'is_floor' => true,
            'top_height' => null,
            'variants' => null,
            // Its height in the 3D view (#1540), 40 cm as every riser stood before.
            'properties' => [
                ['name' => 'height', 'part' => null, 'kind' => 'number', 'default' => 40, 'unit' => 'cm', 'min' => 20, 'max' => 100, 'step' => 20],
            ],
        ]);
    }

    /** A light offers « Couleur du faisceau » (#1540): left empty, it shines its « Couleur sur le plan ». */
    public function test_a_light_offers_its_beam_colour(): void
    {
        $this->client->loginUser(UserFactory::new()->asBaseUser()->create());
        $this->client->request('GET', self::URL . '/par_can', [], [], ['HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderStagePlotIcon',
            '@id' => self::URL . '/par_can',
            '@type' => 'TechRiderStagePlotIcon',
            'slug' => 'par_can',
            'label' => 'Projecteur PAR',
            'document_labels' => ['fr' => 'Projecteur PAR', 'en' => 'PAR can'],
            'category' => 'lighting',
            'category_colour' => '#d97706',
            'family' => 'lighting',
            'family_label' => 'Lumière',
            'family_position' => 9,
            'image_url' => '/images/band_space/stage_plot/plan/light/par_can.webp',
            'dark_image_url' => '/images/band_space/stage_plot/plan/dark/par_can.webp',
            'ink_mask_url' => '/images/band_space/stage_plot/plan/ink/par_can.webp',
            'thumbnail_url' => '/images/band_space/stage_plot/thumb/par_can.webp',
            'footprint_width' => 0.3,
            'footprint_depth' => 0.365,
            'picture_width' => 0.883,
            'picture_depth' => 0.949,
            'is_resizable' => false,
            'size_ranges' => null,
            'slice_width' => null,
            'slice_depth' => null,
            'is_floor' => false,
            'top_height' => null,
            'variants' => null,
            'properties' => [[
                'name' => 'beam_colour', 'part' => null, 'kind' => 'choice', 'default' => null,
                'values' => ['warm_white', 'cold_white', 'red', 'orange', 'yellow', 'green', 'cyan', 'blue', 'purple', 'pink'],
            ]],
        ]);
    }

    /**
     * A drum rug and a rug lie under what stands on them and are sized by the plot, from 1 to 6 m. Their
     * slices take in what keeps its size as they stretch: a fringe, the rug's patterned border.
     *
     * @param array<string, mixed> $entry
     */
    #[DataProvider('resizableDecor')]
    public function test_a_resizable_entry_names_its_ranges_and_its_slices(string $slug, array $entry): void
    {
        $this->client->loginUser(UserFactory::new()->asBaseUser()->create());
        $this->client->request('GET', self::URL . '/' . $slug, [], [], ['HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderStagePlotIcon',
            '@id' => self::URL . '/' . $slug,
            '@type' => 'TechRiderStagePlotIcon',
            'slug' => $slug,
            ...$entry,
            'image_url' => "/images/band_space/stage_plot/plan/light/$slug.webp",
            'dark_image_url' => "/images/band_space/stage_plot/plan/dark/$slug.webp",
            'ink_mask_url' => "/images/band_space/stage_plot/plan/ink/$slug.webp",
            'thumbnail_url' => "/images/band_space/stage_plot/thumb/$slug.webp",
            'is_resizable' => true,
            'top_height' => null,
            'variants' => null,
        ]);
    }

    /** @return iterable<string, array{string, array<string, mixed>}> */
    public static function resizableDecor(): iterable
    {
        $other = ['category' => 'other', 'category_colour' => '#64748b', 'family' => 'other', 'family_label' => 'Divers', 'family_position' => 10];
        $rugSizes = ['width' => ['min' => 1, 'max' => 6], 'depth' => ['min' => 1, 'max' => 6]];
        // A fabric's « Finition » (#1540); the drum rug keeps its own.
        $fabricFinish = [[
            'name' => 'finish', 'part' => null, 'kind' => 'choice', 'default' => null,
            'values' => ['black', 'white', 'cream', 'grey', 'red', 'blue', 'green'],
        ]];

        yield 'the drum rug, its fringe kept' => ['drum_rug', [
            'label' => 'Tapis de batterie',
            'document_labels' => ['fr' => 'Tapis de batterie', 'en' => 'Drum rug'],
            'category' => 'instrument',
            'category_colour' => '#059669',
            'family' => 'drums',
            'family_label' => 'Batterie',
            'family_position' => 0,
            'footprint_width' => 2,
            'footprint_depth' => 1.8,
            'picture_width' => 2.957,
            'picture_depth' => 2.757,
            'size_ranges' => $rugSizes,
            'slice_width' => 0.517,
            'slice_depth' => 0.477,
            'is_floor' => true,
            'properties' => null,
        ]];
        yield 'the rug, its border and its fringe kept' => ['rug', [
            'label' => 'Tapis',
            'document_labels' => ['fr' => 'Tapis', 'en' => 'Rug'],
            ...$other,
            'footprint_width' => 2,
            'footprint_depth' => 1.4,
            'picture_width' => 2.883,
            'picture_depth' => 2.283,
            'size_ranges' => $rugSizes,
            'slice_width' => 0.642,
            'slice_depth' => 0.581,
            'is_floor' => true,
            'properties' => $fabricFinish,
        ]];
        // Sized along its width only, its stands kept; it stands, so nothing lies under it.
        yield 'the backdrop, its stands kept' => ['backdrop', [
            'label' => 'Toile de fond',
            'document_labels' => ['fr' => 'Toile de fond', 'en' => 'Backdrop'],
            ...$other,
            'footprint_width' => 3,
            'footprint_depth' => 0.7,
            'picture_width' => 4.215,
            'picture_depth' => 1.915,
            'size_ranges' => ['width' => ['min' => 1, 'max' => 12]],
            'slice_width' => 0.666,
            'slice_depth' => 0.608,
            'is_floor' => false,
            'properties' => $fabricFinish,
        ]];
    }

    /** The table carries what is put on it: the Plan and the 3D view read its top here. */
    public function test_the_table_carries_at_its_top(): void
    {
        $this->client->loginUser(UserFactory::new()->asBaseUser()->create());
        $this->client->request('GET', self::URL . '/table', [], [], ['HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderStagePlotIcon',
            '@id' => self::URL . '/table',
            '@type' => 'TechRiderStagePlotIcon',
            'slug' => 'table',
            'label' => 'Table',
            'document_labels' => ['fr' => 'Table', 'en' => 'Table'],
            'category' => 'other',
            'category_colour' => '#64748b',
            'family' => 'other',
            'family_label' => 'Divers',
            'family_position' => 10,
            'image_url' => '/images/band_space/stage_plot/plan/light/table.webp',
            'dark_image_url' => '/images/band_space/stage_plot/plan/dark/table.webp',
            'ink_mask_url' => '/images/band_space/stage_plot/plan/ink/table.webp',
            'thumbnail_url' => '/images/band_space/stage_plot/thumb/table.webp',
            'footprint_width' => 1.2,
            'footprint_depth' => 0.6,
            'picture_width' => 2.115,
            'picture_depth' => 1.515,
            'is_resizable' => false,
            'size_ranges' => null,
            'slice_width' => null,
            'slice_depth' => null,
            'is_floor' => false,
            'top_height' => 0.75,
            'variants' => null,
            'properties' => null,
        ]);
    }

    /**
     * A kick drum comes in versions (#1528): each one's name, pictures and size, the entry's own
     * fields and its catalogue tile staying the default model's. Each names its properties (#1537),
     * its toms' sizes with them.
     */
    public function test_the_kick_drum_lists_the_versions_it_comes_in(): void
    {
        $inches = static fn (string $name, ?string $part, float $default, float $min, float $max): array => [
            'name' => $name, 'part' => $part, 'kind' => 'number', 'default' => $default, 'unit' => 'inch', 'min' => $min, 'max' => $max, 'step' => 0.5,
        ];
        $shell = [$inches('diameter', null, 22, 16, 28), $inches('depth', null, 18, 10, 24)];
        $finish = [
            'name' => 'finish', 'part' => null, 'kind' => 'choice', 'default' => null,
            'values' => ['black', 'white', 'silver', 'red', 'blue', 'green', 'natural_wood', 'dark_wood'],
        ];
        $oneTom = [...$shell, $inches('tom_1_diameter', 'tom_1', 12, 6, 16), $inches('tom_1_depth', 'tom_1', 8, 5, 14), $finish];
        $twoToms = [
            ...$shell,
            $inches('tom_1_diameter', 'tom_1', 10, 6, 16),
            $inches('tom_1_depth', 'tom_1', 7, 5, 14),
            $inches('tom_2_diameter', 'tom_2', 12, 6, 16),
            $inches('tom_2_depth', 'tom_2', 8, 5, 14),
            $finish,
        ];

        $this->client->loginUser(UserFactory::new()->asBaseUser()->create());
        $this->client->request('GET', self::URL . '/kick_drum', [], [], ['HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderStagePlotIcon',
            '@id' => self::URL . '/kick_drum',
            '@type' => 'TechRiderStagePlotIcon',
            'slug' => 'kick_drum',
            'label' => 'Grosse caisse',
            'document_labels' => ['fr' => 'Grosse caisse', 'en' => 'Kick drum'],
            'category' => 'instrument',
            'category_colour' => '#059669',
            'family' => 'drums',
            'family_label' => 'Batterie',
            'family_position' => 0,
            'image_url' => '/images/band_space/stage_plot/plan/light/kick_drum.webp',
            'dark_image_url' => '/images/band_space/stage_plot/plan/dark/kick_drum.webp',
            'ink_mask_url' => '/images/band_space/stage_plot/plan/ink/kick_drum.webp',
            'thumbnail_url' => '/images/band_space/stage_plot/thumb/kick_drum.webp',
            'footprint_width' => 0.683,
            'footprint_depth' => 0.874,
            'picture_width' => 1.504,
            'picture_depth' => 1.696,
            'is_resizable' => false,
            'size_ranges' => null,
            'slice_width' => null,
            'slice_depth' => null,
            'is_floor' => false,
            'top_height' => null,
            'variants' => [
                [
                    'value' => 'one_tom',
                    'label' => 'Grosse caisse et 1 tom',
                    'image_url' => '/images/band_space/stage_plot/plan/light/kick_drum.one_tom.webp',
                    'dark_image_url' => '/images/band_space/stage_plot/plan/dark/kick_drum.one_tom.webp',
                    'ink_mask_url' => '/images/band_space/stage_plot/plan/ink/kick_drum.one_tom.webp',
                    'footprint_width' => 0.683,
                    'footprint_depth' => 0.874,
                    'picture_width' => 1.675,
                    'picture_depth' => 1.866,
                    'top_height' => null,
                    'properties' => $oneTom,
                ],
                [
                    'value' => 'two_toms',
                    'label' => 'Grosse caisse et 2 toms',
                    'image_url' => '/images/band_space/stage_plot/plan/light/kick_drum.two_toms.webp',
                    'dark_image_url' => '/images/band_space/stage_plot/plan/dark/kick_drum.two_toms.webp',
                    'ink_mask_url' => '/images/band_space/stage_plot/plan/ink/kick_drum.two_toms.webp',
                    'footprint_width' => 0.695,
                    'footprint_depth' => 0.874,
                    'picture_width' => 1.689,
                    'picture_depth' => 1.868,
                    'top_height' => null,
                    'properties' => $twoToms,
                ],
                [
                    'value' => 'double_pedal',
                    'label' => 'Grosse caisse, double pédale',
                    'image_url' => '/images/band_space/stage_plot/plan/light/kick_drum.double_pedal.webp',
                    'dark_image_url' => '/images/band_space/stage_plot/plan/dark/kick_drum.double_pedal.webp',
                    'ink_mask_url' => '/images/band_space/stage_plot/plan/ink/kick_drum.double_pedal.webp',
                    'footprint_width' => 0.801,
                    'footprint_depth' => 0.874,
                    'picture_width' => 1.643,
                    'picture_depth' => 1.717,
                    'top_height' => null,
                    'properties' => [...$shell, $finish],
                ],
                [
                    'value' => 'double_pedal_one_tom',
                    'label' => 'Grosse caisse, double pédale et 1 tom',
                    'image_url' => '/images/band_space/stage_plot/plan/light/kick_drum.double_pedal_one_tom.webp',
                    'dark_image_url' => '/images/band_space/stage_plot/plan/dark/kick_drum.double_pedal_one_tom.webp',
                    'ink_mask_url' => '/images/band_space/stage_plot/plan/ink/kick_drum.double_pedal_one_tom.webp',
                    'footprint_width' => 0.801,
                    'footprint_depth' => 0.874,
                    'picture_width' => 1.815,
                    'picture_depth' => 1.887,
                    'top_height' => null,
                    'properties' => $oneTom,
                ],
                [
                    'value' => 'double_pedal_two_toms',
                    'label' => 'Grosse caisse, double pédale et 2 toms',
                    'image_url' => '/images/band_space/stage_plot/plan/light/kick_drum.double_pedal_two_toms.webp',
                    'dark_image_url' => '/images/band_space/stage_plot/plan/dark/kick_drum.double_pedal_two_toms.webp',
                    'ink_mask_url' => '/images/band_space/stage_plot/plan/ink/kick_drum.double_pedal_two_toms.webp',
                    'footprint_width' => 0.813,
                    'footprint_depth' => 0.874,
                    'picture_width' => 1.828,
                    'picture_depth' => 1.889,
                    'top_height' => null,
                    'properties' => $twoToms,
                ],
            ],
            'properties' => [...$shell, $finish],
        ]);
    }

    /**
     * A rack comes in five heights (#1539): the 12U on casters as before, and 2U to 8U, each carrying at
     * its own top on the same footprint, the smaller ones without their casters.
     */
    public function test_the_io_rack_comes_in_five_heights(): void
    {
        $rack = static fn (string $size, string $label, float $pictureWidth, float $pictureDepth, float $top): array => [
            'value' => $size,
            'label' => $label,
            'image_url' => '/images/band_space/stage_plot/plan/light/io_rack.' . $size . '.webp',
            'dark_image_url' => '/images/band_space/stage_plot/plan/dark/io_rack.' . $size . '.webp',
            'ink_mask_url' => '/images/band_space/stage_plot/plan/ink/io_rack.' . $size . '.webp',
            'footprint_width' => 0.57,
            'footprint_depth' => 0.53,
            'picture_width' => $pictureWidth,
            'picture_depth' => $pictureDepth,
            'top_height' => $top,
            'properties' => null,
        ];

        $this->client->loginUser(UserFactory::new()->asBaseUser()->create());
        $this->client->request('GET', self::URL . '/io_rack', [], [], ['HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderStagePlotIcon',
            '@id' => self::URL . '/io_rack',
            '@type' => 'TechRiderStagePlotIcon',
            'slug' => 'io_rack',
            'label' => 'Rack I/O',
            'document_labels' => ['fr' => 'Rack I/O', 'en' => 'I/O rack'],
            'category' => 'audio',
            'category_colour' => '#2563eb',
            'family' => 'audio',
            'family_label' => 'Son',
            'family_position' => 8,
            'image_url' => '/images/band_space/stage_plot/plan/light/io_rack.webp',
            'dark_image_url' => '/images/band_space/stage_plot/plan/dark/io_rack.webp',
            'ink_mask_url' => '/images/band_space/stage_plot/plan/ink/io_rack.webp',
            'thumbnail_url' => '/images/band_space/stage_plot/thumb/io_rack.webp',
            'footprint_width' => 0.57,
            'footprint_depth' => 0.53,
            'picture_width' => 1.372,
            'picture_depth' => 1.332,
            'is_resizable' => false,
            'size_ranges' => null,
            'slice_width' => null,
            'slice_depth' => null,
            'is_floor' => false,
            'top_height' => 0.71,
            'variants' => [
                $rack('2u', 'Rack I/O 2U', 1.172, 1.132, 0.22),
                $rack('4u', 'Rack I/O 4U', 1.208, 1.168, 0.309),
                $rack('6u', 'Rack I/O 6U', 1.245, 1.204, 0.398),
                $rack('8u', 'Rack I/O 8U', 1.3, 1.26, 0.532),
            ],
            'properties' => null,
        ]);
    }

    /**
     * Gear drawn on its own stand or table also comes alone (#1539), to stand on a table or a rack: a
     * smaller footprint, nothing carried on it.
     *
     * @param array{fr: string, en: string} $documentLabels
     * @param array{float, float, float, float} $own its footprint then its picture's size
     * @param array{string, float, float, float, float} $alone its name, its footprint then its picture's size
     * @param list<array<string, mixed>>|null $properties the same with or without its stand
     */
    #[DataProvider('gearOnItsStand')]
    public function test_gear_on_its_stand_comes_without_it(string $slug, array $entry, array $alone, ?array $properties): void
    {
        $this->client->loginUser(UserFactory::new()->asBaseUser()->create());
        $this->client->request('GET', self::URL . '/' . $slug, [], [], ['HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderStagePlotIcon',
            '@id' => self::URL . '/' . $slug,
            '@type' => 'TechRiderStagePlotIcon',
            'slug' => $slug,
            ...$entry,
            'category' => 'instrument',
            'category_colour' => '#059669',
            'image_url' => "/images/band_space/stage_plot/plan/light/$slug.webp",
            'dark_image_url' => "/images/band_space/stage_plot/plan/dark/$slug.webp",
            'ink_mask_url' => "/images/band_space/stage_plot/plan/ink/$slug.webp",
            'thumbnail_url' => "/images/band_space/stage_plot/thumb/$slug.webp",
            'is_resizable' => false,
            'size_ranges' => null,
            'slice_width' => null,
            'slice_depth' => null,
            'is_floor' => false,
            'top_height' => null,
            'variants' => [
                [
                    'value' => 'no_stand',
                    ...$alone,
                    'image_url' => "/images/band_space/stage_plot/plan/light/$slug.no_stand.webp",
                    'dark_image_url' => "/images/band_space/stage_plot/plan/dark/$slug.no_stand.webp",
                    'ink_mask_url' => "/images/band_space/stage_plot/plan/ink/$slug.no_stand.webp",
                    'top_height' => null,
                    'properties' => $properties,
                ],
            ],
            'properties' => $properties,
        ]);
    }

    /** @return iterable<string, array{string, array<string, mixed>, array<string, mixed>, list<array<string, mixed>>|null}> */
    public static function gearOnItsStand(): iterable
    {
        $machines = ['family' => 'machines', 'family_label' => 'Machines et DJ', 'family_position' => 7];
        $keys = ['family' => 'keys', 'family_label' => 'Claviers', 'family_position' => 4];
        // A keyboard's « Finition » (#1540), the colour its model already wears left out.
        $bodyFinish = static fn (string ...$values): array => [[
            'name' => 'finish', 'part' => null, 'kind' => 'choice', 'default' => null, 'values' => $values,
        ]];

        yield 'a pad sampler' => ['sampler', [
            'label' => 'Sampler à pads',
            'document_labels' => ['fr' => 'Sampler à pads', 'en' => 'Pad sampler'],
            ...$machines,
            'footprint_width' => 0.484,
            'footprint_depth' => 0.461,
            'picture_width' => 1.377,
            'picture_depth' => 1.355,
        ], [
            'label' => 'Sampler à pads sans support',
            'footprint_width' => 0.36,
            'footprint_depth' => 0.32,
            'picture_width' => 0.832,
            'picture_depth' => 0.791,
        ], null];
        yield 'a drum machine' => ['drum_machine', [
            'label' => 'Boîte à rythmes',
            'document_labels' => ['fr' => 'Boîte à rythmes', 'en' => 'Drum machine'],
            ...$machines,
            'footprint_width' => 0.66,
            'footprint_depth' => 0.46,
            'picture_width' => 1.568,
            'picture_depth' => 1.368,
        ], [
            'label' => 'Boîte à rythmes sans support',
            'footprint_width' => 0.52,
            'footprint_depth' => 0.28,
            'picture_width' => 1.004,
            'picture_depth' => 0.764,
        ], null];
        yield 'a DJ controller' => ['dj_controller', [
            'label' => 'Contrôleur DJ',
            'document_labels' => ['fr' => 'Contrôleur DJ', 'en' => 'DJ controller'],
            ...$machines,
            'footprint_width' => 1.2,
            'footprint_depth' => 0.673,
            'picture_width' => 2.234,
            'picture_depth' => 1.706,
        ], [
            'label' => 'Contrôleur DJ sans support',
            'footprint_width' => 0.72,
            'footprint_depth' => 0.633,
            'picture_width' => 1.417,
            'picture_depth' => 1.33,
        ], null];
        yield 'a synth' => ['synth', [
            'label' => 'Synthétiseur',
            'document_labels' => ['fr' => 'Synthétiseur', 'en' => 'Synth'],
            ...$keys,
            'footprint_width' => 0.673,
            'footprint_depth' => 0.5,
            'picture_width' => 1.568,
            'picture_depth' => 1.394,
        ], [
            'label' => 'Synthétiseur sans support',
            'footprint_width' => 0.673,
            'footprint_depth' => 0.38,
            'picture_width' => 1.213,
            'picture_depth' => 0.921,
        ], $bodyFinish('white', 'cream', 'grey', 'silver', 'red', 'blue')];
        yield 'a keyboard' => ['keyboard', [
            'label' => 'Clavier',
            'document_labels' => ['fr' => 'Clavier', 'en' => 'Keyboard'],
            ...$keys,
            'footprint_width' => 1.3,
            'footprint_depth' => 0.52,
            'picture_width' => 2.298,
            'picture_depth' => 1.519,
        ], [
            'label' => 'Clavier sans support',
            'footprint_width' => 1.3,
            'footprint_depth' => 0.34,
            'picture_width' => 1.9,
            'picture_depth' => 0.94,
        ], $bodyFinish('black', 'white', 'cream', 'grey', 'silver', 'blue')];
    }

    /** A cymbal's type is a choice with a default (#1537), then its diameter; it comes in one version. */
    public function test_a_cymbal_names_its_type_and_its_diameter(): void
    {
        $this->client->loginUser(UserFactory::new()->asBaseUser()->create());
        $this->client->request('GET', self::URL . '/cymbal_boom', [], [], ['HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderStagePlotIcon',
            '@id' => self::URL . '/cymbal_boom',
            '@type' => 'TechRiderStagePlotIcon',
            'slug' => 'cymbal_boom',
            'label' => 'Cymbale sur pied perche',
            'document_labels' => ['fr' => 'Cymbale sur pied perche', 'en' => 'Cymbal on boom stand'],
            'category' => 'instrument',
            'category_colour' => '#059669',
            'family' => 'drums',
            'family_label' => 'Batterie',
            'family_position' => 0,
            'image_url' => '/images/band_space/stage_plot/plan/light/cymbal_boom.webp',
            'dark_image_url' => '/images/band_space/stage_plot/plan/dark/cymbal_boom.webp',
            'ink_mask_url' => '/images/band_space/stage_plot/plan/ink/cymbal_boom.webp',
            'thumbnail_url' => '/images/band_space/stage_plot/thumb/cymbal_boom.webp',
            'footprint_width' => 0.566,
            'footprint_depth' => 0.926,
            'picture_width' => 1.542,
            'picture_depth' => 1.902,
            'is_resizable' => false,
            'size_ranges' => null,
            'slice_width' => null,
            'slice_depth' => null,
            'is_floor' => false,
            'top_height' => null,
            'variants' => null,
            'properties' => [
                ['name' => 'type', 'part' => null, 'kind' => 'choice', 'default' => 'ride', 'values' => ['crash', 'ride', 'china', 'splash']],
                ['name' => 'diameter', 'part' => null, 'kind' => 'number', 'default' => 20, 'unit' => 'inch', 'min' => 6, 'max' => 24, 'step' => 0.5],
            ],
        ]);
    }

    /** An overhead is a drum piece of its own (#1538), which a kit tile places two of; it has no properties. */
    public function test_the_overhead_mic_is_a_drum_piece(): void
    {
        $this->client->loginUser(UserFactory::new()->asBaseUser()->create());
        $this->client->request('GET', self::URL . '/overhead_mic', [], [], ['HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderStagePlotIcon',
            '@id' => self::URL . '/overhead_mic',
            '@type' => 'TechRiderStagePlotIcon',
            'slug' => 'overhead_mic',
            'label' => 'Micro overhead',
            'document_labels' => ['fr' => 'Micro overhead', 'en' => 'Overhead mic'],
            'category' => 'instrument',
            'category_colour' => '#059669',
            'family' => 'drums',
            'family_label' => 'Batterie',
            'family_position' => 0,
            'image_url' => '/images/band_space/stage_plot/plan/light/overhead_mic.webp',
            'dark_image_url' => '/images/band_space/stage_plot/plan/dark/overhead_mic.webp',
            'ink_mask_url' => '/images/band_space/stage_plot/plan/ink/overhead_mic.webp',
            'thumbnail_url' => '/images/band_space/stage_plot/thumb/overhead_mic.webp',
            'footprint_width' => 0.569,
            'footprint_depth' => 1.061,
            'picture_width' => 1.562,
            'picture_depth' => 2.055,
            'is_resizable' => false,
            'size_ranges' => null,
            'slice_width' => null,
            'slice_depth' => null,
            'is_floor' => false,
            'top_height' => null,
            'variants' => null,
            'properties' => null,
        ]);
    }

    public function test_an_unknown_slug_is_not_found(): void
    {
        $this->client->loginUser(UserFactory::new()->asBaseUser()->create());
        $this->client->request(
            'GET',
            self::URL . '/theremin',
            [],
            [],
            ['HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Icône introuvable',
            'status' => 404,
            'type' => '/errors/404',
            'description' => 'Icône introuvable',
        ]);
    }

    public function test_the_catalogue_requires_being_logged_in(): void
    {
        $this->client->request('GET', self::URL, [], [], ['HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertJsonEquals(['code' => 401, 'message' => 'JWT Token not found']);
    }
}
