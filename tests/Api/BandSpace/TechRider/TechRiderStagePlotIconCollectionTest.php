<?php declare(strict_types=1);

namespace App\Tests\Api\BandSpace\TechRider;

use App\Enum\BandSpace\TechRiderStagePlotIcon;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\User\UserFactory;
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
        $this->assertCount(124, $body['member']);
        $sections = [];
        foreach ($body['member'] as $entry) {
            $sections[$entry['family']] ??= ['label' => $entry['family_label'], 'position' => $entry['family_position'], 'icons' => 0];
            ++$sections[$entry['family']]['icons'];
            // One family, one title and one place, whichever of its icons serves them.
            $this->assertSame($sections[$entry['family']]['label'], $entry['family_label']);
            $this->assertSame($sections[$entry['family']]['position'], $entry['family_position']);
        }

        $this->assertSame([
            'drums' => ['label' => 'Batterie', 'position' => 0, 'icons' => 15],
            'percussion' => ['label' => 'Percussions', 'position' => 1, 'icons' => 15],
            'guitars' => ['label' => 'Guitares et basses', 'position' => 2, 'icons' => 11],
            'strings' => ['label' => 'Cordes', 'position' => 3, 'icons' => 10],
            'keys' => ['label' => 'Claviers', 'position' => 4, 'icons' => 9],
            'winds' => ['label' => 'Vents', 'position' => 5, 'icons' => 13],
            'amps' => ['label' => 'Amplis et effets', 'position' => 6, 'icons' => 10],
            'machines' => ['label' => 'Machines et DJ', 'position' => 7, 'icons' => 4],
            'audio' => ['label' => 'Son', 'position' => 8, 'icons' => 9],
            'lighting' => ['label' => 'Lumière', 'position' => 9, 'icons' => 17],
            'other' => ['label' => 'Divers', 'position' => 10, 'icons' => 11],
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
            'is_floor' => false,
            'top_height' => null,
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
            'is_floor' => false,
            'top_height' => null,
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
            'is_floor' => false,
            'top_height' => null,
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
            'is_floor' => true,
            'top_height' => null,
        ]);
    }

    /** The drum rug lies under the kit, as the riser does, but keeps its own size. */
    public function test_the_drum_rug_is_on_the_floor_at_a_fixed_size(): void
    {
        $this->client->loginUser(UserFactory::new()->asBaseUser()->create());
        $this->client->request('GET', self::URL . '/drum_rug', [], [], ['HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderStagePlotIcon',
            '@id' => self::URL . '/drum_rug',
            '@type' => 'TechRiderStagePlotIcon',
            'slug' => 'drum_rug',
            'label' => 'Tapis de batterie',
            'document_labels' => ['fr' => 'Tapis de batterie', 'en' => 'Drum rug'],
            'category' => 'instrument',
            'category_colour' => '#059669',
            'family' => 'drums',
            'family_label' => 'Batterie',
            'family_position' => 0,
            'image_url' => '/images/band_space/stage_plot/plan/light/drum_rug.webp',
            'dark_image_url' => '/images/band_space/stage_plot/plan/dark/drum_rug.webp',
            'ink_mask_url' => '/images/band_space/stage_plot/plan/ink/drum_rug.webp',
            'thumbnail_url' => '/images/band_space/stage_plot/thumb/drum_rug.webp',
            'footprint_width' => 2,
            'footprint_depth' => 1.8,
            'picture_width' => 2.957,
            'picture_depth' => 2.757,
            'is_resizable' => false,
            'is_floor' => true,
            'top_height' => null,
        ]);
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
            'is_floor' => false,
            'top_height' => 0.75,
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
