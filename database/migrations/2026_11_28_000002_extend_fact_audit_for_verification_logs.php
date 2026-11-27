<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fact_audit', function (Blueprint $table) {
            $table->dropForeign(['fact_id']);
        });

        Schema::table('fact_audit', function (Blueprint $table) {
            $table->unsignedBigInteger('fact_id')->nullable()->change();
            $table->foreign('fact_id')->references('id')->on('facts')->nullOnDelete();
            $table->foreignId('site_id')->nullable()->after('fact_id')->constrained('sites')->nullOnDelete();
            $table->foreignId('section_id')->nullable()->after('site_id')->constrained('sections')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('fact_audit', function (Blueprint $table) {
            $table->dropForeign(['site_id']);
            $table->dropForeign(['section_id']);
            $table->dropColumn(['site_id', 'section_id']);
        });
    }
};
