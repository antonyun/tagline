<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('media_ocr_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_id')->constrained();

            $table->string('engine', 16);              // paddle | tesseract | ...
            $table->string('model', 64)->nullable();   // e.g. PP-OCRv6_medium_rec
            $table->string('languages', 64)->nullable(); // tesseract language codes
            $table->string('status', 16)->default('pending'); // pending | done | failed
            $table->text('error')->nullable();

            $table->longText('text')->nullable();            // raw engine output
            $table->longText('corrected_text')->nullable();  // your manual fixes; never overwritten by re-runs

            $table->float('confidence')->nullable();         // 0-100
            $table->unsignedInteger('duration_ms')->nullable();
            $table->json('meta')->nullable();

            $table->boolean('is_primary')->default(false);   // the result shown in grids and search
            $table->timestamps();

            $table->unique(['media_id', 'engine']);          // a re-run updates the row
            $table->index(['media_id', 'is_primary']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('media_ocr_results');
    }
};
