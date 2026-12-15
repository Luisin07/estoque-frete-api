<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ===== BLOCO 1: adiciona_status (pedidos antigos ficam placed) =====
        Schema::table('orders', function (Blueprint $table) {
            $table->string('status', 20)->default('placed')->after('total');
        });
    }

    public function down(): void
    {
        // ===== BLOCO 2: remove_status =====
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('status');
        });
    }
};