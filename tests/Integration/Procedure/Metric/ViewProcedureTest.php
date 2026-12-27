<?php

declare(strict_types=1);

namespace App\Tests\Integration\Procedure\Metric;

use App\Entity\Metric\View;
use App\Repository\Metric\ViewRepository;
use App\Service\Procedure\Metric\ViewProcedure;
use App\Tests\Factory\Publication\PublicationFactory;
use App\Tests\Factory\User\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Request;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class ViewProcedureTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private ViewProcedure $viewProcedure;
    private ViewRepository $viewRepository;

    protected function setUp(): void
    {
        self::bootKernel();
        parent::setUp();

        $this->viewProcedure = self::getContainer()->get(ViewProcedure::class);
        $this->viewRepository = self::getContainer()->get(ViewRepository::class);
    }

    public function test_first_view_creates_view_cache_and_increments_count(): void
    {
        $publication = PublicationFactory::new()->create();
        $request = $this->createRequest('192.168.1.1');

        $this->assertNull($publication->viewCache);

        $this->viewProcedure->process($publication, $request);

        $this->assertNotNull($publication->viewCache);
        $this->assertSame(1, $publication->viewCache->count);
    }

    public function test_view_stores_entity_type_and_entity_id(): void
    {
        $publication = PublicationFactory::new()->create();
        $request = $this->createRequest('192.168.1.1');

        $this->viewProcedure->process($publication, $request);

        $views = $this->viewRepository->findBy(['viewCache' => $publication->viewCache]);
        $this->assertCount(1, $views);

        $view = $views[0];
        $this->assertSame('app_publication', $view->entityType);
        $this->assertSame((string) $publication->id, $view->entityId);
    }

    public function test_anonymous_duplicate_view_within_24_hours_is_not_counted(): void
    {
        $publication = PublicationFactory::new()->create();
        $request = $this->createRequest('192.168.1.1');

        $this->viewProcedure->process($publication, $request);
        $this->assertSame(1, $publication->viewCache->count);

        // Same IP within 24 hours should not increment
        $this->viewProcedure->process($publication, $request);
        $this->assertSame(1, $publication->viewCache->count);
    }

    public function test_anonymous_view_from_different_ip_is_counted(): void
    {
        $publication = PublicationFactory::new()->create();

        $this->viewProcedure->process($publication, $this->createRequest('192.168.1.1'));
        $this->assertSame(1, $publication->viewCache->count);

        // Different IP should increment
        $this->viewProcedure->process($publication, $this->createRequest('192.168.1.2'));
        $this->assertSame(2, $publication->viewCache->count);
    }

    public function test_logged_in_user_duplicate_view_within_24_hours_is_not_counted(): void
    {
        $publication = PublicationFactory::new()->create();
        $user = UserFactory::new()->asBaseUser()->create();
        $request = $this->createRequest('192.168.1.1');

        $this->viewProcedure->process($publication, $request, $user);
        $this->assertSame(1, $publication->viewCache->count);

        // Same user within 24 hours should not increment
        $this->viewProcedure->process($publication, $request, $user);
        $this->assertSame(1, $publication->viewCache->count);
    }

    public function test_different_logged_in_users_are_counted_separately(): void
    {
        $publication = PublicationFactory::new()->create();
        $user1 = UserFactory::new()->asBaseUser()->create();
        $user2 = UserFactory::new()->asAdminUser()->create();
        $request = $this->createRequest('192.168.1.1');

        $this->viewProcedure->process($publication, $request, $user1);
        $this->assertSame(1, $publication->viewCache->count);

        // Different user should increment
        $this->viewProcedure->process($publication, $request, $user2);
        $this->assertSame(2, $publication->viewCache->count);
    }

    /** @return iterable<string, array{string, int}> */
    public static function secondViewsAround24HoursLater(): iterable
    {
        yield 'a second less than 24 hours' => ['2026-06-16 09:59:59', 1];
        yield 'exactly 24 hours' => ['2026-06-16 10:00:00', 2];
        yield 'a second more' => ['2026-06-16 10:00:01', 2];
    }

    #[DataProvider('secondViewsAround24HoursLater')]
    public function test_a_member_counts_again_from_24_hours_after_their_last_view(string $secondView, int $count): void
    {
        $publication = PublicationFactory::new()->create();
        $user = UserFactory::new()->asBaseUser()->create();
        $request = $this->createRequest('192.168.1.1');

        self::mockTime('2026-06-15 10:00:00');
        $this->viewProcedure->process($publication, $request, $user);
        self::mockTime($secondView);
        $this->viewProcedure->process($publication, $request, $user);

        $this->assertSame($count, $publication->viewCache->count);
    }

    #[DataProvider('secondViewsAround24HoursLater')]
    public function test_a_visitor_counts_again_from_24_hours_after_their_last_view(string $secondView, int $count): void
    {
        $publication = PublicationFactory::new()->create();
        $request = $this->createRequest('192.168.1.1');

        self::mockTime('2026-06-15 10:00:00');
        $this->viewProcedure->process($publication, $request);
        self::mockTime($secondView);
        $this->viewProcedure->process($publication, $request);

        $this->assertSame($count, $publication->viewCache->count);
    }

    private function createRequest(string $clientIp): Request
    {
        $request = Request::create('/');
        $request->server->set('REMOTE_ADDR', $clientIp);

        return $request;
    }
}
