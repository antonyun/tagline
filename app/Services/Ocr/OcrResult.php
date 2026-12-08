<?php

namespace App\Services\Ocr;

final class OcrResult
{
    public function __construct(
        public readonly string $text,
        public readonly ?float $confidence,
        public readonly ?string $languages,   // Tesseract language codes (null for Paddle)
        public readonly string $engine,
        public readonly ?string $model = null, // e.g. PP-OCRv6_medium_rec
        public readonly ?int $durationMs = null,
    ) {
    }
}
