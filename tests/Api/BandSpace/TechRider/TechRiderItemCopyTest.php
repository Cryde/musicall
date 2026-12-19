<?php declare(strict_types=1);

namespace App\Tests\Api\BandSpace\TechRider;

use App\Entity\BandSpace\BandSpace;
use App\Entity\BandSpace\BandSpaceFile;
use App\Entity\BandSpace\TechRider;
use App\Entity\BandSpace\TechRiderBacklineRow;
use App\Entity\BandSpace\TechRiderItem;
use App\Entity\BandSpace\TechRiderPatchRow;
use App\Entity\User;
use App\Enum\BandSpace\BandSpaceModule;
use App\Enum\BandSpace\TechRiderBacklineProvider;
use App\Enum\BandSpace\TechRiderColour;
use App\Enum\BandSpace\TechRiderItemType;
use App\Enum\BandSpace\TechRiderPatchDirection;
use App\Repository\BandSpace\BandSpaceActivityRepository;
use App\Repository\BandSpace\TechRiderBacklineRowRepository;
use App\Repository\BandSpace\TechRiderItemRepository;
use App\Repository\BandSpace\TechRiderPatchRowRepository;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\BandSpace\File\BandSpaceFileFactory;
use App\Tests\Factory\BandSpace\File\BandSpaceFileVersionFactory;
use App\Tests\Factory\BandSpace\TechRiderBacklineRowFactory;
use App\Tests\Factory\BandSpace\TechRiderFactory;
use App\Tests\Factory\BandSpace\TechRiderItemFactory;
use App\Tests\Factory\BandSpace\TechRiderPatchRowFactory;
use App\Tests\Factory\User\UserFactory;
use DateTimeImmutable;
use DateTimeInterface;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/**
 * « Copier depuis un autre rider » (#1497): last tour's section into this summer's rider, from an
 * archived one as easily as a live one, and a deep copy, so editing one never rewrites the other.
 */
