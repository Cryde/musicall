<?php

declare(strict_types=1);

namespace App\Tests\Api\BandSpace\Chat;

use App\Entity\BandSpace\BandSpace;
use App\Entity\BandSpace\BandSpaceMembership;
use App\Entity\Message\Message;
use App\Entity\Message\MessageThread;
use App\Entity\User;
use App\Enum\BandSpace\AgendaRecurrenceFrequency;
use App\Enum\BandSpace\BandSpaceSearchResultType;
use App\Enum\BandSpace\MembershipStatus;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\BandSpace\AgendaEntryAvailabilityFactory;
use App\Tests\Factory\BandSpace\AgendaEntryFactory;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\BandSpace\MemberAbsenceFactory;
use App\Tests\Factory\Message\MessageAttachmentFactory;
use App\Tests\Factory\Message\MessageFactory;
use App\Tests\Factory\Message\MessageMentionFactory;
use App\Tests\Factory\Message\MessageThreadFactory;
use App\Tests\Factory\User\UserFactory;
use App\Tests\Factory\User\UserProfilePictureFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;

#[ResetDatabase]
class ChatMessageGetCollectionTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_not_logged(): void
    {
        $space = BandSpaceFactory::new()->create();

        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertJsonEquals(['code' => 401, 'message' => 'JWT Token not found']);
    }

    public function test_get_collection(): void
    {
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $space = BandSpaceFactory::new()->create(['name' => 'Les Trois Accords']);
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $member])->create();
        $channel = $this->channelOf($space);

        $older = MessageFactory::new([
            'thread' => $channel,
            'author' => $member,
            'content' => 'on répète mardi',
            'creationDatetime' => new \DateTime('2026-09-10 20:00:00'),
        ])->create();
        $newer = MessageFactory::new([
            'thread' => $channel,
            'author' => $member,
            'content' => "j'apporte la basse",
            'creationDatetime' => new \DateTime('2026-09-10 20:05:00'),
        ])->create();

        $this->client->loginUser($member);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ChatMessage',
            '@id' => '/api/band_spaces/' . $space->id . '/chat/messages',
            '@type' => 'Collection',
            'totalItems' => 2,
            // Newest first, which is what a chat pane wants and what the composite index reads
            // backwards without sorting.
            'member' => [
                // The apostrophe comes back escaped: the content is HTML, exactly like the direct
                // message thread, and the thread view renders it with v-html.
                $this->expectedMessage($newer->id, $space, $member, 'batteur', 'j&#039;apporte la basse', '2026-09-10T20:05:00+00:00', "j'apporte la basse"),
                $this->expectedMessage($older->id, $space, $member, 'batteur', 'on répète mardi', '2026-09-10T20:00:00+00:00', 'on répète mardi'),
            ],
        ]);
    }

    /** A message is plain text: what was typed is what is read, a mention keeping its name (#1580). */
    public function test_a_message_shows_every_character_that_was_typed(): void
    {
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $space = BandSpaceFactory::new()->create(['name' => 'Les Trois Accords']);
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $member])->create();
        $channel = $this->channelOf($space);

        $quoted = "Contacte Jean <jean@example.com> si 2 < 3,\nécris \"&lt;\" et <b>c'est bon</b>";
        $older = MessageFactory::new([
            'thread' => $channel,
            'author' => $member,
            'content' => $quoted,
            'creationDatetime' => new \DateTime('2026-09-10 20:00:00'),
        ])->create();
        $mentioning = 'demande à <@[' . $member->id . ']> si 2 < 3';
        $newer = MessageFactory::new([
            'thread' => $channel,
            'author' => $member,
            'content' => $mentioning,
            'creationDatetime' => new \DateTime('2026-09-10 20:05:00'),
        ])->create();
        MessageMentionFactory::new(['message' => $newer, 'mentionedUser' => $member])->create();

        $this->client->loginUser($member);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ChatMessage',
            '@id' => '/api/band_spaces/' . $space->id . '/chat/messages',
            '@type' => 'Collection',
            'totalItems' => 2,
            'member' => [
                $this->expectedMessage(
                    $newer->id,
                    $space,
                    $member,
                    'batteur',
                    'demande à &lt;<span class="chat-mention">@batteur</span>&gt; si 2 &lt; 3',
                    '2026-09-10T20:05:00+00:00',
                    $mentioning,
                ),
                $this->expectedMessage(
                    $older->id,
                    $space,
                    $member,
                    'batteur',
                    "Contacte Jean &lt;jean@example.com&gt; si 2 &lt; 3,<br />\nécris &quot;&amp;lt;&quot; et &lt;b&gt;c&#039;est bon&lt;/b&gt;",
                    '2026-09-10T20:00:00+00:00',
                    $quoted,
                ),
            ],
        ]);
    }

    public function test_the_second_page_holds_the_older_messages(): void
    {
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $space = BandSpaceFactory::new()->create(['name' => 'Les Trois Accords']);
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $member])->create();
        $channel = $this->channelOf($space);

        // 52 messages a minute apart, so page 1 holds 50 and page 2 the two oldest.
        $messages = [];
        foreach (range(1, 52) as $minute) {
            $messages[$minute] = MessageFactory::new([
                'thread' => $channel,
                'author' => $member,
                'content' => 'message ' . $minute,
                'creationDatetime' => new \DateTime(sprintf('2026-09-10 20:%02d:00', $minute)),
            ])->create();
        }

        $this->client->loginUser($member);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages?page=2');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ChatMessage',
            '@id' => '/api/band_spaces/' . $space->id . '/chat/messages',
            '@type' => 'Collection',
            'totalItems' => 52,
            'member' => [
                $this->expectedMessage($messages[2]->id, $space, $member, 'batteur', 'message 2', '2026-09-10T20:02:00+00:00', 'message 2'),
                $this->expectedMessage($messages[1]->id, $space, $member, 'batteur', 'message 1', '2026-09-10T20:01:00+00:00', 'message 1'),
            ],
            'view' => [
                '@id' => '/api/band_spaces/' . $space->id . '/chat/messages?page=2',
                '@type' => 'PartialCollectionView',
                'first' => '/api/band_spaces/' . $space->id . '/chat/messages?page=1',
                'last' => '/api/band_spaces/' . $space->id . '/chat/messages?page=2',
                'previous' => '/api/band_spaces/' . $space->id . '/chat/messages?page=1',
            ],
        ]);
    }

    public function test_a_non_member_cannot_read_the_channel(): void
    {
        $stranger = UserFactory::new()->asBaseUser()->create(['username' => 'inconnu', 'email' => 'inconnu@test.com']);
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $space = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $member])->create();
        $this->channelOf($space);

        $this->client->loginUser($stranger);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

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
    }

    public function test_a_band_space_that_does_not_exist_is_a_404(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/band_spaces/3f2504e0-4f89-11d3-9a0c-0305e82c3301/chat/messages');

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Band Space introuvable',
            'description' => 'Band Space introuvable',
            'status' => 404,
            'type' => '/errors/404',
        ]);
    }

    public function test_a_deleted_author_is_not_named(): void
    {
        // DeleteAccountProcedure rewrites the handle to `deleted_<uuid>` and nulls the picture, so the
        // renderer must not print either.
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $gone = UserFactory::new()->asBaseUser()->create([
            'username' => 'deleted_3f2504e0',
            'email' => 'gone@test.com',
            'deletionDatetime' => new \DateTimeImmutable('2026-09-01 10:00:00'),
        ]);
        $space = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $member])->create();
        $channel = $this->channelOf($space);

        $message = MessageFactory::new([
            'thread' => $channel,
            'author' => $gone,
            'content' => 'salut',
            'creationDatetime' => new \DateTime('2026-09-10 20:00:00'),
        ])->create();

        $this->client->loginUser($member);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ChatMessage',
            '@id' => '/api/band_spaces/' . $space->id . '/chat/messages',
            '@type' => 'Collection',
            'totalItems' => 1,
            'member' => [
                $this->expectedMessage($message->id, $space, $gone, 'Utilisateur supprimé', 'salut', '2026-09-10T20:00:00+00:00'),
            ],
        ]);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function readerLocales(): iterable
    {
        yield 'French' => ['fr', 'Utilisateur supprimé', 'inconnu'];
        yield 'English' => ['en', 'Deleted user', 'unknown'];
    }

    #[DataProvider('readerLocales')]
    public function test_a_closed_account_and_a_lost_mention_are_named_in_the_reader_locale(string $locale, string $deletedName, string $unknownName): void
    {
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $gone = UserFactory::new()->asBaseUser()->create([
            'username' => 'deleted_3f2504e0',
            'email' => 'gone@test.com',
            'deletionDatetime' => new \DateTimeImmutable('2026-09-01 10:00:00'),
        ]);
        $space = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $member])->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $gone, 'status' => MembershipStatus::Left])->create();
        $channel = $this->channelOf($space);

        // The second id has no mention row, which only legacy messages and corrupt data reach.
        $message = MessageFactory::new([
            'thread' => $channel,
            'author' => $gone,
            'content' => 'salut @[' . $gone->id . '] et @[6ba7b810-9dad-11d1-80b4-00c04fd430c8]',
            'creationDatetime' => new \DateTime('2026-09-10 20:00:00'),
        ])->create();
        MessageMentionFactory::new(['message' => $message, 'mentionedUser' => $gone])->create();

        $this->client->loginUser($member);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages', server: ['HTTP_X_LOCALE' => $locale]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ChatMessage',
            '@id' => '/api/band_spaces/' . $space->id . '/chat/messages',
            '@type' => 'Collection',
            'totalItems' => 1,
            'member' => [
                $this->expectedMessage(
                    $message->id,
                    $space,
                    $gone,
                    $deletedName,
                    'salut <span class="chat-mention">@' . $deletedName . '</span> et <span class="chat-mention">@' . $unknownName . '</span>',
                    '2026-09-10T20:00:00+00:00',
                ),
            ],
        ]);
    }

    public function test_an_edited_message_is_dated_and_only_its_author_is_given_the_raw_text(): void
    {
        // The two fields #966 adds to the list, and they answer different questions. `update_datetime`
        // is what paints the « modifié » marker for everybody; `editable_content` is the stored text,
        // tokens and all, and only the member who wrote the message is given it, because only they can
        // PATCH it.
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $other = UserFactory::new()->asBaseUser()->create(['username' => 'bassiste', 'email' => 'bassiste@test.com']);
        $space = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $member])->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $other])->create();
        $channel = $this->channelOf($space);

        $mine = MessageFactory::new([
            'thread' => $channel,
            'author' => $member,
            'content' => 'on répète mardi',
            'creationDatetime' => new \DateTime('2026-09-10 20:00:00'),
            'updateDatetime' => new \DateTimeImmutable('2026-09-10 20:30:00'),
        ])->create();
        $theirs = MessageFactory::new([
            'thread' => $channel,
            'author' => $other,
            'content' => 'ok pour moi',
            'creationDatetime' => new \DateTime('2026-09-10 20:35:00'),
        ])->create();

        $this->client->loginUser($member);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ChatMessage',
            '@id' => '/api/band_spaces/' . $space->id . '/chat/messages',
            '@type' => 'Collection',
            'totalItems' => 2,
            'member' => [
                $this->expectedMessage($theirs->id, $space, $other, 'bassiste', 'ok pour moi', '2026-09-10T20:35:00+00:00'),
                $this->expectedMessage(
                    $mine->id,
                    $space,
                    $member,
                    'batteur',
                    'on répète mardi',
                    '2026-09-10T20:00:00+00:00',
                    'on répète mardi',
                    '2026-09-10T20:30:00+00:00',
                ),
            ],
        ]);
    }

    public function test_the_list_says_which_messages_are_pinned(): void
    {
        // The pinned bar is a separate collection, but the list still has to carry the flag: that is
        // what turns the message's action into « Détacher » rather than « Épingler » (#969).
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $space = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $member])->create();
        $channel = $this->channelOf($space);

        $pinned = MessageFactory::new([
            'thread' => $channel,
            'author' => $member,
            'content' => 'code de la porte 4512',
            'creationDatetime' => new \DateTime('2026-09-10 20:00:00'),
            'pinnedDatetime' => new \DateTimeImmutable('2026-09-11 09:00:00'),
            'pinnedBy' => $member,
        ])->create();
        $plain = MessageFactory::new([
            'thread' => $channel,
            'author' => $member,
            'content' => 'on répète mardi',
            'creationDatetime' => new \DateTime('2026-09-10 20:05:00'),
        ])->create();

        $this->client->loginUser($member);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ChatMessage',
            '@id' => '/api/band_spaces/' . $space->id . '/chat/messages',
            '@type' => 'Collection',
            'totalItems' => 2,
            'member' => [
                $this->expectedMessage($plain->id, $space, $member, 'batteur', 'on répète mardi', '2026-09-10T20:05:00+00:00', 'on répète mardi'),
                $this->expectedMessage($pinned->id, $space, $member, 'batteur', 'code de la porte 4512', '2026-09-10T20:00:00+00:00', 'code de la porte 4512', null, '2026-09-11T09:00:00+00:00', 'batteur'),
            ],
        ]);
    }

    public function test_an_author_avatar_survives_the_projection(): void
    {
        // The projection reduces the picture to its imageName, and the URL is rebuilt from that alone
        // rather than from the entity. Nothing else in the suite covers a non-null avatar, so without
        // this the rebuild could return null for every real picture and no test would notice.
        $member = UserFactory::new()->asBaseUser()->create([
            'username' => 'batteur',
            'email' => 'batteur@test.com',
            'profilePicture' => UserProfilePictureFactory::new(['imageName' => 'batteur-avatar.jpg']),
        ]);
        $space = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $member])->create();
        $channel = $this->channelOf($space);

        MessageFactory::new([
            'thread' => $channel,
            'author' => $member,
            'content' => 'salut',
            'creationDatetime' => new \DateTime('2026-09-10 20:00:00'),
        ])->create();

        $this->client->loginUser($member);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        $url = $this->getResponseAsArray()['member'][0]['author_profile_picture_url'];
        $this->assertIsString($url);
        $this->assertStringContainsString('batteur-avatar.jpg', $url);
        $this->assertStringContainsString('user_profile_picture_small', $url);
    }

    public function test_the_list_never_loads_an_author_profile_table(): void
    {
        // The trap #960 names: User carries three inverse one-to-one profile associations Doctrine
        // cannot make lazy (#730), so hydrating one author costs four selects. Ten distinct authors on
        // one page is where that becomes forty. The projection is what stops it, and this is what fails
        // if anyone puts entity hydration back.
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $space = BandSpaceFactory::new()->create();
        $membership = BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $member])->create();
        $channel = $this->channelOf($space);

        foreach (range(1, 10) as $index) {
            $author = UserFactory::new()->asBaseUser()->create([
                'username' => 'auteur_' . $index,
                'email' => 'auteur' . $index . '@test.com',
            ]);
            $message = MessageFactory::new([
                'thread' => $channel,
                'author' => $author,
                'content' => 'message ' . $index,
                'creationDatetime' => new \DateTime(sprintf('2026-09-10 20:%02d:00', $index)),
            ])->create();
            $this->attachAgendaCard($space, $member, $membership, $message, $index);
        }

        $this->client->loginUser($member);
        $this->client->enableProfiler();
        // The factories above left every author managed, which would hide the very lazy loads this
        // test exists to count.
        self::getContainer()->get('doctrine')->getManager()->clear();
        self::getContainer()->get('doctrine.debug_data_holder')->reset();
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        foreach (['user_musician_profile', 'user_notification_preference'] as $profileTable) {
            // At most one, and it is not an author: the firewall hydrates the authenticated viewer
            // before the provider runs. Ten authors hydrated the old way would be ten here, or twenty
            // across the two tables, so this still fails loudly if the projection is undone.
            $this->assertLessThanOrEqual(
                1,
                count($this->queriesMatching($profileTable)),
                sprintf('Listing a channel must not hydrate its authors, and %s says it did', $profileTable),
            );
        }

        // And the whole request does not grow with the number of distinct authors: measured at 13 for
        // this page of ten, which is the viewer, the space with its memberships, the channel, the
        // list, the count, the reaction aggregate (#968), the attachment rows (#970), the channel's
        // read positions (#977) and the members' names in the band (#1115). Measured at 17 once every
        // message carries an agenda card (#1547): their titles, the entries, the active members, the
        // answers and the absences, once for the page. The margin is there for a change to the
        // firewall, not for a per-author query: hydrating ten authors would put this near fifty, and
        // one query per card past twenty-five.
        //
        // Raise this deliberately, with a fresh measurement, when a feature adds a query for the whole
        // page. Never raise it to make a per-message query fit, which is the thing it exists to catch.
        $this->assertLessThanOrEqual(
            18,
            $this->client->getProfile()->getCollector('db')->getQueryCount(),
            'The message list must cost a fixed number of queries whatever the author count',
        );
    }

    /**
     * An agenda card that asks, a date of a series or a one-off, with an answer and an absence on it:
     * what a card reads, once per message.
     */
    private function attachAgendaCard(BandSpace $space, User $viewer, BandSpaceMembership $membership, Message $message, int $index): void
    {
        $isSeries = $index % 2 === 0;
        $day = new \DateTimeImmutable(sprintf('2030-07-%02d', $index));
        $entry = AgendaEntryFactory::new([
            'bandSpace' => $space,
            'creator' => $viewer,
            'title' => 'Date ' . $index,
            'eventDatetime' => $day->setTime(18, 0),
            'recurrenceFrequency' => $isSeries ? AgendaRecurrenceFrequency::Daily : null,
            'recurrenceUntilDate' => $isSeries ? new \DateTimeImmutable('2030-08-31') : null,
        ])->create();
        AgendaEntryAvailabilityFactory::new(['agendaEntry' => $entry, 'membership' => $membership, 'occurrenceDate' => $day])->create();
        MemberAbsenceFactory::new(['member' => $membership, 'startDate' => $day, 'endDate' => $day])->create();
        MessageAttachmentFactory::new([
            'message' => $message,
            'targetType' => BandSpaceSearchResultType::Agenda,
            'targetId' => (string) $entry->id,
            'label' => $entry->title,
            'agendaOccurrenceDate' => $isSeries ? $day : null,
        ])->create();
    }

    /**
     * @return array<string, mixed>
     */
    private function expectedMessage(
        string $id,
        BandSpace $space,
        User $author,
        string $expectedUsername,
        string $content,
        string $creationDatetime,
        ?string $editableContent = null,
        ?string $updateDatetime = null,
        ?string $pinnedDatetime = null,
        ?string $pinnedByUsername = null,
    ): array {
        return [
            // Composite, because the resource declares two identifiers and has no item operation of
            // its own. Unique and stable, which is all the client merges pages on; a dereferenceable
            // item URL arrives with the edit and delete endpoints (#966, #967).
            '@id' => '/api/chat_messages/id=' . $id . ';bandSpaceId=' . $space->id,
            '@type' => 'ChatMessage',
            'id' => $id,
            'band_space_id' => (string) $space->id,
            'author_id' => (string) $author->id,
            'author_username' => $expectedUsername,
            'author_display_name' => $expectedUsername,
            'author_is_deleted' => $author->isDeleted(),
            'author_profile_picture_url' => null,
            'content' => $content,
            'creation_datetime' => $creationDatetime,
            'reactions' => [],
            'attachments' => [],
            'update_datetime' => $updateDatetime,
            // The stored text, tokens and all, and only for the member who wrote it: it is what
            // seeds the edit box, and only its author may PATCH it (#966).
            'editable_content' => $editableContent,
            'is_deleted' => false,
            'is_pinned' => $pinnedDatetime !== null,
            'pinned_datetime' => $pinnedDatetime,
            'pinned_by_username' => $pinnedByUsername,
            'pinned_by_display_name' => $pinnedByUsername,
            'read_by_usernames' => [],
            'read_by_display_names' => [],
            'read_count' => 0,
            'reply_to' => null,
            'image' => null,
            'voice_note' => null,
        ];
    }

    private function channelOf(BandSpace $bandSpace): MessageThread
    {
        return MessageThreadFactory::new()->forBandSpace($bandSpace)->create();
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
