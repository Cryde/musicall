<?php

declare(strict_types=1);

namespace App\Tests\Integration\Mercure;

use App\Entity\BandSpace\BandSpace;
use App\Entity\Message\Message;
use App\Entity\User;
use App\Enum\BandSpace\BandSpaceModule;
use App\Enum\Message\MessageChange;
use App\Enum\Notification\NotificationType;
use App\Event\BandSpaceChatMessageChangedEvent;
use App\Event\BandSpaceChatReadEvent;
use App\Event\MessageChangedEvent;
use App\Event\MessagePostedEvent;
use App\Event\MessageThreadReadEvent;
use App\Mercure\MercureSubscriberCookie;
use App\Service\BandSpace\BandSpaceChangeSignal;
use App\Service\BandSpace\ChatMentionResolver;
use App\Service\Notification\NotificationCreator;
use App\Tests\Double\RecordingHub;
use App\Tests\Double\ThrowingHub;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\Message\MessageFactory;
use App\Tests\Factory\Message\MessageParticipantFactory;
use App\Tests\Factory\Message\MessageThreadFactory;
use App\Tests\Factory\User\UserFactory;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mercure\Authorization;
use Symfony\Component\Mercure\HubRegistry;
use Symfony\Contracts\EventDispatcher\Event;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/**
 * An error logged on `app` opens a Sentry issue in prod, one logged on `realtime` does not (#1589). A hub that
 * is down fails on every write of the site, so each publisher has to be on the right side of that line.
 */
#[ResetDatabase]
class RealtimeLogChannelTest extends KernelTestCase
{
    private TestHandler $appErrors;
    private TestHandler $realtimeErrors;
    private User $author;
    private User $reader;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->appErrors = $this->errorsOf('monolog.logger');
        $this->realtimeErrors = $this->errorsOf('monolog.logger.realtime');
        self::getContainer()->set(RecordingHub::class, new ThrowingHub());

        $this->author = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $this->reader = UserFactory::new()->asBaseUser()->create(['username' => 'bassiste', 'email' => 'bassiste@test.com']);
    }

    public function test_a_bell_signal(): void
    {
        self::getContainer()->get(NotificationCreator::class)
            ->create($this->reader, NotificationType::ForumTopicReply, ['topic_slug' => 'a-topic']);

        $this->assertLoggedOnRealtimeOnly('Could not publish a notification signal, the bell will fall back to polling');
    }

    public function test_a_band_space_change_signal(): void
    {
        $signal = self::getContainer()->get(BandSpaceChangeSignal::class);
        $signal->changed($this->band(), BandSpaceModule::Task);
        $signal->publish();

        $this->assertLoggedOnRealtimeOnly('Could not publish a band space change signal, its screens will update on their next load');
    }

    public function test_a_new_message_signal(): void
    {
        $this->dispatch(new MessagePostedEvent($this->directMessage()));

        $this->assertLoggedOnRealtimeOnly('Could not publish a message signal, the inbox will update on its next load');
    }

    public function test_a_changed_message_signal(): void
    {
        $this->dispatch(new MessageChangedEvent($this->directMessage(), MessageChange::Edit));

        $this->assertLoggedOnRealtimeOnly('Could not publish a message change signal, the conversation will update on its next load');
    }

    public function test_a_read_message_signal(): void
    {
        $this->dispatch(new MessageThreadReadEvent($this->directMessage()->thread, $this->reader));

        $this->assertLoggedOnRealtimeOnly('Could not publish a message read signal, « Vu » will update on the next load');
    }

    public function test_a_changed_chat_message_signal(): void
    {
        $this->dispatch(new BandSpaceChatMessageChangedEvent($this->chatMessage($this->band()), MessageChange::Edit));

        $this->assertLoggedOnRealtimeOnly('Could not publish a message change signal, the chat will update on its next load');
    }

    public function test_a_read_chat_signal(): void
    {
        $this->dispatch(new BandSpaceChatReadEvent($this->band(), $this->reader));

        $this->assertLoggedOnRealtimeOnly('Could not publish a chat read signal, « Vu par » will update on the next load');
    }

    public function test_a_subscriber_cookie(): void
    {
        // This hub has no token factory, which is what a missing MERCURE_JWT_SECRET looks like.
        self::getContainer()->set(Authorization::class, new Authorization(new HubRegistry(new RecordingHub())));
        $cookie = self::getContainer()->get(MercureSubscriberCookie::class);

        $cookie->attachTo(new Response(), $this->reader, Request::create('https://musicall.test/api/login_check'));

        $this->assertLoggedOnRealtimeOnly('Could not issue a Mercure subscriber cookie, realtime will fall back to polling');
    }

    /**
     * The same listener as the signal, on the other channel: a push that never leaves is not caught up by a reload.
     */
    public function test_a_push_that_could_not_be_queued_stays_on_app(): void
    {
        $brokenResolver = $this->createStub(ChatMentionResolver::class);
        $brokenResolver->method('resolve')->willThrowException(new \RuntimeException('the mentions are unreadable'));
        self::getContainer()->set(ChatMentionResolver::class, $brokenResolver);

        $this->dispatch(new MessagePostedEvent($this->chatMessage($this->band())));

        $this->assertSame(['Could not queue the pushes for a message'], array_column($this->appErrors->getRecords(), 'message'));
    }

    private function assertLoggedOnRealtimeOnly(string $message): void
    {
        $this->assertSame([$message], array_column($this->realtimeErrors->getRecords(), 'message'));
        $this->assertSame([], array_column($this->appErrors->getRecords(), 'message'));
    }

    private function errorsOf(string $loggerId): TestHandler
    {
        $logger = self::getContainer()->get($loggerId);
        self::assertInstanceOf(Logger::class, $logger);
        $errors = new TestHandler(Level::Error);
        $logger->pushHandler($errors);

        return $errors;
    }

    private function dispatch(Event $event): void
    {
        self::getContainer()->get(EventDispatcherInterface::class)->dispatch($event);
    }

    private function directMessage(): Message
    {
        $thread = MessageThreadFactory::new()->create();
        foreach ([$this->author, $this->reader] as $participant) {
            MessageParticipantFactory::new(['thread' => $thread, 'participant' => $participant])->create();
        }

        return MessageFactory::new(['thread' => $thread, 'author' => $this->author, 'content' => 'On répète mardi ?'])->create();
    }

    private function chatMessage(BandSpace $band): Message
    {
        $channel = MessageThreadFactory::new()->forBandSpace($band)->create();

        return MessageFactory::new(['thread' => $channel, 'author' => $this->author, 'content' => 'On répète mardi ?'])->create();
    }

    private function band(): BandSpace
    {
        $band = BandSpaceFactory::new()->create();
        foreach ([$this->author, $this->reader] as $member) {
            BandSpaceMembershipFactory::new(['bandSpace' => $band, 'user' => $member])->create();
        }

        return $band;
    }
}
