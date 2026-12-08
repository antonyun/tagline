<?php

namespace App\Jobs;

use App\Models\Media;
use App\Models\MediaOcrResult;
use App\Services\Ocr\OcrManager;
use App\Services\Ocr\OcrPermanentException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class ExtractMediaText implements ShouldQueue
{
    use Queueable;

    /** Network + OCR: retry a few times with growing delays before giving up. */
    public int $tries = 4;
    public array $backoff = [30, 120, 600];
    public int $timeout = 180;

    /**
     * Create a new job instance.
     */
    public function __construct(public Media $media, public ?string $languages = null, public ?string $engine = null)
    {
        // Own queue, so slow OCR never blocks thumbnails:  php artisan queue:work --queue=ocr,default
        $this->onQueue('ocr');
    }

    /** The engine that will really be used (the local driver can only run Tesseract). */
    public static function resolveEngine(?string $requested = null): string
    {
        if (config('ocr.driver') === 'local') {
            return 'tesseract';
        }

        $engine = $requested ?: config('ocr.engine');

        return in_array($engine, config('ocr.engines'), true) ? $engine : config('ocr.engine');
    }

    /** Create/reset the "pending" result row and queue the job. Use this instead of dispatch(). */
    public static function queueFor(Media $media, ?string $engine = null, ?string $languages = null): void
    {
        $engine = self::resolveEngine($engine);

        MediaOcrResult::markPending($media->id, $engine);
        static::dispatch($media, $languages, $engine);
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $media = Media::find($this->media->id);
        if (! $media) {
            return;
        }

        $engine = self::resolveEngine($this->engine);

        if (! $media->isImage()) {
            MediaOcrResult::where('media_id', $media->id)->where('engine', $engine)->delete();
            return;
        }

        $path = Storage::disk('public')->path("media/{$media->filename}");
        if (! is_file($path)) {
            $this->recordFailure($media->id, $engine, 'File is missing on disk.');
            return;
        }

        $languages = $this->languages ?: config('ocr.languages');
        $started = hrtime(true);

        try {
            $result = OcrManager::engine()->extract($path, $languages, (string) config('ocr.psm'), $media->sha256, $engine);
        } catch (OcrPermanentException $e) {
            Log::error('OCR permanently failed', ['media' => $media->id, 'engine' => $engine, 'error' => $e->getMessage()]);
            $this->recordFailure($media->id, $engine, $e->getMessage());
            return; // no retry
        }
        // any other Throwable bubbles up => queue retries per $backoff

        MediaOcrResult::updateOrCreate(
            ['media_id' => $media->id, 'engine' => $engine],
            [
                'model' => $result->model,
                'languages' => $result->languages,
                'status' => 'done',
                'error' => null,
                'text' => $result->text !== '' ? $result->text : null,
                // corrected_text is deliberately left untouched: a re-run never destroys your manual fixes
                'confidence' => $result->confidence,
                'duration_ms' => $result->durationMs ?? (int) ((hrtime(true) - $started) / 1_000_000),
                'meta' => ['driver' => config('ocr.driver'), 'psm' => (int) config('ocr.psm')],
            ],
        );

        $media->ensurePrimaryOcr();
    }

    public function failed(Throwable $e): void
    {
        Log::error('OCR job exhausted retries', ['media' => $this->media->id, 'error' => $e->getMessage()]);
        $this->recordFailure($this->media->id, self::resolveEngine($this->engine), $e->getMessage());
    }

    private function recordFailure(int $mediaId, string $engine, string $message): void
    {
        MediaOcrResult::updateOrCreate(
            ['media_id' => $mediaId, 'engine' => $engine],
            ['status' => 'failed', 'error' => Str::limit($message, 500)],
        );
    }
}
