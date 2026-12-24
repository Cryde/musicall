<?php

namespace App\Tests\Api\Message;

use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\Message\MessageFactory;
use App\Tests\Factory\Message\MessageParticipantFactory;
use App\Tests\Factory\Message\MessageThreadFactory;
use App\Tests\Factory\User\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class MessageGetCollectionTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_not_logged(): void
    {
        $this->client->request('GET', '/api/messages/00000000-0000-0000-0000-000000000000',);
        // The 401 comes from the guard at the top of MessageCollectionProvider, not from the firewall
        // refusing the route: its AccessDeniedException on an unauthenticated token sends Symfony's
        // ExceptionListener to the entry point. Measured: drop that guard and this is a 500, not a 404.
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertJsonEquals(['code' => 401, 'message' => 'JWT Token not found']);
    }

    public function test_get_collection(): void
    {
        $user1 = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_1', 'email' => 'base_user1@email.com']);
        $user2 = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_2', 'email' => 'base_user2@email.com']);

        $thread = MessageThreadFactory::new()->create();
        $thread2 = MessageThreadFactory::new()->create();
        $message1 = MessageFactory::new([
            'author'           => $user1, 'thread' => $thread,
            'content'          => 'last message from user 1',
            'creationDatetime' => \DateTime::createFromFormat(\DateTimeInterface::ATOM, '2020-01-02T02:03:04+00:00'),
        ])->create(); // should be the last message in the order
        $thread->lastMessage = $message1;
        \Zenstruck\Foundry\Persistence\save($thread);
        $message2 = MessageFactory::new([
            'author'           => $user1, 'thread' => $thread,
            'content'          => 'first message from user 1',
            'creationDatetime' => \DateTime::createFromFormat(\DateTimeInterface::ATOM, '2023-01-02T02:03:04+00:00'),
        ])->create();// should be the first
        $message3 = MessageFactory::new([
            'author'           => $user2, 'thread' => $thread,
            'content'          => 'second message from user 2',
            'creationDatetime' => \DateTime::createFromFormat(\DateTimeInterface::ATOM, '2022-01-02T02:03:04+00:00'),
        ])->create();// should be the second
        $message4 = MessageFactory::new([
            'author'           => $user1, 'thread' => $thread,
            'content'          => 'third message from user 1',
            'creationDatetime' => \DateTime::createFromFormat(\DateTimeInterface::ATOM, '2021-01-02T02:03:04+00:00'),
        ])->create(); // should be the third
        $otherMessage = MessageFactory::new([
            'author'           => $user1, 'thread' => $thread2,
            'content'          => 'other message',
            'creationDatetime' => \DateTime::createFromFormat(\DateTimeInterface::ATOM, '2021-01-02T02:03:04+00:00'),
        ])->create(); // this message is in another thread
        $thread2->lastMessage = $otherMessage;
        MessageParticipantFactory::new(['thread' => $thread, 'participant' => $user1])->create();
        MessageParticipantFactory::new(['thread' => $thread, 'participant' => $user2])->create();
        //this is other thread participant
        MessageParticipantFactory::new(['thread' => $thread2, 'participant' => $user1])->create();
        MessageParticipantFactory::new(['thread' => $thread2, 'participant' => $user2])->create();

        $this->client->loginUser($user1);
        $this->client->enableProfiler();
        self::getContainer()->get('doctrine')->getManager()->clear();
        self::getContainer()->get('doctrine.debug_data_holder')->reset();
        $this->client->request('GET', '/api/messages/' . $thread->id . '?order[creation_datetime]=desc');
        $this->assertNoQueryReadsTable('user_profile', 'An author profile must come with the page, never in a query of its own');
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context'         => '/api/contexts/Message',
            '@id'              => '/api/messages/' . $thread->id,
            '@type'            => 'Collection',
            'member'     => [
                [
                    '@id' => '/api/messages/' . $message2->id,
                    '@type' => 'Message',
                    'id' => (string) $message2->id,
                    'creation_datetime' => '2023-01-02T02:03:04+00:00',
                    'author'            => [
                        '@id' => '/api/users/' . $user1->id,
                        '@type' => 'User',
                        'id'       => $user1->id,
                        'username' => 'base_user_1',
                        'display_name' => 'base_user_1',
                    ],
                    'content'           => 'first message from user 1',
                    'is_seen' => false,
                    'is_deleted' => false,
                    'reactions' => [],
                    'editable_content' => 'first message from user 1',
                ],
                [
                    '@id' => '/api/messages/' . $message3->id,
                    '@type' => 'Message',
                    'id' => (string) $message3->id,
                    'creation_datetime' => '2022-01-02T02:03:04+00:00',
                    'author'            => [
                        '@id' => '/api/users/' . $user2->id,
                        '@type' => 'User',
                        'id'       => $user2->id,
                        'username' => 'base_user_2',
                        'display_name' => 'base_user_2',
                    ],
                    'content'           => 'second message from user 2',
                    'is_seen' => false,
                    'is_deleted' => false,
                    'reactions' => [],
                ],
                [
                    '@id' => '/api/messages/' . $message4->id,
                    '@type' => 'Message',
                    'id' => (string) $message4->id,
                    'creation_datetime' => '2021-01-02T02:03:04+00:00',
                    'author'            => [
                        '@id' => '/api/users/' . $user1->id,
                        '@type' => 'User',
                        'id'       => $user1->id,
                        'username' => 'base_user_1',
                        'display_name' => 'base_user_1',
                    ],
                    'content'           => 'third message from user 1',
                    'is_seen' => false,
                    'is_deleted' => false,
                    'reactions' => [],
                    'editable_content' => 'third message from user 1',
                ],
                [
                    '@id' => '/api/messages/' . $message1->id,
                    '@type' => 'Message',
                    'id' => (string) $message1->id,
                    'creation_datetime' => '2020-01-02T02:03:04+00:00',
                    'author'            => [
                        '@id' => '/api/users/' . $user1->id,
                        '@type' => 'User',
                        'id'       => $user1->id,
                        'username' => 'base_user_1',
                        'display_name' => 'base_user_1',
                    ],
                    'content'           => 'last message from user 1',
                    'is_seen' => false,
                    'is_deleted' => false,
                    'reactions' => [],
                    'editable_content' => 'last message from user 1',
                ],
            ],
            'totalItems' => 4,
            'view'       => [
                '@id'   => '/api/messages/' . $thread->id . '?order%5Bcreation_datetime%5D=desc',
                '@type' => 'PartialCollectionView',
            ],
            'search'     => [
                '@type'                        => 'IriTemplate',
                'template'               => '/api/messages/' . $thread->id . '{?order[creation_datetime],order[id]}',
                'variableRepresentation' => 'BasicRepresentation',
                'mapping'                => [
                    [
                        '@type'    => 'IriTemplateMapping',
                        'variable' => 'order[creation_datetime]',
                        'property' => 'creation_datetime',
                        'required' => false,
                    ],
                    [
                        '@type' => 'IriTemplateMapping',
                        'variable' => 'order[id]',
                        'property' => 'id',
                        'required' => false,
                    ],
                ],
            ],
        ]);
    }

    /** @return iterable<string, array{string, string}> */
    public static function readerLocales(): iterable
    {
        yield 'French' => ['fr', 'Utilisateur supprimé'];
        yield 'English' => ['en', 'Deleted user'];
    }

    /** The author is the User entity itself here, with no builder to name a closed account in. */
    #[DataProvider('readerLocales')]
    public function test_a_closed_account_is_named_in_the_reader_locale(string $locale, string $deletedName): void
    {
        $reader = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_1', 'email' => 'base_user1@email.com']);
        $gone = UserFactory::new()->asBaseUser()->create([
            'username' => 'deleted_c7c9f2e1',
            'email' => 'gone@email.com',
            'deletionDatetime' => new \DateTimeImmutable('2026-09-01 10:00:00'),
        ]);
        $thread = MessageThreadFactory::new()->create();
        $message = MessageFactory::new([
            'author' => $gone,
            'thread' => $thread,
            'content' => 'salut',
            'creationDatetime' => \DateTime::createFromFormat(\DateTimeInterface::ATOM, '2026-08-01T10:00:00+00:00'),
        ])->create();
        MessageParticipantFactory::new(['thread' => $thread, 'participant' => $reader])->create();
        MessageParticipantFactory::new(['thread' => $thread, 'participant' => $gone])->create();

        $this->client->loginUser($reader);
        $this->client->request('GET', '/api/messages/' . $thread->id, server: ['HTTP_X_LOCALE' => $locale]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Message',
            '@id' => '/api/messages/' . $thread->id,
            '@type' => 'Collection',
            'member' => [
                [
                    '@id' => '/api/messages/' . $message->id,
                    '@type' => 'Message',
                    'id' => (string) $message->id,
                    'creation_datetime' => '2026-08-01T10:00:00+00:00',
                    'author' => [
                        '@id' => '/api/users/' . $gone->id,
                        '@type' => 'User',
                        'id' => $gone->id,
                        'username' => 'deleted_c7c9f2e1',
                        'display_name' => $deletedName,
                        'deletion_datetime' => '2026-09-01T10:00:00+00:00',
                    ],
                    'content' => 'salut',
                    'is_seen' => false,
                    'is_deleted' => false,
                    'reactions' => [],
                ],
            ],
            'totalItems' => 1,
            'search' => [
                '@type' => 'IriTemplate',
                'template' => '/api/messages/' . $thread->id . '{?order[creation_datetime],order[id]}',
                'variableRepresentation' => 'BasicRepresentation',
                'mapping' => [
                    [
                        '@type' => 'IriTemplateMapping',
                        'variable' => 'order[creation_datetime]',
                        'property' => 'creation_datetime',
                        'required' => false,
                    ],
                    [
                        '@type' => 'IriTemplateMapping',
                        'variable' => 'order[id]',
                        'property' => 'id',
                        'required' => false,
                    ],
                ],
            ],
        ]);
    }

    public function test_a_message_shows_every_character_that_was_typed(): void
    {
        $user1 = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_1', 'email' => 'base_user1@email.com']);
        $user2 = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_2', 'email' => 'base_user2@email.com']);

        $thread = MessageThreadFactory::new()->create();
        MessageParticipantFactory::new(['thread' => $thread, 'participant' => $user1])->create();
        MessageParticipantFactory::new(['thread' => $thread, 'participant' => $user2])->create();
        $message = MessageFactory::new([
            'author' => $user2,
            'thread' => $thread,
            'content' => "Contacte Jean <jean@example.com> si 2 < 3,\nécris \"&lt;\" et c'est bon",
        ])->create();
        $thread->lastMessage = $message;
        \Zenstruck\Foundry\Persistence\save($thread);

        $this->client->loginUser($user1);
        $this->client->request('GET', '/api/messages/' . $thread->id);
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Message',
            '@id' => '/api/messages/' . $thread->id,
            '@type' => 'Collection',
            'member' => [
                [
                    '@id' => '/api/messages/' . $message->id,
                    '@type' => 'Message',
                    'id' => (string) $message->id,
                    'creation_datetime' => $message->creationDatetime->format(\DateTimeInterface::ATOM),
                    'author' => [
                        '@id' => '/api/users/' . $user2->id,
                        '@type' => 'User',
                        'id' => $user2->id,
                        'username' => 'base_user_2',
                        'display_name' => 'base_user_2',
                    ],
                    'content' => "Contacte Jean &lt;jean@example.com&gt; si 2 &lt; 3,<br />\nécris &quot;&amp;lt;&quot; et c&#039;est bon",
                    'is_seen' => false,
                    'is_deleted' => false,
                    'reactions' => [],
                ],
            ],
            'totalItems' => 1,
            'search' => [
                '@type' => 'IriTemplate',
                'template' => '/api/messages/' . $thread->id . '{?order[creation_datetime],order[id]}',
                'variableRepresentation' => 'BasicRepresentation',
                'mapping' => [
                    [
                        '@type' => 'IriTemplateMapping',
                        'variable' => 'order[creation_datetime]',
                        'property' => 'creation_datetime',
                        'required' => false,
                    ],
                    [
                        '@type' => 'IriTemplateMapping',
                        'variable' => 'order[id]',
                        'property' => 'id',
                        'required' => false,
                    ],
                ],
            ],
        ]);
    }

    public function test_markup_in_a_message_is_text(): void
    {
        $user1 = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_1', 'email' => 'base_user1@email.com']);
        $user2 = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_2', 'email' => 'base_user2@email.com']);

        $thread = MessageThreadFactory::new()->create();
        MessageParticipantFactory::new(['thread' => $thread, 'participant' => $user1])->create();
        MessageParticipantFactory::new(['thread' => $thread, 'participant' => $user2])->create();
        $message = MessageFactory::new([
            'author' => $user2,
            'thread' => $thread,
            'content' => '<img src=x onerror="alert(1)"><a href="javascript:alert(1)">click</a><script>alert(1)</script>',
        ])->create();
        $thread->lastMessage = $message;
        \Zenstruck\Foundry\Persistence\save($thread);

        $this->client->loginUser($user1);
        $this->client->request('GET', '/api/messages/' . $thread->id);
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Message',
            '@id' => '/api/messages/' . $thread->id,
            '@type' => 'Collection',
            'member' => [
                [
                    '@id' => '/api/messages/' . $message->id,
                    '@type' => 'Message',
                    'id' => (string) $message->id,
                    'creation_datetime' => $message->creationDatetime->format(\DateTimeInterface::ATOM),
                    'author' => [
                        '@id' => '/api/users/' . $user2->id,
                        '@type' => 'User',
                        'id' => $user2->id,
                        'username' => 'base_user_2',
                        'display_name' => 'base_user_2',
                    ],
                    'content' => '&lt;img src=x onerror=&quot;alert(1)&quot;&gt;&lt;a href=&quot;javascript:alert(1)&quot;&gt;click&lt;/a&gt;&lt;script&gt;alert(1)&lt;/script&gt;',
                    'is_seen' => false,
                    'is_deleted' => false,
                    'reactions' => [],
                ],
            ],
            'totalItems' => 1,
            'search' => [
                '@type' => 'IriTemplate',
                'template' => '/api/messages/' . $thread->id . '{?order[creation_datetime],order[id]}',
                'variableRepresentation' => 'BasicRepresentation',
                'mapping' => [
                    [
                        '@type' => 'IriTemplateMapping',
                        'variable' => 'order[creation_datetime]',
                        'property' => 'creation_datetime',
                        'required' => false,
                    ],
                    [
                        '@type' => 'IriTemplateMapping',
                        'variable' => 'order[id]',
                        'property' => 'id',
                        'required' => false,
                    ],
                ],
            ],
        ]);
    }

    public function test_newlines_in_content_are_converted_to_br(): void
    {
        $user1 = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_1', 'email' => 'base_user1@email.com']);
        $user2 = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_2', 'email' => 'base_user2@email.com']);

        $thread = MessageThreadFactory::new()->create();
        MessageParticipantFactory::new(['thread' => $thread, 'participant' => $user1])->create();
        MessageParticipantFactory::new(['thread' => $thread, 'participant' => $user2])->create();
        $message = MessageFactory::new([
            'author' => $user2,
            'thread' => $thread,
            'content' => "line one\nline two\nline three",
        ])->create();
        $thread->lastMessage = $message;
        \Zenstruck\Foundry\Persistence\save($thread);

        $this->client->loginUser($user1);
        $this->client->request('GET', '/api/messages/' . $thread->id);
        $this->assertResponseIsSuccessful();

        $response = $this->getResponseAsArray();
        $this->assertSame("line one<br />\nline two<br />\nline three", $response['member'][0]['content']);
    }

    public function test_somebody_elses_thread_is_indistinguishable_from_one_that_does_not_exist(): void
    {
        // It used to answer 403 here and 404 for an id that does not exist, which told an
        // authenticated caller that somebody else's conversation exists (#993). The body below is
        // asserted again, character for character, by the three tests that follow.
        $user1 = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_1', 'email' => 'base_user1@email.com']);
        $user2 = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_2', 'email' => 'base_user2@email.com']);
        $user3 = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_3', 'email' => 'base_user3@email.com']);

        $thread = MessageThreadFactory::new()->create();
        MessageParticipantFactory::new(['thread' => $thread, 'participant' => $user1])->create();
        MessageParticipantFactory::new(['thread' => $thread, 'participant' => $user2])->create();
        // So the 404 is withholding something rather than describing an empty thread.
        MessageFactory::new(['author' => $user1, 'thread' => $thread, 'content' => 'secret'])->create();

        $this->client->loginUser($user3); // user3 is not part of this thread
        $this->client->request('GET', '/api/messages/' . $thread->id);

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'description' => 'Thread not found.',
            'detail' => 'Thread not found.',
            'status' => 404,
            'type' => '/errors/404',
        ]);
    }

    public function test_a_thread_that_does_not_exist(): void
    {
        $user = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_1', 'email' => 'base_user1@email.com']);

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/messages/11111111-2222-4333-8444-555555555555');

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'description' => 'Thread not found.',
            'detail' => 'Thread not found.',
            'status' => 404,
            'type' => '/errors/404',
        ]);
    }

    public function test_a_band_space_channel_is_not_readable_here_by_a_member_of_the_space(): void
    {
        // A channel is a MessageThread with no participant rows: its members come from the space
        // (#959), and #994 settled that they read it through /api/band_spaces/{id}/chat/messages and
        // never through this route. So this answers 404, the same as any other thread the caller is
        // not in, which matters more here than for a direct message: a channel id is visible in Band
        // Space URLs to people who are not in the band.
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@email.com']);
        $space = BandSpaceFactory::new()->create(['name' => 'Les Trois Accords']);
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $member])->create();
        $channel = MessageThreadFactory::new()->forBandSpace($space)->create();
        MessageFactory::new(['author' => $member, 'thread' => $channel, 'content' => 'on répète mardi'])->create();

        $this->client->loginUser($member);
        $this->client->request('GET', '/api/messages/' . $channel->id);

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'description' => 'Thread not found.',
            'detail' => 'Thread not found.',
            'status' => 404,
            'type' => '/errors/404',
        ]);
    }

    public function test_a_band_space_channel_is_not_readable_here_by_somebody_outside_the_space(): void
    {
        $outsider = UserFactory::new()->asBaseUser()->create(['username' => 'inconnu', 'email' => 'inconnu@email.com']);
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@email.com']);
        $space = BandSpaceFactory::new()->create(['name' => 'Les Trois Accords']);
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $member])->create();
        $channel = MessageThreadFactory::new()->forBandSpace($space)->create();
        MessageFactory::new(['author' => $member, 'thread' => $channel, 'content' => 'on répète mardi'])->create();

        $this->client->loginUser($outsider);
        $this->client->request('GET', '/api/messages/' . $channel->id);

        // Identical to the member's answer above, so the route says nothing about who is in the band.
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'description' => 'Thread not found.',
            'detail' => 'Thread not found.',
            'status' => 404,
            'type' => '/errors/404',
        ]);
    }

    public function test_an_id_that_is_not_a_uuid(): void
    {
        // A guid column converts nothing, so the malformed id is simply not found, like an unknown one.
        $user = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_1', 'email' => 'base_user1@email.com']);

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/messages/not-a-uuid');

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'description' => 'Thread not found.',
            'detail' => 'Thread not found.',
            'status' => 404,
            'type' => '/errors/404',
        ]);
    }

    public function test_history_past_the_first_page_is_reachable(): void
    {
        // The defect #955 is about: the operation has always paginated, the client never asked for a
        // page, so a conversation longer than 50 messages had simply lost its older half.
        $reader = UserFactory::new()->asBaseUser()->create(['username' => 'reader', 'email' => 'reader@email.com']);
        $writer = UserFactory::new()->asBaseUser()->create(['username' => 'writer', 'email' => 'writer@email.com']);

        $thread = MessageThreadFactory::new()->create();
        MessageParticipantFactory::new(['thread' => $thread, 'participant' => $reader])->create();
        MessageParticipantFactory::new(['thread' => $thread, 'participant' => $writer])->create();

        // 52 messages a minute apart, so page 1 holds 50 and page 2 holds the two oldest.
        $messages = [];
        foreach (range(1, 52) as $minute) {
            $messages[$minute] = MessageFactory::new([
                'author' => $writer,
                'thread' => $thread,
                'content' => 'message ' . $minute,
                'creationDatetime' => new \DateTime(sprintf('2026-09-11 10:%02d:00', $minute)),
            ])->create();
        }

        $this->client->loginUser($reader);
        $this->client->request('GET', '/api/messages/' . $thread->id . '?order[creation_datetime]=desc&order[id]=desc&page=2');
        $this->assertResponseIsSuccessful();

        $writerJson = [
            '@id' => '/api/users/' . $writer->id,
            '@type' => 'User',
            'id' => $writer->id,
            'username' => 'writer',
            'display_name' => 'writer',
        ];
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Message',
            '@id' => '/api/messages/' . $thread->id,
            '@type' => 'Collection',
            // Newest first, so the second page is the two oldest.
            'member' => [
                [
                    '@id' => '/api/messages/' . $messages[2]->id,
                    '@type' => 'Message',
                    'id' => (string) $messages[2]->id,
                    'creation_datetime' => '2026-09-11T10:02:00+00:00',
                    'author' => $writerJson,
                    'content' => 'message 2',
                    'is_seen' => false,
                    'is_deleted' => false,
                    'reactions' => [],
                ],
                [
                    '@id' => '/api/messages/' . $messages[1]->id,
                    '@type' => 'Message',
                    'id' => (string) $messages[1]->id,
                    'creation_datetime' => '2026-09-11T10:01:00+00:00',
                    'author' => $writerJson,
                    'content' => 'message 1',
                    'is_seen' => false,
                    'is_deleted' => false,
                    'reactions' => [],
                ],
            ],
            'totalItems' => 52,
            // The links that say there is more behind this page, which is what the client now reads.
            'view' => [
                '@id' => '/api/messages/' . $thread->id . '?order%5Bcreation_datetime%5D=desc&order%5Bid%5D=desc&page=2',
                '@type' => 'PartialCollectionView',
                'first' => '/api/messages/' . $thread->id . '?order%5Bcreation_datetime%5D=desc&order%5Bid%5D=desc&page=1',
                'last' => '/api/messages/' . $thread->id . '?order%5Bcreation_datetime%5D=desc&order%5Bid%5D=desc&page=2',
                'previous' => '/api/messages/' . $thread->id . '?order%5Bcreation_datetime%5D=desc&order%5Bid%5D=desc&page=1',
            ],
            'search' => [
                '@type' => 'IriTemplate',
                'template' => '/api/messages/' . $thread->id . '{?order[creation_datetime],order[id]}',
                'variableRepresentation' => 'BasicRepresentation',
                'mapping' => [
                    [
                        '@type' => 'IriTemplateMapping',
                        'variable' => 'order[creation_datetime]',
                        'property' => 'creation_datetime',
                        'required' => false,
                    ],
                    [
                        '@type' => 'IriTemplateMapping',
                        'variable' => 'order[id]',
                        'property' => 'id',
                        'required' => false,
                    ],
                ],
            ],
        ]);
    }

    /**
     * `order[creation_datetime]` used to carry a default direction, so a bare one meant "desc". The
     * parameter validates its value against the filter's enum instead, and an empty one is not in it.
     */
    public function test_a_bare_order_parameter_is_rejected(): void
    {
        $user = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_1', 'email' => 'base_user1@email.com']);
        $thread = MessageThreadFactory::new()->create();
        MessageParticipantFactory::new(['thread' => $thread, 'participant' => $user])->create();

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/messages/' . $thread->id . '?order[creation_datetime]');

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/8e179f1b-97aa-4560-a02f-2a8b42e49df7',
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'order[creation_datetime]',
                    'message' => 'Cette valeur doit être l\'un des choix proposés.',
                    'code' => '8e179f1b-97aa-4560-a02f-2a8b42e49df7',
                ],
            ],
            'detail' => 'order[creation_datetime]: Cette valeur doit être l\'un des choix proposés.',
            'description' => 'order[creation_datetime]: Cette valeur doit être l\'un des choix proposés.',
            'type' => '/validation_errors/8e179f1b-97aa-4560-a02f-2a8b42e49df7',
            'title' => 'An error occurred',
        ]);
    }
}
