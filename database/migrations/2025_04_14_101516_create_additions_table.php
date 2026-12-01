<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema; // Import DB facade directly

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('additions', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['header', 'footer']);
            $table->text('content');
            $table->string('image_path')->nullable();
            $table->string('pdf_path')->nullable();
            $table->timestamps();
        });

        // Seed default header and footer rows
        DB::table('additions')->insert([
            [
                'type' => 'header',
                'content' => '<div style="text-align:center;">Default Header</div>',
                'image_path' => null,
                'pdf_path' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'type' => 'footer',
                'content' => '<div style="text-align:center;">Default Footer</div>',
                'image_path' => null,
                'pdf_path' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('additions');
    }
};
