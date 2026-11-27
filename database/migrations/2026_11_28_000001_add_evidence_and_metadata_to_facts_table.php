<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('facts', function (Blueprint $table) {
            $table->text('evidence')->nullable()->after('normalized_value');
            $table->json('metadata_json')->nullable()->after('evidence');
            $table->timestamp('source_updated_at')->nullable()->after('metadata_json');
        });
    }

    public function down(): void
    {
        Schema::table('facts', function (Blueprint $table) {
            $table->dropColumn(['evidence', 'metadata_json', 'source_updated_at']);
        });
    }
};
