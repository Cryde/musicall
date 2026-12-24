<?php declare(strict_types=1);

namespace App\State\Provider\BandSpace\File;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\BandSpace\File\BandSpaceFilePublicShareMetadata;
use App\Security\BandSpace\BandSpaceFilePublicShareChecker;

/**
 * @implements ProviderInterface<BandSpaceFilePublicShareMetadata>
 */
readonly class BandSpaceFilePublicShareMetadataProvider implements ProviderInterface
{
    public function __construct(private BandSpaceFilePublicShareChecker $shareChecker)
    {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): BandSpaceFilePublicShareMetadata
    {
        $token = (string) $uriVariables['token'];
        [$share, $version] = $this->shareChecker->checkOpen($token);

        $dto = new BandSpaceFilePublicShareMetadata();
        $dto->token = $token;
        $dto->originalName = $share->bandSpaceFile->originalName;
        $dto->size = $version->size;
        $dto->mimeType = $version->mimeType;
        $dto->expiryDatetime = $share->expiryDatetime;
        $dto->hasPassword = $share->passwordHash !== null;

        return $dto;
    }
}
