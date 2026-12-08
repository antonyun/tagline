<?php

namespace App\Services\Ocr;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class RemoteOcrEngine implements OcrEngine
{
    public function extract(string $path, string $languages, string $psm, ?string $sha256 = null, ?string $engine = null): OcrResult
    {
        $base = config('ocr.remote.url');
        $token = config('ocr.remote.token');

        if (! $base) {
            throw new OcrPermanentException('OCR_SERVICE_URL is not configured.');
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new OcrPermanentException("Cannot read {$path}");
        }

        try {
            // The token is optional: omit OCR_SERVICE_TOKEN when the service runs without authentication.
            $client = $token ? Http::withToken($token) : Http::withHeaders([]);

            $response = $client
                ->acceptJson()
                ->connectTimeout(10)
                ->timeout((int) config('ocr.timeout'))
                ->withOptions(['verify' => (bool) config('ocr.remote.verify_tls')])
                ->attach('file', $handle, 'image')
                ->post(rtrim($base, '/') . '/v1/ocr', array_filter([
                    'languages' => $languages,
                    'psm' => $psm,
                    'sha256' => $sha256,
                    'engine' => $engine,
                ]));
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }
        // A ConnectionException (server down, DNS, timeout) propagates => the job is retried with backoff.

        if ($response->successful()) {
            $json = $response->json();
            $usedEngine = (string) ($json['engine'] ?? $engine ?? 'unknown');
            $label = (string) ($json['languages'] ?? '');

            // Paddle reports its recognition model as "paddle:<model>"; Tesseract reports language codes.
            $model = str_starts_with($label, 'paddle:') ? substr($label, 7) : null;

            return new OcrResult(
                text: (string) ($json['text'] ?? ''),
                confidence: isset($json['confidence']) ? (float) $json['confidence'] : null,
                languages: $model === null && $label !== '' ? $label : null,
                engine: $usedEngine,
                model: $model,
                durationMs: isset($json['duration_ms']) ? (int) $json['duration_ms'] : null,
            );
        }

        // 4xx that will never succeed on retry (409 = corrupted upload and 429 are NOT in this list).
        if (in_array($response->status(), [400, 401, 403, 404, 413, 415, 422], true)) {
            throw new OcrPermanentException(sprintf(
                'OCR service rejected the request (%d): %s',
                $response->status(),
                Str::limit($response->body(), 200),
            ));
        }

        $response->throw(); // 409, 429, 5xx, 504 => transient, retried
    }
}
