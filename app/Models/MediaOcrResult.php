<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class MediaOcrResult extends Model
{
    protected $fillable = [
        'media_id', 'engine', 'model', 'languages', 'status', 'error',
        'text', 'corrected_text', 'confidence', 'duration_ms', 'meta', 'is_primary',
    ];

    protected $casts = [
        'confidence' => 'float',
        'duration_ms' => 'integer',
        'meta' => 'array',
        'is_primary' => 'boolean',
    ];

    public function media()
    {
        return $this->belongsTo(Media::class);
    }

    /** Create or reset the row for (media, engine) to "pending". Existing text and corrections are kept until the new run finishes. */
    public static function markPending(int $mediaId, string $engine): self
    {
        return static::updateOrCreate(
            ['media_id' => $mediaId, 'engine' => $engine],
            ['status' => 'pending', 'error' => null],
        );
    }

    /** Exactly one primary result per media. */
    public function makePrimary(): void
    {
        DB::transaction(function () {
            static::where('media_id', $this->media_id)->where('id', '!=', $this->id)->update(['is_primary' => false]);
            $this->forceFill(['is_primary' => true])->save();
        });
    }
}
