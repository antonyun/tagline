<?php

namespace App\Services\Ocr;

use Symfony\Component\Process\Process;

/** Fallback / development: run the tesseract binary on the Laravel host. */
class LocalTesseractEngine implements OcrEngine
{
    public function extract(string $path, string $languages, string $psm, ?string $sha256 = null, ?string $engine = null): OcrResult
    {
        $started = hrtime(true);

        $process = new Process([
            config('ocr.local.binary'), $path, 'stdout', '-l', $languages, '--psm', $psm,
        ]);
        $process->setTimeout((int) config('ocr.timeout'));
        $process->run();

        if (! $process->isSuccessful()) {
            throw new \RuntimeException('tesseract failed: ' . $process->getErrorOutput());
        }

        return new OcrResult(
            text: trim(str_replace("\0", '', $process->getOutput())),
            confidence: null,
            languages: $languages,
            engine: 'tesseract',
            durationMs: (int) ((hrtime(true) - $started) / 1_000_000),
        );
    }
}
