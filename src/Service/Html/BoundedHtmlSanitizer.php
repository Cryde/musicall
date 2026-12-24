<?php

declare(strict_types=1);

namespace App\Service\Html;

use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

/**
 * How much of a content is read. Cleaning one takes time and memory for its tags and their attributes, hardly any for
 * its text, so the high limit of html_sanitizer.yaml is for the HTML our editors write, up to 5,000 tags of it. Any
 * other HTML keeps the 20,000 bytes Symfony reads by default.
 */
#[AsDecorator('html_sanitizer.sanitizer.app.forum_sanitizer')]
#[AsDecorator('html_sanitizer.sanitizer.app.publication_sanitizer')]
final readonly class BoundedHtmlSanitizer implements HtmlSanitizerInterface
{
    private const int MAX_TAGS = 5000;

    private const int MAX_BYTES_OF_OTHER_HTML = 20000;

    /** Text, and tags with at most 40 attributes (a video has 15), each a name alone or with its value in double quotes. */
    private const string EDITOR_HTML_PATTERN = '~^(?:[^<]++|</?[a-z][a-z0-9]*+(?: [a-z0-9:_-]++(?:="[^"]*+")?+){0,40}+ ?/?>)*+\z~i';

    public function __construct(
        #[AutowireDecorated]
        private HtmlSanitizerInterface $inner,
    ) {
    }

    public function sanitize(string $input): string
    {
        return $this->inner->sanitize($this->readablePart($input));
    }

    public function sanitizeFor(string $element, string $input): string
    {
        return $this->inner->sanitizeFor($element, $this->readablePart($input));
    }

    private function readablePart(string $html): string
    {
        $html = $this->upToTheLastTag($html);
        if (strlen($html) <= self::MAX_BYTES_OF_OTHER_HTML || preg_match(self::EDITOR_HTML_PATTERN, $html) === 1) {
            return $html;
        }

        return mb_strcut($html, 0, self::MAX_BYTES_OF_OTHER_HTML, 'UTF-8');
    }

    private function upToTheLastTag(string $html): string
    {
        $position = -1;
        for ($tags = 0; $tags <= self::MAX_TAGS; ++$tags) {
            $position = strpos($html, '<', $position + 1);
            if ($position === false) {
                return $html;
            }
        }

        return substr($html, 0, $position);
    }
}
