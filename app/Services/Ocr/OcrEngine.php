<?php

namespace App\Services\Ocr;

interface OcrEngine
{
    /**
     * @param string|null $sha256 hash on record for the file; the remote service verifies the upload against it
     * @param string|null $engine which engine the remote service should use (paddle | tesseract)
     *
     * @throws OcrPermanentException when retrying cannot help (bad image, bad credentials, bad config)
     * @throws \Throwable            anything else is treated as transient and retried by the queue
     */
    public function extract(string $path, string $languages, string $psm, ?string $sha256 = null, ?string $engine = null): OcrResult;
}
