<?php

declare(strict_types=1);

namespace App\Repository\Service;

use App\Enum\Service\ServiceStatus;

/** The DQL twin of Service::isPublished(), for every query a visitor reads: a draft is its owner's only (#1406). */
readonly class ServiceStatusCondition
{
    /** DQL condition: the service behind `$serviceAlias` is online. */
    public function published(string $serviceAlias): string
    {
        return sprintf("%s.status = '%s'", $serviceAlias, ServiceStatus::Published->value);
    }
}
