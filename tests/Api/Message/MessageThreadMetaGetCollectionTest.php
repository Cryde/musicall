<?php

namespace App\Tests\Api\Message;

use PHPUnit\Framework\Attributes\DataProvider;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Entity\User;
use App\Enum\BandSpace\BandSpaceSearchResultType;
use App\Enum\BandSpace\MembershipStatus;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\BandSpace\TaskFactory;
use App\Tests\Factory\Message\MessageAttachmentFactory;
use App\Tests\Factory\Message\MessageFactory;
use App\Tests\Factory\Message\MessageMentionFactory;
use App\Tests\Factory\Message\MessageParticipantFactory;
use App\Tests\Factory\Message\MessageThreadFactory;
use App\Tests\Factory\Message\MessageThreadMetaFactory;
use App\Tests\Factory\User\UserFactory;
use App\Tests\Factory\User\UserProfilePictureFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class MessageThreadMetaGetCollectionTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_not_logged(): void
    {
        $this->client->request('GET', '/api/message_thread_metas', );
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function test_get_message_thread_meta(): void
    {
        $user1 = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_1', 'email' => 'base_user1@email.com']);
        $user2 = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_2', 'email' => 'base_user2@email.com']);
        $user3 = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_3', 'email' => 'base_user3@email.com']);
        // The inbox names people by their public profile name (#1118); a private one stays hidden.
        $user2->profile->displayName = 'Samuel Dupont';
        $user1->profile->displayName = 'Alexandre Martin';
        $user1->profile->isPublic = false;
        self::getContainer()->get('doctrine')->getManager()->flush();

        $thread = MessageThreadFactory::new()->create();
        $mp1 = MessageParticipantFactory::new(['thread' => $thread, 'participant' => $user1])->create();
        $mp2 = MessageParticipantFactory::new(['thread' => $thread, 'participant' => $user2])->create();
        $message = MessageFactory::new([
            'author' => $user1,
            'thread' => $thread,
            'content' => 'basic_content with <b>html</b> in it'
        ])->create();
        $thread->lastMessage = $message;
        \Zenstruck\Foundry\Persistence\save($thread);
        // An earlier message from the other participant, so the count under test is non-zero. Without
        // it the only message is $user1's own, and a zero would pass against an implementation that
        // always returned zero.
        MessageFactory::new([
            'author' => $user2,
            'thread' => $thread,
            'content' => 'something to read',
            'creationDatetime' => new \DateTimeImmutable('2026-08-01 09:00:00'),
        ])->create();
        $meta = MessageThreadMetaFactory::new(['user' => $user1, 'thread' => $thread])->create();

        // thread between user2 & user3 : shouldn't appear in the response
        $otherThread = MessageThreadFactory::new()->create();
        MessageParticipantFactory::new(['thread' => $otherThread, 'participant' => $user2])->create();
        MessageParticipantFactory::new(['thread' => $otherThread, 'participant' => $user3])->create();
        $message2 = MessageFactory::new(['author' => $user2, 'thread' => $otherThread, 'content' => ''])->create();
        $otherThread->lastMessage = $message2;
        \Zenstruck\Foundry\Persistence\save($otherThread);
        MessageThreadMetaFactory::new(['user' => $user2, 'thread' => $otherThread])->create();

        $this->client->loginUser($user1);
        $this->client->enableProfiler();
        self::getContainer()->get('doctrine.debug_data_holder')->reset();
        $this->client->request('GET', '/api/message_thread_metas', );
        $this->assertResponseIsSuccessful();
        $this->assertNoQueryReadsTable('user_profile', 'A participant profile must come with the inbox, never in a query of its own');
        $this->assertJsonEquals([
            '@context'         => '/api/contexts/MessageThreadMeta',
            '@id'              => '/api/message_thread_metas',
            '@type'            => 'Collection',
            'member'     => [
                [
                    '@id' => '/api/message_thread_metas/' . $meta->id,
                    '@type' => 'MessageThreadMeta',
                    'id'      => $meta->id,
                    'unread_count' => 1,
                    'thread'  => [
                        '@id' => '/api/message_threads/' . $thread->id,
                        '@type' => 'MessageThread',
                        'id'                   => $thread->id,
                        'message_participants' => [
                            [
                                '@id' => '/api/message_participants/' . $mp1->id,
                                '@type' => 'MessageParticipant',
                                'participant' => [
                                    '@id' => '/api/users/' . $user1->id,
                                    '@type' => 'User',
                                    'username' => 'base_user_1',
                                    'display_name' => 'base_user_1',
                                    'id'       => $user1->id,
                                ],
                            ], [
                                '@id' => '/api/message_participants/' . $mp2->id,
                                '@type' => 'MessageParticipant',
                                'participant' => [
                                    '@id' => '/api/users/' . $user2->id,
                                    '@type' => 'User',
                                    'username' => 'base_user_2',
                                    'display_name' => 'Samuel Dupont',
                                    'id'       => $user2->id,
                                ],
                            ],
                        ],
                        'last_message'         => [
                            '@id' => '/api/messages/' . $message->id,
                            '@type' => 'Message',
                            'creation_datetime' => $message->creationDatetime->format('c'),
                            'author'            => [
                                '@id' => '/api/users/' . $user1->id,
                                '@type' => 'User',
                                'username' => 'base_user_1',
                                'display_name' => 'base_user_1',
                                'id'       => $user1->id,
                            ],
                            'content'           => 'basic_content with  in it',
                            'content_preview'   => 'basic_content with in it',
                        ],
                        'can_send_media' => true,
                    ],
                ],
            ],
            'totalItems' => 1,
        ]);
    }

    public function test_the_people_of_the_inbox_come_with_it(): void
    {
        $viewer = UserFactory::new()->asBaseUser()->create(['username' => 'viewer', 'email' => 'viewer@email.com']);
        foreach (['alice', 'bob', 'carla'] as $username) {
            $other = UserFactory::new()->asBaseUser()->create([
                'username' => $username,
                'email' => $username . '@email.com',
                'profilePicture' => UserProfilePictureFactory::new(['imageName' => $username . '.webp']),
            ]);
            $thread = MessageThreadFactory::new()->create();
            MessageParticipantFactory::new(['thread' => $thread, 'participant' => $viewer])->create();
            MessageParticipantFactory::new(['thread' => $thread, 'participant' => $other])->create();
            $thread->lastMessage = MessageFactory::new(['author' => $other, 'thread' => $thread, 'content' => 'salut'])->create();
            \Zenstruck\Foundry\Persistence\save($thread);
            MessageThreadMetaFactory::new(['user' => $viewer, 'thread' => $thread])->create();
        }
        // The factories leave everybody managed, which would answer from memory and hide the queries.
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        $this->client->loginUser($entityManager->find(User::class, (string) $viewer->id));
        $this->client->enableProfiler();
        self::getContainer()->get('doctrine.debug_data_holder')->reset();
        $this->client->request('GET', '/api/message_thread_metas');

        $this->assertResponseIsSuccessful();
        $this->assertCount(3, $this->getResponseAsArray()['member']);
        foreach (['user_profile', 'user_profile_picture', 'user_musician_profile', 'user_notification_preference'] as $table) {
            $this->assertNoQueryReadsTable($table, 'One query for each person of the inbox: ' . $table);
        }
    }

    public function test_a_band_space_channel_appears_for_a_member(): void
    {
        // The inverse of what this asserted until #994. A channel now belongs in the inbox beside the
        // direct messages, carrying what it takes to label a row that has no other participant to be
        // named after, and to reach the chat API, which is addressed by space rather than by thread.
        $user = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_1', 'email' => 'base_user1@email.com']);
        $bandSpace = BandSpaceFactory::new(['name' => 'Les Trois Accords'])->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        // No participant row, because a real channel has none: its members are derived from the space.
        $channel = MessageThreadFactory::new()->forBandSpace($bandSpace)->create();
        $message = MessageFactory::new([
            'author' => $user,
            'thread' => $channel,
            'content' => 'dans le groupe',
            'creationDatetime' => new \DateTimeImmutable('2026-09-01 10:00:00'),
        ])->create();
        $channel->lastMessage = $message;
        \Zenstruck\Foundry\Persistence\save($channel);
        $meta = MessageThreadMetaFactory::new(['user' => $user, 'thread' => $channel])->create();

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/message_thread_metas');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context'   => '/api/contexts/MessageThreadMeta',
            '@id'        => '/api/message_thread_metas',
            '@type'      => 'Collection',
            'member'     => [
                [
                    '@id'   => '/api/message_thread_metas/' . $meta->id,
                    '@type' => 'MessageThreadMeta',
                    'id'    => (string) $meta->id,
                    // Own message, and you have read what you wrote.
                    'unread_count' => 0,
                    'thread' => [
                        '@id'   => '/api/message_threads/' . $channel->id,
                        '@type' => 'MessageThread',
                        'id'    => (string) $channel->id,
                        'message_participants' => [],
                        'last_message' => [
                            '@id'   => '/api/messages/' . $message->id,
                            '@type' => 'Message',
                            'creation_datetime' => '2026-09-01T10:00:00+00:00',
                            'author' => [
                                '@id'   => '/api/users/' . $user->id,
                                '@type' => 'User',
                                'id'    => (string) $user->id,
                                'username' => 'base_user_1',
                                'display_name' => 'base_user_1',
                            ],
                            'content' => 'dans le groupe',
                            'content_preview' => 'dans le groupe',
                        ],
                        'band_space_id'   => (string) $bandSpace->id,
                        'band_space_name' => 'Les Trois Accords',
                        'channel_name'    => 'Général',
                    ],
                ],
            ],
            'totalItems' => 1,
        ]);
    }

    public function test_a_channel_preview_reads_deleted_when_its_last_message_was_deleted(): void
    {
        // A soft delete leaves message_thread.last_message_id valid, which is most of the reason to
        // prefer it, but the preview is computed live from a content that is now empty. Without this
        // the row would fall back to « Aucun message » and deny a conversation that has one (#967).
        $user = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_1', 'email' => 'base_user1@email.com']);
        $bandSpace = BandSpaceFactory::new(['name' => 'Les Trois Accords'])->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $channel = MessageThreadFactory::new()->forBandSpace($bandSpace)->create();
        $message = MessageFactory::new([
            'author' => $user,
            'thread' => $channel,
            'content' => '',
            'creationDatetime' => new \DateTimeImmutable('2026-09-01 10:00:00'),
            'deletionDatetime' => new \DateTimeImmutable('2026-09-01 11:00:00'),
        ])->create();
        $channel->lastMessage = $message;
        \Zenstruck\Foundry\Persistence\save($channel);
        $meta = MessageThreadMetaFactory::new(['user' => $user, 'thread' => $channel])->create();

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/message_thread_metas');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context'   => '/api/contexts/MessageThreadMeta',
            '@id'        => '/api/message_thread_metas',
            '@type'      => 'Collection',
            'member'     => [
                [
                    '@id'   => '/api/message_thread_metas/' . $meta->id,
                    '@type' => 'MessageThreadMeta',
                    'id'    => (string) $meta->id,
                    'unread_count' => 0,
                    'thread' => [
                        '@id'   => '/api/message_threads/' . $channel->id,
                        '@type' => 'MessageThread',
                        'id'    => (string) $channel->id,
                        'message_participants' => [],
                        'last_message' => [
                            '@id'   => '/api/messages/' . $message->id,
                            '@type' => 'Message',
                            'creation_datetime' => '2026-09-01T10:00:00+00:00',
                            'author' => [
                                '@id'   => '/api/users/' . $user->id,
                                '@type' => 'User',
                                'id'    => (string) $user->id,
                                'username' => 'base_user_1',
                                'display_name' => 'base_user_1',
                            ],
                            // Empty, because the delete really emptied it. Only the preview carries
                            // the label, which is the one place the inbox reads.
                            'content' => '',
                            'content_preview' => 'Message supprimé',
                        ],
                        'band_space_id'   => (string) $bandSpace->id,
                        'band_space_name' => 'Les Trois Accords',
                        'channel_name'    => 'Général',
                    ],
                ],
            ],
            'totalItems' => 1,
        ]);
    }

    public function test_a_channel_preview_names_an_attachment_sent_without_text(): void
    {
        // Empty content stopped meaning deleted at #971: a message may carry attachments alone. The
        // deleted case above still reads « Message supprimé », because the flag decides, not the text.
        $user = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_1', 'email' => 'base_user1@email.com']);
        $bandSpace = BandSpaceFactory::new(['name' => 'Les Trois Accords'])->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();
        $task = TaskFactory::new()->create(['bandSpace' => $bandSpace, 'title' => 'Réparer l\'ampli']);

        $channel = MessageThreadFactory::new()->forBandSpace($bandSpace)->create();
        $message = MessageFactory::new([
            'author' => $user,
            'thread' => $channel,
            'content' => '',
            'creationDatetime' => new \DateTimeImmutable('2026-09-01 10:00:00'),
        ])->create();
        MessageAttachmentFactory::new([
            'message' => $message,
            'targetType' => BandSpaceSearchResultType::Task,
            'targetId' => $task->id,
            'label' => 'Réparer l\'ampli',
        ])->create();
        $channel->lastMessage = $message;
        \Zenstruck\Foundry\Persistence\save($channel);
        $meta = MessageThreadMetaFactory::new(['user' => $user, 'thread' => $channel])->create();

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/message_thread_metas');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context'   => '/api/contexts/MessageThreadMeta',
            '@id'        => '/api/message_thread_metas',
            '@type'      => 'Collection',
            'member'     => [
                [
                    '@id'   => '/api/message_thread_metas/' . $meta->id,
                    '@type' => 'MessageThreadMeta',
                    'id'    => (string) $meta->id,
                    'unread_count' => 0,
                    'thread' => [
                        '@id'   => '/api/message_threads/' . $channel->id,
                        '@type' => 'MessageThread',
                        'id'    => (string) $channel->id,
                        'message_participants' => [],
                        'last_message' => [
                            '@id'   => '/api/messages/' . $message->id,
                            '@type' => 'Message',
                            'creation_datetime' => '2026-09-01T10:00:00+00:00',
                            'author' => [
                                '@id'   => '/api/users/' . $user->id,
                                '@type' => 'User',
                                'id'    => (string) $user->id,
                                'username' => 'base_user_1',
                                'display_name' => 'base_user_1',
                            ],
                            'content' => '',
                            'content_preview' => 'Pièce jointe',
                        ],
                        'band_space_id'   => (string) $bandSpace->id,
                        'band_space_name' => 'Les Trois Accords',
                        'channel_name'    => 'Général',
                    ],
                ],
            ],
            'totalItems' => 1,
        ]);
    }

    /**
     * @return iterable<string, array{string, bool, string}>
     */
    public static function previewLabels(): iterable
    {
        yield 'deleted, in French' => ['fr', true, 'Message supprimé'];
        yield 'deleted, in English' => ['en', true, 'Message deleted'];
        yield 'image alone, in French' => ['fr', false, 'Pièce jointe'];
        yield 'image alone, in English' => ['en', false, 'Attachment'];
    }

    /** The two previews the server writes itself follow the reader's language, as the rest of the page does. */
    #[DataProvider('previewLabels')]
    public function test_a_direct_preview_label_is_in_the_reader_locale(string $locale, bool $isDeleted, string $preview): void
    {
        $me = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_1', 'email' => 'base_user1@email.com']);
        $other = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_2', 'email' => 'base_user2@email.com']);
        $thread = MessageThreadFactory::new()->create();
        $myParticipation = MessageParticipantFactory::new(['thread' => $thread, 'participant' => $me])->create();
        $otherParticipation = MessageParticipantFactory::new(['thread' => $thread, 'participant' => $other])->create();
        $message = MessageFactory::new([
            'author' => $me,
            'thread' => $thread,
            'content' => '',
            'imageFileId' => $isDeleted ? null : '0199a3b4-0000-7000-8000-000000000001',
            'creationDatetime' => new \DateTimeImmutable('2026-10-20 10:00:00'),
            'deletionDatetime' => $isDeleted ? new \DateTimeImmutable('2026-10-20 11:00:00') : null,
        ])->create();
        $thread->lastMessage = $message;
        \Zenstruck\Foundry\Persistence\save($thread);
        $meta = MessageThreadMetaFactory::new(['user' => $me, 'thread' => $thread])->create();

        $this->client->loginUser($me);
        $this->client->request('GET', '/api/message_thread_metas', server: ['HTTP_X_LOCALE' => $locale]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context'   => '/api/contexts/MessageThreadMeta',
            '@id'        => '/api/message_thread_metas',
            '@type'      => 'Collection',
            'member'     => [
                [
                    '@id'   => '/api/message_thread_metas/' . $meta->id,
                    '@type' => 'MessageThreadMeta',
                    'id'    => (string) $meta->id,
                    'unread_count' => 0,
                    'thread' => [
                        '@id'   => '/api/message_threads/' . $thread->id,
                        '@type' => 'MessageThread',
                        'id'    => (string) $thread->id,
                        'message_participants' => [
                            [
                                '@id' => '/api/message_participants/' . $myParticipation->id,
                                '@type' => 'MessageParticipant',
                                'participant' => [
                                    '@id' => '/api/users/' . $me->id,
                                    '@type' => 'User',
                                    'username' => 'base_user_1',
                                    'display_name' => 'base_user_1',
                                    'id' => $me->id,
                                ],
                            ], [
                                '@id' => '/api/message_participants/' . $otherParticipation->id,
                                '@type' => 'MessageParticipant',
                                'participant' => [
                                    '@id' => '/api/users/' . $other->id,
                                    '@type' => 'User',
                                    'username' => 'base_user_2',
                                    'display_name' => 'base_user_2',
                                    'id' => $other->id,
                                ],
                            ],
                        ],
                        'last_message' => [
                            '@id'   => '/api/messages/' . $message->id,
                            '@type' => 'Message',
                            'creation_datetime' => '2026-10-20T10:00:00+00:00',
                            'author' => [
                                '@id'   => '/api/users/' . $me->id,
                                '@type' => 'User',
                                'id'    => (string) $me->id,
                                'username' => 'base_user_1',
                                'display_name' => 'base_user_1',
                            ],
                            'content' => '',
                            'content_preview' => $preview,
                        ],
                        'can_send_media' => false,
                    ],
                ],
            ],
            'totalItems' => 1,
        ]);
    }

    public function test_a_channel_preview_names_who_was_mentioned(): void
    {
        // A mention is stored as `@[uuid]` and rendered only when the chat API reads it, so the inbox
        // preview, which is built from the stored content, would otherwise show the raw token (#994).
        $user = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_1', 'email' => 'base_user1@email.com']);
        $writer = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_2', 'email' => 'base_user2@email.com']);
        $bandSpace = BandSpaceFactory::new(['name' => 'Les Trois Accords'])->create();
        // Pinned before the message: a channel only counts as unread what was posted after you joined.
        foreach ([$user, $writer] as $member) {
            BandSpaceMembershipFactory::new([
                'bandSpace' => $bandSpace,
                'user' => $member,
                'creationDatetime' => new \DateTimeImmutable('2026-08-01 10:00:00'),
            ])->create();
        }

        $channel = MessageThreadFactory::new()->forBandSpace($bandSpace)->create();
        $message = MessageFactory::new([
            'author' => $writer,
            'thread' => $channel,
            'content' => 'salut @[' . $user->id . '], on répète @[tous] ?',
            'creationDatetime' => new \DateTimeImmutable('2026-09-01 10:00:00'),
        ])->create();
        MessageMentionFactory::new(['message' => $message, 'mentionedUser' => $user])->create();
        $channel->lastMessage = $message;
        \Zenstruck\Foundry\Persistence\save($channel);
        $meta = MessageThreadMetaFactory::new(['user' => $user, 'thread' => $channel])->create();

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/message_thread_metas');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context'   => '/api/contexts/MessageThreadMeta',
            '@id'        => '/api/message_thread_metas',
            '@type'      => 'Collection',
            'member'     => [
                [
                    '@id'   => '/api/message_thread_metas/' . $meta->id,
                    '@type' => 'MessageThreadMeta',
                    'id'    => (string) $meta->id,
                    'unread_count' => 1,
                    'thread' => [
                        '@id'   => '/api/message_threads/' . $channel->id,
                        '@type' => 'MessageThread',
                        'id'    => (string) $channel->id,
                        'message_participants' => [],
                        'last_message' => [
                            '@id'   => '/api/messages/' . $message->id,
                            '@type' => 'Message',
                            'creation_datetime' => '2026-09-01T10:00:00+00:00',
                            'author' => [
                                '@id'   => '/api/users/' . $writer->id,
                                '@type' => 'User',
                                'id'    => (string) $writer->id,
                                'username' => 'base_user_2',
                                'display_name' => 'base_user_2',
                            ],
                            // The same span the chat renders, so a row opened from here and the same
                            // message read in the band space tab cannot style a mention differently.
                            'content' => 'salut <span class="chat-mention">@base_user_1</span>, on répète <span class="chat-mention">@tous</span> ?',
                            // Plain text, because this one is printed and never passed to v-html.
                            'content_preview' => 'salut @base_user_1, on répète @tous ?',
                        ],
                        'band_space_id'   => (string) $bandSpace->id,
                        'band_space_name' => 'Les Trois Accords',
                        'channel_name'    => 'Général',
                    ],
                ],
            ],
            'totalItems' => 1,
        ]);
    }

    public function test_a_direct_message_is_left_exactly_as_it_was_typed(): void
    {
        // The mention renderer runs for a channel only. Somebody typing those characters into a direct
        // message means those characters, and answering them with a name, or with « inconnu », would
        // be inventing content they did not write.
        $user = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_1', 'email' => 'base_user1@email.com']);
        $other = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_2', 'email' => 'base_user2@email.com']);
        $thread = MessageThreadFactory::new()->create();
        $mine = MessageParticipantFactory::new(['thread' => $thread, 'participant' => $user])->create();
        $theirs = MessageParticipantFactory::new(['thread' => $thread, 'participant' => $other])->create();

        $message = MessageFactory::new([
            'author' => $other,
            'thread' => $thread,
            'content' => 'regarde @[' . $user->id . ']',
            'creationDatetime' => new \DateTimeImmutable('2026-09-01 10:00:00'),
        ])->create();
        $thread->lastMessage = $message;
        \Zenstruck\Foundry\Persistence\save($thread);
        $meta = MessageThreadMetaFactory::new(['user' => $user, 'thread' => $thread])->create();

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/message_thread_metas');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context'   => '/api/contexts/MessageThreadMeta',
            '@id'        => '/api/message_thread_metas',
            '@type'      => 'Collection',
            'member'     => [
                [
                    '@id'   => '/api/message_thread_metas/' . $meta->id,
                    '@type' => 'MessageThreadMeta',
                    'id'    => (string) $meta->id,
                    'unread_count' => 1,
                    'thread' => [
                        '@id'   => '/api/message_threads/' . $thread->id,
                        '@type' => 'MessageThread',
                        'id'    => (string) $thread->id,
                        'message_participants' => [
                            [
                                '@id'   => '/api/message_participants/' . $mine->id,
                                '@type' => 'MessageParticipant',
                                'participant' => [
                                    '@id'   => '/api/users/' . $user->id,
                                    '@type' => 'User',
                                    'id'    => (string) $user->id,
                                    'username' => 'base_user_1',
                                    'display_name' => 'base_user_1',
                                ],
                            ],
                            [
                                '@id'   => '/api/message_participants/' . $theirs->id,
                                '@type' => 'MessageParticipant',
                                'participant' => [
                                    '@id'   => '/api/users/' . $other->id,
                                    '@type' => 'User',
                                    'id'    => (string) $other->id,
                                    'username' => 'base_user_2',
                                    'display_name' => 'base_user_2',
                                ],
                            ],
                        ],
                        'last_message' => [
                            '@id'   => '/api/messages/' . $message->id,
                            '@type' => 'Message',
                            'creation_datetime' => '2026-09-01T10:00:00+00:00',
                            'author' => [
                                '@id'   => '/api/users/' . $other->id,
                                '@type' => 'User',
                                'id'    => (string) $other->id,
                                'username' => 'base_user_2',
                                'display_name' => 'base_user_2',
                            ],
                            'content' => 'regarde &#64;[' . $user->id . ']',
                            'content_preview' => 'regarde @[' . $user->id . ']',
                        ],
                        'can_send_media' => true,
                    ],
                ],
            ],
            'totalItems' => 1,
        ]);
    }

    public function test_a_band_space_channel_is_gone_once_you_leave_the_band(): void
    {
        // The read-state row survives a leave or a kick (#948 concerns 1 and 3), so without the
        // membership filter a former member keeps the channel in their inbox, unread count and last
        // message preview included. This is the part that leaks if it is skipped.
        $user = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_1', 'email' => 'base_user1@email.com']);
        $writer = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_2', 'email' => 'base_user2@email.com']);
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new([
            'bandSpace' => $bandSpace,
            'user' => $user,
            'status' => MembershipStatus::Kicked,
        ])->create();

        $channel = MessageThreadFactory::new()->forBandSpace($bandSpace)->create();
        $message = MessageFactory::new(['author' => $writer, 'thread' => $channel, 'content' => 'sans toi'])->create();
        $channel->lastMessage = $message;
        \Zenstruck\Foundry\Persistence\save($channel);
        MessageThreadMetaFactory::new(['user' => $user, 'thread' => $channel])->create();

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/message_thread_metas');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context'   => '/api/contexts/MessageThreadMeta',
            '@id'        => '/api/message_thread_metas',
            '@type'      => 'Collection',
            'member'     => [],
            'totalItems' => 0,
        ]);
    }

    public function test_a_channel_nobody_has_written_in_stays_out(): void
    {
        // Deliberate rather than inherited: the listing sorts on the last message and shows its
        // preview, so a conversation with nothing in it has nothing to sort by and nothing to show.
        $user = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_1', 'email' => 'base_user1@email.com']);
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $channel = MessageThreadFactory::new()->forBandSpace($bandSpace)->create();
        MessageThreadMetaFactory::new(['user' => $user, 'thread' => $channel])->create();

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/message_thread_metas');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context'   => '/api/contexts/MessageThreadMeta',
            '@id'        => '/api/message_thread_metas',
            '@type'      => 'Collection',
            'member'     => [],
            'totalItems' => 0,
        ]);
    }

    public function test_the_preview_of_the_last_message_carries_no_markup(): void
    {
        // The reported bug: the inbox printed the field the thread renders with v-html, so a message
        // written across three lines read "Bonjour Amy,<br /> <br /> J&#039;ai vu ..." in the list.
        // The content below carries all four shapes at once: newlines, an apostrophe, a tag the sender
        // typed, and angle brackets in ordinary prose.
        $reader = UserFactory::new()->asBaseUser()->create(['username' => 'reader', 'email' => 'reader@email.com']);
        $writer = UserFactory::new()->asBaseUser()->create(['username' => 'writer', 'email' => 'writer@email.com']);

        $thread = MessageThreadFactory::new()->create();
        $mp1 = MessageParticipantFactory::new(['thread' => $thread, 'participant' => $reader])->create();
        $mp2 = MessageParticipantFactory::new(['thread' => $thread, 'participant' => $writer])->create();
        $message = MessageFactory::new([
            'author' => $writer,
            'thread' => $thread,
            'content' => "Bonjour Harry,\n\nJ'ai vu <b>ton</b> retour, on commence < 20h",
        ])->create();
        $thread->lastMessage = $message;
        \Zenstruck\Foundry\Persistence\save($thread);
        $meta = MessageThreadMetaFactory::new([
            'user' => $reader,
            'thread' => $thread,
            'lastReadDatetime' => null,
        ])->create();

        $this->client->loginUser($reader);
        $this->client->request('GET', '/api/message_thread_metas');
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/MessageThreadMeta',
            '@id' => '/api/message_thread_metas',
            '@type' => 'Collection',
            'member' => [
                [
                    '@id' => '/api/message_thread_metas/' . $meta->id,
                    '@type' => 'MessageThreadMeta',
                    'id' => $meta->id,
                    'unread_count' => 1,
                    'thread' => [
                        '@id' => '/api/message_threads/' . $thread->id,
                        '@type' => 'MessageThread',
                        'id' => $thread->id,
                        'message_participants' => [
                            [
                                '@id' => '/api/message_participants/' . $mp1->id,
                                '@type' => 'MessageParticipant',
                                'participant' => [
                                    '@id' => '/api/users/' . $reader->id,
                                    '@type' => 'User',
                                    'id' => $reader->id,
                                    'username' => 'reader',
                                    'display_name' => 'reader',
                                ],
                            ], [
                                '@id' => '/api/message_participants/' . $mp2->id,
                                '@type' => 'MessageParticipant',
                                'participant' => [
                                    '@id' => '/api/users/' . $writer->id,
                                    '@type' => 'User',
                                    'id' => $writer->id,
                                    'username' => 'writer',
                                    'display_name' => 'writer',
                                ],
                            ],
                        ],
                        'last_message' => [
                            '@id' => '/api/messages/' . $message->id,
                            '@type' => 'Message',
                            'creation_datetime' => $message->creationDatetime->format('c'),
                            'author' => [
                                '@id' => '/api/users/' . $writer->id,
                                '@type' => 'User',
                                'id' => $writer->id,
                                'username' => 'writer',
                                'display_name' => 'writer',
                            ],
                            // What the thread renders with v-html.
                            'content' => "Bonjour Harry,<br />\n<br />\nJ&#039;ai vu  retour, on commence &lt; 20h",
                            // What the inbox prints. One line, the apostrophe is an apostrophe, and the
                            // tag the sender typed is gone rather than shown at them. The `<` of
                            // "< 20h" stays, because that is a character in their sentence and it is
                            // what the thread puts on screen too: this field is text, not inert HTML.
                            'content_preview' => "Bonjour Harry, J'ai vu retour, on commence < 20h",
                        ],
                        'can_send_media' => true,
                    ],
                ],
            ],
            'totalItems' => 1,
        ]);
    }
}
