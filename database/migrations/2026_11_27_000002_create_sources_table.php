<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->string('type', 32)->index(); // pdf, image, website, social, search, voice, pasted
            $table->string('label')->nullable();
            $table->string('url', 2048)->nullable();
            $table->string('path', 1024)->nullable();
            $table->string('status', 32)->default('pending')->index(); // pending, processing, ok, blocked, failed
            $table->longText('raw_text')->nullable();
            $table->json('ai_response_json')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sources');
    }
};
