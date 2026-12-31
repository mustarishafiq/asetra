<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Akaun gateway milik pemilik sistem. Hanya satu yang aktif pada satu masa.
        Schema::create('pay_links', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 20);
            $t->string('account', 190);
            $t->text('secret')->nullable();
            $t->text('sign')->nullable();
            $t->string('algo', 10)->nullable();
            $t->string('hook', 40)->unique();
            $t->boolean('test')->default(false);
            $t->timestamp('ended_at')->nullable();
            $t->timestamp('broken_at')->nullable();
            $t->timestamps();
        });
        // Setiap cubaan bayar. Invois kosong bermaksud bayaran percubaan pemilik sistem.
        Schema::create('pays', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pay_link_id')->constrained()->cascadeOnDelete();
            $t->foreignId('bill_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('code', 30)->unique();
            $t->string('ref', 100)->nullable();
            $t->text('url')->nullable();
            $t->unsignedInteger('amount');
            $t->string('status', 10)->default('open');
            $t->string('method', 10)->nullable();
            $t->string('problem', 10)->nullable();
            $t->timestamp('failed_at')->nullable();
            $t->timestamp('checked_at')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamp('solved_at')->nullable();
            $t->timestamps();
            $t->index(['pay_link_id', 'ref']);
            $t->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pays');
        Schema::dropIfExists('pay_links');
    }
};
