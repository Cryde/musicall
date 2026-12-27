<?php declare(strict_types=1);

namespace App\Entity\Forum;

use App\Repository\Forum\ForumCategoryRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\IdGenerator\UuidGenerator;
use Symfony\Component\Clock\DatePoint;

#[ORM\Entity(repositoryClass: ForumCategoryRepository::class)]
class ForumCategory
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID, unique: true)]
    #[ORM\GeneratedValue(strategy: "CUSTOM")]
    #[ORM\CustomIdGenerator(class: UuidGenerator::class)]
    public ?string $id = null;

    #[ORM\Column(type: Types::STRING, length: 255)]
    public string $title;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public \DateTimeImmutable $creationDatetime;

    #[ORM\Column(type: Types::INTEGER)]
    public int $position;

    /** Its forums and their topics read in this locale: categories are per language rows. */
    #[ORM\Column(type: Types::STRING, length: 10, options: ['default' => 'fr'])]
    public string $locale = 'fr';

    #[ORM\ManyToOne(targetEntity: ForumSource::class, inversedBy: 'forumCategories')]
    #[ORM\JoinColumn(nullable: false)]
    public ForumSource $forumSource;

    /**
     * @var Collection<int, Forum>
     */
    #[ORM\OneToMany(targetEntity: Forum::class, mappedBy: 'forumCategory')]
    public Collection $forums;

    public function __construct()
    {
        $this->creationDatetime = new DatePoint();
        $this->forums = new ArrayCollection();
    }

    public function addForum(Forum $forum): self
    {
        if (!$this->forums->contains($forum)) {
            $this->forums[] = $forum;
            $forum->forumCategory = $this;
        }

        return $this;
    }

    public function removeForum(Forum $forum): self
    {
        $this->forums->removeElement($forum);

        return $this;
    }
}
