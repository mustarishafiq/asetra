<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Saluran yang dibuka di portal gateway, dan sama ada kita menawarkannya. Contoh: {"1":true,"12":false}
        Schema::table('pay_links', fn (Blueprint $t) => $t->json('ways')->nullable()->after('algo'));
        // Sesetengah gateway mewajibkan nombor telefon pembayar.
        Schema::table('users', fn (Blueprint $t) => $t->string('phone', 20)->nullable()->after('email'));
    }

    public function down(): void
    {
        Schema::table('pay_links', fn (Blueprint $t) => $t->dropColumn('ways'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('phone'));
    }
};
