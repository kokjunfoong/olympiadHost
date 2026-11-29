<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('section_front_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('section_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->string('title');
            $table->longText('content')->nullable();
            $table->timestamps();
            $table->index(['section_id', 'position']);
        });

        Schema::create('front_page_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('translation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('front_page_id')->constrained('section_front_pages')->cascadeOnDelete();
            $table->string('title');
            $table->longText('content')->nullable();
            $table->timestamps();
            $table->unique(['translation_id', 'front_page_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('front_page_translations');
        Schema::dropIfExists('section_front_pages');
    }
};
