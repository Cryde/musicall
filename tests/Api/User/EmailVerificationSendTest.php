<?php

declare(strict_types=1);

namespace App\Tests\Api\User;

use App\Repository\User\EmailVerificationCodeRepository;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\User\EmailVerificationCodeFactory;
use App\Tests\Factory\User\UserFactory;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mime\Email;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class EmailVerificationSendTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;
    use ClockSensitiveTrait;

    public function test_send_code(): void
    {
        UserFactory::new()->asBaseUser()->create([
            'confirmationDatetime' => null,
            'email' => 'user@email.com',
        ]);

        $this->client->jsonRequest('POST', '/api/email/verify/send', [
            'email' => 'user@email.com',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        // a verification code was created
        $verificationCodeRepository = static::getContainer()->get(EmailVerificationCodeRepository::class);
        $this->assertCount(1, $verificationCodeRepository->findAll());

        // OTP email was sent
        $this->assertEmailCount(1);
        $email = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $email);
        $this->assertMatchesRegularExpression('/^\d{6} : ton code de confirmation MusicAll 🎵$/', (string) $email->getSubject());
        $this->assertEmailAddressContains($email, 'To', 'user@email.com');
    }

    public function test_send_code_invalidates_previous_codes(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $user = UserFactory::new()->asBaseUser()->create([
            'confirmationDatetime' => null,
            'email' => 'user@email.com',
        ]);

        // create an old code, a second past the one minute cooldown
        $oldCode = EmailVerificationCodeFactory::createOne([
            'user' => $user,
            'hashedCode' => 'old_hash',
            'creationDatetime' => new DateTimeImmutable('2026-06-15 09:58:59'),
        ]);

        $this->client->jsonRequest('POST', '/api/email/verify/send', [
            'email' => 'user@email.com',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        // old code invalidated, new code created
        $verificationCodeRepository = static::getContainer()->get(EmailVerificationCodeRepository::class);
        $allCodes = $verificationCodeRepository->findAll();
        $this->assertCount(2, $allCodes);

        // only the new code is unused
        $unusedCode = $verificationCodeRepository->findLatestUnusedForUser($user);
        $this->assertNotNull($unusedCode);
        $this->assertSame(0, $unusedCode->attempts);
        $this->assertEquals(new DateTimeImmutable('2026-06-15 10:00:00'), $unusedCode->creationDatetime);
        $this->assertEquals(new DateTimeImmutable('2026-06-15 10:15:00'), $unusedCode->expirationDatetime);
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $this->assertEquals(new DateTimeImmutable('2026-06-15 10:00:00'), $verificationCodeRepository->find($oldCode->id)?->usedDatetime);
    }

    /** @return iterable<string, array{string}> */
    public static function codesStillInTheirCooldown(): iterable
    {
        yield 'a second before its end' => ['2026-06-15 09:59:01'];
        yield 'at the second it ends' => ['2026-06-15 09:59:00'];
    }

    #[DataProvider('codesStillInTheirCooldown')]
    public function test_send_code_cooldown_not_expired(string $codeCreation): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $user = UserFactory::new()->asBaseUser()->create([
            'confirmationDatetime' => null,
            'email' => 'user@email.com',
        ]);

        // create a recent code (cooldown NOT expired)
        EmailVerificationCodeFactory::createOne([
            'user' => $user,
            'hashedCode' => 'recent_hash',
            'creationDatetime' => new DateTimeImmutable($codeCreation),
        ]);

        $this->client->jsonRequest('POST', '/api/email/verify/send', [
            'email' => 'user@email.com',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);
        // Anti-enumeration: a not-yet-expired cooldown returns the same silent 201 as
        // the unknown/verified paths, so it cannot reveal that the account exists.
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        // No new code generated and no email sent while on cooldown.
        $verificationCodeRepository = static::getContainer()->get(EmailVerificationCodeRepository::class);
        $this->assertCount(1, $verificationCodeRepository->findAll());
        $this->assertEmailCount(0);
    }

    public function test_send_code_unknown_email_silent(): void
    {
        $this->client->jsonRequest('POST', '/api/email/verify/send', [
            'email' => 'unknown@email.com',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);
        // silent success to avoid email enumeration
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $this->assertEmailCount(0);
    }

    public function test_send_code_already_verified_user_silent(): void
    {
        UserFactory::new()->asBaseUser()->create([
            'email' => 'user@email.com',
        ]);

        $this->client->jsonRequest('POST', '/api/email/verify/send', [
            'email' => 'user@email.com',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);
        // silent success to avoid email enumeration
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $this->assertEmailCount(0);
    }

    public function test_send_code_validation_errors(): void
    {
        $this->client->jsonRequest('POST', '/api/email/verify/send', [
            'email' => '',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/c1051bb4-d103-4f74-8988-acbcafc7fdc3',
            '@type' => 'ConstraintViolation',
            'title' => 'An error occurred',
            'detail' => 'email: Saisis un email',
            'status' => 422,
            'type' => '/validation_errors/c1051bb4-d103-4f74-8988-acbcafc7fdc3',
            'description' => 'email: Saisis un email',
            'violations' => [
                [
                    'propertyPath' => 'email',
                    'message' => 'Saisis un email',
                    'code' => 'c1051bb4-d103-4f74-8988-acbcafc7fdc3',
                ],
            ],
        ]);
    }

    public function test_send_code_rate_limited(): void
    {
        // No user fixture needed: the limiter is consumed before any DB lookup,
        // so the request 429s whether or not the account exists.
        // Burn the full 10/hour budget for this IP up front (test client IP is 127.0.0.1).
        /** @var RateLimiterFactoryInterface $limiter */
        $limiter = self::getContainer()->get('limiter.email_verification_send');
        $limiter->create('127.0.0.1')->consume(10);

        $this->client->jsonRequest('POST', '/api/email/verify/send', [
            'email' => 'user@email.com',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/429',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Rate Limit Exceeded',
            'status' => 429,
            'type' => '/errors/429',
            'description' => 'Rate Limit Exceeded',
        ]);

        $this->assertEmailCount(0);
    }
}
