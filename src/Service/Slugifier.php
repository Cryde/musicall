<?php declare(strict_types=1);

namespace App\Service;

use App\Repository\Forum\ForumTopicRepository;
use App\Repository\GalleryRepository;
use App\Repository\PublicationRepository;
use Doctrine\ORM\EntityRepository;
use Symfony\Component\String\Slugger\SluggerInterface;

/** The slug of a topic, a publication or a gallery: never empty, unique, and no longer than its column. */
readonly class Slugifier
{
    private const int MAX_LENGTH = 255;

    public function __construct(
        private SluggerInterface $slugger,
        private ForumTopicRepository $forumTopicRepository,
        private PublicationRepository $publicationRepository,
        private GalleryRepository $galleryRepository,
    ) {
    }

    public function forTopic(string $title): string
    {
        return $this->firstFree($title, 'sujet', $this->forumTopicRepository);
    }

    public function forPublication(string $title): string
    {
        return $this->firstFree($title, 'article', $this->publicationRepository);
    }

    /** Ends in a dash, so the plain slug stays free for the version approval publishes. */
    public function forPublicationDraft(string $title): string
    {
        return $this->firstFree($title, 'article', $this->publicationRepository, '-');
    }

    public function forGallery(string $title): string
    {
        return $this->firstFree($title, 'galerie', $this->galleryRepository);
    }

    /**
     * @param string                             $fallback for a title with no letter nor digit
     * @param EntityRepository<covariant object> $repository
     */
    private function firstFree(string $title, string $fallback, EntityRepository $repository, string $suffix = ''): string
    {
        $base = $this->slugger->slug($title)->lower()->toString();
        if ($base === '') {
            $base = $fallback;
        }

        $number = 0;
        do {
            $ending = ($number === 0 ? '' : '-' . $number) . $suffix;
            $slug = rtrim(substr($base, 0, self::MAX_LENGTH - strlen($ending)), '-') . $ending;
            ++$number;
        } while ($repository->count(['slug' => $slug]) > 0);

        return $slug;
    }
}
