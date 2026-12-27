<?php declare(strict_types=1);

namespace App\Entity\Forum;

use Doctrine\DBAL\Types\Types;
use ApiPlatform\Metadata\ApiProperty;
use App\Repository\Forum\ForumSourceRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\IdGenerator\UuidGenerator;
use Symfony\Component\Clock\DatePoint;

#[ORM\Entity(repositoryClass: ForumSourceRepository::class)]
class ForumSource
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID, unique: true)]
    #[ORM\GeneratedValue(strategy: "CUSTOM")]
    #[ORM\CustomIdGenerator(class: UuidGenerator::class)]
    #[ApiProperty(identifier: false)]
    public ?string $id = null;

    /**
     * @var Collection<int, ForumCategory>
     */
    #[ORM\OneToMany(targetEntity: ForumCategory::class, mappedBy: 'forumSource')]
    public Collection $forumCategories;

    #[ORM\Column(type: Types::STRING, length: 255)]
    #[ApiProperty(identifier: true)]
    public string $slug;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    public ?string $description = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public \DateTimeImmutable $creationDatetime;

    public function __construct()
    {
        $this->creationDatetime = new DatePoint();
        $this->forumCategories = new ArrayCollection();
    }

    public function addForumCategory(ForumCategory $forumCategory): self
    {
        if (!$this->forumCategories->contains($forumCategory)) {
            $this->forumCategories[] = $forumCategory;
            $forumCategory->forumSource = $this;
        }

        return $this;
    }

    public function removeForumCategory(ForumCategory $forumCategory): self
    {
        $this->forumCategories->removeElement($forumCategory);

        return $this;
    }
}
