<?php

namespace App\Services\Ocr;

class OcrManager
{
    public static function engine(): OcrEngine
    {
        return match (config('ocr.driver')) {
            'local' => new LocalTesseractEngine(),
            default => new RemoteOcrEngine(),
        };
    }
}
