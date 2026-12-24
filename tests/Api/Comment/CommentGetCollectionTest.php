<?php declare(strict_types=1);

namespace App\Tests\Api\Comment;

use App\Repository\Comment\CommentRepository;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\Comment\CommentFactory;
use App\Tests\Factory\Comment\CommentThreadFactory;
use App\Tests\Factory\Metric\VoteCacheFactory;
use App\Tests\Factory\Metric\VoteFactory;
use App\Tests\Factory\User\UserFactory;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class CommentGetCollectionTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_get_comments_user_vote_null_when_not_voted(): void
    {
        $thread = CommentThreadFactory::new()->create();
        $user = UserFactory::new()->asBaseUser()->create();
        $author = UserFactory::new()->create(['username' => 'author', 'email' => 'author@test.com']);
        $comment = CommentFactory::new(['thread' => $thread, 'author' => $author, 'content' => 'Salut'])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'GET',
            '/api/comments?thread=' . $thread->id,
            [],
            ['HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseIsSuccessful();
        $refreshed = self::getContainer()->get(CommentRepository::class)->find($comment->id);
        $this->assertJsonEquals($this->expectedCollection($thread, $comment, $author, $refreshed, 0, 0, null));
    }

    public function test_get_comments_user_vote_populated_when_user_has_voted(): void
    {
        $thread = CommentThreadFactory::new()->create();
        $user = UserFactory::new()->asBaseUser()->create();
        $author = UserFactory::new()->create(['username' => 'author', 'email' => 'author@test.com']);
        $voteCache = VoteCacheFactory::new(['upvoteCount' => 1, 'downvoteCount' => 0])->create();
        $comment = CommentFactory::new([
            'thread' => $thread,
            'author' => $author,
            'content' => 'Salut',
        ])->create();
        $comment->voteCache = $voteCache;
        \Zenstruck\Foundry\Persistence\save($comment);

        VoteFactory::new([
            'voteCache' => $voteCache,
            'user' => $user,
            'value' => 1,
            'identifier' => 'test-identifier',
            'entityType' => 'app_comment',
            'entityId' => (string) $comment->id,
        ])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'GET',
            '/api/comments?thread=' . $thread->id,
            [],
            ['HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseIsSuccessful();
        $refreshed = self::getContainer()->get(CommentRepository::class)->find($comment->id);
        $this->assertJsonEquals($this->expectedCollection($thread, $comment, $author, $refreshed, 1, 0, 1));
    }

    public function test_get_comments_returns_root_and_reply_with_parent_id(): void
    {
        $thread = CommentThreadFactory::new()->create();
        $author = UserFactory::new()->create(['username' => 'author', 'email' => 'author@test.com']);
        $replier = UserFactory::new()->asBaseUser()->create(['username' => 'replier', 'email' => 'replier@test.com']);
        $root = CommentFactory::new(['thread' => $thread, 'author' => $author, 'content' => 'Question'])->create();
        $reply = CommentFactory::new(['thread' => $thread, 'author' => $replier, 'content' => 'Réponse', 'parent' => $root])->create();

        $this->client->jsonRequest(
            'GET',
            '/api/comments?thread=' . $thread->id,
            [],
            ['HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseIsSuccessful();
        $commentRepo = self::getContainer()->get(CommentRepository::class);
        $rootRefreshed = $commentRepo->find($root->id);
        $replyRefreshed = $commentRepo->find($reply->id);

        $this->assertJsonEquals([
            '@context' => '/api/contexts/Comment',
            '@id' => '/api/comments',
            '@type' => 'Collection',
            'totalItems' => 2,
            'member' => [
                [
                    '@id' => '/api/comments/' . $root->id,
                    '@type' => 'Comment',
                    'id' => $root->id,
                    'thread_id' => $thread->id,
                    'author' => [
                        'id' => $author->id,
                        'username' => 'author',
                        'display_name' => 'author',
                        'profile_picture_url' => null,
                        'deletion_datetime' => null,
                    ],
                    'content' => 'Question',
                    'creation_datetime' => $rootRefreshed->creationDatetime->format(\DateTimeInterface::ATOM),
                    'upvotes' => 0,
                    'downvotes' => 0,
                    'user_vote' => null,
                    'parent_id' => null,
                ],
                [
                    '@id' => '/api/comments/' . $reply->id,
                    '@type' => 'Comment',
                    'id' => $reply->id,
                    'thread_id' => $thread->id,
                    'author' => [
                        'id' => $replier->id,
                        'username' => 'replier',
                        'display_name' => 'replier',
                        'profile_picture_url' => null,
                        'deletion_datetime' => null,
                    ],
                    'content' => 'Réponse',
                    'creation_datetime' => $replyRefreshed->creationDatetime->format(\DateTimeInterface::ATOM),
                    'upvotes' => 0,
                    'downvotes' => 0,
                    'user_vote' => null,
                    'parent_id' => $root->id,
                ],
            ],
            'view' => [
                '@id' => '/api/comments?thread=' . $thread->id,
                '@type' => 'PartialCollectionView',
            ],
        ]);
    }

    /** A comment is plain text: what was typed is what is read (#1580). */
    public function test_a_comment_shows_every_character_that_was_typed(): void
    {
        $thread = CommentThreadFactory::new()->create();
        $author = UserFactory::new()->create(['username' => 'author', 'email' => 'author@test.com']);
        $comment = CommentFactory::new([
            'thread' => $thread,
            'author' => $author,
            'content' => "Contacte Jean <jean@example.com> si 2 < 3,\nécris \"&lt;\" et <b>c'est bon</b>",
        ])->create();

        $this->client->jsonRequest('GET', '/api/comments?thread=' . $thread->id, [], ['HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();
        $refreshed = self::getContainer()->get(CommentRepository::class)->find($comment->id);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Comment',
            '@id' => '/api/comments',
            '@type' => 'Collection',
            'totalItems' => 1,
            'member' => [
                [
                    '@id' => '/api/comments/' . $comment->id,
                    '@type' => 'Comment',
                    'id' => $comment->id,
                    'thread_id' => $thread->id,
                    'author' => [
                        'id' => $author->id,
                        'username' => 'author',
                        'display_name' => 'author',
                        'profile_picture_url' => null,
                        'deletion_datetime' => null,
                    ],
                    'content' => "Contacte Jean &lt;jean@example.com&gt; si 2 &lt; 3,<br />\nécris &quot;&amp;lt;&quot; et &lt;b&gt;c&#039;est bon&lt;/b&gt;",
                    'creation_datetime' => $refreshed->creationDatetime->format(\DateTimeInterface::ATOM),
                    'upvotes' => 0,
                    'downvotes' => 0,
                    'user_vote' => null,
                    'parent_id' => null,
                ],
            ],
            'view' => [
                '@id' => '/api/comments?thread=' . $thread->id,
                '@type' => 'PartialCollectionView',
            ],
        ]);
    }

    /** One author per naming case, each named without a query of their own (#1118). */
    public function test_authors_are_named_by_their_public_profile_name_next_to_their_username(): void
    {
        $thread = CommentThreadFactory::new()->create();
        $named = UserFactory::new()->create(['username' => 'androidtest_123', 'email' => 'androidtest@test.com']);
        $named->profile->displayName = 'Alexandre Martin';
        $private = UserFactory::new()->create(['username' => 'crydetest', 'email' => 'crydetest@test.com']);
        $private->profile->displayName = 'Samuel Dupont';
        $private->profile->isPublic = false;
        $departed = UserFactory::new()->create([
            'username' => 'deleted_c7c9f2e1',
            'email' => 'deleted_c7c9f2e1@email.com',
            'deletionDatetime' => new \DateTimeImmutable('2024-06-01 09:00:00'),
        ]);
        self::getContainer()->get('doctrine')->getManager()->flush();
        $comments = [];
        foreach ([$named, $private, $departed] as $index => $author) {
            $comments[] = CommentFactory::new(['thread' => $thread, 'author' => $author, 'content' => 'Commentaire ' . $index])->create();
        }

        $this->client->enableProfiler();
        self::getContainer()->get('doctrine')->getManager()->clear();
        self::getContainer()->get('doctrine.debug_data_holder')->reset();
        $this->client->jsonRequest('GET', '/api/comments?thread=' . $thread->id, [], ['HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();
        $this->assertNoQueryReadsTable('user_profile', 'An author profile must come with the thread, never in a query of its own');
        $refreshed = array_map(
            fn (object $comment): object => self::getContainer()->get(CommentRepository::class)->find($comment->id),
            $comments,
        );
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Comment',
            '@id' => '/api/comments',
            '@type' => 'Collection',
            'totalItems' => 3,
            'member' => [
                $this->expectedComment($thread, $refreshed[0], $named, 'Alexandre Martin', null),
                // A private profile keeps its name to itself.
                $this->expectedComment($thread, $refreshed[1], $private, 'crydetest', null),
                $this->expectedComment($thread, $refreshed[2], $departed, 'Utilisateur supprimé', '2024-06-01T09:00:00+00:00'),
            ],
            'view' => [
                '@id' => '/api/comments?thread=' . $thread->id,
                '@type' => 'PartialCollectionView',
            ],
        ]);
    }

    public function test_a_closed_account_is_named_in_the_reader_locale(): void
    {
        $thread = CommentThreadFactory::new()->create();
        $departed = UserFactory::new()->create([
            'username' => 'deleted_c7c9f2e1',
            'email' => 'deleted_c7c9f2e1@email.com',
            'deletionDatetime' => new \DateTimeImmutable('2024-06-01 09:00:00'),
        ]);
        $comment = CommentFactory::new(['thread' => $thread, 'author' => $departed, 'content' => 'Commentaire 0'])->create();

        $this->client->jsonRequest('GET', '/api/comments?thread=' . $thread->id, [], ['HTTP_ACCEPT' => 'application/ld+json', 'HTTP_X_LOCALE' => 'en']);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Comment',
            '@id' => '/api/comments',
            '@type' => 'Collection',
            'totalItems' => 1,
            'member' => [
                $this->expectedComment($thread, self::getContainer()->get(CommentRepository::class)->find($comment->id), $departed, 'Deleted user', '2024-06-01T09:00:00+00:00'),
            ],
            'view' => [
                '@id' => '/api/comments?thread=' . $thread->id,
                '@type' => 'PartialCollectionView',
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function expectedComment(object $thread, object $comment, object $author, string $displayName, ?string $deletionDatetime): array
    {
        return [
            '@id' => '/api/comments/' . $comment->id,
            '@type' => 'Comment',
            'id' => $comment->id,
            'thread_id' => $thread->id,
            'author' => [
                'id' => $author->id,
                'username' => $author->username,
                'display_name' => $displayName,
                'profile_picture_url' => null,
                'deletion_datetime' => $deletionDatetime,
            ],
            'content' => $comment->content,
            'creation_datetime' => $comment->creationDatetime->format(\DateTimeInterface::ATOM),
            'upvotes' => 0,
            'downvotes' => 0,
            'user_vote' => null,
            'parent_id' => null,
        ];
    }

    public function test_get_comments_user_vote_null_for_anonymous(): void
    {
        $thread = CommentThreadFactory::new()->create();
        $author = UserFactory::new()->create(['username' => 'author', 'email' => 'author@test.com']);
        $comment = CommentFactory::new(['thread' => $thread, 'author' => $author, 'content' => 'Salut'])->create();

        $this->client->jsonRequest(
            'GET',
            '/api/comments?thread=' . $thread->id,
            [],
            ['HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseIsSuccessful();
        $refreshed = self::getContainer()->get(CommentRepository::class)->find($comment->id);
        $this->assertJsonEquals($this->expectedCollection($thread, $comment, $author, $refreshed, 0, 0, null));
    }

    private function expectedCollection(
        object $thread,
        object $comment,
        object $author,
        object $refreshed,
        int $upvotes,
        int $downvotes,
        ?int $userVote,
    ): array {
        return [
            '@context' => '/api/contexts/Comment',
            '@id' => '/api/comments',
            '@type' => 'Collection',
            'totalItems' => 1,
            'member' => [
                [
                    '@id' => '/api/comments/' . $comment->id,
                    '@type' => 'Comment',
                    'id' => $comment->id,
                    'thread_id' => $thread->id,
                    'author' => [
                        'id' => $author->id,
                        'username' => 'author',
                        'display_name' => 'author',
                        'profile_picture_url' => null,
                        'deletion_datetime' => null,
                    ],
                    'content' => 'Salut',
                    'creation_datetime' => $refreshed->creationDatetime->format(\DateTimeInterface::ATOM),
                    'upvotes' => $upvotes,
                    'downvotes' => $downvotes,
                    'user_vote' => $userVote,
                    'parent_id' => null,
                ],
            ],
            'view' => [
                '@id' => '/api/comments?thread=' . $thread->id,
                '@type' => 'PartialCollectionView',
            ],
        ];
    }
}
