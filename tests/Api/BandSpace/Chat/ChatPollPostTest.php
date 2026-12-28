<?php

declare(strict_types=1);

namespace App\Tests\Api\BandSpace\Chat;

use App\Entity\Message\ChatPoll;
use App\Repository\Message\ChatPollRepository;
use App\Repository\Message\MessageRepository;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\TaskFactory;
use App\Tests\Factory\Message\MessageFactory;
use App\Tests\Factory\Message\MessageThreadFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/** Asking a question in the band chat (#1644). */
#[ResetDatabase]
class ChatPollPostTest extends ChatPollTestCase
{
    public function test_post_a_poll(): void
    {
        $space = BandSpaceFactory::new()->create();
        MessageThreadFactory::new()->forBandSpace($space)->create();
        $batteur = $this->member($space, 'batteur', 2);
        $bassiste = $this->member($space, 'bassiste', 1);

        $this->client->loginUser($batteur->user);
        $this->client->jsonRequest('POST', '/api/band_spaces/' . $space->id . '/chat/messages', [
            'content' => 'On enregistre quoi en premier ?',
            'poll' => [
                'kind' => 'question',
                'options' => ['  Nuit blanche ', 'Le phare'],
                'allows_multiple' => true,
                'allows_member_options' => true,
                'hides_results' => false,
            ],
        ], self::HEADERS);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $poll = $this->onlyPoll();
        [$first, $second] = $poll->optionIds();
        $this->assertJsonEquals(['@context' => '/api/contexts/ChatMessage'] + $this->expectedMessage($poll->message, $space, [
            'kind' => 'question',
            'question' => 'On enregistre quoi en premier ?',
            'allows_multiple' => true,
            'allows_member_options' => true,
            'hides_results' => false,
            'are_results_hidden' => false,
            'options' => [
                ['id' => $first, 'label' => 'Nuit blanche', 'added_by' => null, 'is_my_vote' => false, 'vote_count' => 0, 'voters' => []],
                ['id' => $second, 'label' => 'Le phare', 'added_by' => null, 'is_my_vote' => false, 'vote_count' => 0, 'voters' => []],
            ],
            'answered' => [],
            'not_answered' => [$this->expectedMember($bassiste), $this->expectedMember($batteur)],
            'closed_datetime' => null,
            'can_close' => true,
        ]));
        $this->assertSame(['Nuit blanche' => [], 'Le phare' => []], $this->votesInDatabase($poll));
    }

