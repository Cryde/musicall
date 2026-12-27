<?php declare(strict_types=1);

namespace App\Tests\Api\BandSpace\TechRider;

use App\Entity\BandSpace\BandSpace;
use App\Entity\BandSpace\TechRider;
use App\Entity\BandSpace\TechRiderItem;
use App\Entity\User;
use App\Enum\BandSpace\BandSpaceModule;
use App\Enum\BandSpace\TechRiderItemType;
use App\Enum\BandSpace\TechRiderPatchDirection;
use App\Repository\BandSpace\BandSpaceActivityRepository;
use App\Repository\BandSpace\TechRiderItemRepository;
use App\Repository\BandSpace\TechRiderPatchRowRepository;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\BandSpace\BandSpaceActivityFactory;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\BandSpace\TechRiderFactory;
use App\Tests\Factory\BandSpace\TechRiderItemFactory;
use App\Tests\Factory\BandSpace\TechRiderPatchRowFactory;
use App\Tests\Factory\User\UserFactory;
use App\Validator\BandSpace\TechRider\TechRiderPatchRows;
use DateTime;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/**
 * A patch list is the page a sound engineer reads first: which source lands on which channel,
 * with which microphone, routed where. It is saved as a whole grid, so the failure mode worth
 * most of this file is a refused save leaving a band with half of a 24 row list.
 */
