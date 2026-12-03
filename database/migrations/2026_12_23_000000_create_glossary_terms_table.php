<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('glossary_terms', function (Blueprint $table) {
            $table->id();
            $table->string('language');
            $table->string('english_term');
            $table->string('english_norm');
            $table->string('translated_term');
            $table->text('note')->nullable();
            $table->foreignId('delegation_id')->nullable()->constrained()->cascadeOnDelete();
            // A UNIQUE index treats NULL as distinct, so two site-wide rows would slip through.
            // 0 stands for the null delegation. A real column, not a generated one: MySQL 8
            // refuses ON DELETE CASCADE on the base column of a stored generated column.
            $table->unsignedBigInteger('delegation_scope');
            $table->timestamps();
            $table->unique(['language', 'english_norm', 'delegation_scope']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('glossary_terms');
    }
};
