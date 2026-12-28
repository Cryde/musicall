<?php

declare(strict_types=1);

namespace App\Tests\Api\BandSpace\Chat;

use App\Entity\BandSpace\BandSpace;
use App\Entity\Message\ChatPoll;
use App\Enum\BandSpace\Role;
use App\Tests\Double\RecordingHub;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/** What the members do to a date poll of the chat before it is closed (#1646): vote, propose a slot, show its results. */
#[ResetDatabase]
class ChatDatePollVoteTest extends ChatPollTestCase
{
    use ClockSensitiveTrait;

    private const string NONE = 'Aucune ne me va';

    public function test_a_member_ticks_every_slot_that_suits(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $poll = $this->datePoll($channel, $chanteuse, votes: [2 => [$batteur]]);
        [$friday, $saturday] = $poll->optionIds();

        $this->client->loginUser($batteur->user);
        $this->vote($space, $poll, [$friday, $saturday]);

        $this->assertResponseIsSuccessful();
        $this->assertSame([self::FRIDAY => ['batteur'], self::SATURDAY => ['batteur'], self::NONE => []], $this->votesInDatabase($poll));
    }

    /** Neither quietly dropped nor kept: which of the two the member meant is not the server's to guess. */
    public function test_none_goes_with_no_slot(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $poll = $this->datePoll($channel, $chanteuse, votes: [0 => [$batteur]]);
        [$friday, , $none] = $poll->optionIds();

        $this->client->loginUser($batteur->user);
        $this->vote($space, $poll, [$friday, $none]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals($this->expectedViolation('option_ids', '« Aucune ne me va » ne se combine pas avec un créneau', '756b1212-697c-468d-a9ad-50dd783bb169'));
        $this->assertSame([self::FRIDAY => ['batteur'], self::SATURDAY => [], self::NONE => []], $this->votesInDatabase($poll));
    }

    /** « Aucune ne me va » is an answer: once everybody gave theirs, hidden results are shown. */
    public function test_none_is_an_answer_of_its_own(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $poll = $this->datePoll($channel, $chanteuse, ['hidesResults' => true], votes: [0 => [$chanteuse]]);
        [$friday, $saturday, $none] = $poll->optionIds();
        self::mockTime('2026-12-28 10:00:00');

        $this->client->loginUser($batteur->user);
        $this->vote($space, $poll, [$none]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals(['@context' => '/api/contexts/ChatMessage'] + $this->expectedMessage($poll->message, $space, [
            'kind' => 'dates',
            'question' => 'Enregistrement : Nuit blanche',
            'allows_multiple' => true,
            'allows_member_options' => false,
            'hides_results' => true,
            'are_results_hidden' => false,
            'options' => [
                ['id' => $friday, 'label' => self::FRIDAY, 'added_by' => null, 'is_my_vote' => false, 'vote_count' => 1, 'voters' => [$this->expectedMember($chanteuse)]] + self::expectedSlot(),
                ['id' => $saturday, 'label' => self::SATURDAY, 'added_by' => null, 'is_my_vote' => false, 'vote_count' => 0, 'voters' => []]
                    + self::expectedSlot(['start_datetime' => '2027-01-09T13:00:00+00:00', 'end_datetime' => '2027-01-09T17:00:00+00:00']),
                ['id' => $none, 'label' => self::NONE, 'added_by' => null, 'is_my_vote' => true, 'vote_count' => 1, 'voters' => [$this->expectedMember($batteur)], 'is_none' => true, 'slot' => null],
            ],
            'answered' => [$this->expectedMember($chanteuse), $this->expectedMember($batteur)],
            'not_answered' => [],
            'closed_datetime' => null,
            'can_close' => false,
        ]));
    }

    public function test_a_member_adds_a_slot_which_takes_its_place_among_the_dates(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $poll = $this->datePoll($channel, $chanteuse, ['allowsMemberOptions' => true], votes: [0 => [$chanteuse]]);
        [$friday, $saturday, $none] = $poll->optionIds();
        self::mockTime('2026-12-28 10:00:00');

        $this->client->loginUser($batteur->user);
        $this->addSlot($space, $poll, ['start_datetime' => '2027-01-09T10:00:00+01:00', 'end_datetime' => '2027-01-09T12:00:00+01:00']);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $added = array_values(array_diff($poll->optionIds(), [$friday, $saturday, $none]));
        $this->assertCount(1, $added);
        $this->assertJsonEquals(['@context' => '/api/contexts/ChatMessage'] + $this->expectedMessage($poll->message, $space, [
            'kind' => 'dates',
            'question' => 'Enregistrement : Nuit blanche',
            'allows_multiple' => true,
            'allows_member_options' => true,
            'hides_results' => false,
            'are_results_hidden' => false,
            'options' => [
                ['id' => $friday, 'label' => self::FRIDAY, 'added_by' => null, 'is_my_vote' => false, 'vote_count' => 1, 'voters' => [$this->expectedMember($chanteuse)]] + self::expectedSlot(),
                ['id' => $added[0], 'label' => 'samedi 9 janvier, 10:00 → 12:00', 'added_by' => $this->expectedMember($batteur), 'is_my_vote' => false, 'vote_count' => 0, 'voters' => []]
                    + self::expectedSlot(['start_datetime' => '2027-01-09T09:00:00+00:00', 'end_datetime' => '2027-01-09T11:00:00+00:00']),
                ['id' => $saturday, 'label' => self::SATURDAY, 'added_by' => null, 'is_my_vote' => false, 'vote_count' => 0, 'voters' => []]
                    + self::expectedSlot(['start_datetime' => '2027-01-09T13:00:00+00:00', 'end_datetime' => '2027-01-09T17:00:00+00:00']),
                ['id' => $none, 'label' => self::NONE, 'added_by' => null, 'is_my_vote' => false, 'vote_count' => 0, 'voters' => [], 'is_none' => true, 'slot' => null],
            ],
            'answered' => [$this->expectedMember($chanteuse)],
            'not_answered' => [$this->expectedMember($batteur)],
            'closed_datetime' => null,
            'can_close' => false,
        ]));
    }

    /** @return iterable<string, array{array<string, mixed>, string, string, string}> the body, then the violation */
    public static function refusedAdditions(): iterable
    {
        yield 'a slot already there' => [['slot' => ['start_datetime' => '2027-01-08T18:00:00Z', 'end_datetime' => '2027-01-08T22:00:00Z']], 'slot', 'Deux créneaux sont identiques', '7911c98d-b845-4da0-94b7-a8dac36bc55a'];
        yield 'a slot in the past' => [['slot' => ['start_datetime' => '2026-12-27', 'is_all_day' => true]], 'slot.start_datetime', 'Ce créneau est déjà passé', 'music_all_6f0c1d5e-3a7b-4b0e-9d52-8e1f4a7c2b96'];
        yield 'a slot without a start' => [['slot' => ['is_all_day' => true]], 'slot.start_datetime', 'Indique une date et heure', 'c1051bb4-d103-4f74-8988-acbcafc7fdc3'];
        // What an app build that knows no date poll sends.
        yield 'a label' => [['label' => 'mardi'], 'slot', 'Ce sondage porte sur des dates : ajoute un créneau', 'ad32d13f-c3d4-423b-909a-857b961eb720'];
    }

    /** @param array<string, mixed> $body */
    #[DataProvider('refusedAdditions')]
    public function test_a_date_poll_takes_only_new_slots_ahead(array $body, string $propertyPath, string $message, string $code): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $poll = $this->datePoll($channel, $chanteuse, ['allowsMemberOptions' => true]);
        self::mockTime('2026-12-28 10:00:00');

        $this->client->loginUser($batteur->user);
        $this->client->jsonRequest('POST', $this->url($space, $poll->message, '/poll/options'), $body, self::HEADERS);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals($this->expectedViolation($propertyPath, $message, $code));
        $this->assertSame([self::FRIDAY, self::SATURDAY, self::NONE], array_keys($this->votesInDatabase($poll)));
    }

    /** « Aucune ne me va » is not one of the twenty. */
    public function test_a_date_poll_holds_twenty_slots(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $slots = [];
        foreach (range(1, 19) as $day) {
            $slots['le ' . $day] = self::slot(sprintf('2027-01-%02d', $day), null, true);
        }
        $poll = $this->datePoll($channel, $chanteuse, ['allowsMemberOptions' => true], $slots);
        self::mockTime('2026-12-28 10:00:00');

        $this->client->loginUser($batteur->user);
        $this->addSlot($space, $poll, ['start_datetime' => '2027-01-20', 'is_all_day' => true]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertCount(21, $this->responseBody()['poll']['options']);
    }

    public function test_a_date_poll_takes_no_twenty_first_slot(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $slots = [];
        foreach (range(1, 20) as $day) {
            $slots['le ' . $day] = self::slot(sprintf('2027-01-%02d', $day), null, true);
        }
        $poll = $this->datePoll($channel, $chanteuse, ['allowsMemberOptions' => true], $slots);
        self::mockTime('2026-12-28 10:00:00');

        $this->client->loginUser($batteur->user);
        $this->addSlot($space, $poll, ['start_datetime' => '2027-01-21', 'is_all_day' => true]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals($this->expectedViolation('slot', 'Un sondage ne peut pas proposer plus de 20 créneaux', '756b1212-697c-468d-a9ad-50dd783bb169'));
    }

    public function test_a_question_takes_no_slot(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $poll = $this->poll($channel, $chanteuse, ['allowsMemberOptions' => true]);
        self::mockTime('2026-12-28 10:00:00');

        $this->client->loginUser($batteur->user);
        $this->addSlot($space, $poll, ['start_datetime' => '2027-01-20', 'is_all_day' => true]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals($this->expectedViolation('slot', 'Ce sondage ne porte pas sur des dates', '60d2f30b-8cfa-4372-b155-9656634de120'));
    }

    /** For everybody and for good, with the poll still open: closing it is another decision. */
    public function test_an_admin_shows_the_hidden_results_before_everybody_answered(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $batteur->role = Role::Admin;
        $poll = $this->datePoll($channel, $chanteuse, ['hidesResults' => true], votes: [0 => [$chanteuse]]);
        [$friday, $saturday, $none] = $poll->optionIds();
        $hub = self::getContainer()->get(RecordingHub::class);
        self::mockTime('2026-12-28 10:00:00');

        $this->client->loginUser($batteur->user);
        $this->showResults($space, $poll);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals(['@context' => '/api/contexts/ChatMessage'] + $this->expectedMessage($poll->message, $space, [
            'kind' => 'dates',
            'question' => 'Enregistrement : Nuit blanche',
            'allows_multiple' => true,
            'allows_member_options' => false,
            'hides_results' => true,
            'are_results_hidden' => false,
            'options' => [
                ['id' => $friday, 'label' => self::FRIDAY, 'added_by' => null, 'is_my_vote' => false, 'vote_count' => 1, 'voters' => [$this->expectedMember($chanteuse)]] + self::expectedSlot(),
                ['id' => $saturday, 'label' => self::SATURDAY, 'added_by' => null, 'is_my_vote' => false, 'vote_count' => 0, 'voters' => []]
                    + self::expectedSlot(['start_datetime' => '2027-01-09T13:00:00+00:00', 'end_datetime' => '2027-01-09T17:00:00+00:00']),
                ['id' => $none, 'label' => self::NONE, 'added_by' => null, 'is_my_vote' => false, 'vote_count' => 0, 'voters' => [], 'is_none' => true, 'slot' => null],
            ],
            'answered' => [$this->expectedMember($chanteuse)],
            'not_answered' => [$this->expectedMember($batteur)],
            'closed_datetime' => null,
            'can_close' => true,
        ]));
        $this->assertEquals(new \DateTimeImmutable('2026-12-28 10:00:00'), $poll->resultsShownDatetime);
        $this->assertCount(1, $hub->updates);
        $this->assertSame('poll', json_decode($hub->updates[0]->getData(), true, flags: JSON_THROW_ON_ERROR)['change']);
    }

    /** A double tap: the date they were shown on stays, and nobody is told twice. */
    public function test_results_already_shown_change_nothing(): void
    {
        [$space, $channel, $chanteuse] = $this->band();
        $poll = $this->datePoll($channel, $chanteuse, ['hidesResults' => true, 'resultsShownDatetime' => new \DateTimeImmutable('2026-12-27 21:00:00')]);
        self::mockTime('2026-12-28 10:00:00');

        $this->client->loginUser($chanteuse->user);
        $this->showResults($space, $poll);

        $this->assertResponseIsSuccessful();
        $this->assertFalse($this->responseBody()['poll']['are_results_hidden']);
        $this->assertEquals(new \DateTimeImmutable('2026-12-27 21:00:00'), $poll->resultsShownDatetime);
        $this->assertSame([], self::getContainer()->get(RecordingHub::class)->updates);
    }

    public function test_another_member_does_not_show_the_results(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $poll = $this->datePoll($channel, $chanteuse, ['hidesResults' => true]);

        $this->client->loginUser($batteur->user);
        $this->showResults($space, $poll);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals($this->expectedError(403, 'Seul l\'auteur du sondage ou un administrateur peut le clôturer'));
        $this->assertNull($poll->resultsShownDatetime);
    }

    public function test_the_results_of_a_closed_poll_are_not_shown_again(): void
    {
        [$space, $channel, $chanteuse] = $this->band();
        $poll = $this->datePoll($channel, $chanteuse, ['hidesResults' => true, 'closedDatetime' => new \DateTimeImmutable('2026-12-28 08:00:00')]);

        $this->client->loginUser($chanteuse->user);
        $this->showResults($space, $poll);

        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertJsonEquals($this->expectedError(409, 'Ce sondage est clôturé'));
    }

    public function test_a_non_member_does_not_show_the_results(): void
    {
        [$space, $channel, $chanteuse] = $this->band();
        $poll = $this->datePoll($channel, $chanteuse, ['hidesResults' => true]);
        $voisin = $this->member(BandSpaceFactory::new()->create(), 'voisin', 1);

        $this->client->loginUser($voisin->user);
        $this->showResults($space, $poll);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals($this->expectedError(403, 'Tu n\'es pas membre de ce Band Space'));
        $this->assertNull($poll->resultsShownDatetime);
    }

    public function test_an_anonymous_visitor_does_not_show_the_results(): void
    {
        [$space, $channel, $chanteuse] = $this->band();
        $poll = $this->datePoll($channel, $chanteuse, ['hidesResults' => true]);

        $this->showResults($space, $poll);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertJsonEquals(['code' => 401, 'message' => 'JWT Token not found']);
    }

    public function test_nobody_shows_the_results_in_a_space_pending_deletion(): void
    {
        [$space, $channel, $chanteuse] = $this->band(['deletionScheduledDatetime' => new \DateTimeImmutable('+20 days')]);
        $poll = $this->datePoll($channel, $chanteuse, ['hidesResults' => true]);

        $this->client->loginUser($chanteuse->user);
        $this->showResults($space, $poll);

        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertJsonEquals($this->expectedError(409, 'Cet espace est en attente de suppression, les modifications sont désactivées'));
        $this->assertNull($poll->resultsShownDatetime);
    }

    /** @param array<string, mixed> $slot */
    private function addSlot(BandSpace $space, ChatPoll $poll, array $slot): void
    {
        $this->client->jsonRequest('POST', $this->url($space, $poll->message, '/poll/options'), ['slot' => $slot], self::HEADERS);
    }

    private function showResults(BandSpace $space, ChatPoll $poll): void
    {
        $this->client->request('POST', $this->url($space, $poll->message, '/poll/show_results'), [], [], self::HEADERS);
    }
}
