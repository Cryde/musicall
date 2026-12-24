<?php

declare(strict_types=1);

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model\Operation;
use App\Entity\Comment\Comment;
use App\Entity\Forum\ForumPost;
use App\Entity\Forum\ForumTopic;
use App\Entity\Image\UserProfilePicture;
use App\Entity\Musician\MusicianProfile;
use App\ApiResource\Message\MessageResource;
use App\ApiResource\Message\MessageThreadMetaResource;
use App\ApiResource\Publication\GalleryResource;
use App\Entity\User\UserNotificationPreference;
use App\Entity\User\UserProfile;
use App\Enum\User\ClientPlatform;
use App\Enum\User\RegistrationMethod;
use App\Repository\UserRepository;
use DateTime;
use DateTimeInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use App\Entity\SocialAccount;
use Symfony\Bridge\Doctrine\IdGenerator\UuidGenerator;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'fos_user')]
#[UniqueEntity(fields: ['username'], message: 'user.entity.username_already_taken')]
#[UniqueEntity(fields: ['email'], message: 'user.email.already_used')]
#[ApiResource(
    operations: [
        new Get(
            openapi: new Operation(tags: ['Users']),
            normalizationContext: ['groups' => [User::ITEM], 'skip_null_values' => false],
            name: 'api_users_get_item',
        ),
    ]
)]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    const ITEM = 'USER_ITEM';

    /** How long a password reset link works, which its email says too. */
    public const int PASSWORD_RESET_LIFETIME_MINUTES = 15;

    #[ORM\Id]
    #[ORM\Column(type: Types::GUID, unique: true)]
    #[ORM\GeneratedValue(strategy: "CUSTOM")]
    #[ORM\CustomIdGenerator(class: UuidGenerator::class)]
    #[Groups([User::ITEM, MessageResource::LIST, MessageThreadMetaResource::LIST, MessageResource::ITEM])]
    public string $id;

    #[Assert\NotBlank(message: 'user.username.required')]
    #[ORM\Column(type: Types::STRING, length: 180, unique: true)]
    #[Groups([Comment::ITEM, Comment::LIST, Publication::ITEM, Publication::LIST, MessageThreadMetaResource::LIST, User::ITEM, MessageResource::LIST, MessageResource::ITEM, GalleryResource::LIST])]
    public string $username;

    #[Assert\NotBlank(message: 'user.email.required')]
    #[Assert\Email(message: 'user.email.invalid')]
    #[ORM\Column(type: Types::STRING, length: 180, unique: true)]
    public string $email;

    #[Assert\NotBlank(message: 'user.password.required')]
    #[Assert\Length(min: 3, minMessage: 'user.entity.password_too_short')]
    public ?string $plainPassword = null;

    /** @var string[] */
    #[ORM\Column(type: Types::JSON)]
    public array $roles = [];

    #[ORM\Column(type: Types::STRING, nullable: true)]
    public ?string $password = null;

    /**
     * @var Collection<int, Publication>
     */
    #[ORM\OneToMany(targetEntity: Publication::class, mappedBy: "author", orphanRemoval: true)]
    public Collection $publications;

    /**
     * @var Collection<int, SocialAccount>
     */
    #[ORM\OneToMany(targetEntity: SocialAccount::class, mappedBy: 'user', orphanRemoval: true)]
    public Collection $socialAccounts;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    public DateTime $creationDatetime;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    public ?DateTimeInterface $lastLoginDatetime = null;

    /**
     * Updated by UserActivityListener on (throttled) authenticated requests.
     * Consumed for message-email "active recipient" guard (#712) and any
     * future presence-aware feature.
     */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?\DateTimeImmutable $lastActivityDatetime = null;

    // What the member was on at that last write (#1370); null until their first one.
    #[ORM\Column(type: Types::STRING, length: 20, nullable: true, enumType: ClientPlatform::class)]
    public ?ClientPlatform $lastPlatform = null;

    #[ORM\Column(type: Types::STRING, length: 32, nullable: true)]
    public ?string $lastAppVersion = null;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    public ?int $oldId = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    public ?DateTimeInterface $confirmationDatetime = null;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    public ?string $token = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    public ?DateTimeInterface $resetRequestDatetime = null;

    /** When its sessions were last ended, all of them or all but one (#1578). */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?\DateTimeImmutable $sessionsEndedDatetime = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?\DateTimeImmutable $usernameChangedDatetime = null;

    #[ORM\Column(type: Types::STRING, length: 10, options: ['default' => 'fr'])]
    public string $locale = 'fr';

    // No defaults: every place that creates an account has to say where, how and in which language.
    #[ORM\Column(type: Types::STRING, length: 20, enumType: ClientPlatform::class)]
    public ClientPlatform $registrationPlatform;

    #[ORM\Column(type: Types::STRING, length: 20, enumType: RegistrationMethod::class)]
    public RegistrationMethod $registrationMethod;

    #[ORM\Column(type: Types::STRING, length: 32, nullable: true)]
    public ?string $registrationAppVersion = null;

    // The language the account was created in (#1371). `locale` starts equal to it, then follows the member's choice.
    #[ORM\Column(type: Types::STRING, length: 10)]
    public string $registrationLocale;

    // The campaign and the referring site of the visit a web account was created in (#1369).
    #[ORM\Column(type: Types::STRING, length: 100, nullable: true)]
    public ?string $registrationUtmSource = null;

    #[ORM\Column(type: Types::STRING, length: 100, nullable: true)]
    public ?string $registrationUtmMedium = null;

    #[ORM\Column(type: Types::STRING, length: 100, nullable: true)]
    public ?string $registrationUtmCampaign = null;

    #[ORM\Column(type: Types::STRING, length: 253, nullable: true)]
    public ?string $registrationReferrerHost = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Groups([Comment::ITEM, Comment::LIST, Publication::ITEM, Publication::LIST, MessageThreadMetaResource::LIST, User::ITEM, MessageResource::LIST, MessageResource::ITEM, GalleryResource::LIST])]
    public ?\DateTimeImmutable $deletionDatetime = null;

    /** Set by a moderator: the account can no longer sign in and disappears from search (#1116). */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?\DateTimeImmutable $suspensionDatetime = null;

    /** Why, as the moderator wrote it; never shown to other users. */
    #[ORM\Column(type: Types::STRING, length: 500, nullable: true)]
    public ?string $suspensionReason = null;

    #[ORM\OneToOne(targetEntity: UserProfilePicture::class, cascade: ['persist', 'remove'])]
    #[Groups([Comment::ITEM, Comment::LIST, MessageThreadMetaResource::LIST, User::ITEM])]
    public ?UserProfilePicture $profilePicture = null;

    #[ORM\OneToOne(cascade: ['persist', 'remove'])]
    #[ORM\JoinColumn(nullable: false)]
    public UserProfile $profile;

    #[ORM\OneToOne(targetEntity: MusicianProfile::class, mappedBy: 'user', cascade: ['persist', 'remove'])]
    public ?MusicianProfile $musicianProfile = null {
        set(?MusicianProfile $value) {
            if ($value instanceof \App\Entity\Musician\MusicianProfile && $value->user !== $this) {
                $value->user = $this;
            }
            $this->musicianProfile = $value;
        }
    }

    #[ORM\OneToOne(targetEntity: UserNotificationPreference::class, mappedBy: 'user', cascade: ['persist', 'remove'])]
    public ?UserNotificationPreference $notificationPreference = null {
        set(?UserNotificationPreference $value) {
            if ($value instanceof \App\Entity\User\UserNotificationPreference) {
                $value->user = $this;
            }
            $this->notificationPreference = $value;
        }
    }

    public function __construct()
    {
        $this->publications = new ArrayCollection();
        $this->socialAccounts = new ArrayCollection();
        $this->creationDatetime = new DateTime();
    }

    public function getUserIdentifier(): string
    {
        assert($this->username !== '');

        return $this->username;
    }

    /**
     * @see UserInterface
     */
    public function getRoles(): array
    {
        $roles = $this->roles;
        // guarantee every user at least has ROLE_USER
        $roles[] = 'ROLE_USER';

        return array_unique($roles);
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    /**
     * @see UserInterface
     */
    public function eraseCredentials(): void
    {
    }

    /**
     * @return array{id: string, username: string, password: ?string, roles: array<string>}
     */
    public function __serialize(): array
    {
        // try to remove that once we remove all the normalizer / denormalizer
        return [
            'id' => $this->id,
            'username' => $this->username,
            'password' => $this->password,
            'roles' => $this->roles,
        ];
    }

    /**
     * @param array{id: string, username: string, password: ?string, roles: array<string>} $data
     */
    public function __unserialize(array $data): void
    {
        $this->id = $data['id'];
        $this->username = $data['username'];
        $this->password = $data['password'];
        $this->roles = $data['roles'];
    }

    public function addPublication(Publication $publication): self
    {
        if (!$this->publications->contains($publication)) {
            $this->publications[] = $publication;
            $publication->author = $this;
        }

        return $this;
    }

    public function removePublication(Publication $publication): self
    {
        $this->publications->removeElement($publication);

        return $this;
    }

    public function addSocialAccount(SocialAccount $socialAccount): self
    {
        if (!$this->socialAccounts->contains($socialAccount)) {
            $this->socialAccounts->add($socialAccount);
            $socialAccount->user = $this;
        }

        return $this;
    }

    public function removeSocialAccount(SocialAccount $socialAccount): self
    {
        $this->socialAccounts->removeElement($socialAccount);

        return $this;
    }

    public function hasSocialAccount(string $provider): bool
    {
        foreach ($this->socialAccounts as $socialAccount) {
            if ($socialAccount->provider === $provider) {
                return true;
            }
        }

        return false;
    }

    /**
     * What a renderer shows instead of the `deleted_<uuid>` handle DeleteAccountProcedure leaves behind, in
     * French because an entity cannot reach the translator. A localised label comes from DisplayNameTranslator.
     */
    public const string DELETED_DISPLAY_NAME = 'Utilisateur supprimé';

    public function isDeleted(): bool
    {
        return $this->deletionDatetime instanceof \DateTimeImmutable;
    }

    public function isSuspended(): bool
    {
        return $this->suspensionDatetime instanceof \DateTimeImmutable;
    }

    /** Whether others may find this account: not closed, not suspended (#1116). */
    public function isPubliclyVisible(): bool
    {
        return !$this->isDeleted() && !$this->isSuspended();
    }

    /** The last login stands in for an account whose activity was never recorded (#1024): UserRepository::LAST_SEEN. */
    public function lastSeenDatetime(): ?DateTimeInterface
    {
        return $this->lastActivityDatetime ?? $this->lastLoginDatetime;
    }

    /**
     * Serialized as `display_name` wherever a payload embeds the User itself rather than a DTO. In French
     * here: DisplayNameNormalizer swaps in the reader's locale.
     */
    #[Groups([GalleryResource::LIST, MessageResource::LIST, MessageResource::ITEM, MessageThreadMetaResource::LIST])]
    public function getDisplayName(): string
    {
        return $this->publicName(self::DELETED_DISPLAY_NAME);
    }

    /** What the site calls this user next to their username (#1118). Reads the profile, which is lazy. */
    public function publicName(string $deletedName): string
    {
        return self::publicNameFor($this->username, $this->isDeleted(), $this->profile->displayName, $this->profile->isPublic, $deletedName);
    }

    /**
     * The naming rule outside a band space, shared with the scalar projections. A private profile keeps
     * its name to itself, and a closed account is labelled whatever it held.
     */
    public static function publicNameFor(string $username, bool $isDeleted, ?string $profileName, bool $profileIsPublic, string $deletedName): string
    {
        if ($isDeleted) {
            return $deletedName;
        }

        return $profileIsPublic && $profileName !== null && trim($profileName) !== '' ? $profileName : $username;
    }
}
