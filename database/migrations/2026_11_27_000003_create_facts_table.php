<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('facts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('source_id')->nullable()->constrained('sources')->nullOnDelete();
            $table->string('field', 64)->index();
            $table->text('value');
            $table->string('normalized_value', 512)->nullable()->index();
            $table->decimal('confidence', 4, 3)->nullable();
            $table->string('status', 32)->default('unverified')->index(); // unverified, confirmed, rejected, user_provided
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('facts');
    }
};
