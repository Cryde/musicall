<?php

declare(strict_types=1);

namespace App\Tests\Api\Message;

use App\Entity\Message\Message;
use App\Entity\Message\MessageThread;
use App\Entity\User;
use App\Enum\Message\MessageReactionEmoji;
use App\Repository\Message\MessageReactionRepository;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Double\RecordingHub;
use App\Tests\Factory\Message\MessageFactory;
use App\Tests\Factory\Message\MessageParticipantFactory;
use App\Tests\Factory\Message\MessageReactionFactory;
use App\Tests\Factory\Message\MessageThreadFactory;
use App\Tests\Factory\User\UserBlockFactory;
use App\Tests\Factory\User\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/**
 * Reacting to a message of a direct conversation (#1245): any message, either person.
 */
#[ResetDatabase]
class MessageReactionTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    /** As many distinct emojis as a message takes (#1477), the 🎸 quick pick among them. */
    private const array TWENTY_EMOJIS = [
        '1f3b9' => '🎹', '1f3ba' => '🎺', '1f3bb' => '🎻', '1f941' => '🥁', '1f3a4' => '🎤',
        '1f3a7' => '🎧', '1f3b7' => '🎷', '1fa95' => '🪕', '1f3bc' => '🎼', '1f3b5' => '🎵',
        '1f3b6' => '🎶', '1f64c' => '🙌', '1f44f' => '👏', '1f60d' => '😍', '1f918' => '🤘',
        '1f4af' => '💯', '1f680' => '🚀', '1f31f' => '🌟', '1f37b' => '🍻', 'guitar' => '🎸',
    ];

    public function test_not_logged(): void
    {
        $author = $this->user('alice_drums');
        $thread = $this->directThread($author, $this->user('bob_bass'));
        $message = $this->message($thread, $author);

        $this->react($thread, $message, 'heart');

        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertJsonEquals(['code' => 401, 'message' => 'JWT Token not found']);
    }

    public function test_the_other_participant_reacts_and_gets_the_message_back(): void
    {
        $author = $this->user('alice_drums');
        $reader = $this->user('bob_bass');
        $thread = $this->directThread($author, $reader);
        $message = $this->message($thread, $author);
        MessageReactionFactory::new(['message' => $message, 'user' => $author, 'emoji' => MessageReactionEmoji::Heart->value])->create();
        $messageId = (string) $message->id;

        $this->client->loginUser($reader);
        $this->react($thread, $message, 'heart');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Message',
            '@id' => '/api/messages/' . $messageId,
            '@type' => 'Message',
            'id' => $messageId,
            'creation_datetime' => '2026-10-20T20:00:00+00:00',
            'author' => [
                '@id' => '/api/users/' . $author->id,
                '@type' => 'User',
                'id' => $author->id,
                'username' => 'alice_drums',
                'display_name' => 'alice_drums',
            ],
            'content' => 'on répète mardi',
            'is_seen' => false,
            'is_deleted' => false,
            'reactions' => [
                [
                    'key' => 'heart',
                    'emoji' => '❤️',
                    'count' => 2,
                    'has_reacted' => true,
                    'users' => [
                        ['id' => $reader->id, 'display_name' => 'bob_bass'],
                        ['id' => $author->id, 'display_name' => 'alice_drums'],
                    ],
                ],
            ],
        ]);
        $this->assertSame(2, $this->countReactions());
    }

    public function test_reacting_twice_is_a_silent_no_op(): void
    {
        $author = $this->user('alice_drums');
        $reader = $this->user('bob_bass');
        $thread = $this->directThread($author, $reader);
        $message = $this->message($thread, $author);
        MessageReactionFactory::new(['message' => $message, 'user' => $reader, 'emoji' => MessageReactionEmoji::Heart->value])->create();
        $messageId = (string) $message->id;
        $hub = self::getContainer()->get(RecordingHub::class);

        $this->client->loginUser($reader);
        $this->react($thread, $message, 'heart');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Message',
            '@id' => '/api/messages/' . $messageId,
            '@type' => 'Message',
            'id' => $messageId,
            'creation_datetime' => '2026-10-20T20:00:00+00:00',
            'author' => [
                '@id' => '/api/users/' . $author->id,
                '@type' => 'User',
                'id' => $author->id,
                'username' => 'alice_drums',
                'display_name' => 'alice_drums',
            ],
            'content' => 'on répète mardi',
            'is_seen' => false,
            'is_deleted' => false,
            'reactions' => [
                [
                    'key' => 'heart',
                    'emoji' => '❤️',
                    'count' => 1,
                    'has_reacted' => true,
                    'users' => [['id' => $reader->id, 'display_name' => 'bob_bass']],
                ],
            ],
        ]);
        $this->assertSame(1, $this->countReactions());
        $this->assertSame([], $hub->updates);
    }

    public function test_reacting_with_any_emoji(): void
    {
        $author = $this->user('alice_drums');
        $reader = $this->user('bob_bass');
        $thread = $this->directThread($author, $reader);
        $message = $this->message($thread, $author);
        $messageId = (string) $message->id;

        $this->client->loginUser($reader);
        $this->react($thread, $message, '1f1eb-1f1f7');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Message',
            '@id' => '/api/messages/' . $messageId,
            '@type' => 'Message',
            'id' => $messageId,
            'creation_datetime' => '2026-10-20T20:00:00+00:00',
            'author' => [
                '@id' => '/api/users/' . $author->id,
                '@type' => 'User',
                'id' => $author->id,
                'username' => 'alice_drums',
                'display_name' => 'alice_drums',
            ],
            'content' => 'on répète mardi',
            'is_seen' => false,
            'is_deleted' => false,
            'reactions' => [
                [
                    'key' => '1f1eb-1f1f7',
                    'emoji' => '🇫🇷',
                    'count' => 1,
                    'has_reacted' => true,
                    'users' => [['id' => $reader->id, 'display_name' => 'bob_bass']],
                ],
            ],
        ]);
        $this->assertSame(1, $this->countReactions());
    }

    public function test_an_unqualified_heart_joins_the_heart_chip(): void
    {
        // ❤ without its U+FE0F is the same emoji as the quick pick ❤️: one chip, never two.
        $author = $this->user('alice_drums');
        $reader = $this->user('bob_bass');
        $thread = $this->directThread($author, $reader);
        $message = $this->message($thread, $author);
        MessageReactionFactory::new(['message' => $message, 'user' => $author, 'emoji' => MessageReactionEmoji::Heart->value])->create();
        $messageId = (string) $message->id;

        $this->client->loginUser($reader);
        $this->react($thread, $message, '2764');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Message',
            '@id' => '/api/messages/' . $messageId,
            '@type' => 'Message',
            'id' => $messageId,
            'creation_datetime' => '2026-10-20T20:00:00+00:00',
            'author' => [
                '@id' => '/api/users/' . $author->id,
                '@type' => 'User',
                'id' => $author->id,
                'username' => 'alice_drums',
                'display_name' => 'alice_drums',
            ],
            'content' => 'on répète mardi',
            'is_seen' => false,
            'is_deleted' => false,
            'reactions' => [
                [
                    'key' => 'heart',
                    'emoji' => '❤️',
                    'count' => 2,
                    'has_reacted' => true,
                    'users' => [
                        ['id' => $reader->id, 'display_name' => 'bob_bass'],
                        ['id' => $author->id, 'display_name' => 'alice_drums'],
                    ],
                ],
            ],
        ]);
        $this->assertSame(2, self::getContainer()->get(MessageReactionRepository::class)->count(['emoji' => 'heart']));
    }

    public function test_the_twenty_first_distinct_emoji_is_refused(): void
    {
        $author = $this->user('alice_drums');
        $reader = $this->user('bob_bass');
        $thread = $this->directThread($author, $reader);
        $message = $this->message($thread, $author);
        foreach (array_keys(self::TWENTY_EMOJIS) as $key) {
            MessageReactionFactory::new(['message' => $message, 'user' => $author, 'emoji' => $key])->create();
        }

        $this->client->loginUser($reader);
        $this->react($thread, $message, '1f3a8');

        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/409',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Ce message a déjà 20 réactions différentes.',
            'description' => 'Ce message a déjà 20 réactions différentes.',
            'status' => 409,
            'type' => '/errors/409',
        ]);
        $this->assertSame(20, $this->countReactions());
    }

    public function test_a_plus_one_is_allowed_on_a_message_at_twenty_distinct_emojis(): void
    {
        $author = $this->user('alice_drums');
        $reader = $this->user('bob_bass');
        $thread = $this->directThread($author, $reader);
        $message = $this->message($thread, $author);
        $minute = 0;
        foreach (array_keys(self::TWENTY_EMOJIS) as $key) {
            MessageReactionFactory::new([
                'message' => $message,
                'user' => $author,
                'emoji' => $key,
                'creationDatetime' => new \DateTimeImmutable(sprintf('2026-10-20 20:%02d:00', ++$minute)),
            ])->create();
        }
        $messageId = (string) $message->id;

        $this->client->loginUser($reader);
        $this->react($thread, $message, 'guitar');

        $this->assertResponseIsSuccessful();
        $authorEntry = ['id' => $author->id, 'display_name' => 'alice_drums'];
        $reactions = [];
        foreach (self::TWENTY_EMOJIS as $key => $character) {
            $reactions[] = $key === 'guitar'
                ? ['key' => $key, 'emoji' => $character, 'count' => 2, 'has_reacted' => true, 'users' => [['id' => $reader->id, 'display_name' => 'bob_bass'], $authorEntry]]
                : ['key' => $key, 'emoji' => $character, 'count' => 1, 'has_reacted' => false, 'users' => [$authorEntry]];
        }
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Message',
            '@id' => '/api/messages/' . $messageId,
            '@type' => 'Message',
            'id' => $messageId,
            'creation_datetime' => '2026-10-20T20:00:00+00:00',
            'author' => [
                '@id' => '/api/users/' . $author->id,
                '@type' => 'User',
                'id' => $author->id,
                'username' => 'alice_drums',
                'display_name' => 'alice_drums',
            ],
            'content' => 'on répète mardi',
            'is_seen' => false,
            'is_deleted' => false,
            'reactions' => $reactions,
        ]);
        $this->assertSame(21, $this->countReactions());
    }

    public function test_the_chips_come_in_the_order_each_emoji_first_appeared(): void
    {
        // 🎹 first, although the heart is a quick pick; 👍 at 20:03 ties with the heart and goes after
        // it, by the quick picks' order; the 🔥 added now lands at the end.
        $author = $this->user('alice_drums');
        $reader = $this->user('bob_bass');
        $thread = $this->directThread($author, $reader);
        $message = $this->message($thread, $author);
        foreach ([['20:03', 'thumbs_up'], ['20:01', '1f3b9'], ['20:03', 'heart']] as [$time, $key]) {
            MessageReactionFactory::new([
                'message' => $message,
                'user' => $author,
                'emoji' => $key,
                'creationDatetime' => new \DateTimeImmutable('2026-10-20 ' . $time . ':00'),
            ])->create();
        }
        $messageId = (string) $message->id;
        $authorEntry = ['id' => $author->id, 'display_name' => 'alice_drums'];

        $this->client->loginUser($reader);
        $this->react($thread, $message, 'fire');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Message',
            '@id' => '/api/messages/' . $messageId,
            '@type' => 'Message',
            'id' => $messageId,
            'creation_datetime' => '2026-10-20T20:00:00+00:00',
            'author' => [
                '@id' => '/api/users/' . $author->id,
                '@type' => 'User',
                'id' => $author->id,
                'username' => 'alice_drums',
                'display_name' => 'alice_drums',
            ],
            'content' => 'on répète mardi',
            'is_seen' => false,
            'is_deleted' => false,
            'reactions' => [
                ['key' => '1f3b9', 'emoji' => '🎹', 'count' => 1, 'has_reacted' => false, 'users' => [$authorEntry]],
                ['key' => 'thumbs_up', 'emoji' => '👍', 'count' => 1, 'has_reacted' => false, 'users' => [$authorEntry]],
                ['key' => 'heart', 'emoji' => '❤️', 'count' => 1, 'has_reacted' => false, 'users' => [$authorEntry]],
                ['key' => 'fire', 'emoji' => '🔥', 'count' => 1, 'has_reacted' => true, 'users' => [['id' => $reader->id, 'display_name' => 'bob_bass']]],
            ],
        ]);
    }

    /** @return iterable<string, array{string}> */
    public static function keysNamingNoSingleEmoji(): iterable
    {
        yield 'an unknown slug' => ['aubergine'];
        yield 'a bare hash' => ['23'];
        yield 'a lone regional indicator' => ['1f1eb'];
        yield 'a lone skin tone' => ['1f3fd'];
        yield 'a trailing space' => ['1f44d-20'];
    }

    #[DataProvider('keysNamingNoSingleEmoji')]
    public function test_a_key_naming_no_single_emoji_is_refused(string $key): void
    {
        $author = $this->user('alice_drums');
        $thread = $this->directThread($author, $this->user('bob_bass'));
        $message = $this->message($thread, $author);

        $this->client->loginUser($author);
        $this->react($thread, $message, $key);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/8e179f1b-97aa-4560-a02f-2a8b42e49df7',
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'emoji',
                    'message' => 'Réaction inconnue',
                    'code' => '8e179f1b-97aa-4560-a02f-2a8b42e49df7',
                ],
            ],
            'detail' => 'emoji: Réaction inconnue',
            'type' => '/validation_errors/8e179f1b-97aa-4560-a02f-2a8b42e49df7',
            'title' => 'An error occurred',
            'description' => 'emoji: Réaction inconnue',
        ]);
        $this->assertSame(0, $this->countReactions());
    }

    public function test_a_stranger_cannot_react(): void
    {
        $author = $this->user('alice_drums');
        $thread = $this->directThread($author, $this->user('bob_bass'));
        $message = $this->message($thread, $author);

        $this->client->loginUser($this->user('intrus'));
        $this->react($thread, $message, 'heart');

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'status' => 404,
            'type' => '/errors/404',
            'detail' => 'Thread not found.',
            'description' => 'Thread not found.',
        ]);
        $this->assertSame(0, $this->countReactions());
    }

    public function test_a_blocked_pair_cannot_react(): void
    {
        $author = $this->user('alice_drums');
        $reader = $this->user('bob_bass');
        UserBlockFactory::new()->create(['blocker' => $author, 'blocked' => $reader]);
        $thread = $this->directThread($author, $reader);
        $message = $this->message($thread, $author);

        $this->client->loginUser($reader);
        $this->react($thread, $message, 'heart');

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/403',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'status' => 403,
            'type' => '/errors/403',
            'detail' => 'Tu ne peux pas échanger de messages avec cet utilisateur',
            'description' => 'Tu ne peux pas échanger de messages avec cet utilisateur',
        ]);
        $this->assertSame(0, $this->countReactions());
    }

    public function test_a_member_takes_back_their_own_reaction_only(): void
    {
        $author = $this->user('alice_drums');
        $reader = $this->user('bob_bass');
        $thread = $this->directThread($author, $reader);
        $message = $this->message($thread, $author);
        MessageReactionFactory::new(['message' => $message, 'user' => $reader, 'emoji' => MessageReactionEmoji::Heart->value])->create();
        MessageReactionFactory::new(['message' => $message, 'user' => $author, 'emoji' => MessageReactionEmoji::Heart->value])->create();

        $this->client->loginUser($reader);
        $this->client->request('DELETE', '/api/message_threads/' . $thread->id . '/messages/' . $message->id . '/reactions/heart');

        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->assertSame('', $this->client->getResponse()->getContent());
        $remaining = self::getContainer()->get(MessageReactionRepository::class)->findAll();
        $this->assertCount(1, $remaining);
        $this->assertSame((string) $author->id, (string) $remaining[0]->user->id);
    }

    public function test_a_reaction_with_any_emoji_is_taken_back_by_its_key(): void
    {
        $author = $this->user('alice_drums');
        $reader = $this->user('bob_bass');
        $thread = $this->directThread($author, $reader);
        $message = $this->message($thread, $author);
        MessageReactionFactory::new(['message' => $message, 'user' => $reader, 'emoji' => '1f44d-1f3fd'])->create();
        MessageReactionFactory::new(['message' => $message, 'user' => $reader, 'emoji' => MessageReactionEmoji::ThumbsUp->value])->create();

        $this->client->loginUser($reader);
        $this->client->request('DELETE', '/api/message_threads/' . $thread->id . '/messages/' . $message->id . '/reactions/1f44d-1f3fd');

        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->assertSame('', $this->client->getResponse()->getContent());
        $remaining = self::getContainer()->get(MessageReactionRepository::class)->findAll();
        $this->assertCount(1, $remaining);
        $this->assertSame('thumbs_up', $remaining[0]->emoji);
    }

    public function test_taking_back_a_reaction_never_left_is_a_404(): void
    {
        $author = $this->user('alice_drums');
        $reader = $this->user('bob_bass');
        $thread = $this->directThread($author, $reader);
        $message = $this->message($thread, $author);
        MessageReactionFactory::new(['message' => $message, 'user' => $author, 'emoji' => MessageReactionEmoji::Heart->value])->create();

        $this->client->loginUser($reader);
        $this->client->request(
            'DELETE',
            '/api/message_threads/' . $thread->id . '/messages/' . $message->id . '/reactions/heart',
            server: ['HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'status' => 404,
            'type' => '/errors/404',
            'detail' => 'Réaction introuvable',
            'description' => 'Réaction introuvable',
        ]);
        $this->assertSame(1, $this->countReactions());
    }

    public function test_a_stranger_cannot_take_back_a_reaction(): void
    {
        $author = $this->user('alice_drums');
        $thread = $this->directThread($author, $this->user('bob_bass'));
        $message = $this->message($thread, $author);
        MessageReactionFactory::new(['message' => $message, 'user' => $author, 'emoji' => MessageReactionEmoji::Heart->value])->create();

        $this->client->loginUser($this->user('intrus'));
        $this->client->request(
            'DELETE',
            '/api/message_threads/' . $thread->id . '/messages/' . $message->id . '/reactions/heart',
            server: ['HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'status' => 404,
            'type' => '/errors/404',
            'detail' => 'Thread not found.',
            'description' => 'Thread not found.',
        ]);
        $this->assertSame(1, $this->countReactions());
    }

    public function test_a_blocked_pair_cannot_take_back_a_reaction(): void
    {
        $author = $this->user('alice_drums');
        $reader = $this->user('bob_bass');
        UserBlockFactory::new()->create(['blocker' => $author, 'blocked' => $reader]);
        $thread = $this->directThread($author, $reader);
        $message = $this->message($thread, $author);
        MessageReactionFactory::new(['message' => $message, 'user' => $reader, 'emoji' => MessageReactionEmoji::Heart->value])->create();

        $this->client->loginUser($reader);
        $this->client->request(
            'DELETE',
            '/api/message_threads/' . $thread->id . '/messages/' . $message->id . '/reactions/heart',
            server: ['HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/403',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'status' => 403,
            'type' => '/errors/403',
            'detail' => 'Tu ne peux pas échanger de messages avec cet utilisateur',
            'description' => 'Tu ne peux pas échanger de messages avec cet utilisateur',
        ]);
        $this->assertSame(1, $this->countReactions());
    }

    public function test_the_list_counts_the_reactions_of_the_page(): void
    {
        $author = $this->user('alice_drums');
        $reader = $this->user('bob_bass');
        $thread = $this->directThread($author, $reader);
        $message = $this->message($thread, $author);
        MessageReactionFactory::new(['message' => $message, 'user' => $author, 'emoji' => MessageReactionEmoji::Guitar->value])->create();
        MessageReactionFactory::new(['message' => $message, 'user' => $reader, 'emoji' => MessageReactionEmoji::ThumbsUp->value])->create();
        $messageId = (string) $message->id;

        $this->client->loginUser($author);
        $this->client->request('GET', '/api/messages/' . $thread->id);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Message',
            '@id' => '/api/messages/' . $thread->id,
            '@type' => 'Collection',
            'member' => [
                [
                    '@id' => '/api/messages/' . $messageId,
                    '@type' => 'Message',
                    'id' => $messageId,
                    'creation_datetime' => '2026-10-20T20:00:00+00:00',
                    'author' => [
                        '@id' => '/api/users/' . $author->id,
                        '@type' => 'User',
                        'id' => $author->id,
                        'username' => 'alice_drums',
                        'display_name' => 'alice_drums',
                    ],
                    'content' => 'on répète mardi',
                    'is_seen' => false,
                    'is_deleted' => false,
                    // In the palette's order, whatever order they were left in.
                    'reactions' => [
                        [
                            'key' => 'thumbs_up',
                            'emoji' => '👍',
                            'count' => 1,
                            'has_reacted' => false,
                            'users' => [['id' => $reader->id, 'display_name' => 'bob_bass']],
                        ],
                        [
                            'key' => 'guitar',
                            'emoji' => '🎸',
                            'count' => 1,
                            'has_reacted' => true,
                            'users' => [['id' => $author->id, 'display_name' => 'alice_drums']],
                        ],
                    ],
                    'editable_content' => 'on répète mardi',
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

    public function test_the_people_behind_a_reaction_carry_their_public_name(): void
    {
        // Outside a band, people go by their public name, as the author does (#1476): the profile's
        // name when it is public, the handle when it is not, and never a closed account's old handle.
        $author = $this->user('alice_drums');
        $author->profile->displayName = 'Alice Martin';
        $author->profile->isPublic = false;
        \Zenstruck\Foundry\Persistence\save($author);
        $reader = $this->user('bob_bass');
        $reader->profile->displayName = 'Bob Dupont';
        \Zenstruck\Foundry\Persistence\save($reader);
        $gone = UserFactory::new()->asBaseUser()->create([
            'username' => 'deleted_3f2504e0',
            'email' => 'gone@test.com',
            'deletionDatetime' => new \DateTimeImmutable('2026-09-01 10:00:00'),
        ]);
        $thread = $this->directThread($author, $reader);
        $message = $this->message($thread, $author);
        foreach ([$gone, $reader, $author] as $user) {
            MessageReactionFactory::new(['message' => $message, 'user' => $user, 'emoji' => MessageReactionEmoji::Fire->value])->create();
        }
        $messageId = (string) $message->id;

        $this->client->loginUser($reader);
        $this->client->request('GET', '/api/messages/' . $thread->id);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Message',
            '@id' => '/api/messages/' . $thread->id,
            '@type' => 'Collection',
            'member' => [
                [
                    '@id' => '/api/messages/' . $messageId,
                    '@type' => 'Message',
                    'id' => $messageId,
                    'creation_datetime' => '2026-10-20T20:00:00+00:00',
                    'author' => [
                        '@id' => '/api/users/' . $author->id,
                        '@type' => 'User',
                        'id' => $author->id,
                        'username' => 'alice_drums',
                        'display_name' => 'alice_drums',
                    ],
                    'content' => 'on répète mardi',
                    'is_seen' => false,
                    'is_deleted' => false,
                    // The viewer first, then the others by name.
                    'reactions' => [
                        [
                            'key' => 'fire',
                            'emoji' => '🔥',
                            'count' => 3,
                            'has_reacted' => true,
                            'users' => [
                                ['id' => $reader->id, 'display_name' => 'Bob Dupont'],
                                ['id' => $author->id, 'display_name' => 'alice_drums'],
                                ['id' => $gone->id, 'display_name' => 'Utilisateur supprimé'],
                            ],
                        ],
                    ],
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

    public function test_a_deleted_message_keeps_the_people_behind_its_reactions(): void
    {
        $author = $this->user('alice_drums');
        $reader = $this->user('bob_bass');
        $thread = $this->directThread($author, $reader);
        $message = MessageFactory::new([
            'thread' => $thread,
            'author' => $author,
            'content' => '',
            'creationDatetime' => new \DateTimeImmutable('2026-10-20 20:00:00'),
            'deletionDatetime' => new \DateTimeImmutable('2026-10-21 08:00:00'),
        ])->create();
        MessageReactionFactory::new(['message' => $message, 'user' => $reader, 'emoji' => MessageReactionEmoji::Heart->value])->create();
        $messageId = (string) $message->id;

        $this->client->loginUser($author);
        $this->client->request('GET', '/api/messages/' . $thread->id);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Message',
            '@id' => '/api/messages/' . $thread->id,
            '@type' => 'Collection',
            'member' => [
                [
                    '@id' => '/api/messages/' . $messageId,
                    '@type' => 'Message',
                    'id' => $messageId,
                    'creation_datetime' => '2026-10-20T20:00:00+00:00',
                    'author' => [
                        '@id' => '/api/users/' . $author->id,
                        '@type' => 'User',
                        'id' => $author->id,
                        'username' => 'alice_drums',
                        'display_name' => 'alice_drums',
                    ],
                    'content' => '',
                    'is_seen' => false,
                    'is_deleted' => true,
                    'reactions' => [
                        [
                            'key' => 'heart',
                            'emoji' => '❤️',
                            'count' => 1,
                            'has_reacted' => false,
                            'users' => [['id' => $reader->id, 'display_name' => 'bob_bass']],
                        ],
                    ],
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

    private function react(MessageThread $thread, Message $message, string $emoji): void
    {
        $this->client->request(
            'POST',
            '/api/message_threads/' . $thread->id . '/messages/' . $message->id . '/reactions',
            server: ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'],
            content: json_encode(['emoji' => $emoji], JSON_THROW_ON_ERROR),
        );
    }

    private function countReactions(): int
    {
        return self::getContainer()->get(MessageReactionRepository::class)->count([]);
    }

    private function user(string $username): User
    {
        return UserFactory::new()->asBaseUser()->create(['username' => $username, 'email' => $username . '@test.com']);
    }

    private function directThread(User $first, User $second): MessageThread
    {
        $thread = MessageThreadFactory::new()->create();
        MessageParticipantFactory::new(['thread' => $thread, 'participant' => $first])->create();
        MessageParticipantFactory::new(['thread' => $thread, 'participant' => $second])->create();

        return $thread;
    }

    private function message(MessageThread $thread, User $author): Message
    {
        return MessageFactory::new([
            'thread' => $thread,
            'author' => $author,
            'content' => 'on répète mardi',
            'creationDatetime' => new \DateTimeImmutable('2026-10-20 20:00:00'),
        ])->create();
    }
}
