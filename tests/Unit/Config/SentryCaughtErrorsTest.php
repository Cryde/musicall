<?php

declare(strict_types=1);

namespace App\Tests\Unit\Config;

use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Sentry\ClientBuilder;
use Sentry\Event;
use Sentry\State\Hub;
use Sentry\State\HubInterface;
use Symfony\Bundle\MonologBundle\DependencyInjection\MonologExtension;
use Symfony\Bundle\MonologBundle\MonologBundle;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Which logged errors open a Sentry issue in prod (#1589). The test kernel has no Sentry at all, so this builds
 * the prod logging from the two real files and records what would be sent.
 */
class SentryCaughtErrorsTest extends TestCase
{
    private string $logsDir;
    /** @var list<Event> */
    private array $sentEvents = [];
    private ContainerBuilder $container;

    protected function setUp(): void
    {
        $this->logsDir = sys_get_temp_dir() . '/' . uniqid('musicall-sentry-', true);
        $this->container = $this->prodLogging();
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->logsDir);
    }

    public function test_an_error_caught_and_logged_with_its_exception_opens_one_issue(): void
    {
        $this->logger('monolog.logger')->error('Could not queue a push notification', [
            'exception' => new \RuntimeException('the queue is down'),
            'user_id' => 'd1be73fc-b0c4-4530-a30a-d41f43e6ebea',
        ]);

        $this->assertCount(1, $this->sentEvents);
        $this->assertSame('the queue is down', $this->sentEvents[0]->getExceptions()[0]->getValue());
        $this->assertSame([
            'monolog.channel' => 'app',
            'monolog.level' => 'ERROR',
            'monolog.message' => 'Could not queue a push notification',
            'monolog.context' => ['user_id' => 'd1be73fc-b0c4-4530-a30a-d41f43e6ebea'],
        ], $this->sentEvents[0]->getExtra());
    }

    public function test_a_live_signal_that_failed_reaches_the_log_file_and_not_sentry(): void
    {
        $this->logger('monolog.logger.realtime')->error('Could not publish a message signal', [
            'exception' => new \RuntimeException('the hub is down'),
        ]);

        $this->assertCount(0, $this->sentEvents);
        $this->assertStringContainsString('Could not publish a message signal', $this->prodLog());
    }

    /**
     * An uncaught exception is logged there, and SentryBundle's own listener has already reported it.
     */
    public function test_an_uncaught_exception_is_not_reported_a_second_time(): void
    {
        $this->logger('monolog.logger.request')->critical('Uncaught PHP Exception', [
            'exception' => new \RuntimeException('a real 500'),
        ]);

        $this->assertCount(0, $this->sentEvents);
        $this->assertStringContainsString('Uncaught PHP Exception', $this->prodLog());
    }

    /**
     * Somebody who cancels a Google sign-in ends in a line of this kind.
     */
    public function test_an_error_without_an_exception_opens_nothing(): void
    {
        $this->logger('monolog.logger')->error('OAuth authentication failed', ['error' => 'access_denied']);

        $this->assertCount(0, $this->sentEvents);
    }

    public function test_a_warning_opens_nothing(): void
    {
        $this->logger('monolog.logger')->warning('Could not publish a typing signal', [
            'exception' => new \RuntimeException('the hub is down'),
        ]);

        $this->assertCount(0, $this->sentEvents);
    }

    private function logger(string $id): LoggerInterface
    {
        $logger = $this->container->get('test.' . $id);
        $this->assertInstanceOf(LoggerInterface::class, $logger);

        return $logger;
    }

    private function prodLog(): string
    {
        $files = glob($this->logsDir . '/prod-*.log');
        $this->assertIsArray($files);
        $this->assertCount(1, $files);

        return (string) file_get_contents($files[0]);
    }

    private function prodLogging(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'prod');
        $container->setParameter('kernel.debug', false);
        $container->setParameter('kernel.logs_dir', $this->logsDir);

        $container->registerExtension(new MonologExtension());
        // Only the handlers matter here, not the client the `sentry:` block configures.
        $container->registerExtension(new class extends Extension {
            public function load(array $configs, ContainerBuilder $container): void
            {
            }

            public function getAlias(): string
            {
                return 'sentry';
            }
        });
        new MonologBundle()->build($container);
        // FrameworkBundle's listener is what asks for this channel in the app.
        $container->register('uncaught_exception_logger', \stdClass::class)->addTag('monolog.logger', ['channel' => 'request']);
        $container->register(HubInterface::class)->setSynthetic(true)->setPublic(true);
        foreach (['monolog.logger', 'monolog.logger.realtime', 'monolog.logger.request'] as $id) {
            $container->setAlias('test.' . $id, $id)->setPublic(true);
        }

        $loader = new YamlFileLoader($container, new FileLocator(dirname(__DIR__, 3) . '/config/packages'), 'prod');
        $loader->load('monolog.yaml');
        $loader->load('sentry.yaml');

        $container->compile();
        // `before_send` runs on the finished event; returning null keeps it from leaving.
        $container->set(HubInterface::class, new Hub(ClientBuilder::create([
            'default_integrations' => false,
            'before_send' => function (Event $event): null {
                $this->sentEvents[] = $event;

                return null;
            },
        ])->getClient()));

        return $container;
    }
}