#[ResetDatabase]
class TechRiderItemCopyTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    private const array STAGE_PLOT = [
        'version' => 1,
        'stage' => ['aspect_ratio' => 1.4],
        'elements' => [[
            'id' => 'el-kick',
            'icon' => 'drum_kit',
            'x' => 0.5,
            'y' => 0.3,
            'scale' => 1,
            'rotation' => 0,
            'label' => 'Batterie',
            'colour' => null,
        ], [
            // A version of its entry (#1528) is part of the element, copied with it.
            'id' => 'el-double-kick',
            'icon' => 'kick_drum',
            'x' => 0.3,
            'y' => 0.3,
            'rotation' => 0,
            'label' => 'Grosse caisse',
            'colour' => null,
            'variant' => 'double_pedal_two_toms',
        ]],
        'legend' => [],
    ];

    public function test_a_patch_list_is_copied_with_its_rows_to_the_end_of_the_rider(): void
    {
        [$user, $bandSpace, $source, $target] = $this->seedRiders();
        $patch = TechRiderItemFactory::new([
            'techRider' => $source,
            'type' => TechRiderItemType::PatchList,
            'title' => 'Patch FOH',
            'position' => 0,
            'rowsRevision' => 4,
        ])->create();
        TechRiderPatchRowFactory::new([
            'item' => $patch,
            'channel' => 1,
            'name' => 'KICK',
            'microphone' => 'Beta 91',
            'colour' => TechRiderColour::Red,
            'elementId' => 'el-kick',
            'suggestion' => 'kick_in',
            'stand' => 'Petit pied',
            'phantomPower' => true,
            'position' => 0,
        ])->create();
        TechRiderPatchRowFactory::new([
            'item' => $patch,
            'channel' => 2,
            'stereo' => true,
            'name' => 'OH',
            'routing' => 'Stagebox 2',
            'position' => 1,
        ])->create();
        TechRiderPatchRowFactory::new([
            'item' => $patch,
            'direction' => TechRiderPatchDirection::Output,
            'channel' => 1,
            'name' => 'WEDGE 1',
            'monitorType' => 'Wedge',
            'position' => 0,
        ])->create();

        $this->client->loginUser($user);
        $this->copy($bandSpace, $target, ['source_item_id' => (string) $patch->id]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $copy = $this->copyOf($target);
        [$kick, $overheads, $wedge] = $this->patchRowIds($copy);

        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderItem',
            '@id' => $this->itemUrl($bandSpace, $target, $copy),
            '@type' => 'TechRiderItem',
            'id' => (string) $copy->id,
            'band_space_id' => (string) $bandSpace->id,
            'rider_id' => (string) $target->id,
            'type' => 'patch_list',
            'is_included' => true,
            'is_empty' => false,
            'title' => 'Patch FOH',
            'content' => null,
            'file' => null,
            'patch_list' => [
                'inputs' => [
                    [
                        'id' => $kick,
                        'channel' => 1,
                        'stereo' => false,
                        'name' => 'KICK',
                        'microphone' => 'Beta 91',
                        'routing' => null,
                        'colour' => 'red',
                        'colour_hex' => '#dc2626',
                        'element_id' => 'el-kick',
                        'suggestion' => 'kick_in',
                        'stand' => 'Petit pied',
                        'phantom_power' => true,
                        'monitor_type' => null,
                        'position' => 0,
                    ],
                    [
                        'id' => $overheads,
                        'channel' => 2,
                        'stereo' => true,
                        'name' => 'OH',
                        'microphone' => null,
                        'routing' => 'Stagebox 2',
                        'colour' => null,
                        'colour_hex' => null,
                        'element_id' => null,
                        'suggestion' => null,
                        'stand' => null,
                        'phantom_power' => false,
                        'monitor_type' => null,
                        'position' => 1,
                    ],
                ],
                'outputs' => [
                    [
                        'id' => $wedge,
                        'channel' => 1,
                        'stereo' => false,
                        'name' => 'WEDGE 1',
                        'microphone' => null,
                        'routing' => null,
                        'colour' => null,
                        'colour_hex' => null,
                        'element_id' => null,
                        'suggestion' => null,
                        'stand' => null,
                        'phantom_power' => false,
                        'monitor_type' => 'Wedge',
                        'position' => 0,
                    ],
                ],
                // The source is at 4: the copy's rows have never been saved.
                'revision' => 0,
            ],
            'backline' => null,
            'contacts' => null,
            // After the section the target already holds.
            'position' => 1,
            'creation_datetime' => $copy->creationDatetime->format(DateTimeInterface::ATOM),
            'update_datetime' => null,
        ]);

        // New rows, not the source's.
        $sourceRows = self::getContainer()->get(TechRiderPatchRowRepository::class)->findByItem($patch);
        $sourceRowIds = array_map(static fn (TechRiderPatchRow $row): string => (string) $row->id, $sourceRows);
        $this->assertCount(3, $sourceRowIds);
        $this->assertSame([], array_intersect($sourceRowIds, [$kick, $overheads, $wedge]));

        $activities = self::getContainer()->get(BandSpaceActivityRepository::class)
            ->findForResource($bandSpace, BandSpaceModule::Rider, (string) $copy->id);
        $this->assertCount(1, $activities);
        $this->assertSame('rider_item_added', $activities[0]->type);
        $this->assertSame(['rider_name' => 'Été 2027', 'title' => 'Patch FOH'], $activities[0]->payload);
    }

    public function test_a_backline_is_copied_with_its_rows(): void
    {
        [$user, $bandSpace, $source, $target] = $this->seedRiders();
        $backline = TechRiderItemFactory::new([
            'techRider' => $source,
            'type' => TechRiderItemType::Backline,
            'title' => 'Backline',
            'position' => 0,
        ])->create();
        TechRiderBacklineRowFactory::new([
            'item' => $backline,
            'name' => 'Ampli basse',
            'quantity' => 1,
            'providedBy' => TechRiderBacklineProvider::Band,
            'note' => 'Ampeg SVT',
            'elementId' => 'el-bass',
            'suggestion' => 'bass_amp',
            'position' => 0,
        ])->create();
        TechRiderBacklineRowFactory::new([
            'item' => $backline,
            'name' => 'Pieds de micro',
            'quantity' => 6,
            'position' => 1,
        ])->create();

        $this->client->loginUser($user);
        $this->copy($bandSpace, $target, ['source_item_id' => (string) $backline->id]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $copy = $this->copyOf($target);
        $rows = $copy->backlineRows->toArray();
        usort($rows, static fn (TechRiderBacklineRow $a, TechRiderBacklineRow $b): int => $a->position <=> $b->position);

        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderItem',
            '@id' => $this->itemUrl($bandSpace, $target, $copy),
            '@type' => 'TechRiderItem',
            'id' => (string) $copy->id,
            'band_space_id' => (string) $bandSpace->id,
            'rider_id' => (string) $target->id,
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
                        'name' => 'Ampli basse',
                        'quantity' => 1,
                        'provided_by' => 'band',
                        'note' => 'Ampeg SVT',
                        'element_id' => 'el-bass',
                        'suggestion' => 'bass_amp',
                        'position' => 0,
                    ],
                    [
                        'id' => (string) $rows[1]->id,
                        'name' => 'Pieds de micro',
                        'quantity' => 6,
                        'provided_by' => 'venue',
                        'note' => null,
                        'element_id' => null,
                        'suggestion' => null,
                        'position' => 1,
                    ],
                ],
                'revision' => 0,
            ],
            'contacts' => null,
            'position' => 1,
            'creation_datetime' => $copy->creationDatetime->format(DateTimeInterface::ATOM),
            'update_datetime' => null,
        ]);

        $sourceRows = self::getContainer()->get(TechRiderBacklineRowRepository::class)->findByItem($backline);
        $sourceRowIds = array_map(static fn (TechRiderBacklineRow $row): string => (string) $row->id, $sourceRows);
        $this->assertCount(2, $sourceRowIds);
        $this->assertSame([], array_intersect($sourceRowIds, [(string) $rows[0]->id, (string) $rows[1]->id]));
    }

    /** Copied as is, element ids included, so a patch list copied from the same rider stays linked. */
    public function test_a_stage_plot_is_copied_as_is(): void
    {
        [$user, $bandSpace, $source, $target] = $this->seedRiders();
        $plot = TechRiderItemFactory::new([
            'techRider' => $source,
            'type' => TechRiderItemType::StagePlot,
            'title' => 'Plan de scène',
            'content' => self::STAGE_PLOT,
            'isIncluded' => false,
            'position' => 0,
        ])->create();

        $this->client->loginUser($user);
        $this->copy($bandSpace, $target, ['source_item_id' => (string) $plot->id]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $copy = $this->copyOf($target);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderItem',
            '@id' => $this->itemUrl($bandSpace, $target, $copy),
            '@type' => 'TechRiderItem',
            'id' => (string) $copy->id,
            'band_space_id' => (string) $bandSpace->id,
            'rider_id' => (string) $target->id,
            'type' => 'stage_plot',
            // As a duplicate does: the copy keeps the source's choice.
            'is_included' => false,
            'is_empty' => false,
            'title' => 'Plan de scène',
            'content' => self::STAGE_PLOT,
            'file' => null,
            'patch_list' => null,
            'backline' => null,
            'contacts' => null,
            'position' => 1,
            'creation_datetime' => $copy->creationDatetime->format(DateTimeInterface::ATOM),
            'update_datetime' => null,
        ]);
    }

    /** The reference, never the file: no second upload, no quota, one diagram to keep current. */
    public function test_a_file_section_copies_the_reference_and_not_the_file(): void
    {
        [$user, $bandSpace, $source, $target] = $this->seedRiders();
        $file = BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'originalName' => 'schema.png'])->create();
        $file->currentVersion = BandSpaceFileVersionFactory::new([
            'bandSpaceFile' => $file,
            'mimeType' => 'image/png',
            'versionNumber' => 1,
        ])->create();
        $document = TechRiderItemFactory::new([
            'techRider' => $source,
            'type' => TechRiderItemType::Document,
            'title' => 'Schéma',
            'file' => $file,
            'position' => 0,
        ])->create();
        self::getContainer()->get('doctrine')->getManager()->flush();

        $this->client->loginUser($user);
        $this->copy($bandSpace, $target, ['source_item_id' => (string) $document->id]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $copy = $this->copyOf($target);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TechRiderItem',
            '@id' => $this->itemUrl($bandSpace, $target, $copy),
            '@type' => 'TechRiderItem',
            'id' => (string) $copy->id,
            'band_space_id' => (string) $bandSpace->id,
            'rider_id' => (string) $target->id,
            'type' => 'document',
            'is_included' => true,
            'is_empty' => false,
            'title' => 'Schéma',
            'content' => null,
            'file' => [
                'id' => (string) $file->id,
                'original_name' => 'schema.png',
                'mime_type' => 'image/png',
                'is_archived' => false,
                'download_url' => '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/download',
            ],
            'patch_list' => null,
            'backline' => null,
            'contacts' => null,
            'position' => 1,
            'creation_datetime' => $copy->creationDatetime->format(DateTimeInterface::ATOM),
            'update_datetime' => null,
        ]);

        $this->assertSame(1, self::getContainer()->get('doctrine')->getRepository(BandSpaceFile::class)->count([]));
    }

    /**
     * A shallow copy sharing rows would let this summer's edits rewrite last tour's archived rider,
     * so the copy is edited and the source read back from the database.
     */
    public function test_editing_the_copy_leaves_the_source_unchanged(): void
    {
        [$user, $bandSpace, $source, $target] = $this->seedRiders();
        $patch = TechRiderItemFactory::new([
            'techRider' => $source,
            'type' => TechRiderItemType::PatchList,
            'title' => 'Patch FOH',
            'position' => 0,
        ])->create();
        TechRiderPatchRowFactory::new(['item' => $patch, 'channel' => 1, 'name' => 'KICK', 'position' => 0])->create();
        TechRiderPatchRowFactory::new(['item' => $patch, 'channel' => 2, 'name' => 'SNARE', 'position' => 1])->create();
        $sourceId = (string) $patch->id;

        $this->client->loginUser($user);
        $this->copy($bandSpace, $target, ['source_item_id' => $sourceId]);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $copy = $this->copyOf($target);
        $copy->title = 'Patch festival';
        foreach ($copy->patchRows as $row) {
            $row->name = 'MODIFIÉ';
            $row->channel += 10;
        }
        $entityManager = self::getContainer()->get('doctrine')->getManager();
        $entityManager->flush();
        // Read back from the database, where a shared row would show the edit.
        $entityManager->clear();

        $reloaded = $entityManager->find(TechRiderItem::class, $sourceId);
        self::assertInstanceOf(TechRiderItem::class, $reloaded);
        $this->assertSame('Patch FOH', $reloaded->title);
        $rows = $reloaded->patchRows->toArray();
        $this->assertSame(
            [[1, 'KICK'], [2, 'SNARE']],
            array_map(static fn (TechRiderPatchRow $row): array => [$row->channel, $row->name], $rows),
        );
    }

    /** Membership of both spaces does not help: the source has to be in the space of the URL. */
    public function test_a_source_item_from_another_band_space_is_not_found(): void
    {
        [$user, $bandSpace, , $target] = $this->seedRiders();
        $elsewhere = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $elsewhere, 'user' => $user])->create();
        $theirs = TechRiderItemFactory::new([
            'techRider' => TechRiderFactory::new(['bandSpace' => $elsewhere]),
            'title' => 'Ailleurs',
            'position' => 0,
        ])->create();

        $this->client->loginUser($user);
        $this->copy($bandSpace, $target, ['source_item_id' => (string) $theirs->id]);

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
        $this->assertCount(1, self::getContainer()->get(TechRiderItemRepository::class)->findByRider($target));
    }

    public function test_a_target_rider_from_another_band_space_is_not_found(): void
    {
        [$user, $bandSpace, $source] = $this->seedRiders();
        $item = TechRiderItemFactory::new(['techRider' => $source, 'title' => 'Loges', 'position' => 0])->create();
        $elsewhere = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $elsewhere, 'user' => $user])->create();
        $theirs = TechRiderFactory::new(['bandSpace' => $elsewhere])->create();

        $this->client->loginUser($user);
        $this->copy($bandSpace, $theirs, ['source_item_id' => (string) $item->id]);

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Tech rider introuvable',
            'status' => 404,
            'type' => '/errors/404',
            'description' => 'Tech rider introuvable',
        ]);
    }

    public function test_a_missing_source_is_refused(): void
    {
        [$user, $bandSpace, , $target] = $this->seedRiders();

        $this->client->loginUser($user);
        $this->copy($bandSpace, $target, []);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/c1051bb4-d103-4f74-8988-acbcafc7fdc3',
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'source_item_id',
                    'message' => 'Choisis la section à copier',
                    'code' => 'c1051bb4-d103-4f74-8988-acbcafc7fdc3',
                ],
            ],
            'detail' => 'source_item_id: Choisis la section à copier',
            'type' => '/validation_errors/c1051bb4-d103-4f74-8988-acbcafc7fdc3',
            'title' => 'An error occurred',
            'description' => 'source_item_id: Choisis la section à copier',
        ]);
    }

    public function test_a_source_that_is_not_an_identifier_is_refused(): void
    {
        [$user, $bandSpace, , $target] = $this->seedRiders();

        $this->client->loginUser($user);
        $this->copy($bandSpace, $target, ['source_item_id' => 'patch']);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/51120b12-a2bc-41bf-aa53-cd73daf330d0',
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'source_item_id',
                    'message' => 'Identifiant invalide',
                    'code' => '51120b12-a2bc-41bf-aa53-cd73daf330d0',
                ],
            ],
            'detail' => 'source_item_id: Identifiant invalide',
            'type' => '/validation_errors/51120b12-a2bc-41bf-aa53-cd73daf330d0',
            'title' => 'An error occurred',
            'description' => 'source_item_id: Identifiant invalide',
        ]);
    }

    public function test_a_non_member_is_refused(): void
    {
        [, $bandSpace, $source, $target] = $this->seedRiders();
        $item = TechRiderItemFactory::new(['techRider' => $source, 'title' => 'Loges', 'position' => 0])->create();
        $outsider = UserFactory::new()->create(['username' => 'outsider', 'email' => 'outsider@test.com']);

        $this->client->loginUser($outsider);
        $this->copy($bandSpace, $target, ['source_item_id' => (string) $item->id]);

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
    }

    public function test_a_space_pending_deletion_refuses_the_copy(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create([
            'deletionScheduledDatetime' => new DateTimeImmutable('+30 days'),
        ]);
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();
        $source = TechRiderFactory::new(['bandSpace' => $bandSpace])->create();
        $item = TechRiderItemFactory::new(['techRider' => $source, 'title' => 'Loges', 'position' => 0])->create();
        $target = TechRiderFactory::new(['bandSpace' => $bandSpace])->create();

        $this->client->loginUser($user);
        $this->copy($bandSpace, $target, ['source_item_id' => (string) $item->id]);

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
    }

    /** The archive is a source, never a target. */
    public function test_an_archived_rider_takes_no_copy(): void
    {
        [$user, $bandSpace, $archived, $live] = $this->seedRiders();
        $item = TechRiderItemFactory::new(['techRider' => $live, 'title' => 'Loges', 'position' => 1])->create();

        $this->client->loginUser($user);
        $this->copy($bandSpace, $archived, ['source_item_id' => (string) $item->id]);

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
    }

    /**
     * Last tour's rider, archived, and this summer's, which already holds a section.
     *
     * @return array{User, BandSpace, TechRider, TechRider}
     */
    private function seedRiders(): array
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();
        $source = TechRiderFactory::new([
            'bandSpace' => $bandSpace,
            'name' => 'Tournée 2026',
            'archiveDatetime' => new DateTimeImmutable('2026-10-01T10:00:00+00:00'),
        ])->create();
        $target = TechRiderFactory::new(['bandSpace' => $bandSpace, 'name' => 'Été 2027'])->create();
        TechRiderItemFactory::new(['techRider' => $target, 'title' => 'Loges', 'position' => 0])->create();

        return [$user, $bandSpace, $source, $target];
    }

    private function copyOf(TechRider $target): TechRiderItem
    {
        $items = self::getContainer()->get(TechRiderItemRepository::class)->findByRider($target);
        self::assertCount(2, $items);

        return $items[1];
    }

    /** @return list<string> the inputs by position, then the outputs */
    private function patchRowIds(TechRiderItem $item): array
    {
        $rows = $item->patchRows->toArray();
        usort(
            $rows,
            static fn (TechRiderPatchRow $a, TechRiderPatchRow $b): int => [$a->direction->value, $a->position] <=> [$b->direction->value, $b->position],
        );

        return array_map(static fn (TechRiderPatchRow $row): string => (string) $row->id, $rows);
    }

    private function itemUrl(BandSpace $bandSpace, TechRider $rider, TechRiderItem $item): string
    {
        return '/api/band_spaces/' . $bandSpace->id . '/tech_riders/' . $rider->id . '/items/' . $item->id;
    }

    /** @param array<string, mixed> $body */
    private function copy(BandSpace $bandSpace, TechRider $target, array $body): void
    {
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/tech_riders/' . $target->id . '/items/copy',
            $body,
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'],
        );
    }
}
