<?php

declare(strict_types=1);

namespace App\Tests\Integration\Security\EmailConfirmation;

use App\Entity\User;
use App\Http\QueuedCookies;
use App\Security\EmailConfirmation\ConfirmedEmailSignIn;
use App\Security\EmailConfirmation\EmailConfirmationCookie;
use App\Security\SuspensionChecker;
use App\Security\UserChecker;
use App\Tests\Factory\User\UserFactory;
use Lexik\Bundle\JWTAuthenticationBundle\Exception\JWTEncodeFailureException;
use Lexik\Bundle\JWTAuthenticationBundle\Security\Http\Authentication\AuthenticationSuccessHandler;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/** What EmailConfirmationSignInTest cannot reach through the API. */
#[ResetDatabase]
class ConfirmedEmailSignInTest extends KernelTestCase
{
    public function test_a_session_that_cannot_open_is_logged_and_leaves_the_confirmation_alone(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $request = new Request(cookies: [EmailConfirmationCookie::NAME => $this->cookieFor($user)]);
        $jwtManager = $this->createStub(JWTTokenManagerInterface::class);
        $jwtManager->method('create')->willThrowException(new JWTEncodeFailureException('invalid_config', 'No private key'));
        $logs = new TestHandler();

        $signIn = new ConfirmedEmailSignIn(
            $this->cookie(),
            new UserChecker(new SuspensionChecker()),
            new AuthenticationSuccessHandler($jwtManager, new EventDispatcher()),
            new Logger('test', [$logs]),
            new QueuedCookies(),
        );
        $signIn->signIn($user, $request);

        $this->assertTrue($logs->hasRecordThatContains('Could not open a session after an email confirmation', Level::Error));
        $this->assertSame([], $request->attributes->all(), 'No cookie is queued, so the page offers to log in');
    }

    /** PHP reads `name[]=value` as a list. */
    public function test_a_cookie_sent_as_a_list_proves_nothing(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $value = $this->cookieFor($user);

        $this->assertTrue($this->cookie()->provesAccessTo($user, new Request(cookies: [EmailConfirmationCookie::NAME => $value])));
        $this->assertFalse($this->cookie()->provesAccessTo($user, new Request(cookies: [EmailConfirmationCookie::NAME => [$value]])));
    }

    private function cookieFor(User $user): string
    {
        return (string) $this->cookie()->createFor($user)->getValue();
    }

    private function cookie(): EmailConfirmationCookie
    {
        return self::getContainer()->get(EmailConfirmationCookie::class);
    }
}
