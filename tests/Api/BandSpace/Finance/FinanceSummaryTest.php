<?php

declare(strict_types=1);

namespace App\Tests\Api\BandSpace\Finance;

use App\Enum\BandSpace\FinanceEntryScope;
use App\Enum\BandSpace\FinanceEntryStatus;
use App\Enum\BandSpace\FinanceEntryType;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\BandSpace\FinanceCategoryFactory;
use App\Tests\Factory\BandSpace\FinanceEntryFactory;
use App\Tests\Factory\BandSpace\FinanceEntrySplitFactory;
use App\Tests\Factory\User\UserFactory;
use App\Enum\BandSpace\MembershipStatus;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class FinanceSummaryTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_get_summary_empty(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        $membership = BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $this->client->loginUser($user);
        $this->client->request(
            'GET',
            '/api/band_spaces/' . $bandSpace->id . '/finance/summary',
            [],
            [],
            ['HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/FinanceSummary',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/finance/summary',
            '@type' => 'FinanceSummary',
            'band_space_id' => $bandSpace->id,
            'current_membership_id' => $membership->id,
            'total_income' => 0,
            'total_expense' => 0,
            'total_income_all' => 0,
            'total_expense_all' => 0,
            'total_planned' => 0,
            'total_committed' => 0,
            'total_paid' => 0,
            'total_personal' => 0,
            'total_personal_income' => 0,
            'total_personal_expense' => 0,
            'has_estimates' => false,
            'min_date' => null,
            'max_date' => null,
            'by_category' => [],
            'member_contributions' => [],
            'upcoming_entries' => [],
        ]);
    }

    public function test_get_summary_with_entries(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        $membership = BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $category = FinanceCategoryFactory::new([
            'bandSpace' => $bandSpace,
            'name' => 'Studio',
            'position' => 0,
        ])->create();

        FinanceEntryFactory::new([
            'category' => $category,
            'label' => 'Recording session',
            'type' => FinanceEntryType::Expense,
            'status' => FinanceEntryStatus::Paid,
            'scope' => FinanceEntryScope::Band,
            'amount' => 50000,
            'date' => new \DateTimeImmutable('2024-03-10'),
        ])->create();

        FinanceEntryFactory::new([
            'category' => $category,
            'label' => 'Crowdfunding income',
            'type' => FinanceEntryType::Income,
            'status' => FinanceEntryStatus::Paid,
            'scope' => FinanceEntryScope::Band,
            'amount' => 15000,
            'date' => new \DateTimeImmutable('2024-06-20'),
        ])->create();

        $this->client->loginUser($user);
        $this->client->request(
            'GET',
            '/api/band_spaces/' . $bandSpace->id . '/finance/summary',
            [],
            [],
            ['HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/FinanceSummary',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/finance/summary',
            '@type' => 'FinanceSummary',
            'band_space_id' => $bandSpace->id,
            'current_membership_id' => $membership->id,
            'total_income' => 15000,
            'total_expense' => 50000,
            'total_income_all' => 15000,
            'total_expense_all' => 50000,
            'total_planned' => 0,
            'total_committed' => 0,
            'total_paid' => 65000,
            'total_personal' => 0,
            'total_personal_income' => 0,
            'total_personal_expense' => 0,
            'has_estimates' => false,
            'min_date' => '2024-03-10T00:00:00+00:00',
            'max_date' => '2024-06-20T00:00:00+00:00',
            'by_category' => [
                [
                    'id' => $category->id,
                    'name' => 'Studio',
                    'paid' => 65000,
                    'committed' => 0,
                    'planned' => 0,
                ],
            ],
            'member_contributions' => [],
            'upcoming_entries' => [],
        ]);
    }

    /**
     * An échéance says whether it comes in or goes out and where it belongs, so a list of them can
     * sign its amount and name its category without the period's entries at hand.
     */
    public function test_upcoming_entries_carry_their_type_and_category(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        $membership = BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $category = FinanceCategoryFactory::new([
            'bandSpace' => $bandSpace,
            'name' => 'Live',
            'position' => 0,
        ])->create();

        $date = new \DateTimeImmutable('+10 days');
        $entry = FinanceEntryFactory::new([
            'category' => $category,
            'label' => 'Location du local',
            'type' => FinanceEntryType::Expense,
            'status' => FinanceEntryStatus::Committed,
            'scope' => FinanceEntryScope::Band,
            'amount' => 12000,
            'date' => $date->setTime(0, 0),
        ])->create();

        $this->client->loginUser($user);
        $this->client->request(
            'GET',
            '/api/band_spaces/' . $bandSpace->id . '/finance/summary',
            [],
            [],
            ['HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/FinanceSummary',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/finance/summary',
            '@type' => 'FinanceSummary',
            'band_space_id' => $bandSpace->id,
            'current_membership_id' => $membership->id,
            'total_income' => 0,
            'total_expense' => 0,
            'total_income_all' => 0,
            'total_expense_all' => 12000,
            'total_planned' => 0,
            'total_committed' => 12000,
            'total_paid' => 0,
            'total_personal' => 0,
            'total_personal_income' => 0,
            'total_personal_expense' => 0,
            'has_estimates' => false,
            'min_date' => $date->format('Y-m-d') . 'T00:00:00+00:00',
            'max_date' => $date->format('Y-m-d') . 'T00:00:00+00:00',
            'by_category' => [
                [
                    'id' => $category->id,
                    'name' => 'Live',
                    'paid' => 0,
                    'committed' => 12000,
                    'planned' => 0,
                ],
            ],
            'member_contributions' => [],
            'upcoming_entries' => [
                [
                    'id' => $entry->id,
                    'label' => 'Location du local',
                    'type' => 'expense',
                    'category_id' => $category->id,
                    'amount' => 12000,
                    'amount_min' => null,
                    'amount_max' => null,
                    'date' => $date->format('Y-m-d'),
                    'status' => 'committed',
                ],
            ],
        ]);
    }

    /**
     * The « Personnel » card shows the reader's personal incomes and expenses apart (#1168): added up,
     * a 300 € income and a 500 € expense read 800 €. The sum stays for the mobile app.
     */
    public function test_get_summary_splits_the_readers_personal_entries_by_type(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        $membership = BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();
        $category = FinanceCategoryFactory::new(['bandSpace' => $bandSpace, 'name' => 'Studio', 'position' => 0])->create();

        FinanceEntryFactory::new([
            'category' => $category,
            'label' => 'Cours particulier',
            'type' => FinanceEntryType::Income,
            'status' => FinanceEntryStatus::Paid,
            'scope' => FinanceEntryScope::Personal,
            'member' => $membership,
            'amount' => 30000,
            'date' => new \DateTimeImmutable('2024-03-10'),
        ])->create();
        FinanceEntryFactory::new([
            'category' => $category,
            'label' => 'Cordes',
            'type' => FinanceEntryType::Expense,
            'status' => FinanceEntryStatus::Committed,
            'scope' => FinanceEntryScope::Personal,
            'member' => $membership,
            'amount' => 50000,
            'date' => new \DateTimeImmutable('2024-06-20'),
        ])->create();

        $this->client->loginUser($user);
        $this->client->request(
            'GET',
            '/api/band_spaces/' . $bandSpace->id . '/finance/summary',
            [],
            [],
            ['HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/FinanceSummary',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/finance/summary',
            '@type' => 'FinanceSummary',
            'band_space_id' => $bandSpace->id,
            'current_membership_id' => $membership->id,
            'total_income' => 0,
            'total_expense' => 0,
            'total_income_all' => 0,
            'total_expense_all' => 0,
            'total_planned' => 0,
            'total_committed' => 0,
            'total_paid' => 0,
            'total_personal' => 80000,
            'total_personal_income' => 30000,
            'total_personal_expense' => 50000,
            'has_estimates' => false,
            'min_date' => '2024-03-10T00:00:00+00:00',
            'max_date' => '2024-06-20T00:00:00+00:00',
            'by_category' => [
                [
                    'id' => $category->id,
                    'name' => 'Studio',
                    'paid' => 30000,
                    'committed' => 50000,
                    'planned' => 0,
                ],
            ],
            'member_contributions' => [],
            'upcoming_entries' => [],
        ]);
    }

    public function test_member_contributions_carry_the_stage_name_and_the_username(): void
    {
        $user = UserFactory::new()->asBaseUser()->create(['username' => 'androidtest_123', 'email' => 'androidtest@test.com']);
        $other = UserFactory::new()->asBaseUser()->create(['username' => 'bassiste', 'email' => 'bassiste@test.com']);
        $bandSpace = BandSpaceFactory::new()->create();
        $membership = BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user, 'stageName' => 'Alex'])->create();
        $otherMembership = BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $other])->create();
        $category = FinanceCategoryFactory::new(['bandSpace' => $bandSpace, 'name' => 'Studio', 'position' => 0])->create();
        $entry = FinanceEntryFactory::new([
            'category' => $category,
            'label' => 'Recording session',
            'type' => FinanceEntryType::Expense,
            'status' => FinanceEntryStatus::Paid,
            'scope' => FinanceEntryScope::Band,
            'amount' => 50000,
            'date' => new \DateTimeImmutable('2024-03-10'),
        ])->create();
        FinanceEntrySplitFactory::new(['entry' => $entry, 'member' => $membership, 'amount' => 30000])->create();
        FinanceEntrySplitFactory::new(['entry' => $entry, 'member' => $otherMembership, 'amount' => 20000])->create();

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/band_spaces/' . $bandSpace->id . '/finance/summary', [], [], ['HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/FinanceSummary',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/finance/summary',
            '@type' => 'FinanceSummary',
            'band_space_id' => $bandSpace->id,
            'current_membership_id' => $membership->id,
            'total_income' => 0,
            'total_expense' => 50000,
            'total_income_all' => 0,
            'total_expense_all' => 50000,
            'total_planned' => 0,
            'total_committed' => 0,
            'total_paid' => 50000,
            'total_personal' => 0,
            'total_personal_income' => 0,
            'total_personal_expense' => 0,
            'has_estimates' => false,
            'min_date' => '2024-03-10T00:00:00+00:00',
            'max_date' => '2024-03-10T00:00:00+00:00',
            'by_category' => [
                ['id' => $category->id, 'name' => 'Studio', 'paid' => 50000, 'committed' => 0, 'planned' => 0],
            ],
            // A label, so the band's name for the member; the username stays next to it.
            'member_contributions' => [
                ['member_id' => $membership->id, 'name' => 'Alex', 'username' => 'androidtest_123', 'total' => 30000],
                ['member_id' => $otherMembership->id, 'name' => 'bassiste', 'username' => 'bassiste', 'total' => 20000],
            ],
            'upcoming_entries' => [],
        ]);
    }

    public function test_get_summary_with_estimated_entries(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        $membership = BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $category = FinanceCategoryFactory::new([
            'bandSpace' => $bandSpace,
            'name' => 'Studio',
            'position' => 0,
        ])->create();

        FinanceEntryFactory::new([
            'category' => $category,
            'label' => 'Mixage (devis en cours)',
            'type' => FinanceEntryType::Expense,
            'status' => FinanceEntryStatus::Planned,
            'scope' => FinanceEntryScope::Band,
            'amount' => null,
            'amountMin' => 40000,
            'amountMax' => 60000,
            'date' => new \DateTimeImmutable('2024-09-01'),
        ])->create();

        FinanceEntryFactory::new([
            'category' => $category,
            'label' => 'Recording exact',
            'type' => FinanceEntryType::Expense,
            'status' => FinanceEntryStatus::Paid,
            'scope' => FinanceEntryScope::Band,
            'amount' => 30000,
            'date' => new \DateTimeImmutable('2024-02-15'),
        ])->create();

        $this->client->loginUser($user);
        $this->client->request(
            'GET',
            '/api/band_spaces/' . $bandSpace->id . '/finance/summary',
            [],
            [],
            ['HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/FinanceSummary',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/finance/summary',
            '@type' => 'FinanceSummary',
            'band_space_id' => $bandSpace->id,
            'current_membership_id' => $membership->id,
            'total_income' => 0,
            'total_expense' => 30000,
            'total_income_all' => 0,
            'total_expense_all' => 80000,
            'total_planned' => 50000,
            'total_committed' => 0,
            'total_paid' => 30000,
            'total_personal' => 0,
            'total_personal_income' => 0,
            'total_personal_expense' => 0,
            'has_estimates' => true,
            'min_date' => '2024-02-15T00:00:00+00:00',
            'max_date' => '2024-09-01T00:00:00+00:00',
            'by_category' => [
                [
                    'id' => $category->id,
                    'name' => 'Studio',
                    'paid' => 30000,
                    'committed' => 0,
                    'planned' => 50000,
                ],
            ],
            'member_contributions' => [],
            'upcoming_entries' => [],
        ]);
    }

    public function test_get_summary_not_member(): void
    {
        $owner = UserFactory::new()->asBaseUser()->create();
        $otherUser = UserFactory::new()->create(['username' => 'other_user', 'email' => 'other@test.com']);
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $owner])->create();

        $this->client->loginUser($otherUser);
        $this->client->request(
            'GET',
            '/api/band_spaces/' . $bandSpace->id . '/finance/summary',
            [],
            [],
            ['HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function test_get_summary_inactive_member(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new([
            'bandSpace' => $bandSpace,
            'user' => $user,
            'status' => MembershipStatus::Left,
        ])->create();

        $this->client->loginUser($user);
        $this->client->request(
            'GET',
            '/api/band_spaces/' . $bandSpace->id . '/finance/summary',
            [],
            [],
            ['HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    /**
     * A fourchette with one bound missing can no longer be written through the API, but rows created
     * before that rule exist. They used to disappear from every total, because ROUND((min + max) / 2)
     * is NULL as soon as one side is and the COALESCE fell straight through to 0, and they raised no
     * estimate warning either since the flag only looked at the minimum. Both now hold.
     */
    public function test_get_summary_counts_a_half_filled_estimate_by_the_bound_it_has(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        $membership = BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $category = FinanceCategoryFactory::new([
            'bandSpace' => $bandSpace,
            'name' => 'Studio',
            'position' => 0,
        ])->create();

        FinanceEntryFactory::new([
            'category' => $category,
            'label' => 'Mastering (borne haute inconnue)',
            'type' => FinanceEntryType::Expense,
            'status' => FinanceEntryStatus::Planned,
            'scope' => FinanceEntryScope::Band,
            'amount' => null,
            'amountMin' => 40000,
            'amountMax' => null,
            'date' => new \DateTimeImmutable('2024-09-01'),
        ])->create();

        FinanceEntryFactory::new([
            'category' => $category,
            'label' => 'Pressage (borne basse inconnue)',
            'type' => FinanceEntryType::Expense,
            'status' => FinanceEntryStatus::Planned,
            'scope' => FinanceEntryScope::Band,
            'amount' => null,
            'amountMin' => null,
            'amountMax' => 25000,
            'date' => new \DateTimeImmutable('2024-09-02'),
        ])->create();

        $this->client->loginUser($user);
        $this->client->request(
            'GET',
            '/api/band_spaces/' . $bandSpace->id . '/finance/summary',
            [],
            [],
            ['HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/FinanceSummary',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/finance/summary',
            '@type' => 'FinanceSummary',
            'band_space_id' => $bandSpace->id,
            'current_membership_id' => $membership->id,
            'total_income' => 0,
            'total_expense' => 0,
            'total_income_all' => 0,
            'total_expense_all' => 65000,
            'total_planned' => 65000,
            'total_committed' => 0,
            'total_paid' => 0,
            'total_personal' => 0,
            'total_personal_income' => 0,
            'total_personal_expense' => 0,
            'has_estimates' => true,
            'min_date' => '2024-09-01T00:00:00+00:00',
            'max_date' => '2024-09-02T00:00:00+00:00',
            'by_category' => [
                [
                    'id' => $category->id,
                    'name' => 'Studio',
                    'paid' => 0,
                    'committed' => 0,
                    'planned' => 65000,
                ],
            ],
            'member_contributions' => [],
            'upcoming_entries' => [],
        ]);
    }
}
