<?php

declare(strict_types=1);

namespace App\Tests\Api\BandSpace\Chat;

use App\Entity\BandSpace\BandSpace;
use App\Tests\Double\RecordingHub;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/** Adding an answer to somebody's poll (#1644). */
#[ResetDatabase]
class ChatPollOptionPostTest extends ChatPollTestCase
{
    /** On a poll whose results are hidden, which adding an answer shows no more than voting does. */
    public function test_a_member_adds_an_answer_without_voting_for_it(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $poll = $this->poll($channel, $chanteuse, ['allowsMemberOptions' => true, 'hidesResults' => true], votes: [0 => [$chanteuse]]);
        $hub = self::getContainer()->get(RecordingHub::class);

        $this->client->loginUser($batteur->user);
        $this->addOption($space, $poll, ' Marée basse  ');

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        [$first, $second, $third] = $poll->optionIds();
        $this->assertJsonEquals(['@context' => '/api/contexts/ChatMessage'] + $this->expectedMessage($poll->message, $space, [
            'kind' => 'question',
            'question' => 'On enregistre quoi en premier ?',
            'allows_multiple' => false,
            'allows_member_options' => true,
            'hides_results' => true,
            'are_results_hidden' => true,
            'options' => [
                ['id' => $first, 'label' => 'Nuit blanche', 'added_by' => null, 'is_my_vote' => false, 'vote_count' => null, 'voters' => null],
                ['id' => $second, 'label' => 'Le phare', 'added_by' => null, 'is_my_vote' => false, 'vote_count' => null, 'voters' => null],
                ['id' => $third, 'label' => 'Marée basse', 'added_by' => $this->expectedMember($batteur), 'is_my_vote' => false, 'vote_count' => null, 'voters' => null],
            ],
            'answered' => [$this->expectedMember($chanteuse)],
            'not_answered' => [$this->expectedMember($batteur)],
            'closed_datetime' => null,
            'can_close' => false,
        ]));
        $this->assertResultsAreLeftOut($this->responseBody()['poll']);
        $this->assertSame(['Nuit blanche' => ['chanteuse'], 'Le phare' => [], 'Marée basse' => []], $this->votesInDatabase($poll));
        $this->assertCount(1, $hub->updates);
        $this->assertSame(json_encode([
            'type' => 'band_space_message_changed',
            'band_space_id' => (string) $space->id,
            'thread_id' => (string) $channel->id,
            'message_id' => (string) $poll->message->id,
            'change' => 'poll',
        ]), $hub->updates[0]->getData());
    }

    /** Theirs like the ones they wrote with the question: nothing to credit. */
    public function test_an_answer_the_creator_adds_names_nobody(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $poll = $this->poll($channel, $chanteuse, ['allowsMemberOptions' => true]);

        $this->client->loginUser($chanteuse->user);
        $this->addOption($space, $poll, 'Marée basse');

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        [$first, $second, $third] = $poll->optionIds();
        $this->assertJsonEquals(['@context' => '/api/contexts/ChatMessage'] + $this->expectedMessage($poll->message, $space, [
            'kind' => 'question',
            'question' => 'On enregistre quoi en premier ?',
            'allows_multiple' => false,
            'allows_member_options' => true,
            'hides_results' => false,
            'are_results_hidden' => false,
            'options' => [
                ['id' => $first, 'label' => 'Nuit blanche', 'added_by' => null, 'is_my_vote' => false, 'vote_count' => 0, 'voters' => []],
                ['id' => $second, 'label' => 'Le phare', 'added_by' => null, 'is_my_vote' => false, 'vote_count' => 0, 'voters' => []],
                ['id' => $third, 'label' => 'Marée basse', 'added_by' => null, 'is_my_vote' => false, 'vote_count' => 0, 'voters' => []],
            ],
            'answered' => [],
            'not_answered' => [$this->expectedMember($chanteuse), $this->expectedMember($batteur)],
            'closed_datetime' => null,
            'can_close' => true,
        ]));
    }

