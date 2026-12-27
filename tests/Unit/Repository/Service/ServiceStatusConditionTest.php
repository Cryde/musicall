<?php declare(strict_types=1);

namespace App\Tests\Unit\Repository\Service;

use App\Repository\Service\ServiceStatusCondition;
use PHPUnit\Framework\TestCase;

class ServiceStatusConditionTest extends TestCase
{
    public function test_only_a_published_service_passes(): void
    {
        $this->assertSame("service.status = 'published'", new ServiceStatusCondition()->published('service'));
    }
}
