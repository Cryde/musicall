<?php declare(strict_types=1);

namespace App\ApiResource\User;

use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation;
use App\Entity\User;
use App\State\Processor\User\RegisterProcessor;
use App\Validator\User\Username;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[Post(
    uriTemplate: '/users/register',
    openapi: new Operation(tags: ['Users']),
    name: 'api_users_register',
    processor: RegisterProcessor::class,
    // Validated in the processor, after a rate limit: « Cet email est déjà utilisé » says whether an
    // address has an account, so trying addresses must cost something (#1119).
    validate: false,
)]
#[UniqueEntity(fields: ['username'], message: 'user.username.already_taken', entityClass: User::class)]
#[UniqueEntity(fields: ['email'], message: 'user.email.already_used', entityClass: User::class)]
class Register
{
    // Empty rather than unset when it is left out: UniqueEntity reads both fields whatever was sent.
    #[Username]
    public string $username = '';
    // Both modes: the strict one refuses the addresses the mailer cannot send to, the default one the
    // accented addresses the strict one would let in.
    #[Assert\Sequentially([
        new Assert\NotBlank(message: 'user.email.required'),
        new Assert\Length(max: 180, maxMessage: 'user.email.too_long'),
        new Assert\Email(message: 'user.email.invalid'),
        new Assert\Email(message: 'user.email.invalid', mode: Assert\Email::VALIDATION_MODE_STRICT),
    ])]
    public string $email = '';
    #[Assert\NotBlank(message: 'user.password.required')]
    #[Assert\Length(min: 8, max: 4096, minMessage: 'user.register.password_too_short')]
    #[Assert\NotCompromisedPassword(skipOnError: true, message: 'user.password.compromised')]
    public string $password;

    // The campaign of the visit (#1369). Untyped and unvalidated on purpose: they only feed statistics, so
    // a wrong value must never fail the sign-up. RegistrationCampaign drops what it does not accept.
    public mixed $utmSource = null;
    public mixed $utmMedium = null;
    public mixed $utmCampaign = null;
    public mixed $referrerHost = null;

    // The emails chosen in the web sign-up box (#1445). One left out keeps its default, and the app sends none.
    public ?bool $marketing = null;
    public ?bool $siteNews = null;
    public ?bool $activityReminder = null;
    public ?bool $weeklyRecap = null;
    public ?bool $messageReceived = null;
    public ?bool $publicationComment = null;
    public ?bool $forumReply = null;
    public ?bool $bandAgendaReminder = null;
}
