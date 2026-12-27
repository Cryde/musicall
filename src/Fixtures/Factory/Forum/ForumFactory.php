<?php declare(strict_types=1);

namespace App\Fixtures\Factory\Forum;

use App\Entity\Forum\Forum;
use App\Entity\Forum\ForumCategory;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @codeCoverageIgnore
 *
 * @extends PersistentObjectFactory<Forum>
 */
final class ForumFactory extends PersistentObjectFactory
{
    protected function defaults(): array
    {
        return [
            'creationDatetime' => \DateTimeImmutable::createFromMutable(self::faker()->dateTime()),
            'description' => self::faker()->text(300),
            'forumCategory' => ForumCategoryFactory::new(),
            'position' => self::faker()->randomNumber(),
            'postNumber' => 0,
            'slug' => self::faker()->slug(),
            'title' => self::faker()->text(150),
            'topicNumber' => 0,
            'updateDatetime' => null,
        ];
    }

    public function withForumCategory(ForumCategory $forumCategory): self
    {
        return $this->with(['forumCategory' => $forumCategory]);
    }

    public function asPresentation(ForumCategory $forumCategory): self
    {
        return $this->with([
            'forumCategory' => $forumCategory,
            'title' => 'Présentation',
            'description' => 'Présente-toi !',
            'slug' => 'presentation',
            'position' => 1,
        ]);
    }

    public function asDiscussionGenerale(ForumCategory $forumCategory): self
    {
        return $this->with([
            'forumCategory' => $forumCategory,
            'title' => 'Discussion générale',
            'description' => 'Tous les sujets !',
            'slug' => 'discussion-generale',
            'position' => 2,
        ]);
    }

    public function asTheorieMusicale(ForumCategory $forumCategory): self
    {
        return $this->with([
            'forumCategory' => $forumCategory,
            'title' => 'Théorie musicale',
            'description' => 'Solfège, harmonie, etc.',
            'slug' => 'theorie-musicale',
            'position' => 1,
        ]);
    }

    public function asInformatiqueMusicale(ForumCategory $forumCategory): self
    {
        return $this->with([
            'forumCategory' => $forumCategory,
            'title' => 'Informatique musicale',
            'description' => 'MAO, logiciels, etc.',
            'slug' => 'informatique-musicale',
            'position' => 2,
        ]);
    }

    public function asPromotion(ForumCategory $forumCategory): self
    {
        return $this->with([
            'forumCategory' => $forumCategory,
            'title' => 'Promotion',
            'description' => 'Fais ta promotion !',
            'slug' => 'promotion',
            'position' => 1,
        ]);
    }

    public function asPetitesAnnonces(ForumCategory $forumCategory): self
    {
        return $this->with([
            'forumCategory' => $forumCategory,
            'title' => 'Petites annonces',
            'description' => 'Achats, ventes, échanges',
            'slug' => 'petites-annonces',
            'position' => 2,
        ]);
    }

    public function asVideos(ForumCategory $forumCategory): self
    {
        return $this->with([
            'forumCategory' => $forumCategory,
            'title' => 'Vidéos',
            'description' => 'Partage tes vidéos',
            'slug' => 'videos',
            'position' => 1,
        ]);
    }

    public function asAudio(ForumCategory $forumCategory): self
    {
        return $this->with([
            'forumCategory' => $forumCategory,
            'title' => 'Audio',
            'description' => 'Partage tes morceaux',
            'slug' => 'audio',
            'position' => 2,
        ]);
    }

    public function asSuggestions(ForumCategory $forumCategory): self
    {
        return $this->with([
            'forumCategory' => $forumCategory,
            'title' => 'Suggestions',
            'description' => 'Tes idées pour le site',
            'slug' => 'suggestions',
            'position' => 1,
        ]);
    }

    public function asBugs(ForumCategory $forumCategory): self
    {
        return $this->with([
            'forumCategory' => $forumCategory,
            'title' => 'Bugs',
            'description' => 'Signalement de bugs',
            'slug' => 'bugs',
            'position' => 2,
        ]);
    }

    public static function class(): string
    {
        return Forum::class;
    }
}