#[ResetDatabase]
class TechRiderPatchListTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;
    use ClockSensitiveTrait;

    private const array HEADERS = [
        'CONTENT_TYPE' => 'application/ld+json',
        'HTTP_ACCEPT' => 'application/ld+json',
    ];

    /** The seeded item's last save. */
    private const string STORED_UPDATE = '2026-12-01 10:15:30';

    /** The seeded list's revision, which a client that read it sends back. */
    private const int STORED_REVISION = 3;

    public function test_saving_a_patch_list_persists_both_directions_in_array_order(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'inputs' => [
                ['channel' => 1, 'name' => 'KICK IN', 'microphone' => 'Beta 91', 'routing' => 'Mic split A1', 'colour' => 'red'],
                ['channel' => 10, 'name' => 'BASS DI', 'microphone' => 'DI Out', 'routing' => 'Mic split B2', 'colour' => 'cyan'],
            ],
            'outputs' => [
                ['channel' => 1, 'name' => 'WEDGE CHANT', 'microphone' => null, 'routing' => 'Retour 1', 'colour' => null],
            ],
        ]);

        $this->assertResponseIsSuccessful();

        $rows = self::getContainer()->get(TechRiderPatchRowRepository::class)->findByItem($item);
        $this->assertSame(
            [
                ['input', 0, 1, 'KICK IN', 'Beta 91', 'Mic split A1', 'red'],
                ['input', 1, 10, 'BASS DI', 'DI Out', 'Mic split B2', 'cyan'],
                ['output', 0, 1, 'WEDGE CHANT', null, 'Retour 1', null],
            ],
            array_map(static fn ($row): array => [
                $row->direction->value,
                $row->position,
                $row->channel,
                $row->name,
                $row->microphone,
                $row->routing,
                $row->colour?->value,
            ], $rows),
        );
    }

    /**
     * The response is the item, so the client that just saved a grid gets the canonical one back
     * (row ids, positions and the hex to paint with) without a second request.
     */
    public function test_the_response_carries_the_saved_grid_inline_on_the_item(): void
    {
        self::mockTime('2026-12-01 10:20:00');
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'inputs' => [['channel' => 3, 'name' => 'SNARE', 'microphone' => 'SM57', 'routing' => 'A3', 'colour' => 'green']],
            'outputs' => [],
        ]);

        $this->assertResponseIsSuccessful();

        $rows = self::getContainer()->get(TechRiderPatchRowRepository::class)->findByItem($item);
        $this->assertCount(1, $rows);

        // Asserted outright, not just echoed into the expected body below: $item is the same
        // managed instance the request mutated, so `update_datetime => $item->updateDatetime`
        // would match itself and pass even if the save stopped touching the timestamp.
        $this->assertEquals(new DateTimeImmutable('2026-12-01 10:20:00'), $item->updateDatetime);
        $this->assertSame(4, $this->storedRevision($item));

        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderItem',
            '@id' => $this->itemUrl($bandSpace, $rider, $item),
            '@type' => 'TechRiderItem',
            'id' => (string) $item->id,
            'band_space_id' => (string) $bandSpace->id,
            'rider_id' => (string) $rider->id,
            'type' => 'patch_list',
            'is_included' => true,
            'is_empty' => false,
            'title' => 'Patch list',
            'content' => null,
            'file' => null,
            'backline' => null,
            'patch_list' => [
                'inputs' => [
                    [
                        'id' => (string) $rows[0]->id,
                        'channel' => 3,
                        'stereo' => false,
                        'name' => 'SNARE',
                        'microphone' => 'SM57',
                        'routing' => 'A3',
                        'colour' => 'green',
                        'colour_hex' => '#16a34a',
                        'element_id' => null,
                        'suggestion' => null,
                        'stand' => null,
                        'phantom_power' => false,
                        'monitor_type' => null,
                        'position' => 0,
                    ],
                ],
                'outputs' => [],
                // The seeded 3, moved on by this save.
                'revision' => 4,
            ],
            'contacts' => null,
            'position' => 0,
            'creation_datetime' => $item->creationDatetime->format(\DateTimeInterface::ATOM),
            'update_datetime' => $item->updateDatetime?->format(\DateTimeInterface::ATOM),
        ]);
    }

    /**
     * A row placed from the stage plot (#1466) keeps its element, the suggestion that made it, its
     * stand and 48V on an input, its monitor on an output, and the response says so.
     */
    public function test_the_stage_plot_fields_are_stored_and_returned(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'inputs' => [[
                'channel' => 1,
                'name' => 'KICK IN',
                'microphone' => 'Beta 91A',
                'element_id' => 'a1b2c3d4-kit-1',
                'suggestion' => 'kick-in',
                'stand' => 'Petit pied perche',
                'phantom_power' => true,
            ]],
            'outputs' => [[
                'channel' => 1,
                'name' => 'RETOUR',
                'element_id' => 'a1b2c3d4-wedge-2',
                'suggestion' => 'monitor',
                'monitor_type' => 'Wedge 15"',
            ]],
        ]);

        $this->assertResponseIsSuccessful();

        $rows = self::getContainer()->get(TechRiderPatchRowRepository::class)->findByItem($item);
        $this->assertCount(2, $rows);

        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderItem',
            '@id' => $this->itemUrl($bandSpace, $rider, $item),
            '@type' => 'TechRiderItem',
            'id' => (string) $item->id,
            'band_space_id' => (string) $bandSpace->id,
            'rider_id' => (string) $rider->id,
            'type' => 'patch_list',
            'is_included' => true,
            'is_empty' => false,
            'title' => 'Patch list',
            'content' => null,
            'file' => null,
            'backline' => null,
            'patch_list' => [
                'inputs' => [
                    [
                        'id' => (string) $rows[0]->id,
                        'channel' => 1,
                        'stereo' => false,
                        'name' => 'KICK IN',
                        'microphone' => 'Beta 91A',
                        'routing' => null,
                        'colour' => null,
                        'colour_hex' => null,
                        'element_id' => 'a1b2c3d4-kit-1',
                        'suggestion' => 'kick-in',
                        'stand' => 'Petit pied perche',
                        'phantom_power' => true,
                        'monitor_type' => null,
                        'position' => 0,
                    ],
                ],
                'outputs' => [
                    [
                        'id' => (string) $rows[1]->id,
                        'channel' => 1,
                        'stereo' => false,
                        'name' => 'RETOUR',
                        'microphone' => null,
                        'routing' => null,
                        'colour' => null,
                        'colour_hex' => null,
                        'element_id' => 'a1b2c3d4-wedge-2',
                        'suggestion' => 'monitor',
                        'stand' => null,
                        'phantom_power' => false,
                        'monitor_type' => 'Wedge 15"',
                        'position' => 0,
                    ],
                ],
                'revision' => 4,
            ],
            'contacts' => null,
            'position' => 0,
            'creation_datetime' => $item->creationDatetime->format(\DateTimeInterface::ATOM),
            'update_datetime' => $item->updateDatetime?->format(\DateTimeInterface::ATOM),
        ]);
    }

    /** A client written before #1466, the Flutter app's included, knows none of them: still a valid save. */
    public function test_a_row_without_the_stage_plot_fields_is_accepted(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'inputs' => [['channel' => 4, 'name' => 'SNARE', 'microphone' => 'SM57']],
            'outputs' => [['channel' => 2, 'name' => 'WEDGE']],
        ]);

        $this->assertResponseIsSuccessful();

        $rows = self::getContainer()->get(TechRiderPatchRowRepository::class)->findByItem($item);
        $this->assertSame(
            [['input', null, null, null, false, null], ['output', null, null, null, false, null]],
            array_map(static fn ($row): array => [
                $row->direction->value,
                $row->elementId,
                $row->suggestion,
                $row->stand,
                $row->phantomPower,
                $row->monitorType,
            ], $rows),
        );
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function overLengthFieldProvider(): iterable
    {
        yield 'element_id' => ['element_id', TechRiderPatchRows::MAX_ELEMENT_ID_LENGTH];
        yield 'suggestion' => ['suggestion', TechRiderPatchRows::MAX_SUGGESTION_LENGTH];
        yield 'stand' => ['stand', TechRiderPatchRows::MAX_STAND_LENGTH];
        yield 'monitor_type' => ['monitor_type', TechRiderPatchRows::MAX_MONITOR_TYPE_LENGTH];
    }

    #[DataProvider('overLengthFieldProvider')]
    public function test_an_over_length_stage_plot_field_is_refused(string $field, int $limit): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();
        $this->seedRows($item, [['input', 1, 'KICK']]);

        $this->put($user, $bandSpace, $rider, $item, [
            'inputs' => [['channel' => 1, $field => str_repeat('é', $limit + 1)]],
            'outputs' => [],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . TechRiderPatchRows::ERROR_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => "inputs[0].{$field}",
                    'message' => "Ce champ ne peut pas dépasser {$limit} caractères",
                    'code' => TechRiderPatchRows::ERROR_CODE,
                ],
            ],
            'detail' => "inputs[0].{$field}: Ce champ ne peut pas dépasser {$limit} caractères",
            'type' => '/validation_errors/' . TechRiderPatchRows::ERROR_CODE,
            'title' => 'An error occurred',
            'description' => "inputs[0].{$field}: Ce champ ne peut pas dépasser {$limit} caractères",
        ]);

        $this->assertSame(
            [['input', 1, 'KICK']],
            array_map(
                static fn ($row): array => [$row->direction->value, $row->channel, $row->name],
                self::getContainer()->get(TechRiderPatchRowRepository::class)->findByItem($item),
            ),
        );
    }

    /**
     * @return iterable<string, array{string, mixed, string}>
     */
    public static function wronglyTypedFieldProvider(): iterable
    {
        yield 'phantom_power as a string' => ['phantom_power', 'oui', 'Ce champ doit valoir vrai ou faux'];
        yield 'phantom_power as a number' => ['phantom_power', 1, 'Ce champ doit valoir vrai ou faux'];
        yield 'element_id as a number' => ['element_id', 42, 'Ce champ doit être du texte'];
        yield 'stand as a list' => ['stand', ['Pince'], 'Ce champ doit être du texte'];
        yield 'monitor_type as a boolean' => ['monitor_type', true, 'Ce champ doit être du texte'];
    }

    #[DataProvider('wronglyTypedFieldProvider')]
    public function test_a_wrongly_typed_stage_plot_field_is_refused(string $field, mixed $value, string $message): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'inputs' => [['channel' => 1, $field => $value]],
            'outputs' => [],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . TechRiderPatchRows::ERROR_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => "inputs[0].{$field}",
                    'message' => $message,
                    'code' => TechRiderPatchRows::ERROR_CODE,
                ],
            ],
            'detail' => "inputs[0].{$field}: {$message}",
            'type' => '/validation_errors/' . TechRiderPatchRows::ERROR_CODE,
            'title' => 'An error occurred',
            'description' => "inputs[0].{$field}: {$message}",
        ]);

        $this->assertSame([], self::getContainer()->get(TechRiderPatchRowRepository::class)->findByItem($item));
    }

    /**
     * Two screens write this list since #1466, the plot's dock and the section. A save built on an
     * older read would put back what another member just changed, so it is refused and nothing moves.
     */
    public function test_a_save_built_on_an_older_revision_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();
        $this->seedRows($item, [['input', 1, 'KICK IN']]);

        $this->put($user, $bandSpace, $rider, $item, [
            'inputs' => [['channel' => 1, 'name' => 'Écrasé']],
            'outputs' => [],
            'revision' => 2,
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/409',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => "La liste de patch a été modifiée par un autre membre. Elle vient d'être rechargée : refaites votre dernière modification.",
            'status' => 409,
            'type' => '/errors/409',
            'description' => "La liste de patch a été modifiée par un autre membre. Elle vient d'être rechargée : refaites votre dernière modification.",
        ]);

        $this->assertSame(
            [['input', 1, 'KICK IN']],
            array_map(
                static fn ($row): array => [$row->direction->value, $row->channel, $row->name],
                self::getContainer()->get(TechRiderPatchRowRepository::class)->findByItem($item),
            ),
        );
        $this->assertSame(self::STORED_REVISION, $this->storedRevision($item));
    }

    /**
     * Two saves of the same revision a moment apart (#1493): the other one committed after this
     * request loaded the item, so the item in memory still says 3. The stored revision decides.
     */
    public function test_a_save_of_a_revision_another_save_just_used_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();
        $this->seedRows($item, [['input', 1, 'KICK IN']]);
        // The other save, behind the loaded item's back.
        self::getContainer()->get(TechRiderItemRepository::class)->incrementRowsRevision($item, self::STORED_REVISION);

        $this->put($user, $bandSpace, $rider, $item, [
            'inputs' => [['channel' => 1, 'name' => 'Écrasé']],
            'outputs' => [],
            'revision' => self::STORED_REVISION,
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/409',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => "La liste de patch a été modifiée par un autre membre. Elle vient d'être rechargée : refaites votre dernière modification.",
            'status' => 409,
            'type' => '/errors/409',
            'description' => "La liste de patch a été modifiée par un autre membre. Elle vient d'être rechargée : refaites votre dernière modification.",
        ]);

        $this->assertSame(
            [['input', 1, 'KICK IN']],
            array_map(
                static fn ($row): array => [$row->direction->value, $row->channel, $row->name],
                self::getContainer()->get(TechRiderPatchRowRepository::class)->findByItem($item),
            ),
        );
        $this->assertSame(4, $this->storedRevision($item));
    }

    /** No revision is a client that never read a save, so it cannot write over one. */
    public function test_a_save_without_a_revision_over_a_saved_list_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'PUT',
            $this->itemUrl($bandSpace, $rider, $item) . '/patch_list',
            ['inputs' => [['channel' => 1, 'name' => 'KICK']], 'outputs' => []],
            self::HEADERS,
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/409',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => "La liste de patch a été modifiée par un autre membre. Elle vient d'être rechargée : refaites votre dernière modification.",
            'status' => 409,
            'type' => '/errors/409',
            'description' => "La liste de patch a été modifiée par un autre membre. Elle vient d'être rechargée : refaites votre dernière modification.",
        ]);

        $this->assertSame([], self::getContainer()->get(TechRiderPatchRowRepository::class)->findByItem($item));
    }

    /**
     * A teammate renaming the section, or taking it out of the PDF, while a member types in the grid
     * (#1493): the rows did not change, so the member's save goes through.
     */
    public function test_a_rename_between_read_and_save_is_accepted(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();
        $item->title = 'Patch renommé';
        $item->isIncluded = false;
        $item->updateDatetime = new DateTimeImmutable('2026-12-01 10:20:00');
        self::getContainer()->get('doctrine.orm.entity_manager')->flush();

        $this->put($user, $bandSpace, $rider, $item, [
            'inputs' => [['channel' => 1, 'name' => 'KICK']],
            'outputs' => [],
            'revision' => self::STORED_REVISION,
        ]);

        $this->assertResponseIsSuccessful();
        $rows = self::getContainer()->get(TechRiderPatchRowRepository::class)->findByItem($item);
        $this->assertCount(1, $rows);

        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderItem',
            '@id' => $this->itemUrl($bandSpace, $rider, $item),
            '@type' => 'TechRiderItem',
            'id' => (string) $item->id,
            'band_space_id' => (string) $bandSpace->id,
            'rider_id' => (string) $rider->id,
            'type' => 'patch_list',
            'is_included' => false,
            'is_empty' => false,
            'title' => 'Patch renommé',
            'content' => null,
            'file' => null,
            'backline' => null,
            'patch_list' => [
                'inputs' => [
                    [
                        'id' => (string) $rows[0]->id,
                        'channel' => 1,
                        'stereo' => false,
                        'name' => 'KICK',
                        'microphone' => null,
                        'routing' => null,
                        'colour' => null,
                        'colour_hex' => null,
                        'element_id' => null,
                        'suggestion' => null,
                        'stand' => null,
                        'phantom_power' => false,
                        'monitor_type' => null,
                        'position' => 0,
                    ],
                ],
                'outputs' => [],
                'revision' => 4,
            ],
            'contacts' => null,
            'position' => 0,
            'creation_datetime' => $item->creationDatetime->format(\DateTimeInterface::ATOM),
            'update_datetime' => $item->updateDatetime?->format(\DateTimeInterface::ATOM),
        ]);
    }

    /** A list nobody has saved yet is at revision 0, which a missing revision reads as. */
    public function test_the_first_save_of_a_list_needs_no_revision(): void
    {
        [$user, $bandSpace, $rider] = $this->seed();
        $fresh = TechRiderItemFactory::new([
            'techRider' => $rider,
            'type' => TechRiderItemType::PatchList,
            'title' => 'Acoustique',
            'position' => 1,
        ])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'PUT',
            $this->itemUrl($bandSpace, $rider, $fresh) . '/patch_list',
            ['inputs' => [['channel' => 1, 'name' => 'GTR']], 'outputs' => []],
            self::HEADERS,
        );

        $this->assertResponseIsSuccessful();
        $this->assertCount(1, self::getContainer()->get(TechRiderPatchRowRepository::class)->findByItem($fresh));
        $this->assertSame(1, $this->storedRevision($fresh));
    }

    /**
     * A save replaces, it does not append. Without this, saving an edited grid would leave the
     * band with both versions interleaved.
     *
     * The earlier list is seeded rather than saved through the API, because loginUser() only
     * survives one request. That also makes this a stronger test: it does not rest on a first
     * save having worked.
     */
    public function test_a_save_replaces_the_stored_list_rather_than_appending_to_it(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();
        $this->seedRows($item, [['input', 1, 'Ancien'], ['input', 2, 'Autre ancien'], ['output', 1, 'Ancien retour']]);

        $this->put($user, $bandSpace, $rider, $item, [
            'inputs' => [['channel' => 5, 'name' => 'Nouveau']],
            'outputs' => [],
        ]);

        $this->assertResponseIsSuccessful();

        $rows = self::getContainer()->get(TechRiderPatchRowRepository::class)->findByItem($item);
        $this->assertSame(
            [['input', 5, 'Nouveau']],
            array_map(
                static fn ($row): array => [$row->direction->value, $row->channel, $row->name],
                $rows,
            ),
        );
    }

    /**
     * Position comes from the order rows arrive in, never from what the client labels them.
     *
     * A JSON object with numeric keys deserialises into the same array property that a JSON
     * array does, so without normalising, these keys would become the stored positions. Probed
     * before it was fixed: the row below landed at position 5.
     */
    public function test_object_keys_in_the_payload_do_not_become_positions(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->client->loginUser($user);
        $this->client->request(
            'PUT',
            $this->itemUrl($bandSpace, $rider, $item) . '/patch_list',
            [],
            [],
            self::HEADERS,
            sprintf(
                '{"inputs": {"5": {"channel": 9, "name": "KICK"}}, "outputs": [], "revision": %d}',
                $item->rowsRevision,
            ),
        );

        $this->assertResponseIsSuccessful();

        $rows = self::getContainer()->get(TechRiderPatchRowRepository::class)->findByItem($item);
        $this->assertSame([[9, 0]], array_map(
            static fn ($row): array => [$row->channel, $row->position],
            $rows,
        ));
    }

    /** Clearing a list the band no longer needs is a save, not a delete of the item. */
    public function test_empty_arrays_clear_both_lists(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();
        $this->seedRows($item, [['input', 1, 'KICK'], ['output', 1, 'WEDGE']]);

        $this->put($user, $bandSpace, $rider, $item, ['inputs' => [], 'outputs' => []]);

        $this->assertResponseIsSuccessful();
        $this->assertSame([], self::getContainer()->get(TechRiderPatchRowRepository::class)->findByItem($item));
    }

    /**
     * The failure mode this endpoint exists to avoid. Validation runs before the processor, so a
     * refused save cannot have deleted anything, and that is asserted by reading the list back
     * rather than trusted from the ordering of the code.
     */
    public function test_a_refused_save_leaves_the_previously_saved_list_intact(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();
        $this->seedRows($item, [['input', 1, 'KICK IN'], ['input', 2, 'SNARE'], ['output', 1, 'WEDGE']]);

        $this->put($user, $bandSpace, $rider, $item, [
            'inputs' => [['channel' => 7, 'name' => 'Valide'], ['channel' => 7, 'name' => 'Doublon']],
            'outputs' => [],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . TechRiderPatchRows::ERROR_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'inputs',
                    'message' => 'Le numéro de canal 7 apparaît plusieurs fois',
                    'code' => TechRiderPatchRows::ERROR_CODE,
                ],
            ],
            'detail' => 'inputs: Le numéro de canal 7 apparaît plusieurs fois',
            'type' => '/validation_errors/' . TechRiderPatchRows::ERROR_CODE,
            'title' => 'An error occurred',
            'description' => 'inputs: Le numéro de canal 7 apparaît plusieurs fois',
        ]);

        $rows = self::getContainer()->get(TechRiderPatchRowRepository::class)->findByItem($item);
        $this->assertSame(
            [['input', 1, 'KICK IN'], ['input', 2, 'SNARE'], ['output', 1, 'WEDGE']],
            array_map(
                static fn ($row): array => [$row->direction->value, $row->channel, $row->name],
                $rows,
            ),
        );
    }

    /**
     * Uniqueness is per direction. A bass DI on input 10 and a wedge on output 10 are different
     * things, and refusing that would make a normal list unsaveable.
     */
    public function test_the_same_channel_number_in_both_directions_is_accepted(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'inputs' => [['channel' => 10, 'name' => 'BASS DI']],
            'outputs' => [['channel' => 10, 'name' => 'WEDGE BASSE']],
        ]);

        $this->assertResponseIsSuccessful();
        $this->assertCount(2, self::getContainer()->get(TechRiderPatchRowRepository::class)->findByItem($item));
    }

    /** The cap itself is allowed: a 64 channel rack is the case the limit was sized for. */
    public function test_exactly_the_cap_in_one_direction_is_accepted(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $rows = [];
        for ($channel = 1; $channel <= TechRiderPatchRows::MAX_ROWS_PER_DIRECTION; $channel++) {
            $rows[] = ['channel' => $channel, 'name' => 'Canal ' . $channel];
        }

        $this->put($user, $bandSpace, $rider, $item, ['inputs' => $rows, 'outputs' => []]);

        $this->assertResponseIsSuccessful();
        $this->assertCount(
            TechRiderPatchRows::MAX_ROWS_PER_DIRECTION,
            self::getContainer()->get(TechRiderPatchRowRepository::class)->findByItem($item),
        );
    }

    public function test_more_rows_than_the_cap_in_one_direction_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $rows = [];
        for ($channel = 1; $channel <= TechRiderPatchRows::MAX_ROWS_PER_DIRECTION + 1; $channel++) {
            $rows[] = ['channel' => $channel, 'name' => 'Canal ' . $channel];
        }

        $this->put($user, $bandSpace, $rider, $item, ['inputs' => $rows, 'outputs' => []]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . TechRiderPatchRows::ERROR_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'inputs',
                    'message' => 'Une liste ne peut pas dépasser 64 lignes',
                    'code' => TechRiderPatchRows::ERROR_CODE,
                ],
            ],
            'detail' => 'inputs: Une liste ne peut pas dépasser 64 lignes',
            'type' => '/validation_errors/' . TechRiderPatchRows::ERROR_CODE,
            'title' => 'An error occurred',
            'description' => 'inputs: Une liste ne peut pas dépasser 64 lignes',
        ]);
    }

    /** A stereo pair is one source on two channels (#1099): stored as its first channel and a flag. */
    public function test_a_stereo_row_is_saved_and_returned(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'inputs' => [
                ['channel' => 8, 'stereo' => true, 'name' => 'CLAVIER L/R', 'microphone' => 'DI stéréo'],
                ['channel' => 10, 'name' => 'CHANT'],
            ],
            'outputs' => [],
        ]);

        $this->assertResponseIsSuccessful();
        $rows = self::getContainer()->get(TechRiderPatchRowRepository::class)->findByItem($item);
        $this->assertSame(
            [[8, true, 'CLAVIER L/R'], [10, false, 'CHANT']],
            array_map(static fn ($row): array => [$row->channel, $row->stereo, $row->name], $rows),
        );
    }

    /** 8 stereo takes 9 as well, so a mono 9 is the same mistake as two rows on 9. */
    public function test_a_stereo_row_colliding_with_the_next_channel_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'inputs' => [['channel' => 8, 'stereo' => true, 'name' => 'CLAVIER'], ['channel' => 9, 'name' => 'CHANT']],
            'outputs' => [],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . TechRiderPatchRows::ERROR_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'inputs',
                    'message' => 'Le numéro de canal 9 apparaît plusieurs fois',
                    'code' => TechRiderPatchRows::ERROR_CODE,
                ],
            ],
            'detail' => 'inputs: Le numéro de canal 9 apparaît plusieurs fois',
            'type' => '/validation_errors/' . TechRiderPatchRows::ERROR_CODE,
            'title' => 'An error occurred',
            'description' => 'inputs: Le numéro de canal 9 apparaît plusieurs fois',
        ]);
    }

    public function test_a_stereo_row_on_the_last_channel_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'inputs' => [['channel' => TechRiderPatchRows::MAX_CHANNEL, 'stereo' => true]],
            'outputs' => [],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . TechRiderPatchRows::ERROR_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'inputs[0].channel',
                    'message' => 'Une paire stéréo occupe deux canaux : elle doit commencer au plus au canal 998',
                    'code' => TechRiderPatchRows::ERROR_CODE,
                ],
            ],
            'detail' => 'inputs[0].channel: Une paire stéréo occupe deux canaux : elle doit commencer au plus au canal 998',
            'type' => '/validation_errors/' . TechRiderPatchRows::ERROR_CODE,
            'title' => 'An error occurred',
            'description' => 'inputs[0].channel: Une paire stéréo occupe deux canaux : elle doit commencer au plus au canal 998',
        ]);
    }

    public function test_a_stereo_flag_that_is_not_a_boolean_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'inputs' => [['channel' => 1, 'stereo' => 'yes']],
            'outputs' => [],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . TechRiderPatchRows::ERROR_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'inputs[0].stereo',
                    'message' => 'Ce champ doit valoir vrai ou faux',
                    'code' => TechRiderPatchRows::ERROR_CODE,
                ],
            ],
            'detail' => 'inputs[0].stereo: Ce champ doit valoir vrai ou faux',
            'type' => '/validation_errors/' . TechRiderPatchRows::ERROR_CODE,
            'title' => 'An error occurred',
            'description' => 'inputs[0].stereo: Ce champ doit valoir vrai ou faux',
        ]);
    }

    public function test_a_channel_outside_the_allowed_range_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'inputs' => [['channel' => 0, 'name' => 'Canal zéro']],
            'outputs' => [],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . TechRiderPatchRows::ERROR_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'inputs[0].channel',
                    'message' => 'Le numéro de canal doit être compris entre 1 et 999',
                    'code' => TechRiderPatchRows::ERROR_CODE,
                ],
            ],
            'detail' => 'inputs[0].channel: Le numéro de canal doit être compris entre 1 et 999',
            'type' => '/validation_errors/' . TechRiderPatchRows::ERROR_CODE,
            'title' => 'An error occurred',
            'description' => 'inputs[0].channel: Le numéro de canal doit être compris entre 1 et 999',
        ]);
    }

    public function test_an_unknown_colour_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'inputs' => [['channel' => 1, 'name' => 'KICK', 'colour' => 'chartreuse']],
            'outputs' => [],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . TechRiderPatchRows::ERROR_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'inputs[0].colour',
                    'message' => 'Couleur inconnue',
                    'code' => TechRiderPatchRows::ERROR_CODE,
                ],
            ],
            'detail' => 'inputs[0].colour: Couleur inconnue',
            'type' => '/validation_errors/' . TechRiderPatchRows::ERROR_CODE,
            'title' => 'An error occurred',
            'description' => 'inputs[0].colour: Couleur inconnue',
        ]);
    }

    public function test_an_over_length_field_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'inputs' => [['channel' => 1, 'routing' => str_repeat('é', TechRiderPatchRows::MAX_ROUTING_LENGTH + 1)]],
            'outputs' => [],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . TechRiderPatchRows::ERROR_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'inputs[0].routing',
                    'message' => 'Ce champ ne peut pas dépasser 180 caractères',
                    'code' => TechRiderPatchRows::ERROR_CODE,
                ],
            ],
            'detail' => 'inputs[0].routing: Ce champ ne peut pas dépasser 180 caractères',
            'type' => '/validation_errors/' . TechRiderPatchRows::ERROR_CODE,
            'title' => 'An error occurred',
            'description' => 'inputs[0].routing: Ce champ ne peut pas dépasser 180 caractères',
        ]);
    }

    /**
     * A field the server does not know is refused rather than dropped. `mic` instead of
     * `microphone` would otherwise be answered with a success and a silently empty column.
     */
    public function test_an_unknown_field_in_a_row_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'inputs' => [['channel' => 1, 'mic' => 'SM58']],
            'outputs' => [],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . TechRiderPatchRows::ERROR_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'inputs[0]',
                    'message' => 'Chaque ligne doit être un objet avec un numéro de canal entier',
                    'code' => TechRiderPatchRows::ERROR_CODE,
                ],
            ],
            'detail' => 'inputs[0]: Chaque ligne doit être un objet avec un numéro de canal entier',
            'type' => '/validation_errors/' . TechRiderPatchRows::ERROR_CODE,
            'title' => 'An error occurred',
            'description' => 'inputs[0]: Chaque ligne doit être un objet avec un numéro de canal entier',
        ]);
    }

    /**
     * A grid on a text item is refused rather than stored. It would be a body nothing renders,
     * and the type is what every reader branches on.
     */
    public function test_saving_a_patch_list_on_another_item_type_is_refused(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();
        $rider = TechRiderFactory::new(['bandSpace' => $bandSpace])->create();
        $textItem = TechRiderItemFactory::new([
            'techRider' => $rider,
            'type' => TechRiderItemType::Text,
            'title' => 'Sonorisation',
            'position' => 0,
        ])->create();

        $this->put($user, $bandSpace, $rider, $textItem, [
            'inputs' => [['channel' => 1, 'name' => 'KICK']],
            'outputs' => [],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/422',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Seul un élément de type patch list peut contenir une patch list',
            'status' => 422,
            'type' => '/errors/422',
            'description' => 'Seul un élément de type patch list peut contenir une patch list',
        ]);
    }

    public function test_saving_onto_an_item_of_another_rider_is_not_found(): void
    {
        [$user, $bandSpace, $rider] = $this->seed();
        $otherRider = TechRiderFactory::new(['bandSpace' => $bandSpace])->create();
        $theirItem = TechRiderItemFactory::new([
            'techRider' => $otherRider,
            'type' => TechRiderItemType::PatchList,
            'title' => 'Ailleurs',
            'position' => 0,
        ])->create();

        $this->put($user, $bandSpace, $rider, $theirItem, [
            'inputs' => [['channel' => 1, 'name' => 'KICK']],
            'outputs' => [],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Élément introuvable',
            'status' => 404,
            'type' => '/errors/404',
            'description' => 'Élément introuvable',
        ]);

        $this->assertSame([], self::getContainer()->get(TechRiderPatchRowRepository::class)->findByItem($theirItem));
    }

    public function test_saving_a_patch_list_is_recorded_in_the_activity_feed(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, [
            'inputs' => [['channel' => 1, 'name' => 'KICK'], ['channel' => 2, 'name' => 'SNARE']],
            'outputs' => [['channel' => 1, 'name' => 'WEDGE']],
        ]);
        $this->assertResponseIsSuccessful();

        $activities = self::getContainer()->get(BandSpaceActivityRepository::class)
            ->findForResource($bandSpace, BandSpaceModule::Rider, $item->id);

        $this->assertCount(1, $activities);
        $this->assertSame('rider_patch_list_updated', $activities[0]->type);
        $this->assertSame([
            'rider_name' => 'Rider',
            'title' => 'Patch list',
            'input_count' => 2,
            'output_count' => 1,
        ], $activities[0]->payload);
    }

    /**
     * The grid autosaves on a debounce since #1089, so a save inside the window is folded into the
     * member's existing entry, like rich text. Without it a session of typing would fill the feed.
     *
     * The earlier entry is seeded, again because loginUser() only survives one request.
     */
    public function test_a_save_inside_the_window_is_coalesced_into_the_existing_entry(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();
        $this->seedPatchListActivity($bandSpace, $item, $user, new DateTimeImmutable('-1 minute'));

        $this->put($user, $bandSpace, $rider, $item, ['inputs' => [['channel' => 2]], 'outputs' => []]);

        $this->assertResponseIsSuccessful();
        $this->assertCount(1, self::getContainer()->get(BandSpaceActivityRepository::class)
            ->findForResource($bandSpace, BandSpaceModule::Rider, $item->id));
    }

    /** Past the window the trail resumes, or a grid revisited every week would show one entry forever. */
    public function test_a_save_after_the_window_records_a_new_entry(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();
        $this->seedPatchListActivity($bandSpace, $item, $user, new DateTimeImmutable('-1 hour'));

        $this->put($user, $bandSpace, $rider, $item, ['inputs' => [['channel' => 2]], 'outputs' => []]);

        $this->assertResponseIsSuccessful();
        $this->assertCount(2, self::getContainer()->get(BandSpaceActivityRepository::class)
            ->findForResource($bandSpace, BandSpaceModule::Rider, $item->id));
    }

    public function test_saving_a_patch_list_as_a_non_member_is_forbidden(): void
    {
        [, $bandSpace, $rider, $item] = $this->seed();
        $outsider = UserFactory::new()->create(['username' => 'outsider', 'email' => 'outsider@test.com']);

        $this->put($outsider, $bandSpace, $rider, $item, [
            'inputs' => [['channel' => 1, 'name' => 'KICK']],
            'outputs' => [],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/403',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => "Tu n'es pas membre de ce Band Space",
            'status' => 403,
            'type' => '/errors/403',
            'description' => "Tu n'es pas membre de ce Band Space",
        ]);

        $this->assertSame([], self::getContainer()->get(TechRiderPatchRowRepository::class)->findByItem($item));
    }

    public function test_saving_a_patch_list_is_blocked_when_the_space_is_pending_deletion(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create([
            'deletionScheduledDatetime' => new DateTimeImmutable('+30 days'),
        ]);
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();
        $rider = TechRiderFactory::new(['bandSpace' => $bandSpace, 'name' => 'Rider'])->create();
        $item = TechRiderItemFactory::new([
            'techRider' => $rider,
            'type' => TechRiderItemType::PatchList,
            'title' => 'Patch list',
            'position' => 0,
        ])->create();

        $this->put($user, $bandSpace, $rider, $item, [
            'inputs' => [['channel' => 1, 'name' => 'KICK']],
            'outputs' => [],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/409',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Cet espace est en attente de suppression, les modifications sont désactivées',
            'status' => 409,
            'type' => '/errors/409',
            'description' => 'Cet espace est en attente de suppression, les modifications sont désactivées',
        ]);

        $this->assertSame([], self::getContainer()->get(TechRiderPatchRowRepository::class)->findByItem($item));
    }

    public function test_saving_a_patch_list_on_an_archived_rider_is_blocked(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();
        $rider = TechRiderFactory::new([
            'bandSpace' => $bandSpace,
            'name' => 'Rider',
            'archiveDatetime' => new DateTimeImmutable('-1 day'),
        ])->create();
        $item = TechRiderItemFactory::new([
            'techRider' => $rider,
            'type' => TechRiderItemType::PatchList,
            'title' => 'Patch list',
            'position' => 0,
        ])->create();

        $this->put($user, $bandSpace, $rider, $item, [
            'inputs' => [['channel' => 1, 'name' => 'KICK']],
            'outputs' => [],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/409',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Ce tech rider est archivé, les modifications sont désactivées',
            'status' => 409,
            'type' => '/errors/409',
            'description' => 'Ce tech rider est archivé, les modifications sont désactivées',
        ]);

        $this->assertSame([], self::getContainer()->get(TechRiderPatchRowRepository::class)->findByItem($item));
    }

    /**
     * Deleting the item takes its rows with it. A CASCADE the application never exercises is a
     * CASCADE nobody notices is missing.
     */
    public function test_deleting_the_item_removes_its_rows(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();
        $this->seedRows($item, [['input', 1, 'KICK'], ['output', 1, 'WEDGE']]);
        $itemId = (string) $item->id;

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'DELETE',
            $this->itemUrl($bandSpace, $rider, $item),
            [],
            self::HEADERS,
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);

        $repository = self::getContainer()->get(TechRiderPatchRowRepository::class);
        $this->assertSame([], $repository->createQueryBuilder('r')
            ->where('IDENTITY(r.item) = :itemId')
            ->setParameter('itemId', $itemId)
            ->getQuery()
            ->getResult());
    }

    private function seedPatchListActivity(BandSpace $bandSpace, TechRiderItem $item, User $actor, DateTimeImmutable $when): void
    {
        BandSpaceActivityFactory::new([
            'bandSpace' => $bandSpace,
            'module' => BandSpaceModule::Rider,
            'type' => 'rider_patch_list_updated',
            'resourceId' => (string) $item->id,
            'actor' => $actor,
            'creationDatetime' => $when,
        ])->create();
    }

    /**
     * @return array{User, BandSpace, TechRider, TechRiderItem}
     */
    private function seed(): array
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();
        $rider = TechRiderFactory::new(['bandSpace' => $bandSpace, 'name' => 'Rider'])->create();
        $item = TechRiderItemFactory::new([
            'techRider' => $rider,
            'type' => TechRiderItemType::PatchList,
            'title' => 'Patch list',
            'position' => 0,
            'updateDatetime' => new DateTimeImmutable(self::STORED_UPDATE),
            'rowsRevision' => self::STORED_REVISION,
        ])->create();

        return [$user, $bandSpace, $rider, $item];
    }

    /**
     * Seeds rows directly, so a test about a refused save is not resting on a successful one.
     *
     * @param list<array{0: string, 1: int, 2: string}> $rows direction, channel, name
     */
    private function seedRows(TechRiderItem $item, array $rows): void
    {
        $byDirection = [];
        foreach ($rows as [$direction, $channel, $name]) {
            $position = $byDirection[$direction] ?? 0;
            TechRiderPatchRowFactory::new([
                'item' => $item,
                'direction' => TechRiderPatchDirection::from($direction),
                'channel' => $channel,
                'name' => $name,
                'position' => $position,
            ])->create();
            $byDirection[$direction] = $position + 1;
        }
    }

    /**
     * Sends the list's stored revision, as a client that read it last does, unless the payload names one.
     *
     * @param array<string, mixed> $payload
     */
    private function put(User $user, BandSpace $bandSpace, TechRider $rider, TechRiderItem $item, array $payload): void
    {
        if (!array_key_exists('revision', $payload)) {
            $payload['revision'] = $item->rowsRevision;
        }

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'PUT',
            $this->itemUrl($bandSpace, $rider, $item) . '/patch_list',
            $payload,
            self::HEADERS,
        );
    }

    /** Read from the table: the revision is moved by a query the loaded item never sees. */
    private function storedRevision(TechRiderItem $item): int
    {
        return (int) self::getContainer()->get(TechRiderItemRepository::class)->createQueryBuilder('i')
            ->select('i.rowsRevision')
            ->where('i.id = :id')
            ->setParameter('id', $item->id)
            ->getQuery()
            ->getSingleScalarResult();
    }

    private function itemUrl(BandSpace $bandSpace, TechRider $rider, TechRiderItem $item): string
    {
        return '/api/band_spaces/' . $bandSpace->id . '/tech_riders/' . $rider->id . '/items/' . $item->id;
    }
}
