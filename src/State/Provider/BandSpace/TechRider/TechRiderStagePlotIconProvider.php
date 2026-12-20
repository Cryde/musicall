<?php declare(strict_types=1);

namespace App\State\Provider\BandSpace\TechRider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\BandSpace\TechRider\TechRiderStagePlotIconResource;
use App\Enum\BandSpace\TechRiderLanguage;
use App\Enum\BandSpace\TechRiderStagePlotIcon;
use App\Enum\BandSpace\TechRiderStagePlotPicture;
use App\Service\BandSpace\TechRider\TechRiderStagePlotArtwork;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @implements ProviderInterface<TechRiderStagePlotIconResource>
 *
 * @phpstan-import-type StagePlotIconVariant from TechRiderStagePlotIconResource
 * @phpstan-import-type StagePlotProperty from TechRiderStagePlotIcon
 */
readonly class TechRiderStagePlotIconProvider implements ProviderInterface
{
    public function __construct(
        private TechRiderStagePlotArtwork $artwork,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * Straight off the enum, in declaration order. No sorting: the enum is declared family by family
     * in the catalogue's order already, and reordering here would mean the catalogue and the source
     * disagree about what "first" means.
     *
     * @return TechRiderStagePlotIconResource[]|TechRiderStagePlotIconResource
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array|TechRiderStagePlotIconResource
    {
        if (isset($uriVariables['slug'])) {
            $icon = TechRiderStagePlotIcon::tryFrom((string) $uriVariables['slug']);
            if ($icon === null) {
                throw new NotFoundHttpException('band_space.tech_rider.stage_plot.icon_not_found');
            }

            return $this->build($icon);
        }

        return array_map($this->build(...), TechRiderStagePlotIcon::cases());
    }

    private function build(TechRiderStagePlotIcon $icon): TechRiderStagePlotIconResource
    {
        $resource = new TechRiderStagePlotIconResource();
        $resource->slug = $icon->value;
        $resource->label = $icon->trans($this->translator);
        $resource->documentLabels = [];
        foreach (TechRiderLanguage::cases() as $language) {
            $resource->documentLabels[$language->value] = $icon->trans($this->translator, $language->value);
        }
        $resource->category = $icon->category()->value;
        $resource->categoryColour = $icon->category()->hex();
        $resource->family = $icon->family()->value;
        $resource->familyLabel = $icon->family()->trans($this->translator);
        $resource->familyPosition = $icon->family()->position();
        $resource->imageUrl = $icon->picturePath(TechRiderStagePlotPicture::LightFill);
        $resource->darkImageUrl = $icon->picturePath(TechRiderStagePlotPicture::DarkFill);
        $resource->inkMaskUrl = $icon->picturePath(TechRiderStagePlotPicture::InkMask);
        $resource->thumbnailUrl = $icon->picturePath(TechRiderStagePlotPicture::Thumbnail);

        $footprint = $this->artwork->footprint($icon);
        $resource->footprintWidth = $footprint['width'];
        $resource->footprintDepth = $footprint['depth'];

        $picture = $this->artwork->pictureSize($icon);
        $resource->pictureWidth = $picture['width'];
        $resource->pictureDepth = $picture['depth'];
        $resizable = $icon->isResizable();
        $resource->isResizable = $resizable;
        $resource->sizeRanges = $resizable ? $icon->sizeRanges() : null;
        $slice = $resizable ? $this->artwork->sliceMargin($icon) : null;
        $resource->sliceWidth = $slice === null ? null : round($slice['width'], 3);
        $resource->sliceDepth = $slice === null ? null : round($slice['depth'], 3);
        $resource->isFloor = $icon->isFloor();
        $resource->topHeight = $this->artwork->topHeight($icon);
        $variants = $icon->variants();
        $resource->variants = $variants === [] ? null : array_map(
            fn (string $variant): array => $this->variant($icon, $variant),
            $variants,
        );
        $resource->properties = $this->properties($icon, null);

        return $resource;
    }

    /**
     * A variant's name, what the Plan draws it with, and its properties: never resizable, so it has
     * no slices.
     *
     * @return StagePlotIconVariant
     */
    private function variant(TechRiderStagePlotIcon $icon, string $variant): array
    {
        $footprint = $this->artwork->footprint($icon, $variant);
        $picture = $this->artwork->pictureSize($icon, $variant);

        return [
            'value' => $variant,
            'label' => $icon->transVariant($variant, $this->translator),
            'image_url' => $icon->picturePath(TechRiderStagePlotPicture::LightFill, $variant),
            'dark_image_url' => $icon->picturePath(TechRiderStagePlotPicture::DarkFill, $variant),
            'ink_mask_url' => $icon->picturePath(TechRiderStagePlotPicture::InkMask, $variant),
            'footprint_width' => $footprint['width'],
            'footprint_depth' => $footprint['depth'],
            'picture_width' => $picture['width'],
            'picture_depth' => $picture['depth'],
            'top_height' => $this->artwork->topHeight($icon, $variant),
            'properties' => $this->properties($icon, $variant),
        ];
    }

    /**
     * A version's properties (#1537), so the inspector reads the schema of the model it shows.
     *
     * @return list<StagePlotProperty>|null
     */
    private function properties(TechRiderStagePlotIcon $icon, ?string $variant): ?array
    {
        $properties = $icon->properties($variant);

        return $properties === [] ? null : $properties;
    }
}
