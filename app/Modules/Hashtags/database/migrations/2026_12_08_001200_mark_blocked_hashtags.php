<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Hashtags que falharam por falta de aprovação da Meta passam a "aguardando a Meta". */
    public function up(): void
    {
        DB::table('hashtags')->where('status', 'error')->where('last_error', 'like', '%Public Content Access%')
            ->update(['status' => 'blocked', 'last_error' => 'A busca por hashtag ainda não foi aprovada pela Meta para o app.']);
    }

    public function down(): void {}
};
