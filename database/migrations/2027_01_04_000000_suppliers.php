<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LINKED = ['assets', 'licences', 'repairs', 'items', 'stock_moves'];

    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->string('name', 80);
            // apa yang dibekalkan: devices, licences, repairs, stationery
            $t->json('kinds');
            $t->string('person', 80)->nullable();
            $t->string('phone', 30)->nullable();
            $t->string('email', 190)->nullable();
            $t->string('address', 200)->nullable();
            $t->string('note', 500)->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['team_id', 'name']);
        });
        // Tanpa kunci asing: SQLite membina semula jadual untuk menambahnya, dan itu boleh memadam rekod anak.
        // Pembekal yang ada rekod memang tak boleh dipadam.
        foreach (self::LINKED as $n) {
            Schema::table($n, fn (Blueprint $t) => $t->unsignedBigInteger('supplier_id')->nullable()->index());
        }
        // Harga setiap kali lesen dibeli atau diperbaharui, untuk laporan belanja.
        Schema::table('licence_events', fn (Blueprint $t) => $t->unsignedInteger('cost')->nullable());

        // Nama kedai servis yang dulu ditaip bebas jadi rekod pembekal.
        $now = now();
        $seen = [];
        foreach (DB::table('repairs')->whereNotNull('vendor')->where('vendor', '!=', '')->orderBy('id')->select('id', 'team_id', 'vendor')->get() as $r) {
            $name = trim($r->vendor);
            if ($name === '') {
                continue;
            }
            $k = $r->team_id.'|'.mb_strtolower($name);
            $seen[$k] ??= DB::table('suppliers')->insertGetId(['team_id' => $r->team_id, 'name' => $name, 'kinds' => '["repairs"]', 'created_at' => $now, 'updated_at' => $now]);
            DB::table('repairs')->where('id', $r->id)->update(['supplier_id' => $seen[$k]]);
        }
        Schema::table('repairs', fn (Blueprint $t) => $t->dropColumn('vendor'));

        // Hanya harga terakhir diketahui, jadi hanya rekod terakhir setiap lesen diisi.
        foreach (DB::table('licence_events')->whereIn('kind', ['add', 'renew'])->selectRaw('licence_id, max(id) id')->groupBy('licence_id')->get() as $e) {
            DB::table('licence_events')->where('id', $e->id)->update(['cost' => DB::table('licences')->where('id', $e->licence_id)->value('cost')]);
        }
    }

    public function down(): void
    {
        Schema::table('repairs', fn (Blueprint $t) => $t->string('vendor', 80)->nullable());
        foreach (DB::table('suppliers')->pluck('name', 'id') as $id => $name) {
            DB::table('repairs')->where('supplier_id', $id)->update(['vendor' => $name]);
        }
        foreach (self::LINKED as $n) {
            Schema::table($n, function (Blueprint $t) {
                $t->dropIndex(['supplier_id']);
                $t->dropColumn('supplier_id');
            });
        }
        Schema::table('licence_events', fn (Blueprint $t) => $t->dropColumn('cost'));
        Schema::drop('suppliers');
    }
};
