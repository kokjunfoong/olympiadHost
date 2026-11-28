<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Stable markers for the Showcase page's example objects (App\Models\ShowcaseItem):
// a key such as "poll" points at one or more rows of any model.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('showcase_items', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->index();
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->timestamps();
            $table->unique(['key', 'model_type', 'model_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('showcase_items');
    }
};
