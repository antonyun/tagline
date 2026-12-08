<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Media extends Model
{
    protected $fillable = [
        'filename',
        'original_name',
        'mime_type',
        'size',
        'md5',
        'sha256',
        'thumbnail',
    ];

    protected $appends = ['relative_path', 'relative_thumbnail_path'];

    public function accounts()
    {
        return $this->belongsToMany(Account::class);
    }

    public function categories()
    {
        return $this->belongsToMany(Category::class);
    }

    public function ocrResults()
    {
        return $this->hasMany(MediaOcrResult::class);
    }

    public function ocrPrimary()
    {
        return $this->hasOne(MediaOcrResult::class)->where('is_primary', true);
    }

    public function getRelativePathAttribute(): string
    {
        return asset("storage/media/{$this->filename}");
    }

    public function getRelativeThumbnailPathAttribute(): ?string
    {
        return $this->thumbnail ? asset("storage/thumbs/{$this->thumbnail}") : null;
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime_type, 'image/');
    }

    /* ---------------- OCR helpers ---------------- */

    /** Adds boolean `has_text` and `ocr_pending` attributes without loading any text. */
    public function scopeWithOcrFlags(Builder $query): Builder
    {
        return $query->withExists([
            'ocrResults as has_text' => fn ($r) => $r->where('status', 'done')
                ->where(fn ($w) => $w->whereNotNull('text')->orWhereNotNull('corrected_text')),
            'ocrResults as ocr_pending' => fn ($r) => $r->where('status', 'pending'),
        ]);
    }

    public function scopeHasOcrText(Builder $query): Builder
    {
        return $query->whereHas('ocrResults', fn ($r) => $r->where('status', 'done')
            ->where(fn ($w) => $w->whereNotNull('text')->orWhereNotNull('corrected_text')));
    }

    /**
     * Keep one primary result: the one shown in grids and used by search.
     * A primary that has usable text is never replaced automatically (you can pin another in the dialog).
     */
    public function ensurePrimaryOcr(): void
    {
        $usablePrimary = $this->ocrResults()
            ->where('is_primary', true)
            ->where('status', 'done')
            ->where(fn ($w) => $w->whereNotNull('text')->orWhereNotNull('corrected_text'))
            ->exists();

        if ($usablePrimary) {
            return;
        }

        $this->ocrResults()
            ->where('status', 'done')
            ->orderByRaw('CASE WHEN text IS NULL AND corrected_text IS NULL THEN 1 ELSE 0 END')
            ->orderByRaw('CASE WHEN engine = ? THEN 0 ELSE 1 END', [config('ocr.engine')])
            ->orderBy('id')
            ->first()
            ?->makePrimary();
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if ($term === null || trim($term) === '') {
            return $query;
        }

        $like = '%' . addcslashes(trim($term), '%_\\') . '%';

        return $query->where(function (Builder $q) use ($like) {
            $q->where('original_name', 'like', $like)
              ->orWhere('sha256', 'like', $like)
              ->orWhereHas('ocrResults', fn ($r) => $r->where(
                  fn ($w) => $w->where('text', 'like', $like)->orWhere('corrected_text', 'like', $like)
              ));
        });
    }
}
