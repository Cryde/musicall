<?php declare(strict_types=1);

namespace App\Service\BandSpace\File;

use App\Entity\BandSpace\BandSpaceFile;
use App\Entity\BandSpace\BandSpaceFileVersion;
use App\Http\ByteRangeStreamedResponse;
use App\Http\StoredFileResponse;

/** One version of a band space file as a response, under the file's own name. The caller has checked the access. */
readonly class BandSpaceFileStreamer
{
    public function __construct(
        private StoredFileResponse $storedFileResponse,
    ) {
    }

    /**
     * @param bool $inline only for a chat image or a voice note, which the page shows in place (#973)
     */
    public function stream(BandSpaceFile $file, BandSpaceFileVersion $version, bool $inline = false): ByteRangeStreamedResponse
    {
        return $this->storedFileResponse->stream($version, 'uploadedFile', $version->mimeType, $file->originalName, $version->size, $inline);
    }
}