    public function test_it_is_refused_when_the_creator_did_not_allow_it(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $poll = $this->poll($channel, $chanteuse);

        $this->client->loginUser($batteur->user);
        $this->addOption($space, $poll, 'Marée basse');

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals($this->expectedError(403, 'Ce sondage ne permet pas d\'ajouter une réponse'));
        $this->assertSame(['Nuit blanche' => [], 'Le phare' => []], $this->votesInDatabase($poll));
    }

    public function test_a_closed_poll_takes_no_more_answers(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $poll = $this->poll($channel, $chanteuse, ['allowsMemberOptions' => true, 'closedDatetime' => new \DateTimeImmutable('2026-09-11 08:00:00')]);

        $this->client->loginUser($batteur->user);
        $this->addOption($space, $poll, 'Marée basse');

        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertJsonEquals($this->expectedError(409, 'Ce sondage est clôturé'));
        $this->assertSame(['Nuit blanche' => [], 'Le phare' => []], $this->votesInDatabase($poll));
    }

    /**
     * @return iterable<string, array{int, string, string, string}>
     */
    public static function invalidLabels(): iterable
    {
        yield 'blank' => [2, '   ', 'Saisis une réponse', 'c1051bb4-d103-4f74-8988-acbcafc7fdc3'];
        yield 'too long' => [2, str_repeat('é', 101), 'Une réponse ne peut pas dépasser 100 caractères', 'd94b19cc-114f-4f44-9cc4-4138e80a87b9'];
        yield 'already there, but for the case and the spaces' => [2, ' RÉPONSE 1 ', 'Deux réponses sont identiques', '7911c98d-b845-4da0-94b7-a8dac36bc55a'];
        yield 'one past the limit' => [20, 'Marée basse', 'Un sondage ne peut pas proposer plus de 20 réponses', '756b1212-697c-468d-a9ad-50dd783bb169'];
    }

    #[DataProvider('invalidLabels')]
    public function test_an_invalid_label_is_refused(int $optionCount, string $label, string $message, string $code): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $labels = array_map(static fn (int $n): string => 'Réponse ' . $n, range(1, $optionCount));
        $poll = $this->poll($channel, $chanteuse, ['allowsMemberOptions' => true], $labels);

        $this->client->loginUser($batteur->user);
        $this->addOption($space, $poll, $label);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals($this->expectedViolation('label', $message, $code));
        $this->assertSame($labels, array_keys($this->votesInDatabase($poll)));
    }

    public function test_a_non_member_cannot_add_an_answer(): void
    {
        [$space, $channel, $chanteuse] = $this->band();
        $poll = $this->poll($channel, $chanteuse, ['allowsMemberOptions' => true]);
        $voisin = $this->member(BandSpaceFactory::new()->create(), 'voisin', 1);

        $this->client->loginUser($voisin->user);
        $this->addOption($space, $poll, 'Marée basse');

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals($this->expectedError(403, 'Tu n\'es pas membre de ce Band Space'));
        $this->assertSame(['Nuit blanche' => [], 'Le phare' => []], $this->votesInDatabase($poll));
    }

    public function test_nobody_adds_an_answer_in_a_space_pending_deletion(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band(['deletionScheduledDatetime' => new \DateTimeImmutable('+20 days')]);
        $poll = $this->poll($channel, $chanteuse, ['allowsMemberOptions' => true]);

        $this->client->loginUser($batteur->user);
        $this->addOption($space, $poll, 'Marée basse');

        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertJsonEquals($this->expectedError(409, 'Cet espace est en attente de suppression, les modifications sont désactivées'));
        $this->assertSame(['Nuit blanche' => [], 'Le phare' => []], $this->votesInDatabase($poll));
    }

    public function test_an_anonymous_visitor_cannot_add_an_answer(): void
    {
        [$space, $channel, $chanteuse] = $this->band();
        $poll = $this->poll($channel, $chanteuse, ['allowsMemberOptions' => true]);

        $this->addOption($space, $poll, 'Marée basse');

        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertJsonEquals(['code' => 401, 'message' => 'JWT Token not found']);
    }
}
