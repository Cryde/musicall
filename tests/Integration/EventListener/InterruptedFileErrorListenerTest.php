<?php declare(strict_types=1);

namespace App\Tests\Integration\EventListener;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * What PHP does when the time limit ends a request: it renders an error page, whatever was already sent (#1590).
 */
class InterruptedFileErrorListenerTest extends KernelTestCase
{
    private Request $request;

    protected function setUp(): void
    {
        $this->request = Request::create('/api/a-file', server: ['HTTP_ACCEPT' => 'application/ld+json']);
    }

    public function test_an_error_after_the_file_began_adds_nothing_to_its_bytes(): void
    {
        $response = $this->fileResponse();

        $this->expectOutputString('Half of a file');
        $response->sendContent();
        $this->reachTimeLimit();
    }

    public function test_an_error_before_the_file_began_is_still_told(): void
    {
        $this->fileResponse();

        $this->expectOutputRegex('/"status":500/');
        $this->reachTimeLimit();
    }

    /** As the kernel hands it over: through the listeners, and not sent yet. */
    private function fileResponse(): StreamedResponse
    {
        $response = new StreamedResponse(function (): void {
            echo 'Half of a file';
        });
        self::getContainer()->get(EventDispatcherInterface::class)->dispatch(
            new ResponseEvent(self::$kernel, $this->request, HttpKernelInterface::MAIN_REQUEST, $response),
            KernelEvents::RESPONSE,
        );

        return $response;
    }

    private function reachTimeLimit(): void
    {
        self::getContainer()->get('http_kernel')->terminateWithException(
            new \RuntimeException('Maximum execution time of 600 seconds exceeded'),
            $this->request,
        );
    }
}
