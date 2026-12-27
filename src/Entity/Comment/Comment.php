<?php declare(strict_types=1);

namespace App\Entity\Comment;

use App\Contracts\Metric\VotableInterface;
use App\Entity\Metric\VoteCache;
use App\Entity\User;
use App\Repository\Comment\CommentRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use SortDirection;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: CommentRepository::class)]
class Comment implements VotableInterface
{
    // Kept for backwards compatibility with #[Groups] references on User and other entities
    // until the Publication / ForumPost migrations land.
    const LIST = 'COMMENT_LIST';
    const ITEM = 'COMMENT_ITEM';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    public int $id;

    #[Assert\NotNull]
    #[ORM\ManyToOne(targetEntity: CommentThread::class, inversedBy: "comments")]
    #[ORM\JoinColumn(nullable: false)]
    public CommentThread $thread;

    #[Assert\NotNull]
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    public User $author;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public \DateTimeImmutable $creationDatetime;

    #[Assert\NotBlank(message: 'comment.content_required')]
    #[ORM\Column(type: Types::TEXT)]
    public string $content {
        set(string $value) {
            $this->content = trim($value);
        }
    }

    #[ORM\OneToOne(targetEntity: VoteCache::class, cascade: ['persist', 'remove'])]
    public ?VoteCache $voteCache = null;

    #[ORM\ManyToOne(targetEntity: Comment::class, inversedBy: 'replies')]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    public ?Comment $parent = null;

    /**
     * @var Collection<int, Comment>
     */
    #[ORM\OneToMany(targetEntity: Comment::class, mappedBy: 'parent')]
    #[ORM\OrderBy(['creationDatetime' => SortDirection::Ascending])]
    public Collection $replies;

    public function __construct()
    {
        $this->creationDatetime = new DatePoint();
        $this->replies = new ArrayCollection();
    }

    public function getVotableId(): ?string
    {
        return (string) $this->id;
    }

    public function getVotableType(): string
    {
        return 'app_comment';
    }
}
