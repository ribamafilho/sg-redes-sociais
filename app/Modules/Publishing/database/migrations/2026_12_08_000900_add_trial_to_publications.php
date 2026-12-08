<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('publications', function (Blueprint $table) {
            // Reel de teste: mostrado primeiro só para quem não segue a conta.
            $table->string('trial_graduation', 20)->nullable()->after('share_to_feed');
        });
    }

    public function down(): void
    {
        Schema::table('publications', function (Blueprint $table) {
            $table->dropColumn('trial_graduation');
        });
    }
};
