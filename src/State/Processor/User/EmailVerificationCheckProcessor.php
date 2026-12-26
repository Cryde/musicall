<?php

declare(strict_types=1);

namespace App\State\Processor\User;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\User\EmailVerificationCheck;
use App\Event\UserConfirmedEvent;
use App\Exception\User\EmailVerificationException;
use App\Repository\UserRepository;
use App\Security\EmailConfirmation\ConfirmedEmailSignIn;
use App\Service\Procedure\BandSpace\AcceptPendingInvitationsProcedure;
use App\Service\User\EmailVerificationService;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * @implements ProcessorInterface<EmailVerificationCheck, void>
 */
readonly class EmailVerificationCheckProcessor implements ProcessorInterface
{
    public function __construct(
        private UserRepository           $userRepository,
        private EmailVerificationService $emailVerificationService,
        private EventDispatcherInterface $eventDispatcher,
        #[Target('email_verification_check')]
        private RateLimiterFactoryInterface $emailVerificationCheckLimiter,
        private RequestStack $requestStack,
        private AcceptPendingInvitationsProcedure $acceptPendingInvitationsProcedure,
        private ConfirmedEmailSignIn $confirmedEmailSignIn,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $request = $this->requestStack->getCurrentRequest();
        $ip = $request?->getClientIp() ?? 'unknown';
        $this->emailVerificationCheckLimiter->create($ip)->consume()->ensureAccepted();

        $user = $this->userRepository->findOneBy(['email' => $data->email]);

        // Do not disclose whether the email is registered or already verified:
        // an unknown account and an already-verified one both return the same
        // generic "no pending code" response as the verify step, so this
        // endpoint cannot be used as an account-existence/verification oracle.
        if ($user === null || $user->confirmationDatetime !== null) {
            throw new BadRequestHttpException('no_code_found');
        }

        try {
            $this->emailVerificationService->verify($user, $data->code);
        } catch (EmailVerificationException $e) {
            throw new BadRequestHttpException($e->getMessage(), $e);
        }

        // Only now that the address is proven theirs (#1353): at registration anyone could claim an
        // invited email and join the band. The 201 lets BandSpaceChangeSignal publish at terminate.
        $this->acceptPendingInvitationsProcedure->process($user);
        $this->eventDispatcher->dispatch(new UserConfirmedEvent($user));
        if ($request instanceof Request) {
            $this->confirmedEmailSignIn->signIn($user, $request);
        }
    }
}
