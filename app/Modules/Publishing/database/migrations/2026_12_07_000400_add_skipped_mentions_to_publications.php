<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('publications', function (Blueprint $table) {
            // Perfis que a Meta não aceitou marcar (não existem, mudaram de nome etc.).
            $table->json('skipped_mentions')->nullable()->after('mentions');
        });
    }

    public function down(): void
    {
        Schema::table('publications', function (Blueprint $table) {
            $table->dropColumn('skipped_mentions');
        });
    }
};
