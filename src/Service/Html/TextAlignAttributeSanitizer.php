<?php

declare(strict_types=1);

namespace App\Service\Html;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Keeps the alignment a `style` holds and nothing else of it. The value is written anew from one of four
 * words, so what the author sent is never passed on.
 */
final readonly class TextAlignAttributeSanitizer implements AttributeSanitizerInterface
{
    private const string TEXT_ALIGN_PATTERN = '/(?:^|;)\s*text-align\s*:\s*(left|center|right|justify)\s*(?:;|$)/i';

    /** Every element: a config that allows `style` on one more still gets an alignment or nothing. */
    public function getSupportedElements(): ?array
    {
        return null;
    }

    public function getSupportedAttributes(): array
    {
        return ['style'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        if (preg_match(self::TEXT_ALIGN_PATTERN, $value, $matches) !== 1) {
            return null;
        }

        return 'text-align: ' . strtolower($matches[1]);
    }
}
