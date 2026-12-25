<?php

declare(strict_types=1);

namespace App\Tests\Double;

use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Assert;
use Symfony\Component\DependencyInjection\ContainerInterface;

/** What the application logs from now on, for a test about a failure nobody else hears of. */
final class RecordedLogs
{
    public static function installIn(ContainerInterface $container): TestHandler
    {
        $logger = $container->get('monolog.logger');
        Assert::assertInstanceOf(Logger::class, $logger);
        $records = new TestHandler();
        $logger->pushHandler($records);

        return $records;
    }
}
