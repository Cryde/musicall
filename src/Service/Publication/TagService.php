<?php

declare(strict_types=1);

namespace App\Service\Publication;

use App\Entity\Publication\Tag;
use App\Repository\Publication\TagRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\String\Slugger\SluggerInterface;

readonly class TagService
{
    /** The length of Tag::$slug. A label fits its own column, but « œ » takes two characters in a slug. */
    private const int MAX_SLUG_LENGTH = 120;

    public function __construct(
        private TagRepository          $tagRepository,
        private EntityManagerInterface $entityManager,
        private SluggerInterface       $slugger,
    ) {
    }

    /**
     * Upsert tags by slug from a list of labels. Caller is responsible for flushing.
     *
     * Callers MUST pass labels that have already been validated (non-blank, length-capped);
     * input cleanliness is not this service's concern. The only thing the service does for
     * input safety is skip labels that the slugger reduces to an empty string (punctuation-only).
     *
     * @param string[] $labels
     *
     * @return Tag[]
     */
    public function upsertByLabels(array $labels): array
    {
        $bySlug = [];
        foreach ($labels as $label) {
            $slug = rtrim(substr($this->slugger->slug($label)->lower()->toString(), 0, self::MAX_SLUG_LENGTH), '-');
            if ($slug === '' || isset($bySlug[$slug])) {
                continue;
            }
            $bySlug[$slug] = $label;
        }

        if ($bySlug === []) {
            return [];
        }

        // PHP turns an array key made of digits ("2024") into an integer
        $slugs = array_map(strval(...), array_keys($bySlug));
        $existing = $this->tagRepository->findBySlugs($slugs);
        $existingBySlug = [];
        foreach ($existing as $tag) {
            $existingBySlug[$tag->slug] = $tag;
        }

        $tags = [];
        foreach ($slugs as $slug) {
            if (isset($existingBySlug[$slug])) {
                $tags[] = $existingBySlug[$slug];
                continue;
            }
            $tag = new Tag();
            $tag->label = $bySlug[$slug];
            $tag->slug = $slug;
            $this->entityManager->persist($tag);
            $tags[] = $tag;
        }

        return $tags;
    }
}
