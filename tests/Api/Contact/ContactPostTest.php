<?php

namespace App\Tests\Api\Contact;

use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mime\Email;

class ContactPostTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_not_logged(): void
    {
        $this->client->jsonRequest('POST', '/api/contact', [
            'name'    => 'Name test',
            'email'   => 'test@email.com',
            'message' => 'this is the message',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Contact',
            '@id' => '/api/contacts',
            '@type' => 'Contact',
            'name'    => 'Name test',
            'email'   => 'test@email.com',
            'message' => 'this is the message',
        ]);

        $this->assertEmailCount(1);
        $email = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $email);
        $this->assertSame('[ADMIN] Contact reçu depuis MusicAll', $email->getSubject());
        $this->assertSame(<<<'TEXT'
            De Name test

            Contact reçu depuis MusicAll

            Nom : Name test
            Email : test@email.com
            Message :
            this is the message

            L'équipe MusicAll
            TEXT, $email->getTextBody());
    }

    public function test_with_errors(): void
    {
        $this->client->jsonRequest('POST', '/api/contact', [
            'name'    => 'na',
            'email'   => 'test_not_email_address',
            'message' => 'small',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@id' => '/api/validation_errors/0=bd79c0ab-ddba-46cc-a703-a7a4b08de310;1=9ff3fdc4-b214-49db-8718-39c315e33d45',
            '@type' => 'ConstraintViolation',
            'status'            => 422,
            'violations'        => [
                [
                    'propertyPath' => 'email',
                    'message'      => 'L\'email est invalide',
                    'code'         => 'bd79c0ab-ddba-46cc-a703-a7a4b08de310',
                ],
                [
                    'propertyPath' => 'message',
                    'message'      => 'Ton message doit être de minimum 10 caractères.',
                    'code'         => '9ff3fdc4-b214-49db-8718-39c315e33d45',
                ],
            ],
            'detail'            => 'email: L\'email est invalide
message: Ton message doit être de minimum 10 caractères.',
            'type'              => '/validation_errors/0=bd79c0ab-ddba-46cc-a703-a7a4b08de310;1=9ff3fdc4-b214-49db-8718-39c315e33d45',
            'title'             => 'An error occurred',
            '@context' => '/api/contexts/ConstraintViolation',
            'description' => 'email: L\'email est invalide
message: Ton message doit être de minimum 10 caractères.',
        ]);

        $this->assertEmailCount(0);
    }

    /** Anyone can post here, and the whole message is queued, then rendered by the worker. */
    public function test_an_over_long_message_is_refused(): void
    {
        $this->client->jsonRequest('POST', '/api/contact', [
            'name'    => 'Name test',
            'email'   => 'test@email.com',
            'message' => str_repeat('a', 20_001),
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/d94b19cc-114f-4f44-9cc4-4138e80a87b9',
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'message',
                    'message' => 'Ton message ne peut pas dépasser 20000 caractères.',
                    'code' => 'd94b19cc-114f-4f44-9cc4-4138e80a87b9',
                ],
            ],
            'detail' => 'message: Ton message ne peut pas dépasser 20000 caractères.',
            'description' => 'message: Ton message ne peut pas dépasser 20000 caractères.',
            'type' => '/validation_errors/d94b19cc-114f-4f44-9cc4-4138e80a87b9',
            'title' => 'An error occurred',
        ]);

        $this->assertEmailCount(0);
    }

    /** The name and the email are queued and rendered with the message. */
    public function test_an_over_long_name_and_email_are_refused(): void
    {
        $this->client->jsonRequest('POST', '/api/contact', [
            'name'    => str_repeat('a', 256),
            'email'   => str_repeat('a', 246) . '@email.com',
            'message' => 'this is the message',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/0=d94b19cc-114f-4f44-9cc4-4138e80a87b9;1=d94b19cc-114f-4f44-9cc4-4138e80a87b9',
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'name',
                    'message' => 'Ton nom ne peut pas dépasser 255 caractères.',
                    'code' => 'd94b19cc-114f-4f44-9cc4-4138e80a87b9',
                ],
                [
                    'propertyPath' => 'email',
                    'message' => 'Ton email ne peut pas dépasser 255 caractères.',
                    'code' => 'd94b19cc-114f-4f44-9cc4-4138e80a87b9',
                ],
            ],
            'detail' => "name: Ton nom ne peut pas dépasser 255 caractères.\nemail: Ton email ne peut pas dépasser 255 caractères.",
            'description' => "name: Ton nom ne peut pas dépasser 255 caractères.\nemail: Ton email ne peut pas dépasser 255 caractères.",
            'type' => '/validation_errors/0=d94b19cc-114f-4f44-9cc4-4138e80a87b9;1=d94b19cc-114f-4f44-9cc4-4138e80a87b9',
            'title' => 'An error occurred',
        ]);

        $this->assertEmailCount(0);
    }
}
