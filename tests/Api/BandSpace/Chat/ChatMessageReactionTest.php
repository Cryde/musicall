<?php

declare(strict_types=1);

namespace App\Tests\Api\BandSpace\Chat;

use App\Entity\BandSpace\BandSpace;
use App\Entity\Message\Message;
use App\Entity\Message\MessageThread;
use App\Entity\User;
use App\Enum\BandSpace\MembershipStatus;
use App\Enum\Message\MessageReactionEmoji;
use App\Repository\Message\MessageReactionRepository;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\Message\MessageFactory;
use App\Tests\Factory\Message\MessageReactionFactory;
use App\Tests\Factory\Message\MessageThreadFactory;
use App\Tests\Factory\User\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;

#[ResetDatabase]
class ChatMessageReactionTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;
    use ClockSensitiveTrait;

    /** As many distinct emojis as a message takes (#1477), 🎹 among them. */
    private const array TWENTY_EMOJIS = [
        '1f3b9' => '🎹', '1f3ba' => '🎺', '1f3bb' => '🎻', '1f941' => '🥁', '1f3a4' => '🎤',
        '1f3a7' => '🎧', '1f3b7' => '🎷', '1fa95' => '🪕', '1f3bc' => '🎼', '1f3b5' => '🎵',
        '1f3b6' => '🎶', '1f64c' => '🙌', '1f44f' => '👏', '1f60d' => '😍', '1f918' => '🤘',
        '1f4af' => '💯', '1f680' => '🚀', '1f31f' => '🌟', '1f37b' => '🍻', '1f60e' => '😎',
    ];

    public function test_not_logged(): void
    {
        $space = BandSpaceFactory::new()->create();
        $channel = $this->channelOf($space);
        $message = $this->messageIn($channel, UserFactory::new()->asBaseUser()->create());

        $this->react($space, $message, 'thumbs_up');

        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertJsonEquals(['code' => 401, 'message' => 'JWT Token not found']);
    }

    public function test_reacting_to_a_message(): void
    {
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $space = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $member])->create();
        $message = $this->messageIn($this->channelOf($space), $member);
        self::mockTime('2026-09-11 09:00:00');

        $this->client->loginUser($member);
        $this->react($space, $message, 'thumbs_up');

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertEquals(new \DateTimeImmutable('2026-09-11 09:00:00'), MessageReactionFactory::first()->creationDatetime);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ChatMessage',
            '@id' => '/api/chat_messages/id=' . $message->id . ';bandSpaceId=' . $space->id,
            '@type' => 'ChatMessage',
            'id' => (string) $message->id,
            'band_space_id' => (string) $space->id,
            'author_id' => (string) $member->id,
            'author_username' => 'batteur',
            'author_display_name' => 'batteur',
            'author_is_deleted' => false,
            'author_profile_picture_url' => null,
            'content' => 'on répète mardi',
            'creation_datetime' => '2026-09-10T20:00:00+00:00',
            'is_pinned' => false,
            'pinned_datetime' => null,
            'pinned_by_username' => null,
            'pinned_by_display_name' => null,
            'read_by_usernames' => [],
            'read_by_display_names' => [],
            'read_count' => 0,
            'reply_to' => null,
            'image' => null,
            'voice_note' => null,
            'poll' => null,
            'poll_result' => null,
            'is_deleted' => false,
            'update_datetime' => null,
            'editable_content' => 'on répète mardi',
            'attachments' => [],
            'reactions' => [
                [
                    'key' => 'thumbs_up',
                    'emoji' => '👍',
                    'count' => 1,
                    'has_reacted' => true,
                    'users' => [['id' => (string) $member->id, 'display_name' => 'batteur']],
                ],
            ],
        ]);
        $this->assertSame(1, $this->countReactions());
    }

    public function test_reacting_twice_with_the_same_emoji_changes_nothing(): void
    {
        // A double tap on a phone, and the reason this is not a toggle endpoint: the second call must
        // leave the reaction where the first one put it rather than quietly take it back.
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $space = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $member])->create();
        $message = $this->messageIn($this->channelOf($space), $member);
        MessageReactionFactory::new(['message' => $message, 'user' => $member, 'emoji' => MessageReactionEmoji::ThumbsUp->value])->create();

        $this->client->loginUser($member);
        $this->react($space, $message, 'thumbs_up');

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ChatMessage',
            '@id' => '/api/chat_messages/id=' . $message->id . ';bandSpaceId=' . $space->id,
            '@type' => 'ChatMessage',
            'id' => (string) $message->id,
            'band_space_id' => (string) $space->id,
            'author_id' => (string) $member->id,
            'author_username' => 'batteur',
            'author_display_name' => 'batteur',
            'author_is_deleted' => false,
            'author_profile_picture_url' => null,
            'content' => 'on répète mardi',
            'creation_datetime' => '2026-09-10T20:00:00+00:00',
            'is_pinned' => false,
            'pinned_datetime' => null,
            'pinned_by_username' => null,
            'pinned_by_display_name' => null,
            'read_by_usernames' => [],
            'read_by_display_names' => [],
            'read_count' => 0,
            'reply_to' => null,
            'image' => null,
            'voice_note' => null,
            'poll' => null,
            'poll_result' => null,
            'is_deleted' => false,
            'update_datetime' => null,
            'editable_content' => 'on répète mardi',
            'attachments' => [],
            'reactions' => [
                [
                    'key' => 'thumbs_up',
                    'emoji' => '👍',
                    'count' => 1,
                    'has_reacted' => true,
                    'users' => [['id' => (string) $member->id, 'display_name' => 'batteur']],
                ],
            ],
        ]);
        $this->assertSame(1, $this->countReactions());
    }

    public function test_reacting_with_any_emoji(): void
    {
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $space = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $member])->create();
        $message = $this->messageIn($this->channelOf($space), $member);

        $this->client->loginUser($member);
        $this->react($space, $message, '1f3b9');

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ChatMessage',
            '@id' => '/api/chat_messages/id=' . $message->id . ';bandSpaceId=' . $space->id,
            '@type' => 'ChatMessage',
            'id' => (string) $message->id,
            'band_space_id' => (string) $space->id,
            'author_id' => (string) $member->id,
            'author_username' => 'batteur',
            'author_display_name' => 'batteur',
            'author_is_deleted' => false,
            'author_profile_picture_url' => null,
            'content' => 'on répète mardi',
            'creation_datetime' => '2026-09-10T20:00:00+00:00',
            'is_pinned' => false,
            'pinned_datetime' => null,
            'pinned_by_username' => null,
            'pinned_by_display_name' => null,
            'read_by_usernames' => [],
            'read_by_display_names' => [],
            'read_count' => 0,
            'reply_to' => null,
            'image' => null,
            'voice_note' => null,
            'poll' => null,
            'poll_result' => null,
            'is_deleted' => false,
            'update_datetime' => null,
            'editable_content' => 'on répète mardi',
            'attachments' => [],
            'reactions' => [
                [
                    'key' => '1f3b9',
                    'emoji' => '🎹',
                    'count' => 1,
                    'has_reacted' => true,
                    'users' => [['id' => (string) $member->id, 'display_name' => 'batteur']],
                ],
            ],
        ]);
        $this->assertSame(1, $this->countReactions());
    }

    public function test_the_hex_key_of_a_quick_pick_joins_its_chip(): void
    {
        // 👍 picked from the full picker sends its code point: it must land on the quick pick's chip,
        // not open a second one beside it.
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $bassist = UserFactory::new()->asBaseUser()->create(['username' => 'bassiste', 'email' => 'bassiste@test.com']);
        $space = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $member])->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $bassist])->create();
        $message = $this->messageIn($this->channelOf($space), $member);
        MessageReactionFactory::new(['message' => $message, 'user' => $bassist, 'emoji' => MessageReactionEmoji::ThumbsUp->value])->create();

        $this->client->loginUser($member);
        $this->react($space, $message, '1f44d');

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ChatMessage',
            '@id' => '/api/chat_messages/id=' . $message->id . ';bandSpaceId=' . $space->id,
            '@type' => 'ChatMessage',
            'id' => (string) $message->id,
            'band_space_id' => (string) $space->id,
            'author_id' => (string) $member->id,
            'author_username' => 'batteur',
            'author_display_name' => 'batteur',
            'author_is_deleted' => false,
            'author_profile_picture_url' => null,
            'content' => 'on répète mardi',
            'creation_datetime' => '2026-09-10T20:00:00+00:00',
            'is_pinned' => false,
            'pinned_datetime' => null,
            'pinned_by_username' => null,
            'pinned_by_display_name' => null,
            'read_by_usernames' => [],
            'read_by_display_names' => [],
            'read_count' => 0,
            'reply_to' => null,
            'image' => null,
            'voice_note' => null,
            'poll' => null,
            'poll_result' => null,
            'is_deleted' => false,
            'update_datetime' => null,
            'editable_content' => 'on répète mardi',
            'attachments' => [],
            'reactions' => [
                [
                    'key' => 'thumbs_up',
                    'emoji' => '👍',
                    'count' => 2,
                    'has_reacted' => true,
                    'users' => [
                        ['id' => (string) $member->id, 'display_name' => 'batteur'],
                        ['id' => (string) $bassist->id, 'display_name' => 'bassiste'],
                    ],
                ],
            ],
        ]);
        $this->assertSame(2, self::getContainer()->get(MessageReactionRepository::class)->count(['emoji' => 'thumbs_up']));
    }

    public function test_the_twenty_first_distinct_emoji_is_refused(): void
    {
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $bassist = UserFactory::new()->asBaseUser()->create(['username' => 'bassiste', 'email' => 'bassiste@test.com']);
        $space = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $member])->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $bassist])->create();
        $message = $this->messageIn($this->channelOf($space), $member);
        foreach (array_keys(self::TWENTY_EMOJIS) as $key) {
            MessageReactionFactory::new(['message' => $message, 'user' => $bassist, 'emoji' => $key])->create();
        }

        $this->client->loginUser($member);
        $this->react($space, $message, '1f3a8');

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
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $bassist = UserFactory::new()->asBaseUser()->create(['username' => 'bassiste', 'email' => 'bassiste@test.com']);
        $space = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $member])->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $bassist])->create();
        $message = $this->messageIn($this->channelOf($space), $member);
        $minute = 0;
        foreach (array_keys(self::TWENTY_EMOJIS) as $key) {
            MessageReactionFactory::new([
                'message' => $message,
                'user' => $bassist,
                'emoji' => $key,
                'creationDatetime' => new \DateTimeImmutable(sprintf('2026-09-10 20:%02d:00', ++$minute)),
            ])->create();
        }

        $this->client->loginUser($member);
        $this->react($space, $message, '1f3b9');

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $bassistEntry = ['id' => (string) $bassist->id, 'display_name' => 'bassiste'];
        $reactions = [];
        foreach (self::TWENTY_EMOJIS as $key => $character) {
            $reactions[] = $key === '1f3b9'
                ? ['key' => $key, 'emoji' => $character, 'count' => 2, 'has_reacted' => true, 'users' => [['id' => (string) $member->id, 'display_name' => 'batteur'], $bassistEntry]]
                : ['key' => $key, 'emoji' => $character, 'count' => 1, 'has_reacted' => false, 'users' => [$bassistEntry]];
        }
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ChatMessage',
            '@id' => '/api/chat_messages/id=' . $message->id . ';bandSpaceId=' . $space->id,
            '@type' => 'ChatMessage',
            'id' => (string) $message->id,
            'band_space_id' => (string) $space->id,
            'author_id' => (string) $member->id,
            'author_username' => 'batteur',
            'author_display_name' => 'batteur',
            'author_is_deleted' => false,
            'author_profile_picture_url' => null,
            'content' => 'on répète mardi',
            'creation_datetime' => '2026-09-10T20:00:00+00:00',
            'is_pinned' => false,
            'pinned_datetime' => null,
            'pinned_by_username' => null,
            'pinned_by_display_name' => null,
            'read_by_usernames' => [],
            'read_by_display_names' => [],
            'read_count' => 0,
            'reply_to' => null,
            'image' => null,
            'voice_note' => null,
            'poll' => null,
            'poll_result' => null,
            'is_deleted' => false,
            'update_datetime' => null,
            'editable_content' => 'on répète mardi',
            'attachments' => [],
            'reactions' => $reactions,
        ]);
        $this->assertSame(21, $this->countReactions());
    }

    public function test_the_chips_come_in_the_order_each_emoji_first_appeared(): void
    {
        // 👍 first appeared at 20:03 although its latest row is 20:10; ❤️ and 🎹 tie at 20:05 and the
        // quick pick goes first; ☔'s all digit key goes through as a key like any other; and the 🔥
        // the viewer adds now lands at the end, although it is a quick pick ranked before 👍.
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $guitarist = UserFactory::new()->asBaseUser()->create(['username' => 'guitariste', 'email' => 'guitariste@test.com']);
        $bassist = UserFactory::new()->asBaseUser()->create(['username' => 'bassiste', 'email' => 'bassiste@test.com']);
        $space = BandSpaceFactory::new()->create();
        foreach ([$member, $guitarist, $bassist] as $user) {
            BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $user])->create();
        }
        $message = $this->messageIn($this->channelOf($space), $member);
        foreach ([
            ['20:10', $bassist, 'thumbs_up'],
            ['20:05', $guitarist, '1f3b9'],
            ['20:07', $bassist, '2614'],
            ['20:05', $bassist, 'heart'],
            ['20:03', $guitarist, 'thumbs_up'],
            ['20:01', $guitarist, 'check'],
        ] as [$time, $user, $key]) {
            MessageReactionFactory::new([
                'message' => $message,
                'user' => $user,
                'emoji' => $key,
                'creationDatetime' => new \DateTimeImmutable('2026-09-10 ' . $time . ':00'),
            ])->create();
        }
        $guitaristEntry = ['id' => (string) $guitarist->id, 'display_name' => 'guitariste'];
        $bassistEntry = ['id' => (string) $bassist->id, 'display_name' => 'bassiste'];

        $this->client->loginUser($member);
        $this->react($space, $message, 'fire');

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ChatMessage',
            '@id' => '/api/chat_messages/id=' . $message->id . ';bandSpaceId=' . $space->id,
            '@type' => 'ChatMessage',
            'id' => (string) $message->id,
            'band_space_id' => (string) $space->id,
            'author_id' => (string) $member->id,
            'author_username' => 'batteur',
            'author_display_name' => 'batteur',
            'author_is_deleted' => false,
            'author_profile_picture_url' => null,
            'content' => 'on répète mardi',
            'creation_datetime' => '2026-09-10T20:00:00+00:00',
            'is_pinned' => false,
            'pinned_datetime' => null,
            'pinned_by_username' => null,
            'pinned_by_display_name' => null,
            'read_by_usernames' => [],
            'read_by_display_names' => [],
            'read_count' => 0,
            'reply_to' => null,
            'image' => null,
            'voice_note' => null,
            'poll' => null,
            'poll_result' => null,
            'is_deleted' => false,
            'update_datetime' => null,
            'editable_content' => 'on répète mardi',
            'attachments' => [],
            'reactions' => [
                ['key' => 'check', 'emoji' => '✅', 'count' => 1, 'has_reacted' => false, 'users' => [$guitaristEntry]],
                ['key' => 'thumbs_up', 'emoji' => '👍', 'count' => 2, 'has_reacted' => false, 'users' => [$guitaristEntry, $bassistEntry]],
                ['key' => 'heart', 'emoji' => '❤️', 'count' => 1, 'has_reacted' => false, 'users' => [$bassistEntry]],
                ['key' => '1f3b9', 'emoji' => '🎹', 'count' => 1, 'has_reacted' => false, 'users' => [$guitaristEntry]],
                ['key' => '2614', 'emoji' => '☔', 'count' => 1, 'has_reacted' => false, 'users' => [$bassistEntry]],
                ['key' => 'fire', 'emoji' => '🔥', 'count' => 1, 'has_reacted' => true, 'users' => [['id' => (string) $member->id, 'display_name' => 'batteur']]],
            ],
        ]);
    }

    public function test_removing_a_reaction(): void
    {
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $space = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $member])->create();
        $message = $this->messageIn($this->channelOf($space), $member);
        MessageReactionFactory::new(['message' => $message, 'user' => $member, 'emoji' => MessageReactionEmoji::Heart->value])->create();

        $this->client->loginUser($member);
        $this->unreact($space, $message, 'heart');

        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->assertSame('', $this->client->getResponse()->getContent());
        $this->assertSame(0, $this->countReactions());
    }

    public function test_removing_a_reaction_with_any_emoji(): void
    {
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $space = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $member])->create();
        $message = $this->messageIn($this->channelOf($space), $member);
        MessageReactionFactory::new(['message' => $message, 'user' => $member, 'emoji' => '1f3f4-200d-2620-fe0f'])->create();

        $this->client->loginUser($member);
        $this->unreact($space, $message, '1f3f4-200d-2620-fe0f');

        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->assertSame('', $this->client->getResponse()->getContent());
        $this->assertSame(0, $this->countReactions());
    }

    public function test_removing_with_the_hex_key_of_a_quick_pick_takes_back_its_slug(): void
    {
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $space = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $member])->create();
        $message = $this->messageIn($this->channelOf($space), $member);
        MessageReactionFactory::new(['message' => $message, 'user' => $member, 'emoji' => MessageReactionEmoji::Heart->value])->create();

        $this->client->loginUser($member);
        $this->unreact($space, $message, '2764');

        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->assertSame('', $this->client->getResponse()->getContent());
        $this->assertSame(0, $this->countReactions());
    }

    public function test_removing_only_takes_back_the_callers_own_reaction(): void
    {
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $other = UserFactory::new()->asBaseUser()->create(['username' => 'bassiste', 'email' => 'bassiste@test.com']);
        $space = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $member])->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $other])->create();
        $message = $this->messageIn($this->channelOf($space), $member);
        MessageReactionFactory::new(['message' => $message, 'user' => $member, 'emoji' => MessageReactionEmoji::Heart->value])->create();
        MessageReactionFactory::new(['message' => $message, 'user' => $other, 'emoji' => MessageReactionEmoji::Heart->value])->create();

        $this->client->loginUser($member);
        $this->unreact($space, $message, 'heart');

        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->assertSame(1, $this->countReactions());
    }

    public function test_removing_a_reaction_never_left_is_a_404(): void
    {
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $space = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $member])->create();
        $message = $this->messageIn($this->channelOf($space), $member);

        $this->client->loginUser($member);
        $this->unreact($space, $message, 'fire');

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Réaction introuvable',
            'description' => 'Réaction introuvable',
            'status' => 404,
            'type' => '/errors/404',
        ]);
    }

    /** @return iterable<string, array{string}> */
    public static function keysNamingNoSingleEmoji(): iterable
    {
        yield 'an unknown slug' => ['aubergine'];
        yield 'empty' => [''];
        yield 'a bare digit' => ['31'];
        yield 'two emojis' => ['1f3b9-1f3b9'];
        yield 'a leading zero' => ['01f3b9'];
        yield 'upper case' => ['1F3B9'];
        yield 'a bare trademark' => ['2122'];
        yield 'past the length cap' => ['1f3f4-' . str_repeat('e0061-', 10) . 'e007f'];
        yield 'the character itself' => ['🎹'];
    }

    #[DataProvider('keysNamingNoSingleEmoji')]
    public function test_a_key_naming_no_single_emoji_is_refused(string $key): void
    {
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $space = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $member])->create();
        $message = $this->messageIn($this->channelOf($space), $member);

        $this->client->loginUser($member);
        $this->react($space, $message, $key);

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

    public function test_a_key_naming_no_single_emoji_cannot_be_removed_either(): void
    {
        // The remove path takes the key from the URL, where there is nothing for the validator to
        // hold: a key nobody can leave names a reaction that cannot exist, so it is the same 404 as
        // one the member never left.
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $space = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $member])->create();
        $message = $this->messageIn($this->channelOf($space), $member);

        $this->client->loginUser($member);
        $this->unreact($space, $message, 'aubergine');

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Réaction introuvable',
            'description' => 'Réaction introuvable',
            'status' => 404,
            'type' => '/errors/404',
        ]);
    }

    public function test_a_non_member_cannot_react(): void
    {
        $stranger = UserFactory::new()->asBaseUser()->create(['username' => 'inconnu', 'email' => 'inconnu@test.com']);
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $space = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $member])->create();
        $message = $this->messageIn($this->channelOf($space), $member);

        $this->client->loginUser($stranger);
        $this->react($space, $message, 'thumbs_up');

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/403',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Tu n\'es pas membre de ce Band Space',
            'description' => 'Tu n\'es pas membre de ce Band Space',
            'status' => 403,
            'type' => '/errors/403',
        ]);
        $this->assertSame(0, $this->countReactions());
    }

    public function test_a_message_that_does_not_exist_is_a_404(): void
    {
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $space = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $member])->create();
        $this->channelOf($space);

        $this->client->loginUser($member);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $space->id . '/chat/messages/3f2504e0-4f89-11d3-9a0c-0305e82c3301/reactions',
            ['emoji' => 'thumbs_up'],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Message introuvable',
            'description' => 'Message introuvable',
            'status' => 404,
            'type' => '/errors/404',
        ]);
    }

    public function test_a_message_from_another_bands_channel_is_a_404(): void
    {
        // The message id is real, the band in the path is not the one holding it. Scoping the lookup
        // to the space is what stops one band reacting to another band's conversation.
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $mine = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $mine, 'user' => $member])->create();
        $this->channelOf($mine);

        $theirs = BandSpaceFactory::new()->create();
        $theirMessage = $this->messageIn($this->channelOf($theirs), $member);

        $this->client->loginUser($member);
        $this->react($mine, $theirMessage, 'thumbs_up');

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Message introuvable',
            'description' => 'Message introuvable',
            'status' => 404,
            'type' => '/errors/404',
        ]);
        $this->assertSame(0, $this->countReactions());
    }

    public function test_a_space_pending_deletion_refuses_a_reaction(): void
    {
        // Reading stays open for the whole grace period, writing does not. This falls out of the
        // processor using checkMemberForWrite().
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $space = BandSpaceFactory::new()->create([
            'deletionScheduledDatetime' => new \DateTimeImmutable('+30 days'),
        ]);
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $member])->create();
        $message = $this->messageIn($this->channelOf($space), $member);

        $this->client->loginUser($member);
        $this->react($space, $message, 'thumbs_up');

        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/409',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Cet espace est en attente de suppression, les modifications sont désactivées',
            'description' => 'Cet espace est en attente de suppression, les modifications sont désactivées',
            'status' => 409,
            'type' => '/errors/409',
        ]);
    }

    public function test_a_space_pending_deletion_refuses_taking_a_reaction_back(): void
    {
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $space = BandSpaceFactory::new()->create([
            'deletionScheduledDatetime' => new \DateTimeImmutable('+30 days'),
        ]);
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $member])->create();
        $message = $this->messageIn($this->channelOf($space), $member);
        MessageReactionFactory::new(['message' => $message, 'user' => $member, 'emoji' => MessageReactionEmoji::Fire->value])->create();

        $this->client->loginUser($member);
        $this->unreact($space, $message, 'fire');

        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/409',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Cet espace est en attente de suppression, les modifications sont désactivées',
            'description' => 'Cet espace est en attente de suppression, les modifications sont désactivées',
            'status' => 409,
            'type' => '/errors/409',
        ]);
        $this->assertSame(1, $this->countReactions());
    }

    public function test_the_list_aggregates_the_counts_and_marks_the_viewers_own(): void
    {
        $viewer = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $second = UserFactory::new()->asBaseUser()->create(['username' => 'bassiste', 'email' => 'bassiste@test.com']);
        $third = UserFactory::new()->asBaseUser()->create(['username' => 'chanteur', 'email' => 'chanteur@test.com']);
        $space = BandSpaceFactory::new()->create();
        foreach ([$viewer, $second, $third] as $user) {
            BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $user])->create();
        }
        $message = $this->messageIn($this->channelOf($space), $viewer);

        MessageReactionFactory::new(['message' => $message, 'user' => $viewer, 'emoji' => MessageReactionEmoji::ThumbsUp->value])->create();
        MessageReactionFactory::new(['message' => $message, 'user' => $second, 'emoji' => MessageReactionEmoji::ThumbsUp->value])->create();
        MessageReactionFactory::new(['message' => $message, 'user' => $third, 'emoji' => MessageReactionEmoji::Heart->value])->create();

        $this->client->loginUser($viewer);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ChatMessage',
            '@id' => '/api/band_spaces/' . $space->id . '/chat/messages',
            '@type' => 'Collection',
            'totalItems' => 1,
            'member' => [
                [
                    '@id' => '/api/chat_messages/id=' . $message->id . ';bandSpaceId=' . $space->id,
                    '@type' => 'ChatMessage',
                    'id' => (string) $message->id,
                    'band_space_id' => (string) $space->id,
                    'author_id' => (string) $viewer->id,
                    'author_username' => 'batteur',
                    'author_display_name' => 'batteur',
                    'author_is_deleted' => false,
                    'author_profile_picture_url' => null,
                    'content' => 'on répète mardi',
                    'creation_datetime' => '2026-09-10T20:00:00+00:00',
                    'is_pinned' => false,
                    'pinned_datetime' => null,
                    'pinned_by_username' => null,
                    'pinned_by_display_name' => null,
                    'read_by_usernames' => [],
                    'read_by_display_names' => [],
                    'read_count' => 0,
                    'reply_to' => null,
                    'image' => null,
                    'voice_note' => null,
                    'poll' => null,
                    'poll_result' => null,
                    'is_deleted' => false,
                    'update_datetime' => null,
                    'editable_content' => 'on répète mardi',
                    'attachments' => [],
                    // Two members on the thumb, one on the heart, and every other emoji absent rather
                    // than present with a zero.
                    'reactions' => [
                        [
                            'key' => 'thumbs_up',
                            'emoji' => '👍',
                            'count' => 2,
                            'has_reacted' => true,
                            'users' => [
                                ['id' => (string) $viewer->id, 'display_name' => 'batteur'],
                                ['id' => (string) $second->id, 'display_name' => 'bassiste'],
                            ],
                        ],
                        [
                            'key' => 'heart',
                            'emoji' => '❤️',
                            'count' => 1,
                            'has_reacted' => false,
                            'users' => [['id' => (string) $third->id, 'display_name' => 'chanteur']],
                        ],
                    ],
                ],
            ],
        ]);
    }

    public function test_reactions_left_at_the_same_time_keep_the_quick_pick_order(): void
    {
        // Every reaction older than #1477 got its message's time, so they all tie: the old enum order
        // is what keeps the row they had. Inserted backwards on purpose, so the order cannot be the
        // database's.
        $viewer = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $space = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $viewer])->create();
        $message = $this->messageIn($this->channelOf($space), $viewer);

        foreach ([MessageReactionEmoji::Check, MessageReactionEmoji::Guitar, MessageReactionEmoji::ThumbsDown] as $emoji) {
            MessageReactionFactory::new(['message' => $message, 'user' => $viewer, 'emoji' => $emoji->value])->create();
        }
        $viewerEntry = ['id' => (string) $viewer->id, 'display_name' => 'batteur'];

        $this->client->loginUser($viewer);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ChatMessage',
            '@id' => '/api/band_spaces/' . $space->id . '/chat/messages',
            '@type' => 'Collection',
            'totalItems' => 1,
            'member' => [
                [
                    '@id' => '/api/chat_messages/id=' . $message->id . ';bandSpaceId=' . $space->id,
                    '@type' => 'ChatMessage',
                    'id' => (string) $message->id,
                    'band_space_id' => (string) $space->id,
                    'author_id' => (string) $viewer->id,
                    'author_username' => 'batteur',
                    'author_display_name' => 'batteur',
                    'author_is_deleted' => false,
                    'author_profile_picture_url' => null,
                    'content' => 'on répète mardi',
                    'creation_datetime' => '2026-09-10T20:00:00+00:00',
                    'is_pinned' => false,
                    'pinned_datetime' => null,
                    'pinned_by_username' => null,
                    'pinned_by_display_name' => null,
                    'read_by_usernames' => [],
                    'read_by_display_names' => [],
                    'read_count' => 0,
                    'reply_to' => null,
                    'image' => null,
                    'voice_note' => null,
                    'poll' => null,
                    'poll_result' => null,
                    'is_deleted' => false,
                    'update_datetime' => null,
                    'editable_content' => 'on répète mardi',
                    'attachments' => [],
                    'reactions' => [
                        ['key' => 'thumbs_down', 'emoji' => '👎', 'count' => 1, 'has_reacted' => true, 'users' => [$viewerEntry]],
                        ['key' => 'guitar', 'emoji' => '🎸', 'count' => 1, 'has_reacted' => true, 'users' => [$viewerEntry]],
                        ['key' => 'check', 'emoji' => '✅', 'count' => 1, 'has_reacted' => true, 'users' => [$viewerEntry]],
                    ],
                ],
            ],
        ]);
    }

    public function test_a_former_members_reaction_still_counts_under_their_band_name(): void
    {
        // Their messages stay, so their reactions stay: the count on an old message records what the
        // band thought at the time, and rewriting it when somebody walks away would falsify history.
        // Their membership row stays too, so they keep the name the band knew them by (#1476).
        $viewer = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $gone = UserFactory::new()->asBaseUser()->create(['username' => 'parti', 'email' => 'parti@test.com']);
        $space = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $viewer])->create();
        BandSpaceMembershipFactory::new([
            'bandSpace' => $space,
            'user' => $gone,
            'status' => MembershipStatus::Left,
            'leftDatetime' => new \DateTimeImmutable('2026-09-11 09:00:00'),
            'stageName' => 'Le Parti',
        ])->create();
        $message = $this->messageIn($this->channelOf($space), $viewer);
        MessageReactionFactory::new(['message' => $message, 'user' => $gone, 'emoji' => MessageReactionEmoji::Party->value])->create();

        $this->client->loginUser($viewer);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ChatMessage',
            '@id' => '/api/band_spaces/' . $space->id . '/chat/messages',
            '@type' => 'Collection',
            'totalItems' => 1,
            'member' => [
                [
                    '@id' => '/api/chat_messages/id=' . $message->id . ';bandSpaceId=' . $space->id,
                    '@type' => 'ChatMessage',
                    'id' => (string) $message->id,
                    'band_space_id' => (string) $space->id,
                    'author_id' => (string) $viewer->id,
                    'author_username' => 'batteur',
                    'author_display_name' => 'batteur',
                    'author_is_deleted' => false,
                    'author_profile_picture_url' => null,
                    'content' => 'on répète mardi',
                    'creation_datetime' => '2026-09-10T20:00:00+00:00',
                    'is_pinned' => false,
                    'pinned_datetime' => null,
                    'pinned_by_username' => null,
                    'pinned_by_display_name' => null,
                    'read_by_usernames' => [],
                    'read_by_display_names' => [],
                    'read_count' => 0,
                    'reply_to' => null,
                    'image' => null,
                    'voice_note' => null,
                    'poll' => null,
                    'poll_result' => null,
                    'is_deleted' => false,
                    'update_datetime' => null,
                    'editable_content' => 'on répète mardi',
                    'attachments' => [],
                    'reactions' => [
                        [
                            'key' => 'party',
                            'emoji' => '🎉',
                            'count' => 1,
                            'has_reacted' => false,
                            'users' => [['id' => (string) $gone->id, 'display_name' => 'Le Parti']],
                        ],
                    ],
                ],
            ],
        ]);
    }

    public function test_the_reactions_cost_one_query_for_the_whole_page(): void
    {
        // The trap the issue names: a page asking for its own reactions message by message is the same
        // N+1 class the author projection exists to avoid. Twelve messages carrying three reactions
        // each would be twelve extra queries, and hydrating the reacting users to name them (#1476)
        // would be far more, since User force-loads three profile tables (#730).
        $viewer = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $space = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $viewer])->create();
        $channel = $this->channelOf($space);

        $reactors = [];
        foreach (range(1, 3) as $index) {
            $reactors[] = UserFactory::new()->asBaseUser()->create([
                'username' => 'reacteur_' . $index,
                'email' => 'reacteur' . $index . '@test.com',
            ]);
        }

        foreach (range(1, 12) as $index) {
            $message = MessageFactory::new([
                'thread' => $channel,
                'author' => $viewer,
                'content' => 'message ' . $index,
                'creationDatetime' => new \DateTimeImmutable(sprintf('2026-09-10 20:%02d:00', $index)),
            ])->create();

            foreach ($reactors as $position => $reactor) {
                MessageReactionFactory::new([
                    'message' => $message,
                    'user' => $reactor,
                    'emoji' => MessageReactionEmoji::cases()[$position]->value,
                ])->create();
            }
        }

        $this->client->loginUser($viewer);
        $this->client->enableProfiler();
        // The factories above left everything managed, which would hide the very lazy loads this test
        // exists to count.
        self::getContainer()->get('doctrine')->getManager()->clear();
        self::getContainer()->get('doctrine.debug_data_holder')->reset();
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        $reactions = $this->getResponseAsArray()['member'][0]['reactions'];
        $this->assertCount(3, $reactions);
        $this->assertSame([['id' => (string) $reactors[0]->id, 'display_name' => 'reacteur_1']], $reactions[0]['users']);

        foreach (['user_musician_profile', 'user_notification_preference'] as $profileTable) {
            // At most one, and it is the authenticated viewer the firewall loads before the provider
            // runs. Hydrating the three reacting users would put this at four.
            $this->assertLessThanOrEqual(
                1,
                count($this->queriesMatching($profileTable)),
                sprintf('Naming who reacted must not hydrate them, and %s says it did', $profileTable),
            );
        }

        // Measured at 12 for this page, the reactors and the read positions (#977) included.
        // A measurement rather than a sum: the breakdown this comment used to carry had drifted, so
        // re-measure rather than reason about it. The margin is for a change to the firewall, not for a
        // per-message query, which would put this past twenty.
        $this->assertLessThanOrEqual(
            13,
            $this->client->getProfile()->getCollector('db')->getQueryCount(),
            'The reactions must cost a fixed number of queries whatever the page holds',
        );
    }

    public function test_the_people_behind_a_reaction_come_viewer_first_then_in_reaction_order(): void
    {
        // « Samedi 20h ? » answered with thumbs: who said yes (#1476), in the order they said it
        // (#1477). Each one under what the band calls them, not their handle. By name these would
        // read Agathe, Élodie, Zoé; and the viewer first although they reacted after everyone.
        $viewer = UserFactory::new()->asBaseUser()->create(['username' => 'zorro', 'email' => 'zorro@test.com']);
        $zoe = UserFactory::new()->asBaseUser()->create(['username' => 'aaa_guitare', 'email' => 'aaa@test.com']);
        $elodie = UserFactory::new()->asBaseUser()->create(['username' => 'mmm_chant', 'email' => 'mmm@test.com']);
        $agathe = UserFactory::new()->asBaseUser()->create(['username' => 'zzz_basse', 'email' => 'zzz@test.com']);
        $space = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $viewer])->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $zoe, 'stageName' => 'Zoé'])->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $elodie, 'stageName' => 'Élodie'])->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $agathe, 'stageName' => 'Agathe'])->create();
        $message = $this->messageIn($this->channelOf($space), $viewer);
        foreach (['20:03' => $zoe, '20:01' => $elodie, '20:04' => $viewer, '20:02' => $agathe] as $time => $user) {
            MessageReactionFactory::new([
                'message' => $message,
                'user' => $user,
                'emoji' => MessageReactionEmoji::ThumbsUp->value,
                'creationDatetime' => new \DateTimeImmutable('2026-09-10 ' . $time . ':00'),
            ])->create();
        }

        $this->client->loginUser($viewer);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ChatMessage',
            '@id' => '/api/band_spaces/' . $space->id . '/chat/messages',
            '@type' => 'Collection',
            'totalItems' => 1,
            'member' => [
                [
                    '@id' => '/api/chat_messages/id=' . $message->id . ';bandSpaceId=' . $space->id,
                    '@type' => 'ChatMessage',
                    'id' => (string) $message->id,
                    'band_space_id' => (string) $space->id,
                    'author_id' => (string) $viewer->id,
                    'author_username' => 'zorro',
                    'author_display_name' => 'zorro',
                    'author_is_deleted' => false,
                    'author_profile_picture_url' => null,
                    'content' => 'on répète mardi',
                    'creation_datetime' => '2026-09-10T20:00:00+00:00',
                    'is_pinned' => false,
                    'pinned_datetime' => null,
                    'pinned_by_username' => null,
                    'pinned_by_display_name' => null,
                    'read_by_usernames' => [],
                    'read_by_display_names' => [],
                    'read_count' => 0,
                    'reply_to' => null,
                    'image' => null,
                    'voice_note' => null,
                    'poll' => null,
                    'poll_result' => null,
                    'is_deleted' => false,
                    'update_datetime' => null,
                    'editable_content' => 'on répète mardi',
                    'attachments' => [],
                    'reactions' => [
                        [
                            'key' => 'thumbs_up',
                            'emoji' => '👍',
                            'count' => 4,
                            'has_reacted' => true,
                            'users' => [
                                ['id' => (string) $viewer->id, 'display_name' => 'zorro'],
                                ['id' => (string) $elodie->id, 'display_name' => 'Élodie'],
                                ['id' => (string) $agathe->id, 'display_name' => 'Agathe'],
                                ['id' => (string) $zoe->id, 'display_name' => 'Zoé'],
                            ],
                        ],
                    ],
                ],
            ],
        ]);
    }

    public function test_a_closed_account_that_reacted_is_not_named(): void
    {
        // DeleteAccountProcedure leaves the stage name and rewrites the handle, and neither may show.
        $viewer = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $gone = UserFactory::new()->asBaseUser()->create([
            'username' => 'deleted_3f2504e0',
            'email' => 'gone@test.com',
            'deletionDatetime' => new \DateTimeImmutable('2026-09-01 10:00:00'),
        ]);
        $space = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $viewer])->create();
        BandSpaceMembershipFactory::new([
            'bandSpace' => $space,
            'user' => $gone,
            'status' => MembershipStatus::Left,
            'stageName' => 'Le Bassiste',
        ])->create();
        $message = $this->messageIn($this->channelOf($space), $viewer);
        MessageReactionFactory::new(['message' => $message, 'user' => $gone, 'emoji' => MessageReactionEmoji::Heart->value])->create();

        $this->client->loginUser($viewer);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ChatMessage',
            '@id' => '/api/band_spaces/' . $space->id . '/chat/messages',
            '@type' => 'Collection',
            'totalItems' => 1,
            'member' => [
                [
                    '@id' => '/api/chat_messages/id=' . $message->id . ';bandSpaceId=' . $space->id,
                    '@type' => 'ChatMessage',
                    'id' => (string) $message->id,
                    'band_space_id' => (string) $space->id,
                    'author_id' => (string) $viewer->id,
                    'author_username' => 'batteur',
                    'author_display_name' => 'batteur',
                    'author_is_deleted' => false,
                    'author_profile_picture_url' => null,
                    'content' => 'on répète mardi',
                    'creation_datetime' => '2026-09-10T20:00:00+00:00',
                    'is_pinned' => false,
                    'pinned_datetime' => null,
                    'pinned_by_username' => null,
                    'pinned_by_display_name' => null,
                    'read_by_usernames' => [],
                    'read_by_display_names' => [],
                    'read_count' => 0,
                    'reply_to' => null,
                    'image' => null,
                    'voice_note' => null,
                    'poll' => null,
                    'poll_result' => null,
                    'is_deleted' => false,
                    'update_datetime' => null,
                    'editable_content' => 'on répète mardi',
                    'attachments' => [],
                    'reactions' => [
                        [
                            'key' => 'heart',
                            'emoji' => '❤️',
                            'count' => 1,
                            'has_reacted' => false,
                            'users' => [['id' => (string) $gone->id, 'display_name' => 'Utilisateur supprimé']],
                        ],
                    ],
                ],
            ],
        ]);
    }

    public function test_a_deleted_message_keeps_the_people_behind_its_reactions(): void
    {
        $viewer = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $guitarist = UserFactory::new()->asBaseUser()->create(['username' => 'lou_g', 'email' => 'lou@test.com']);
        $space = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $viewer])->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $guitarist, 'stageName' => 'Lou'])->create();
        $message = MessageFactory::new([
            'thread' => $this->channelOf($space),
            'author' => $viewer,
            'content' => '',
            'creationDatetime' => new \DateTimeImmutable('2026-09-10 20:00:00'),
            'deletionDatetime' => new \DateTimeImmutable('2026-09-11 08:00:00'),
        ])->create();
        MessageReactionFactory::new(['message' => $message, 'user' => $guitarist, 'emoji' => MessageReactionEmoji::ThumbsUp->value])->create();

        $this->client->loginUser($viewer);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ChatMessage',
            '@id' => '/api/band_spaces/' . $space->id . '/chat/messages',
            '@type' => 'Collection',
            'totalItems' => 1,
            'member' => [
                [
                    '@id' => '/api/chat_messages/id=' . $message->id . ';bandSpaceId=' . $space->id,
                    '@type' => 'ChatMessage',
                    'id' => (string) $message->id,
                    'band_space_id' => (string) $space->id,
                    'author_id' => (string) $viewer->id,
                    'author_username' => 'batteur',
                    'author_display_name' => 'batteur',
                    'author_is_deleted' => false,
                    'author_profile_picture_url' => null,
                    'content' => '',
                    'creation_datetime' => '2026-09-10T20:00:00+00:00',
                    'is_pinned' => false,
                    'pinned_datetime' => null,
                    'pinned_by_username' => null,
                    'pinned_by_display_name' => null,
                    'read_by_usernames' => [],
                    'read_by_display_names' => [],
                    'read_count' => 0,
                    'reply_to' => null,
                    'image' => null,
                    'voice_note' => null,
                    'poll' => null,
                    'poll_result' => null,
                    'is_deleted' => true,
                    'update_datetime' => null,
                    'editable_content' => null,
                    'attachments' => [],
                    'reactions' => [
                        [
                            'key' => 'thumbs_up',
                            'emoji' => '👍',
                            'count' => 1,
                            'has_reacted' => false,
                            'users' => [['id' => (string) $guitarist->id, 'display_name' => 'Lou']],
                        ],
                    ],
                ],
            ],
        ]);
    }

    private function channelOf(BandSpace $bandSpace): MessageThread
    {
        return MessageThreadFactory::new()->forBandSpace($bandSpace)->create();
    }

    private function messageIn(MessageThread $channel, User $author): Message
    {
        return MessageFactory::new([
            'thread' => $channel,
            'author' => $author,
            'content' => 'on répète mardi',
            'creationDatetime' => new \DateTimeImmutable('2026-09-10 20:00:00'),
        ])->create();
    }

    private function react(BandSpace $bandSpace, Message $message, string $emoji): void
    {
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/chat/messages/' . $message->id . '/reactions',
            ['emoji' => $emoji],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'],
        );
    }

    private function unreact(BandSpace $bandSpace, Message $message, string $emoji): void
    {
        $this->client->request(
            'DELETE',
            '/api/band_spaces/' . $bandSpace->id . '/chat/messages/' . $message->id . '/reactions/' . $emoji,
            [],
            [],
            ['HTTP_ACCEPT' => 'application/ld+json'],
        );
    }

    private function countReactions(): int
    {
        return self::getContainer()->get(MessageReactionRepository::class)->count([]);
    }

    /**
     * @return list<string>
     */
    private function queriesMatching(string $needle): array
    {
        $profile = $this->client->getProfile();
        $this->assertNotFalse($profile, 'The profiler must be enabled to inspect the queries.');

        $matching = [];
        foreach ($profile->getCollector('db')->getQueries()['default'] ?? [] as $query) {
            $sql = (string) $query['sql'];
            if (str_contains($sql, $needle)) {
                $matching[] = $sql;
            }
        }

        return $matching;
    }
}
