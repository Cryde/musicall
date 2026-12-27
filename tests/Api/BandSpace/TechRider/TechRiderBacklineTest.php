<?php declare(strict_types=1);

namespace App\Tests\Api\BandSpace\TechRider;

use App\Entity\BandSpace\BandSpace;
use App\Entity\BandSpace\TechRider;
use App\Entity\BandSpace\TechRiderItem;
use App\Entity\User;
use App\Enum\BandSpace\BandSpaceModule;
use App\Enum\BandSpace\TechRiderBacklineProvider;
use App\Enum\BandSpace\TechRiderItemType;
use App\Repository\BandSpace\BandSpaceActivityRepository;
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
use App\Tests\Factory\User\UserFactory;
use App\Validator\BandSpace\TechRider\TechRiderBacklineRows;
use DateTimeImmutable;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/**
 * The backline section (#1467): what the venue has to provide and what the band brings. Saved as a
 * whole list like the patch list, from the section editor and from the stage plot.
 */
#[ResetDatabase]
class TechRiderBacklineTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;
    use ClockSensitiveTrait;

    private const array HEADERS = [
        'CONTENT_TYPE' => 'application/ld+json',
        'HTTP_ACCEPT' => 'application/ld+json',
    ];

    private const string STORED_UPDATE = '2026-12-01 10:15:30';

    /** The seeded list's revision, which a client that read it sends back. */
    private const int STORED_REVISION = 3;

    private const string UNKNOWN_ITEM_ID = '0b9c4f3e-7d21-4a6b-9e58-2f1d3c4b5a69';

    public function test_adding_a_backline_section(): void
    {
        [$user, $bandSpace, $rider] = $this->seed();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/tech_riders/' . $rider->id . '/items',
            ['title' => 'Backline', 'type' => 'backline'],
            self::HEADERS,
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $created = self::getContainer()->get(TechRiderItemRepository::class)->findByRider($rider)[1];
        $this->assertSame(TechRiderItemType::Backline, $created->type);

        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderItem',
            '@id' => $this->itemUrl($bandSpace, $rider, $created),
            '@type' => 'TechRiderItem',
            'id' => (string) $created->id,
            'band_space_id' => (string) $bandSpace->id,
            'rider_id' => (string) $rider->id,
            'type' => 'backline',
            'is_included' => true,
            // No line yet, so the PDF leaves it out and the editor marks it.
            'is_empty' => true,
            'title' => 'Backline',
            'content' => null,
            'file' => null,
            'patch_list' => null,
            'backline' => ['rows' => [], 'revision' => 0],
            'contacts' => null,
            'position' => 1,
            'creation_datetime' => $created->creationDatetime->format(\DateTimeInterface::ATOM),
            'update_datetime' => null,
        ]);
    }

    public function test_saving_a_backline_stores_and_returns_its_rows(): void
    {
        self::mockTime('2026-12-01 10:20:00');
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, ['rows' => [
            ['name' => ' Siège de batterie ', 'quantity' => 1, 'provided_by' => 'band', 'note' => '', 'element_id' => 'el-kit', 'suggestion' => 'throne'],
            ['name' => 'Ampli basse', 'quantity' => 2, 'provided_by' => 'venue', 'note' => 'Ampeg SVT ou équivalent'],
            // Left out, the quantity is one and the venue provides it.
            ['name' => 'Tapis'],
        ]]);

        $this->assertResponseIsSuccessful();

        $rows = self::getContainer()->get(TechRiderBacklineRowRepository::class)->findByItem($item);
        $this->assertSame(
            [
                [0, 'Siège de batterie', 1, 'band', null, 'el-kit', 'throne'],
                [1, 'Ampli basse', 2, 'venue', 'Ampeg SVT ou équivalent', null, null],
                [2, 'Tapis', 1, 'venue', null, null, null],
            ],
            array_map(static fn ($row): array => [
                $row->position,
                $row->name,
                $row->quantity,
                $row->providedBy->value,
                $row->note,
                $row->elementId,
                $row->suggestion,
            ], $rows),
        );
        // Asserted outright: $item is the instance the request mutated, so echoing it below proves nothing.
        $this->assertEquals(new DateTimeImmutable('2026-12-01 10:20:00'), $item->updateDatetime);
        $this->assertSame(4, $this->storedRevision($item));

        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderItem',
            '@id' => $this->itemUrl($bandSpace, $rider, $item),
            '@type' => 'TechRiderItem',
            'id' => (string) $item->id,
            'band_space_id' => (string) $bandSpace->id,
            'rider_id' => (string) $rider->id,
            'type' => 'backline',
            'is_included' => true,
            'is_empty' => false,
            'title' => 'Backline',
            'content' => null,
            'file' => null,
            'patch_list' => null,
            'backline' => [
                'rows' => [
                    [
                        'id' => (string) $rows[0]->id,
                        'name' => 'Siège de batterie',
                        'quantity' => 1,
                        'provided_by' => 'band',
                        'note' => null,
                        'element_id' => 'el-kit',
                        'suggestion' => 'throne',
                        'position' => 0,
                    ],
                    [
                        'id' => (string) $rows[1]->id,
                        'name' => 'Ampli basse',
                        'quantity' => 2,
                        'provided_by' => 'venue',
                        'note' => 'Ampeg SVT ou équivalent',
                        'element_id' => null,
                        'suggestion' => null,
                        'position' => 1,
                    ],
                    [
                        'id' => (string) $rows[2]->id,
                        'name' => 'Tapis',
                        'quantity' => 1,
                        'provided_by' => 'venue',
                        'note' => null,
                        'element_id' => null,
                        'suggestion' => null,
                        'position' => 2,
                    ],
                ],
                // The seeded 3, moved on by this save.
                'revision' => 4,
            ],
            'contacts' => null,
            'position' => 0,
            'creation_datetime' => $item->creationDatetime->format(\DateTimeInterface::ATOM),
            'update_datetime' => $item->updateDatetime?->format(\DateTimeInterface::ATOM),
        ]);
    }

    public function test_a_save_replaces_the_stored_rows(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();
        $this->seedRows($item, ['Ampli guitare', 'Ampli basse']);

        $this->put($user, $bandSpace, $rider, $item, ['rows' => [['name' => 'Clavier']]]);

        $this->assertResponseIsSuccessful();
        $this->assertSame(
            ['Clavier'],
            array_map(
                static fn ($row): string => $row->name,
                self::getContainer()->get(TechRiderBacklineRowRepository::class)->findByItem($item),
            ),
        );
    }

    public function test_a_row_without_a_name_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();
        $this->seedRows($item, ['Ampli basse']);

        $this->put($user, $bandSpace, $rider, $item, ['rows' => [['name' => '   ', 'quantity' => 2]]]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . TechRiderBacklineRows::ERROR_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'rows[0].name',
                    'message' => 'La désignation est obligatoire',
                    'code' => TechRiderBacklineRows::ERROR_CODE,
                ],
            ],
            'detail' => 'rows[0].name: La désignation est obligatoire',
            'type' => '/validation_errors/' . TechRiderBacklineRows::ERROR_CODE,
            'title' => 'An error occurred',
            'description' => 'rows[0].name: La désignation est obligatoire',
        ]);

        // A refused save changes nothing.
        $this->assertSame(
            ['Ampli basse'],
            array_map(
                static fn ($row): string => $row->name,
                self::getContainer()->get(TechRiderBacklineRowRepository::class)->findByItem($item),
            ),
        );
    }

    public function test_a_backline_past_64_rows_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();
        $this->seedRows($item, ['Ampli basse']);

        $this->put($user, $bandSpace, $rider, $item, [
            'rows' => array_fill(0, TechRiderBacklineRows::MAX_ROWS + 1, ['name' => 'Pupitre']),
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . TechRiderBacklineRows::ERROR_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'rows',
                    'message' => 'Un backline ne peut pas dépasser 64 lignes',
                    'code' => TechRiderBacklineRows::ERROR_CODE,
                ],
            ],
            'detail' => 'rows: Un backline ne peut pas dépasser 64 lignes',
            'type' => '/validation_errors/' . TechRiderBacklineRows::ERROR_CODE,
            'title' => 'An error occurred',
            'description' => 'rows: Un backline ne peut pas dépasser 64 lignes',
        ]);
        $this->assertSame(
            ['Ampli basse'],
            array_map(
                static fn ($row): string => $row->name,
                self::getContainer()->get(TechRiderBacklineRowRepository::class)->findByItem($item),
            ),
        );
    }

    public function test_a_quantity_below_one_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, ['rows' => [['name' => 'Ampli basse', 'quantity' => 0]]]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . TechRiderBacklineRows::ERROR_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'rows[0].quantity',
                    'message' => 'La quantité doit être un nombre entier compris entre 1 et 99',
                    'code' => TechRiderBacklineRows::ERROR_CODE,
                ],
            ],
            'detail' => 'rows[0].quantity: La quantité doit être un nombre entier compris entre 1 et 99',
            'type' => '/validation_errors/' . TechRiderBacklineRows::ERROR_CODE,
            'title' => 'An error occurred',
            'description' => 'rows[0].quantity: La quantité doit être un nombre entier compris entre 1 et 99',
        ]);
    }

    public function test_an_unknown_provider_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, ['rows' => [['name' => 'Ampli basse', 'provided_by' => 'promoter']]]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . TechRiderBacklineRows::ERROR_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'rows[0].provided_by',
                    'message' => "« Fourni par » doit valoir l'organisateur ou le groupe",
                    'code' => TechRiderBacklineRows::ERROR_CODE,
                ],
            ],
            'detail' => "rows[0].provided_by: « Fourni par » doit valoir l'organisateur ou le groupe",
            'type' => '/validation_errors/' . TechRiderBacklineRows::ERROR_CODE,
            'title' => 'An error occurred',
            'description' => "rows[0].provided_by: « Fourni par » doit valoir l'organisateur ou le groupe",
        ]);
    }

    /** `qty` instead of `quantity` would otherwise save as a quantity of one. */
    public function test_an_unknown_field_in_a_row_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, ['rows' => [['name' => 'Ampli basse', 'qty' => 2]]]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . TechRiderBacklineRows::ERROR_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'rows[0]',
                    'message' => 'Chaque ligne doit être un objet avec une désignation',
                    'code' => TechRiderBacklineRows::ERROR_CODE,
                ],
            ],
            'detail' => 'rows[0]: Chaque ligne doit être un objet avec une désignation',
            'type' => '/validation_errors/' . TechRiderBacklineRows::ERROR_CODE,
            'title' => 'An error occurred',
            'description' => 'rows[0]: Chaque ligne doit être un objet avec une désignation',
        ]);
    }

    public function test_an_over_length_note_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, ['rows' => [
            ['name' => 'Ampli basse', 'note' => str_repeat('é', TechRiderBacklineRows::MAX_NOTE_LENGTH + 1)],
        ]]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . TechRiderBacklineRows::ERROR_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'rows[0].note',
                    'message' => 'Ce champ ne peut pas dépasser 180 caractères',
                    'code' => TechRiderBacklineRows::ERROR_CODE,
                ],
            ],
            'detail' => 'rows[0].note: Ce champ ne peut pas dépasser 180 caractères',
            'type' => '/validation_errors/' . TechRiderBacklineRows::ERROR_CODE,
            'title' => 'An error occurred',
            'description' => 'rows[0].note: Ce champ ne peut pas dépasser 180 caractères',
        ]);
    }

    public function test_saving_a_backline_as_a_non_member_is_forbidden(): void
    {
        [, $bandSpace, $rider, $item] = $this->seed();
        $outsider = UserFactory::new()->create(['username' => 'outsider', 'email' => 'outsider@test.com']);

        $this->put($outsider, $bandSpace, $rider, $item, ['rows' => [['name' => 'Ampli basse']]]);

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
        $this->assertSame([], self::getContainer()->get(TechRiderBacklineRowRepository::class)->findByItem($item));
    }

    /** The section and the plot both write this list, so a save built on an older read is refused. */
    public function test_a_save_built_on_an_older_revision_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();
        $this->seedRows($item, ['Ampli basse']);

        $this->put($user, $bandSpace, $rider, $item, [
            'rows' => [['name' => 'Écrasé']],
            'revision' => 2,
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/409',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => "Le backline a été modifié par un autre membre. Il vient d'être rechargé : refaites votre dernière modification.",
            'status' => 409,
            'type' => '/errors/409',
            'description' => "Le backline a été modifié par un autre membre. Il vient d'être rechargé : refaites votre dernière modification.",
        ]);
        $this->assertSame(
            ['Ampli basse'],
            array_map(
                static fn ($row): string => $row->name,
                self::getContainer()->get(TechRiderBacklineRowRepository::class)->findByItem($item),
            ),
        );
        $this->assertSame(self::STORED_REVISION, $this->storedRevision($item));
    }

    /** No revision is a client that never read a save, so it cannot write over one. */
    public function test_a_save_without_a_revision_over_a_saved_list_is_refused(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();
        $this->seedRows($item, ['Ampli basse']);

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'PUT',
            $this->itemUrl($bandSpace, $rider, $item) . '/backline',
            ['rows' => [['name' => 'Écrasé']]],
            self::HEADERS,
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/409',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => "Le backline a été modifié par un autre membre. Il vient d'être rechargé : refaites votre dernière modification.",
            'status' => 409,
            'type' => '/errors/409',
            'description' => "Le backline a été modifié par un autre membre. Il vient d'être rechargé : refaites votre dernière modification.",
        ]);
        $this->assertSame(
            ['Ampli basse'],
            array_map(
                static fn ($row): string => $row->name,
                self::getContainer()->get(TechRiderBacklineRowRepository::class)->findByItem($item),
            ),
        );
        $this->assertSame(self::STORED_REVISION, $this->storedRevision($item));
    }

    /** A teammate renaming the section between read and save does not refuse the save (#1493). */
    public function test_a_rename_between_read_and_save_is_accepted(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();
        $item->title = 'Matériel';
        $item->updateDatetime = new DateTimeImmutable('2026-12-01 10:20:00');
        self::getContainer()->get('doctrine.orm.entity_manager')->flush();

        $this->put($user, $bandSpace, $rider, $item, [
            'rows' => [['name' => 'Ampli basse']],
            'revision' => self::STORED_REVISION,
        ]);

        $this->assertResponseIsSuccessful();
        $rows = self::getContainer()->get(TechRiderBacklineRowRepository::class)->findByItem($item);
        $this->assertCount(1, $rows);

        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderItem',
            '@id' => $this->itemUrl($bandSpace, $rider, $item),
            '@type' => 'TechRiderItem',
            'id' => (string) $item->id,
            'band_space_id' => (string) $bandSpace->id,
            'rider_id' => (string) $rider->id,
            'type' => 'backline',
            'is_included' => true,
            'is_empty' => false,
            'title' => 'Matériel',
            'content' => null,
            'file' => null,
            'patch_list' => null,
            'backline' => [
                'rows' => [
                    [
                        'id' => (string) $rows[0]->id,
                        'name' => 'Ampli basse',
                        'quantity' => 1,
                        'provided_by' => 'venue',
                        'note' => null,
                        'element_id' => null,
                        'suggestion' => null,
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

    public function test_the_backline_put_refuses_a_patch_list_item(): void
    {
        [$user, $bandSpace, $rider] = $this->seed();
        $patchItem = TechRiderItemFactory::new([
            'techRider' => $rider,
            'type' => TechRiderItemType::PatchList,
            'title' => 'Patch list',
            'position' => 1,
        ])->create();

        $this->put($user, $bandSpace, $rider, $patchItem, ['rows' => [['name' => 'Ampli basse']]]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/422',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Seul un élément de type backline peut contenir un backline',
            'status' => 422,
            'type' => '/errors/422',
            'description' => 'Seul un élément de type backline peut contenir un backline',
        ]);
        $this->assertSame([], self::getContainer()->get(TechRiderBacklineRowRepository::class)->findByItem($patchItem));
    }

    /** Both types store their rows in a table of their own, and neither PUT may write the other's. */
    public function test_the_patch_list_put_refuses_a_backline_item(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'PUT',
            $this->itemUrl($bandSpace, $rider, $item) . '/patch_list',
            [
                'inputs' => [['channel' => 1, 'name' => 'KICK']],
                'outputs' => [],
                'revision' => $item->rowsRevision,
            ],
            self::HEADERS,
        );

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
        $this->assertSame([], self::getContainer()->get(TechRiderPatchRowRepository::class)->findByItem($item));
    }

    /** The stage plot PUT writes the plot's JSON content, which a backline item has no use for. */
    public function test_the_stage_plot_put_refuses_a_backline_item(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'PUT',
            $this->itemUrl($bandSpace, $rider, $item) . '/stage_plot',
            ['plot' => ['version' => 1, 'elements' => []]],
            self::HEADERS,
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/422',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Seul un élément de type plan de scène peut contenir un plan de scène',
            'status' => 422,
            'type' => '/errors/422',
            'description' => 'Seul un élément de type plan de scène peut contenir un plan de scène',
        ]);
        $this->assertNull(self::getContainer()->get(TechRiderItemRepository::class)->find($item->id)?->content);
    }

    public function test_saving_a_backline_on_an_archived_rider_is_blocked(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed(archived: true);

        $this->put($user, $bandSpace, $rider, $item, ['rows' => [['name' => 'Ampli basse']]]);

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
        $this->assertSame([], self::getContainer()->get(TechRiderBacklineRowRepository::class)->findByItem($item));
    }

    public function test_saving_onto_an_unknown_item_is_not_found(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'PUT',
            '/api/band_spaces/' . $bandSpace->id . '/tech_riders/' . $rider->id . '/items/' . self::UNKNOWN_ITEM_ID . '/backline',
            [
                'rows' => [['name' => 'Ampli basse']],
                'revision' => $item->rowsRevision,
            ],
            self::HEADERS,
        );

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
        $this->assertSame([], self::getContainer()->get(TechRiderBacklineRowRepository::class)->findByItem($item));
    }

    public function test_saving_a_backline_is_recorded_in_the_activity_feed(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();

        $this->put($user, $bandSpace, $rider, $item, ['rows' => [['name' => 'Ampli basse'], ['name' => 'Tapis']]]);
        $this->assertResponseIsSuccessful();

        $activities = self::getContainer()->get(BandSpaceActivityRepository::class)
            ->findForResource($bandSpace, BandSpaceModule::Rider, $item->id);

        $this->assertCount(1, $activities);
        $this->assertSame('rider_backline_updated', $activities[0]->type);
        $this->assertSame([
            'rider_name' => 'Rider',
            'title' => 'Backline',
            'row_count' => 2,
        ], $activities[0]->payload);
    }

    /** Next year's rider keeps its backline, in rows of its own: editing one never rewrites the other. */
    public function test_duplicating_a_rider_copies_its_backline_rows(): void
    {
        [$user, $bandSpace, $rider, $item] = $this->seed();
        TechRiderBacklineRowFactory::new([
            'item' => $item,
            'name' => 'Siège de batterie',
            'quantity' => 1,
            'providedBy' => TechRiderBacklineProvider::Band,
            'note' => 'Réglable',
            'elementId' => 'el-kit',
            'suggestion' => 'throne',
            'position' => 0,
        ])->create();
        TechRiderBacklineRowFactory::new(['item' => $item, 'name' => 'Ampli basse', 'quantity' => 2, 'position' => 1])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/tech_riders/' . $rider->id . '/duplicate',
            ['name' => 'Rider 2027'],
            self::HEADERS,
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $body = $this->getResponseAsArray();
        $copy = self::getContainer()->get(TechRiderRepository::class)->findOneByIdAndBandSpace($body['id'], $bandSpace);
        $this->assertInstanceOf(TechRider::class, $copy);
        $copyItem = self::getContainer()->get(TechRiderItemRepository::class)->findByRider($copy)[0];
        $copyRows = self::getContainer()->get(TechRiderBacklineRowRepository::class)->findByItem($copyItem);
        $sourceRows = self::getContainer()->get(TechRiderBacklineRowRepository::class)->findByItem($item);

        $this->assertSame([], array_intersect(
            array_map(static fn ($row): string => (string) $row->id, $sourceRows),
            array_map(static fn ($row): string => (string) $row->id, $copyRows),
        ));

        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRider',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/tech_riders/' . $copy->id,
            '@type' => 'TechRider',
            'id' => (string) $copy->id,
            'band_space_id' => (string) $bandSpace->id,
            'name' => 'Rider 2027',
            'language' => 'fr',
            'created_by_username' => $user->username,
            'archive_datetime' => null,
            'creation_datetime' => $copy->creationDatetime->format(\DateTimeInterface::ATOM),
            'update_datetime' => null,
            'items' => [
                [
                    '@id' => $this->itemUrl($bandSpace, $copy, $copyItem),
                    '@type' => 'TechRiderItem',
                    'id' => (string) $copyItem->id,
                    'band_space_id' => (string) $bandSpace->id,
                    'rider_id' => (string) $copy->id,
                    'type' => 'backline',
                    'is_included' => true,
                    'is_empty' => false,
                    'title' => 'Backline',
                    'content' => null,
                    'file' => null,
                    'patch_list' => null,
                    'backline' => [
                        'rows' => [
                            [
                                'id' => (string) $copyRows[0]->id,
                                'name' => 'Siège de batterie',
                                'quantity' => 1,
                                'provided_by' => 'band',
                                'note' => 'Réglable',
                                // The plot is copied with its element ids, so the link still holds.
                                'element_id' => 'el-kit',
                                'suggestion' => 'throne',
                                'position' => 0,
                            ],
                            [
                                'id' => (string) $copyRows[1]->id,
                                'name' => 'Ampli basse',
                                'quantity' => 2,
                                'provided_by' => 'venue',
                                'note' => null,
                                'element_id' => null,
                                'suggestion' => null,
                                'position' => 1,
                            ],
                        ],
                        // The source is at 3: the copy's rows have never been saved.
                        'revision' => 0,
                    ],
                    'contacts' => null,
                    'position' => 0,
                    'creation_datetime' => $copyItem->creationDatetime->format(\DateTimeInterface::ATOM),
                    'update_datetime' => null,
                ],
            ],
            'item_count' => 1,
        ]);
    }

    /**
     * @return array{User, BandSpace, TechRider, TechRiderItem}
     */
    private function seed(bool $archived = false): array
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();
        $rider = TechRiderFactory::new([
            'bandSpace' => $bandSpace,
            'name' => 'Rider',
            'archiveDatetime' => $archived ? new DateTimeImmutable('-1 day') : null,
        ])->create();
        $item = TechRiderItemFactory::new([
            'techRider' => $rider,
            'type' => TechRiderItemType::Backline,
            'title' => 'Backline',
            'position' => 0,
            'updateDatetime' => new DateTimeImmutable(self::STORED_UPDATE),
            'rowsRevision' => self::STORED_REVISION,
        ])->create();

        return [$user, $bandSpace, $rider, $item];
    }

    /**
     * Seeds rows directly, so a test about a refused save is not resting on a successful one.
     *
     * @param list<string> $names
     */
    private function seedRows(TechRiderItem $item, array $names): void
    {
        foreach ($names as $position => $name) {
            TechRiderBacklineRowFactory::new(['item' => $item, 'name' => $name, 'position' => $position])->create();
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
            $this->itemUrl($bandSpace, $rider, $item) . '/backline',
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
