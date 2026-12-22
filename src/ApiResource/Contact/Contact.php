<?php declare(strict_types=1);

namespace App\ApiResource\Contact;

use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Post;
use App\State\Processor\Contact\ContactProcessor;
use Symfony\Component\Validator\Constraints as Assert;

#[Post(
    uriTemplate: '/contact',
    openapi: false,
    name: '_api_contact_us',
    processor: ContactProcessor::class
)]
#[Get(openapi: false)]
class Contact
{
    #[Assert\NotBlank]
    #[Assert\Length(min: 2, max: 255, minMessage: 'contact.name.too_short', maxMessage: 'contact.name.too_long')]
    public string $name;
    #[Assert\NotBlank]
    #[Assert\Email(message: 'contact.email.invalid')]
    #[Assert\Length(max: 255, maxMessage: 'contact.email.too_long')]
    public string $email;
    #[Assert\NotBlank]
    #[Assert\Length(min: 10, max: 20_000, minMessage: 'contact.message.too_short', maxMessage: 'contact.message.too_long')]
    public string $message;
}
