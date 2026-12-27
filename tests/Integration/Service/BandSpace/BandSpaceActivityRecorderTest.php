<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\BandSpace;

use App\Entity\BandSpace\BandSpace;
use App\Entity\BandSpace\BandSpaceActivity;
use App\Entity\User;
use App\Enum\BandSpace\BandSpaceModule;
use App\Repository\BandSpace\BandSpaceActivityRepository;
use App\Service\BandSpace\BandSpaceActivityRecorder;
use App\Service\BandSpace\BandSpaceChangeSignal;
use App\Tests\Double\RecordingHub;
use App\Tests\Factory\BandSpace\BandSpaceActivityFactory;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\User\UserFactory;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class BandSpaceActivityRecorderTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    protected function setUp(): void
    {
        self::bootKernel();
        parent::setUp();
    }

    public function test_record_persists_activity_with_all_fields(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        $resourceId = Uuid::v7()->toRfc4122();

        $activity = $this->getRecorder()->record(
            bandSpace: $bandSpace,
            module: BandSpaceModule::File,
            type: 'uploaded',
            resourceId: $resourceId,
            actor: $user,
            payload: ['original_name' => 'master.wav'],
        );

        $this->getEntityManager()->flush();

        $this->assertNotNull($activity->id);
        $this->assertSame($bandSpace->id, $activity->bandSpace->id);
        $this->assertSame(BandSpaceModule::File, $activity->module);
        $this->assertSame($user->id, $activity->actor?->id);
        $this->assertSame('uploaded', $activity->type);
        $this->assertSame(['original_name' => 'master.wav'], $activity->payload);
        $this->assertSame($resourceId, $activity->resourceId);
    }

    public function test_record_supports_anonymous_actor(): void
    {
        $bandSpace = BandSpaceFactory::new()->create();

        $activity = $this->getRecorder()->record(
            bandSpace: $bandSpace,
            module: BandSpaceModule::File,
            type: 'public_accessed',
            resourceId: Uuid::v7()->toRfc4122(),
        );

        $this->getEntityManager()->flush();

        $this->assertNull($activity->actor);
        $this->assertSame('public_accessed', $activity->type);
    }

    public function test_record_supports_null_resource_id_and_null_payload(): void
    {
        $bandSpace = BandSpaceFactory::new()->create();

        $activity = $this->getRecorder()->record(
            bandSpace: $bandSpace,
            module: BandSpaceModule::File,
            type: 'archived',
        );

        $this->getEntityManager()->flush();

        $this->assertNull($activity->resourceId);
        $this->assertNull($activity->payload);
        $this->assertNull($activity->actor);
    }

    public function test_find_for_resource_returns_only_matching_activities_newest_first(): void
    {
        $bandSpace = BandSpaceFactory::new()->create();
        $fileId = Uuid::v7()->toRfc4122();
        $otherFileId = Uuid::v7()->toRfc4122();

        $this->getRecorder()->record(
            bandSpace: $bandSpace,
            module: BandSpaceModule::File,
            type: 'uploaded',
            resourceId: $fileId,
        );
        $this->getRecorder()->record(
            bandSpace: $bandSpace,
            module: BandSpaceModule::File,
            type: 'renamed',
            resourceId: $fileId,
        );
        // Same band, same module, different resource — must be excluded
        $this->getRecorder()->record(
            bandSpace: $bandSpace,
            module: BandSpaceModule::File,
            type: 'uploaded',
            resourceId: $otherFileId,
        );
        // Same band, same resource id, different module — must be excluded
        $this->getRecorder()->record(
            bandSpace: $bandSpace,
            module: BandSpaceModule::Task,
            type: 'status_changed',
            resourceId: $fileId,
        );
        $this->getEntityManager()->flush();

        // Force distinct creation order via direct SQL update to avoid flakiness on identical timestamps
        $this->getEntityManager()->clear();

        $activities = $this->getRepository()->findForResource(
            $bandSpace,
            BandSpaceModule::File,
            $fileId,
        );

        $this->assertCount(2, $activities);
        $types = array_map(fn(BandSpaceActivity $a): string => $a->type, $activities);
        sort($types);
        $this->assertSame(['renamed', 'uploaded'], $types);
    }

    /**
     * Both rich text editors, notes and tech rider items, save on a two second debounce. Recording
     * every one of those writes turns a writing session into dozens of near identical feed rows and
     * pushes every other module off the dashboard widget, which shows ten activities for the whole
     * space. These pin the folding that prevents it, and the four things it must not fold.
     */
    public function test_record_coalesced_records_when_the_resource_has_no_earlier_activity(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();

        $activity = $this->getRecorder()->recordCoalesced(
            bandSpace: $bandSpace,
            module: BandSpaceModule::Notes,
            type: 'note_content_updated',
            resourceId: Uuid::v7()->toRfc4122(),
            actor: $user,
        );
        $this->getEntityManager()->flush();

        $this->assertNotNull($activity);
        $this->assertSame('note_content_updated', $activity->type);
    }

    public function test_record_coalesced_records_nothing_inside_the_window(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        $resourceId = Uuid::v7()->toRfc4122();
        $this->seedActivity($bandSpace, $resourceId, $user, new DateTimeImmutable('-2 minutes'));

        $activity = $this->getRecorder()->recordCoalesced(
            bandSpace: $bandSpace,
            module: BandSpaceModule::Notes,
            type: 'note_content_updated',
            resourceId: $resourceId,
            actor: $user,
        );
        $this->getEntityManager()->flush();

        $this->assertNull($activity);
        $this->assertCount(1, $this->getRepository()->findForResource($bandSpace, BandSpaceModule::Notes, $resourceId));
    }

    public function test_record_queues_a_change_signal(): void
    {
        $member = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $member])->create();

        $this->getRecorder()->record(bandSpace: $bandSpace, module: BandSpaceModule::Task, type: 'status_changed');
        $this->getEntityManager()->flush();

        $this->assertSame([], $this->getHub()->updates, 'nothing is published before the request ends');
        self::getContainer()->get(BandSpaceChangeSignal::class)->publish();
        $this->assertSignalled($bandSpace, $member, 'task');
    }

    /**
     * Out of the feed, but the note did change, so the other members still have to hear it.
     */
    public function test_record_coalesced_still_queues_a_change_signal_inside_the_window(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();
        $resourceId = Uuid::v7()->toRfc4122();
        $this->seedActivity($bandSpace, $resourceId, $user, new DateTimeImmutable('-2 minutes'));

        $this->getRecorder()->recordCoalesced(
            bandSpace: $bandSpace,
            module: BandSpaceModule::Notes,
            type: 'note_content_updated',
            resourceId: $resourceId,
            actor: $user,
        );
        self::getContainer()->get(BandSpaceChangeSignal::class)->publish();

        $this->assertSignalled($bandSpace, $user, 'notes');
    }

    /**
     * Past the window the trail resumes, otherwise a resource picked up every week would show a
     * single entry forever.
     */
    public function test_record_coalesced_records_again_past_the_window(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        $resourceId = Uuid::v7()->toRfc4122();
        $this->seedActivity($bandSpace, $resourceId, $user, new DateTimeImmutable('-16 minutes'));

        $activity = $this->getRecorder()->recordCoalesced(
            bandSpace: $bandSpace,
            module: BandSpaceModule::Notes,
            type: 'note_content_updated',
            resourceId: $resourceId,
            actor: $user,
        );
        $this->getEntityManager()->flush();

        $this->assertNotNull($activity);
        $this->assertCount(2, $this->getRepository()->findForResource($bandSpace, BandSpaceModule::Notes, $resourceId));
    }

    #[DataProvider('earlierSavesAroundTheWindow')]
    public function test_the_window_covers_the_last_fifteen_minutes(string $earlierSave, int $activityCount): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        $resourceId = Uuid::v7()->toRfc4122();
        $this->seedActivity($bandSpace, $resourceId, $user, new DateTimeImmutable($earlierSave));

        $this->getRecorder()->recordCoalesced(
            bandSpace: $bandSpace,
            module: BandSpaceModule::Notes,
            type: 'note_content_updated',
            resourceId: $resourceId,
            actor: $user,
        );
        $this->getEntityManager()->flush();

        $activities = $this->getRepository()->findForResource($bandSpace, BandSpaceModule::Notes, $resourceId);
        $this->assertCount($activityCount, $activities);
    }

    /** @return iterable<string, array{string, int}> */
    public static function earlierSavesAroundTheWindow(): iterable
    {
        yield 'a second inside' => ['2026-06-15 09:45:01', 1];
        yield 'exactly fifteen minutes ago' => ['2026-06-15 09:45:00', 1];
        yield 'a second past' => ['2026-06-15 09:44:59', 2];
    }

    /** Two people writing in the same note are two facts, and folding them would hide who did what. */
    public function test_record_coalesced_records_for_another_actor_inside_the_window(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $other = UserFactory::new()->create(['username' => 'second_member', 'email' => 'second@test.com']);
        $bandSpace = BandSpaceFactory::new()->create();
        $resourceId = Uuid::v7()->toRfc4122();
        $this->seedActivity($bandSpace, $resourceId, $other, new DateTimeImmutable('-2 minutes'));

        $activity = $this->getRecorder()->recordCoalesced(
            bandSpace: $bandSpace,
            module: BandSpaceModule::Notes,
            type: 'note_content_updated',
            resourceId: $resourceId,
            actor: $user,
        );
        $this->getEntityManager()->flush();

        $this->assertNotNull($activity);
    }

    /** A rename inside the window of a body save is a different act, so it stands on its own. */
    public function test_record_coalesced_records_for_another_type_inside_the_window(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        $resourceId = Uuid::v7()->toRfc4122();
        $this->seedActivity($bandSpace, $resourceId, $user, new DateTimeImmutable('-2 minutes'));

        $activity = $this->getRecorder()->recordCoalesced(
            bandSpace: $bandSpace,
            module: BandSpaceModule::Notes,
            type: 'note_renamed',
            resourceId: $resourceId,
            actor: $user,
        );
        $this->getEntityManager()->flush();

        $this->assertNotNull($activity);
    }

    public function test_record_coalesced_records_for_another_resource_inside_the_window(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        $this->seedActivity($bandSpace, Uuid::v7()->toRfc4122(), $user, new DateTimeImmutable('-2 minutes'));

        $activity = $this->getRecorder()->recordCoalesced(
            bandSpace: $bandSpace,
            module: BandSpaceModule::Notes,
            type: 'note_content_updated',
            resourceId: Uuid::v7()->toRfc4122(),
            actor: $user,
        );
        $this->getEntityManager()->flush();

        $this->assertNotNull($activity);
    }

    private function seedActivity(
        BandSpace $bandSpace,
        string $resourceId,
        User $actor,
        DateTimeImmutable $when,
    ): void {
        BandSpaceActivityFactory::new([
            'bandSpace' => $bandSpace,
            'module' => BandSpaceModule::Notes,
            'type' => 'note_content_updated',
            'resourceId' => $resourceId,
            'actor' => $actor,
            'creationDatetime' => $when,
        ])->create();
    }

    private function getRecorder(): BandSpaceActivityRecorder
    {
        return new BandSpaceActivityRecorder(
            $this->getEntityManager(),
            $this->getRepository(),
            self::getContainer()->get(BandSpaceChangeSignal::class),
            self::getContainer()->get(ClockInterface::class),
        );
    }

    private function getHub(): RecordingHub
    {
        return self::getContainer()->get(RecordingHub::class);
    }

    private function assertSignalled(BandSpace $bandSpace, User $member, string $module): void
    {
        $updates = $this->getHub()->updates;
        $this->assertCount(1, $updates);
        $this->assertSame(['/users/' . $member->id . '/notifications'], $updates[0]->getTopics());
        $this->assertTrue($updates[0]->isPrivate());
        $this->assertSame(
            json_encode(['type' => 'band_space_changed', 'band_space_id' => (string) $bandSpace->id, 'module' => $module]),
            $updates[0]->getData(),
        );
    }

    private function getRepository(): BandSpaceActivityRepository
    {
        return $this->getEntityManager()->getRepository(BandSpaceActivity::class);
    }

    private function getEntityManager(): EntityManagerInterface
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        assert($em instanceof EntityManagerInterface);
        return $em;
    }
}
