<?php declare(strict_types=1);

namespace App\Service\Report;

use App\Entity\User;

/** What a report keeps of its target at the time it is made, so a later edit or delete loses nothing. */
final readonly class ReportTarget
{
    /**
     * @param array<string, scalar|null> $context what the moderator needs to place it (topic, band, page)
     */
    public function __construct(
        public ?User $author,
        public string $text,
        public array $context = [],
    ) {
    }
}
