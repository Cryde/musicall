<?php

namespace App\Tests\Api\Message;

use App\Repository\Message\MessageRepository;
use App\Repository\Message\MessageThreadMetaRepository;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\Message\MessageParticipantFactory;
use App\Tests\Factory\Message\MessageThreadFactory;
use App\Tests\Factory\Message\MessageThreadMetaFactory;
use App\Tests\Factory\User\UserFactory;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class MessageUserPostTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_not_logged(): void
    {
        $user1 = UserFactory::new()->asBaseUser()->create();
        $this->client->jsonRequest('POST', '/api/messages/user', [
            'recipient' => '/api/users/' . $user1->id,
            'content'   => 'content',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function test_post_message(): void
    {
        $messageRepository = static::getContainer()->get(MessageRepository::class);
        $messageThreadMetaRepository = static::getContainer()->get(MessageThreadMetaRepository::class);
        $user1 = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_1', 'email' => 'base_user1@email.com']);
        $user2 = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_2', 'email' => 'base_user2@email.com']);

        $this->assertCount(0, $messageThreadMetaRepository->findBy(['user' => $user1]));
        $this->assertCount(0, $messageThreadMetaRepository->findBy(['user' => $user2]));
        $this->client->loginUser($user1);
        $this->client->jsonRequest('POST', '/api/messages/user', [
            'recipient' => '/api/users/' . $user2->id,
            'content' => 'new content from user1',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);
        $resultUser1 = $messageThreadMetaRepository->findBy(['user' => $user1]);
        $resultUser2 = $messageThreadMetaRepository->findBy(['user' => $user2]);
        // check we have message meta thread items for both user
        $this->assertCount(1, $resultUser1);
        $this->assertCount(1, $resultUser2);
        $this->assertSame($resultUser1[0]->thread, $resultUser2[0]->thread); // the thread must be the same
        // get the messages from this thread
        $messages = $messageRepository->findBy(['thread' => $resultUser1[0]->thread]);
        $this->assertCount(1, $messages);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Message',
            '@id' => '/api/messages/' . $messages[0]->id,
            '@type' => 'Message',
            'id'                => $messages[0]->id,
            'creation_datetime' => $messages[0]->creationDatetime->format('c'),
            'author'            => [
                '@id' => '/api/users/' . $user1->id,
                '@type' => 'User',
                'id'       => $user1->id,
                'username' => 'base_user_1',
                'display_name' => 'base_user_1',
            ],
            'thread'            => [
                '@id' => '/api/message_threads/' . $resultUser1[0]->thread->id,
                '@type' => 'MessageThread',
                'id' => $resultUser1[0]->thread->id,
            ],
            'content'           => 'new content from user1',
            'content_preview'   => 'new content from user1',
            'is_deleted' => false,
            'reactions' => [],
            'editable_content' => 'new content from user1',
        ]);
    }

    public function test_post_message_but_a_thread_exist(): void
    {
        $messageRepository = static::getContainer()->get(MessageRepository::class);
        $messageThreadMetaRepository = static::getContainer()->get(MessageThreadMetaRepository::class);
        $user1 = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_1', 'email' => 'base_user1@email.com']);
        $user2 = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_2', 'email' => 'base_user2@email.com']);

        $thread = MessageThreadFactory::new()->create();
        MessageParticipantFactory::new(['thread' => $thread, 'participant' => $user1])->create();
        MessageParticipantFactory::new(['thread' => $thread, 'participant' => $user2])->create();
        MessageThreadMetaFactory::new(['user' => $user1, 'thread' => $thread])->create();
        MessageThreadMetaFactory::new(['user' => $user2, 'thread' => $thread])->create();

        // we already have meta thread per user
        $this->assertCount(1, $messageThreadMetaRepository->findBy(['user' => $user1]));
        $this->assertCount(1, $messageThreadMetaRepository->findBy(['user' => $user2]));
        $this->client->loginUser($user1);
        $this->client->jsonRequest('POST', '/api/messages/user', [
            'recipient' => '/api/users/' . $user2->id,
            'content' => 'new content from user1',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);
        $resultUser1 = $messageThreadMetaRepository->findBy(['user' => $user1]);
        $resultUser2 = $messageThreadMetaRepository->findBy(['user' => $user2]);
        // check we still have only 1 message meta thread per user
        $this->assertCount(1, $resultUser1);
        $this->assertCount(1, $resultUser2);
        $this->assertSame($thread, $resultUser1[0]->thread);
        $this->assertSame($thread, $resultUser2[0]->thread);
        // get the messages from this thread
        $messages = $messageRepository->findBy(['thread' => $resultUser1[0]->thread]);
        $this->assertCount(1, $messages);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Message',
            '@id' => '/api/messages/' . $messages[0]->id,
            '@type' => 'Message',
            'id'                => $messages[0]->id,
            'creation_datetime' => $messages[0]->creationDatetime->format('c'),
            'author'            => [
                'id'       => $user1->id,
                'username' => 'base_user_1',
                'display_name' => 'base_user_1',
                '@id' => '/api/users/' . $user1->id,
                '@type' => 'User',
            ],
            'thread'            => [
                '@id' => '/api/message_threads/' . $resultUser1[0]->thread->id,
                '@type' => 'MessageThread',
                'id' => $resultUser1[0]->thread->id
            ],
            'content'           => 'new content from user1',
            'content_preview'   => 'new content from user1',
            'is_deleted' => false,
            'reactions' => [],
            'editable_content' => 'new content from user1',
        ]);
    }

    public function test_with_invalid_values(): void
    {
        $user1 = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_1', 'email' => 'base_user1@email.com']);
        $user2 = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_2', 'email' => 'base_user2@email.com']);

        $this->client->loginUser($user1);
        $this->client->jsonRequest('POST', '/api/messages/user', [
            'recipient' => '/api/users/' . $user2->id,
            'content' => '',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@id' => '/api/validation_errors/c1051bb4-d103-4f74-8988-acbcafc7fdc3',
            '@type' => 'ConstraintViolation',
            'title'       => 'An error occurred',
            'description' => 'content: Cette valeur ne doit pas être vide.',
            'violations'        => [
                [
                    'propertyPath' => 'content',
                    'message'      => 'Cette valeur ne doit pas être vide.',
                    'code'         => 'c1051bb4-d103-4f74-8988-acbcafc7fdc3',
                ],
            ],
            'status'            => 422,
            'detail'            => 'content: Cette valeur ne doit pas être vide.',
            'type'              => '/validation_errors/c1051bb4-d103-4f74-8988-acbcafc7fdc3',
            '@context' => '/api/contexts/ConstraintViolation',
        ]);
    }

    public function test_post_message_without_a_recipient(): void
    {
        $this->client->loginUser(UserFactory::new()->asBaseUser()->create());
        $this->client->jsonRequest('POST', '/api/messages/user', [
            'content' => 'Bonjour',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/c1051bb4-d103-4f74-8988-acbcafc7fdc3',
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'recipient',
                    'message' => 'Cette valeur ne doit pas être vide.',
                    'code' => 'c1051bb4-d103-4f74-8988-acbcafc7fdc3',
                ],
            ],
            'detail' => 'recipient: Cette valeur ne doit pas être vide.',
            'description' => 'recipient: Cette valeur ne doit pas être vide.',
            'type' => '/validation_errors/c1051bb4-d103-4f74-8988-acbcafc7fdc3',
            'title' => 'An error occurred',
        ]);
    }

    public function test_cannot_message_deleted_user(): void
    {
        $user1 = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_1', 'email' => 'base_user1@email.com']);
        $user2 = UserFactory::new()->asBaseUser()->create([
            'username' => 'deleted_user',
            'email' => 'deleted@email.com',
            'deletionDatetime' => new \DateTimeImmutable(),
        ]);

        $this->client->loginUser($user1);
        $this->client->jsonRequest('POST', '/api/messages/user', [
            'recipient' => '/api/users/' . $user2->id,
            'content' => 'Hello deleted user',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/music_all_f7a2c4d6-3b8e-4f1a-9d5c-6e0b7a8c2d14',
            '@type' => 'ConstraintViolation',
            'title' => 'An error occurred',
            'description' => 'Tu ne peux pas envoyer un message à un utilisateur supprimé.',
            'violations' => [
                [
                    'propertyPath' => '',
                    'message' => 'Tu ne peux pas envoyer un message à un utilisateur supprimé.',
                    'code' => 'music_all_f7a2c4d6-3b8e-4f1a-9d5c-6e0b7a8c2d14',
                ],
            ],
            'status' => 422,
            'detail' => 'Tu ne peux pas envoyer un message à un utilisateur supprimé.',
            'type' => '/validation_errors/music_all_f7a2c4d6-3b8e-4f1a-9d5c-6e0b7a8c2d14',
        ]);
    }

    public function test_cannot_message_self(): void
    {
        $user1 = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_1', 'email' => 'base_user1@email.com']);

        $this->client->loginUser($user1);
        $this->client->jsonRequest('POST', '/api/messages/user', [
            'recipient' => '/api/users/' . $user1->id,
            'content' => 'Hello myself',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/music_all_b8c3e2f1-5a4d-4e6b-9c7f-1a2b3c4d5e6f',
            '@type' => 'ConstraintViolation',
            'title' => 'An error occurred',
            'description' => 'Tu ne peux pas t\'envoyer un message à toi-même.',
            'violations' => [
                [
                    'propertyPath' => '',
                    'message' => 'Tu ne peux pas t\'envoyer un message à toi-même.',
                    'code' => 'music_all_b8c3e2f1-5a4d-4e6b-9c7f-1a2b3c4d5e6f',
                ],
            ],
            'status' => 422,
            'detail' => 'Tu ne peux pas t\'envoyer un message à toi-même.',
            'type' => '/validation_errors/music_all_b8c3e2f1-5a4d-4e6b-9c7f-1a2b3c4d5e6f',
        ]);
    }
}
