<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fact_audit', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fact_id')->constrained('facts')->cascadeOnDelete();
            $table->string('action', 64);
            $table->text('old_value')->nullable();
            $table->text('new_value')->nullable();
            $table->string('by', 64)->default('system');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fact_audit');
    }
};
