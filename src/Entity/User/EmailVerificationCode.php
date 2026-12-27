<?php

declare(strict_types=1);

namespace App\Entity\User;

use App\Entity\User;
use App\Repository\User\EmailVerificationCodeRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\IdGenerator\UuidGenerator;
use Symfony\Component\Clock\DatePoint;

#[ORM\Entity(repositoryClass: EmailVerificationCodeRepository::class)]
#[ORM\Table(name: 'email_verification_code')]
class EmailVerificationCode
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID, unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UuidGenerator::class)]
    public ?string $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public User $user;

    #[ORM\Column(type: Types::STRING, length: 255)]
    public string $hashedCode;

    #[ORM\Column(type: Types::INTEGER)]
    public int $attempts = 0;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public DateTimeImmutable $expirationDatetime;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $usedDatetime = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public DateTimeImmutable $creationDatetime;

    public function __construct()
    {
        $this->creationDatetime = new DatePoint();
    }

    public function isExpired(DateTimeImmutable $now): bool
    {
        return $this->expirationDatetime < $now;
    }

    public function isUsed(): bool
    {
        return $this->usedDatetime instanceof \DateTimeImmutable;
    }

    public function hasReachedMaxAttempts(): bool
    {
        return $this->attempts >= 5;
    }
}