    /** Only the options are required: everything else has a default an older client can leave out. */
    public function test_a_poll_takes_one_answer_and_shows_its_results_by_default(): void
    {
        $space = BandSpaceFactory::new()->create();
        $channel = MessageThreadFactory::new()->forBandSpace($space)->create();
        $batteur = $this->member($space, 'batteur', 1);
        $answered = MessageFactory::new([
            'thread' => $channel,
            'author' => $batteur->user,
            'content' => 'quelle salle ?',
            'creationDatetime' => new \DateTimeImmutable('2026-09-10 20:00:00'),
        ])->create();

        $this->client->loginUser($batteur->user);
        $this->client->jsonRequest('POST', '/api/band_spaces/' . $space->id . '/chat/messages', [
            'content' => 'Laquelle ?',
            'reply_to' => (string) $answered->id,
            'poll' => ['options' => ['Studio A', 'Studio B']],
        ], self::HEADERS);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $poll = $this->onlyPoll();
        [$first, $second] = $poll->optionIds();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ChatMessage',
            'reply_to' => [
                'id' => (string) $answered->id,
                'author_id' => (string) $batteur->user->id,
                'author_display_name' => 'batteur',
                'excerpt' => 'quelle salle ?',
                'has_image' => false,
                'has_voice_note' => false,
                'is_deleted' => false,
            ],
        ] + $this->expectedMessage($poll->message, $space, [
            'kind' => 'question',
            'question' => 'Laquelle ?',
            'allows_multiple' => false,
            'allows_member_options' => false,
            'hides_results' => false,
            'are_results_hidden' => false,
            'options' => [
                ['id' => $first, 'label' => 'Studio A', 'added_by' => null, 'is_my_vote' => false, 'vote_count' => 0, 'voters' => []],
                ['id' => $second, 'label' => 'Studio B', 'added_by' => null, 'is_my_vote' => false, 'vote_count' => 0, 'voters' => []],
            ],
            'answered' => [],
            'not_answered' => [$this->expectedMember($batteur)],
            'closed_datetime' => null,
            'can_close' => true,
        ]));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, string, string}>
     */
    public static function invalidPolls(): iterable
    {
        $poll = static fn (mixed $options): array => ['content' => 'Laquelle ?', 'poll' => ['options' => $options]];

        yield 'no answer' => [
            ['content' => 'Laquelle ?', 'poll' => ['kind' => 'question']],
            'poll.options', 'Un sondage propose au moins 2 réponses', 'bef8e338-6ae5-4caf-b8e2-50e7b0579e69',
        ];
        yield 'one answer' => [$poll(['Studio A']), 'poll.options', 'Un sondage propose au moins 2 réponses', 'bef8e338-6ae5-4caf-b8e2-50e7b0579e69'];
        yield 'twenty one answers' => [
            $poll(array_map(static fn (int $n): string => 'Studio ' . $n, range(1, 21))),
            'poll.options', 'Un sondage ne peut pas proposer plus de 20 réponses', '756b1212-697c-468d-a9ad-50dd783bb169',
        ];
        yield 'two alike but for the case and the spaces' => [
            $poll(['Été', 'Studio B', ' éTÉ ']),
            'poll.options', 'Deux réponses sont identiques', '7911c98d-b845-4da0-94b7-a8dac36bc55a',
        ];
        yield 'a blank answer' => [$poll(['Studio A', '   ']), 'poll.options[1]', 'Saisis une réponse', 'c1051bb4-d103-4f74-8988-acbcafc7fdc3'];
        yield 'a null answer' => [$poll(['Studio A', null]), 'poll.options[1]', 'Saisis une réponse', 'c1051bb4-d103-4f74-8988-acbcafc7fdc3'];
        yield 'an answer too long' => [
            $poll([str_repeat('é', 101), 'Studio B']),
            'poll.options[0]', 'Une réponse ne peut pas dépasser 100 caractères', 'd94b19cc-114f-4f44-9cc4-4138e80a87b9',
        ];
        yield 'an answer that is no text' => [$poll([['Studio A'], 'Studio B']), 'poll.options[0]', 'Les réponses du sondage sont invalides', 'ba785a8c-82cb-4283-967c-3cf342181b40'];
        yield 'answers under keys' => [$poll(['a' => 'Studio A', 'b' => 'Studio B']), 'poll.options', 'Les réponses du sondage sont invalides', 'ba785a8c-82cb-4283-967c-3cf342181b40'];
        yield 'an unknown kind' => [
            ['content' => 'Laquelle ?', 'poll' => ['kind' => 'election', 'options' => ['Studio A', 'Studio B']]],
            'poll.kind', 'Type de sondage inconnu', '8e179f1b-97aa-4560-a02f-2a8b42e49df7',
        ];
        yield 'no question' => [
            ['content' => '  ', 'poll' => ['options' => ['Studio A', 'Studio B']]],
            'content', 'Pose une question', 'c1051bb4-d103-4f74-8988-acbcafc7fdc3',
        ];
        yield 'a question too long' => [
            ['content' => str_repeat('é', 256), 'poll' => ['options' => ['Studio A', 'Studio B']]],
            'content', 'La question ne peut pas dépasser 255 caractères', 'd94b19cc-114f-4f44-9cc4-4138e80a87b9',
        ];
    }

    /** @param array<string, mixed> $body */
    #[DataProvider('invalidPolls')]
    public function test_an_invalid_poll_is_refused(array $body, string $propertyPath, string $message, string $code): void
    {
        $space = BandSpaceFactory::new()->create();
        $channel = MessageThreadFactory::new()->forBandSpace($space)->create();
        $batteur = $this->member($space, 'batteur', 1);

        $this->client->loginUser($batteur->user);
        $this->client->jsonRequest('POST', '/api/band_spaces/' . $space->id . '/chat/messages', $body, self::HEADERS);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals($this->expectedViolation($propertyPath, $message, $code));
        $this->assertSame(0, self::getContainer()->get(MessageRepository::class)->count(['thread' => $channel->id]));
    }

    public function test_a_poll_with_an_attachment_is_refused(): void
    {
        $space = BandSpaceFactory::new()->create();
        $channel = MessageThreadFactory::new()->forBandSpace($space)->create();
        $batteur = $this->member($space, 'batteur', 1);
        $task = TaskFactory::new()->create(['bandSpace' => $space, 'title' => 'Imprimer la setlist']);

        $this->client->loginUser($batteur->user);
        $this->client->jsonRequest('POST', '/api/band_spaces/' . $space->id . '/chat/messages', [
            'content' => 'Laquelle ?',
            'attachments' => ['task-' . $task->id],
            'poll' => ['options' => ['Studio A', 'Studio B']],
        ], self::HEADERS);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals($this->expectedViolation(
            'poll',
            'Un sondage s\'envoie seul, sans image, note vocale ni pièce jointe',
            '6b3befbc-2f01-4ddf-be21-b57898905284',
        ));
        $this->assertSame(0, self::getContainer()->get(MessageRepository::class)->count(['thread' => $channel->id]));
    }

    public function test_a_poll_with_an_image_is_refused(): void
    {
        $space = BandSpaceFactory::new()->create();
        $channel = MessageThreadFactory::new()->forBandSpace($space)->create();
        $batteur = $this->member($space, 'batteur', 1);
        $path = (string) tempnam(sys_get_temp_dir(), 'chat_poll_api_test_');
        imagejpeg(imagecreatetruecolor(16, 16), $path);

        $this->client->loginUser($batteur->user);
        try {
            $this->client->request(
                'POST',
                '/api/band_spaces/' . $space->id . '/chat/messages',
                ['content' => 'Laquelle ?', 'poll' => ['options' => ['Studio A', 'Studio B']]],
                ['image' => new UploadedFile($path, 'scene.jpg', 'image/jpeg', null, true)],
                ['CONTENT_TYPE' => 'multipart/form-data', 'HTTP_ACCEPT' => 'application/ld+json'],
            );
        } finally {
            unlink($path);
        }

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals($this->expectedViolation(
            'poll',
            'Un sondage s\'envoie seul, sans image, note vocale ni pièce jointe',
            '6b3befbc-2f01-4ddf-be21-b57898905284',
        ));
        $this->assertSame(0, self::getContainer()->get(MessageRepository::class)->count(['thread' => $channel->id]));
    }

    private function onlyPoll(): ChatPoll
    {
        $polls = self::getContainer()->get(ChatPollRepository::class)->findAll();
        $this->assertCount(1, $polls);

        return $polls[0];
    }
}
