<?php declare(strict_types=1);

namespace App\Serializer\Denormalizer;

use App\ApiResource\BandSpace\BandSpaceMemberProfile;
use App\ApiResource\User\Profile\UserProfileEdit;
use App\Service\User\DisplayNameRules;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

/**
 * Normalizes the name a member chose for themselves as the request is read, before the validation: the rules then
 * check, and the processor stores, the same value (#1118).
 */
final class DisplayNameDenormalizer implements DenormalizerInterface, DenormalizerAwareInterface
{
    use DenormalizerAwareTrait;

    private const string ALREADY_CALLED = 'display_name_denormalizer_already_called';

    public function __construct(
        private readonly DisplayNameRules $rules,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     */
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): mixed
    {
        $input = $this->denormalizer->denormalize($data, $type, $format, [self::ALREADY_CALLED => true] + $context);

        if ($input instanceof UserProfileEdit) {
            $input->displayName = $this->rules->normalize($input->displayName);
        }
        if ($input instanceof BandSpaceMemberProfile) {
            $input->stageName = $this->rules->normalize($input->stageName);
        }

        return $input;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        return in_array($type, [UserProfileEdit::class, BandSpaceMemberProfile::class], true) && !isset($context[self::ALREADY_CALLED]);
    }

    public function getSupportedTypes(?string $format): array
    {
        // Not cacheable: whether it applies depends on the context flag.
        return [UserProfileEdit::class => false, BandSpaceMemberProfile::class => false];
    }
}
