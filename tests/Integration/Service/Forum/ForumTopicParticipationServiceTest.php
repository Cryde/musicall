<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\Forum;

use App\Entity\Forum\ForumTopic;
use App\Entity\User;
use App\Repository\Forum\ForumTopicParticipationRepository;
use App\Service\Builder\Forum\ForumTopicParticipationBuilder;
use App\Service\Forum\ForumTopicParticipationService;
use App\Tests\Factory\Forum\ForumPostFactory;
use App\Tests\Factory\Forum\ForumTopicFactory;
use App\Tests\Factory\Forum\ForumTopicParticipationFactory;
use App\Tests\Factory\User\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\save;

#[ResetDatabase]
class ForumTopicParticipationServiceTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private const string NOW = '2026-06-15 10:00:00';

    #[DataProvider('lastPosts')]
    public function test_a_visit_reads_the_posts_up_to_its_own_second(string $lastPostDatetime, bool $expectedIsRead): void
    {
        self::mockTime(self::NOW);
        $member = UserFactory::new()->asBaseUser()->create();
        $topic = $this->topicWithLastPost($lastPostDatetime);
        ForumTopicParticipationFactory::new()->create([
            'user' => $member,
            'topic' => $topic,
            'readDatetime' => new \DateTimeImmutable('2026-06-01 10:00:00'),
        ]);

        self::getContainer()->get(ForumTopicParticipationService::class)->markRead($member, $topic);

        $this->assertStoredReading($member, $topic, $expectedIsRead);
    }

    #[DataProvider('lastPosts')]
    public function test_a_member_who_posts_has_read_the_posts_up_to_that_second(string $lastPostDatetime, bool $expectedIsRead): void
    {
        self::mockTime(self::NOW);
        $member = UserFactory::new()->asBaseUser()->create();
        $topic = $this->topicWithLastPost($lastPostDatetime);

        self::getContainer()->get(ForumTopicParticipationService::class)->recordPost($member, $topic);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $this->assertStoredReading($member, $topic, $expectedIsRead);
    }

    /** @return iterable<string, array{string, bool}> */
    public static function lastPosts(): iterable
    {
        yield 'a second before' => ['2026-06-15 09:59:59', true];
        yield 'the same second' => ['2026-06-15 10:00:00', true];
        yield 'a second after' => ['2026-06-15 10:00:01', false];
    }

    private function topicWithLastPost(string $lastPostDatetime): ForumTopic
    {
        $topic = ForumTopicFactory::new()->create();
        $topic->lastPost = ForumPostFactory::new()->create([
            'topic' => $topic,
            'creator' => $topic->author,
            'creationDatetime' => new \DateTimeImmutable($lastPostDatetime),
        ]);

        return save($topic);
    }

    private function assertStoredReading(User $member, ForumTopic $topic, bool $expectedIsRead): void
    {
        // What a later request reads back, in whole seconds.
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $participation = self::getContainer()->get(ForumTopicParticipationRepository::class)->findOneBy(['user' => $member->id, 'topic' => $topic->id]);

        self::assertNotNull($participation);
        self::assertSame(self::NOW, $participation->readDatetime?->format('Y-m-d H:i:s'));
        self::assertSame($expectedIsRead, self::getContainer()->get(ForumTopicParticipationBuilder::class)->buildFromEntity($participation)->isRead);
    }
}
