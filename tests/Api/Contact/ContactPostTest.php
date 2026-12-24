<?php

namespace App\Tests\Api\Contact;

use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\RemoteTemplateEmail;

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
        $this->assertInstanceOf(RemoteTemplateEmail::class, $email);
        $this->assertSame('3', $email->getRemoteTemplate()?->getReference());
        $this->assertSame([
            'name' => 'Name test',
            'email' => 'test@email.com',
            'message' => 'this is the message',
        ], $email->getRemoteTemplate()?->getVariables());
    }

    /** The template prints the message as HTML, so every character reaches the team escaped (#1580). */
    public function test_the_email_shows_every_character_that_was_typed(): void
    {
        $this->client->jsonRequest('POST', '/api/contact', [
            'name'    => 'Name test',
            'email'   => 'test@email.com',
            'message' => "Contactez Jean <jean@example.com> si 2 < 3,\nécrivez \"&lt;\" et c'est bon",
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Contact',
            '@id' => '/api/contacts',
            '@type' => 'Contact',
            'name'    => 'Name test',
            'email'   => 'test@email.com',
            'message' => "Contactez Jean <jean@example.com> si 2 < 3,\nécrivez \"&lt;\" et c'est bon",
        ]);

        $this->assertEmailCount(1);
        $email = $this->getMailerMessage();
        $this->assertInstanceOf(RemoteTemplateEmail::class, $email);
        $this->assertSame([
            'name' => 'Name test',
            'email' => 'test@email.com',
            'message' => "Contactez Jean &lt;jean@example.com&gt; si 2 &lt; 3,<br />\nécrivez &quot;&amp;lt;&quot; et c&#039;est bon",
        ], $email->getRemoteTemplate()?->getVariables());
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
}