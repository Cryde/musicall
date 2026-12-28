<?php

declare(strict_types=1);

namespace App\Tests\Api\BandSpace\Chat;

use App\Entity\BandSpace\BandSpace;
use App\Entity\BandSpace\BandSpaceFile;
use App\Entity\Message\Message;
use App\Entity\Message\MessageThread;
use App\Entity\User;
use App\Enum\BandSpace\BandSpaceSearchResultType;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\BandSpace\File\BandSpaceFileFactory;
use App\Tests\Factory\BandSpace\File\BandSpaceFileVersionFactory;
use App\Tests\Factory\Message\MessageAttachmentFactory;
use App\Tests\Factory\Message\MessageFactory;
use App\Tests\Factory\Message\MessageThreadFactory;
use App\Tests\Factory\User\UserFactory;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/**
 * A file card in the chat names its type, its size and its version, so an audio file can play there (#1549).
 */
#[ResetDatabase]
class ChatFileCardTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_an_audio_file_carries_its_current_version(): void
    {
        [$space, $member] = $this->band();
        $file = $this->fileWithVersions($space, $member, 'demo.mp3', [
            ['audio/wav', 51_200_000],
            ['audio/mpeg', 9_000_000],
            ['audio/mpeg', 4_823_112],
        ]);
        $message = $this->messageWith($space, $member, (string) $file->id, 'demo.mp3');

        $this->client->loginUser($member);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals($this->expectedList($space, $member, $message, [
            [
                'type' => 'file',
                'target_id' => (string) $file->id,
                'label' => 'demo.mp3',
                'is_available' => true,
                'file' => ['mime_type' => 'audio/mpeg', 'size' => 4_823_112, 'version_number' => 3],
            ],
        ]));
    }

    public function test_a_pdf_carries_its_only_version(): void
    {
        [$space, $member] = $this->band();
        $file = $this->fileWithVersions($space, $member, 'contrat.pdf', [['application/pdf', 120_000]]);
        $message = $this->messageWith($space, $member, (string) $file->id, 'contrat.pdf');

        $this->client->loginUser($member);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals($this->expectedList($space, $member, $message, [
            [
                'type' => 'file',
                'target_id' => (string) $file->id,
                'label' => 'contrat.pdf',
                'is_available' => true,
                'file' => ['mime_type' => 'application/pdf', 'size' => 120_000, 'version_number' => 1],
            ],
        ]));
    }

    public function test_a_deleted_file_stays_a_chip(): void
    {
        [$space, $member] = $this->band();
        $goneId = Uuid::v4()->toRfc4122();
        $message = $this->messageWith($space, $member, $goneId, 'ancienne-demo.mp3');

        $this->client->loginUser($member);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals($this->expectedList($space, $member, $message, [
            [
                'type' => 'file',
                'target_id' => $goneId,
                'label' => 'ancienne-demo.mp3',
                'is_available' => false,
            ],
        ]));
    }

    public function test_a_file_in_the_bin_stays_a_chip_since_nothing_downloads_it(): void
    {
        [$space, $member] = $this->band();
        $file = $this->fileWithVersions($space, $member, 'demo.mp3', [['audio/mpeg', 4_823_112]]);
        $file->archiveDatetime = new DateTimeImmutable('2026-12-19 10:00:00');
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $message = $this->messageWith($space, $member, (string) $file->id, 'demo.mp3');

        $this->client->loginUser($member);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals($this->expectedList($space, $member, $message, [
            [
                'type' => 'file',
                'target_id' => (string) $file->id,
                'label' => 'demo.mp3',
                'is_available' => true,
            ],
        ]));
    }

    public function test_a_file_of_another_band_space_stays_a_chip(): void
    {
        [$space, $member] = $this->band();
        $otherSpace = BandSpaceFactory::new()->create();
        $file = $this->fileWithVersions($otherSpace, $member, 'leur-demo.mp3', [['audio/mpeg', 4_823_112]]);
        $message = $this->messageWith($space, $member, (string) $file->id, 'leur-demo.mp3');

        $this->client->loginUser($member);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals($this->expectedList($space, $member, $message, [
            [
                'type' => 'file',
                'target_id' => (string) $file->id,
                'label' => 'leur-demo.mp3',
                'is_available' => false,
            ],
        ]));
    }

    public function test_file_cards_cost_one_query_whatever_their_number(): void
    {
        [$space, $member] = $this->band();
        $files = [];
        foreach (range(1, 3) as $index) {
            $files[] = $this->fileWithVersions($space, $member, 'demo-' . $index . '.mp3', [['audio/mpeg', 1000 * $index]]);
        }
        foreach (range(1, 10) as $index) {
            $message = MessageFactory::new([
                'thread' => $this->channelOf($space),
                'author' => $member,
                'content' => 'message ' . $index,
                'creationDatetime' => new \DateTimeImmutable(sprintf('2026-12-20 10:%02d:00', $index)),
            ])->create();
            foreach ($files as $file) {
                MessageAttachmentFactory::new(['message' => $message, 'targetType' => BandSpaceSearchResultType::File, 'targetId' => (string) $file->id, 'label' => $file->originalName])->create();
            }
        }

        $this->client->loginUser($member);
        $this->client->enableProfiler();
        self::getContainer()->get('doctrine')->getManager()->clear();
        self::getContainer()->get('doctrine.debug_data_holder')->reset();
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        $fileCards = array_filter(
            array_merge(...array_column($this->getResponseAsArray()['member'], 'attachments')),
            static fn (array $card): bool => isset($card['file']),
        );
        $this->assertCount(30, $fileCards);

        $profile = $this->client->getProfile();
        $this->assertNotFalse($profile, 'The profiler must be enabled to count the queries.');
        // Measured at 14 for this page of ten: the titles and the current versions are one query each,
        // whatever the page holds. A query per card would put this past forty.
        $this->assertLessThanOrEqual(
            15,
            $profile->getCollector('db')->getQueryCount(),
            'File cards must cost one query for their versions, whatever the number of messages',
        );
    }

    /**
     * @return array{BandSpace, User}
     */
    private function band(): array
    {
        $space = BandSpaceFactory::new()->create();
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $member])->create();

        return [$space, $member];
    }

    /**
     * @param non-empty-list<array{string, int}> $versions mime type and size, the last one current
     */
    private function fileWithVersions(BandSpace $space, User $creator, string $name, array $versions): BandSpaceFile
    {
        $file = BandSpaceFileFactory::new()->create(['bandSpace' => $space, 'createdBy' => $creator, 'originalName' => $name]);
        foreach ($versions as $index => [$mimeType, $size]) {
            $file->currentVersion = BandSpaceFileVersionFactory::new()->create([
                'bandSpaceFile' => $file,
                'versionNumber' => $index + 1,
                'createdBy' => $creator,
                'mimeType' => $mimeType,
                'size' => $size,
            ]);
        }
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        return $file;
    }

    private function messageWith(BandSpace $space, User $author, string $fileId, string $label): Message
    {
        $message = MessageFactory::new([
            'thread' => $this->channelOf($space),
            'author' => $author,
            'content' => 'écoute',
            'creationDatetime' => new \DateTimeImmutable('2026-12-20 10:00:00'),
        ])->create();
        MessageAttachmentFactory::new([
            'message' => $message,
            'targetType' => BandSpaceSearchResultType::File,
            'targetId' => $fileId,
            'label' => $label,
        ])->create();

        return $message;
    }

    private function channelOf(BandSpace $space): MessageThread
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getRepository(MessageThread::class)->findOneBy(['bandSpace' => (string) $space->id])
            ?? MessageThreadFactory::new()->forBandSpace($space)->create();
    }

    /**
     * @param list<array<string, mixed>> $attachments
     *
     * @return array<string, mixed>
     */
    private function expectedList(BandSpace $space, User $author, Message $message, array $attachments): array
    {
        return [
            '@context' => '/api/contexts/ChatMessage',
            '@id' => '/api/band_spaces/' . $space->id . '/chat/messages',
            '@type' => 'Collection',
            'totalItems' => 1,
            'member' => [[
                '@id' => '/api/chat_messages/id=' . $message->id . ';bandSpaceId=' . $space->id,
                '@type' => 'ChatMessage',
                'id' => (string) $message->id,
                'band_space_id' => (string) $space->id,
                'author_id' => (string) $author->id,
                'author_username' => $author->username,
                'author_display_name' => $author->username,
                'author_is_deleted' => false,
                'author_profile_picture_url' => null,
                'content' => 'écoute',
                'creation_datetime' => $message->creationDatetime->format('c'),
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
                'editable_content' => 'écoute',
                'reactions' => [],
                'attachments' => $attachments,
            ]],
        ];
    }
}
