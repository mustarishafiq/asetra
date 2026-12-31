<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Harga dalam sen. Had kosong bermaksud tanpa had.
        Schema::create('plans', function (Blueprint $t) {
            $t->id();
            $t->string('name', 60);
            $t->string('about', 120)->nullable();
            $t->unsignedInteger('month');
            $t->unsignedInteger('year');
            $t->unsignedInteger('staff')->nullable();
            $t->unsignedInteger('assets')->nullable();
            $t->unsignedInteger('locations')->nullable();
            $t->string('pic', 20)->default('laptop');
            $t->string('tint', 20)->default('blue');
            $t->unsignedTinyInteger('sort')->default(0);
            $t->timestamps();
        });
        $now = now();
        DB::table('plans')->insert(array_map(fn ($p) => array_combine(['name', 'about', 'month', 'year', 'staff', 'assets', 'locations', 'pic', 'tint', 'sort'], $p) + ['created_at' => $now, 'updated_at' => $now], [
            ['Starter', 'For small offices', 9900, 99000, 25, 100, 3, 'laptop', 'green', 1],
            ['Growth', 'For companies with branches', 24900, 249000, 150, 500, 15, 'skrin', 'blue', 2],
            ['Enterprise', 'For large organisations', 59900, 599000, null, null, null, 'pelayan', 'violet', 3],
        ]));

        Schema::create('teams', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80);
            $t->string('brand', 40)->nullable();
            $t->string('colour', 20)->default('blue');
            $t->string('logo')->nullable();
            $t->foreignId('plan_id')->nullable()->constrained();
            // Harga semasa daftar dikekalkan walaupun harga pakej berubah.
            $t->unsignedInteger('price')->default(0);
            $t->string('cycle', 5)->default('month');
            // Pertukaran pakej pelanggan berbayar bermula pada tempoh seterusnya.
            $t->foreignId('next_plan_id')->nullable()->constrained('plans');
            $t->string('next_cycle', 5)->nullable();
            $t->boolean('free')->default(false);
            $t->date('trial_ends_on')->nullable();
            $t->date('paid_until')->nullable();
            $t->timestamp('blocked_at')->nullable();
            $t->timestamps();
        });

        Schema::create('locations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->string('name', 60);
            $t->string('kind', 20)->default('branch');
            $t->boolean('stocked')->default(false);
            $t->timestamps();
            $t->unique(['team_id', 'name']);
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 80);
            $t->string('staff_no', 30)->nullable();
            $t->string('department', 60)->nullable();
            $t->string('role', 10)->default('staff');
            $t->string('email', 190)->nullable()->unique();
            $t->string('password')->nullable();
            $t->string('face', 4)->nullable();
            $t->boolean('active')->default(true);
            $t->boolean('operator')->default(false);
            $t->string('locale', 5)->nullable();
            $t->boolean('dark')->default(false);
            $t->string('invite_hash', 64)->nullable()->unique();
            $t->timestamp('invite_ends_at')->nullable();
            $t->text('two_secret')->nullable();
            $t->text('two_codes')->nullable();
            $t->unsignedBigInteger('two_step')->nullable();
            $t->timestamp('two_at')->nullable();
            $t->rememberToken();
            $t->timestamps();
            $t->unique(['team_id', 'staff_no']);
            $t->index(['team_id', 'active', 'name']);
        });
        Schema::create('password_reset_tokens', function (Blueprint $t) {
            $t->string('email')->primary();
            $t->string('token');
            $t->timestamp('created_at')->nullable();
        });
        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->longText('payload');
            $t->integer('last_activity')->index();
        });

        Schema::create('assets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('location_id')->constrained();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('code', 12)->unique();
            $t->string('tag', 20);
            $t->string('name', 80);
            $t->string('kind', 20);
            // free, pending, used, repair, retired
            $t->string('status', 10)->default('free');
            $t->unsignedInteger('price')->default(0);
            $t->date('bought_on')->nullable();
            $t->date('warranty_on')->nullable();
            $t->unsignedTinyInteger('life')->default(5);
            $t->string('serial', 80)->nullable();
            $t->string('note', 500)->nullable();
            $t->date('lent_on')->nullable();
            $t->date('due_on')->nullable();
            $t->timestamps();
            $t->unique(['team_id', 'tag']);
            $t->index(['team_id', 'status', 'due_on']);
            $t->index(['team_id', 'user_id']);
        });
        Schema::create('asset_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('by_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('kind', 12);
            $t->string('note', 200)->nullable();
            $t->timestamps();
            $t->index(['asset_id', 'id']);
            $t->index(['team_id', 'user_id']);
        });
        Schema::create('repairs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $t->foreignId('by_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('problem', 200);
            // new, doing, done
            $t->string('status', 6)->default('new');
            $t->string('vendor', 80)->nullable();
            $t->unsignedInteger('cost')->default(0);
            $t->timestamp('started_at')->nullable();
            $t->timestamp('done_at')->nullable();
            $t->timestamps();
            $t->index(['team_id', 'status', 'done_at']);
        });

        Schema::create('licences', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->string('name', 80);
            $t->string('use', 60)->nullable();
            $t->text('key')->nullable();
            $t->unsignedInteger('seats')->default(1);
            $t->unsignedInteger('cost')->default(0);
            $t->date('ends_on')->nullable();
            $t->timestamps();
            $t->index(['team_id', 'ends_on']);
        });
        Schema::create('licence_user', function (Blueprint $t) {
            $t->id();
            $t->foreignId('licence_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['licence_id', 'user_id']);
        });
        Schema::create('licence_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('licence_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('by_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('kind', 12);
            $t->timestamps();
        });

        Schema::create('items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->string('name', 80);
            $t->string('shelf', 20);
            $t->string('pic', 20);
            $t->string('unit', 20)->default('pcs');
            $t->unsignedInteger('price')->default(0);
            $t->unsignedInteger('min')->default(0);
            $t->unsignedInteger('max')->default(0);
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['team_id', 'name']);
        });
        // held = dah diminta tapi belum diluluskan
        Schema::create('stocks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('item_id')->constrained()->cascadeOnDelete();
            $t->foreignId('location_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('qty')->default(0);
            $t->unsignedInteger('held')->default(0);
            $t->timestamps();
            $t->unique(['item_id', 'location_id']);
            $t->index(['team_id', 'location_id']);
        });
        Schema::create('stock_moves', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('item_id')->constrained()->cascadeOnDelete();
            $t->foreignId('location_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('by_id')->nullable()->constrained('users')->nullOnDelete();
            // take, in, out, receive, count
            $t->string('kind', 10);
            $t->integer('qty');
            $t->unsignedInteger('left');
            $t->unsignedInteger('value')->default(0);
            $t->string('department', 60)->nullable();
            $t->timestamps();
            $t->index(['item_id', 'location_id', 'id']);
            $t->index(['team_id', 'location_id', 'kind', 'created_at']);
            $t->index(['team_id', 'user_id']);
        });

        Schema::create('rules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 12);
            $t->boolean('on')->default(true);
            $t->unsignedInteger('min')->default(0);
            $t->text('steps');
            $t->timestamps();
            $t->unique(['team_id', 'kind']);
        });
        // Langkah disalin semasa dihantar, jadi tetapan baru tak mengubah permohonan lama.
        Schema::create('asks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 12);
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('by_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('asset_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('licence_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('location_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('to_id')->nullable()->constrained('locations')->cascadeOnDelete();
            $t->date('due_on')->nullable();
            $t->unsignedInteger('total')->default(0);
            // wait, yes, no, off
            $t->string('status', 5)->default('wait');
            $t->unsignedTinyInteger('step')->default(0);
            $t->text('steps');
            $t->string('why', 300)->nullable();
            $t->timestamp('nudged_at')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
            $t->index(['team_id', 'status', 'id']);
        });
        Schema::create('ask_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ask_id')->constrained()->cascadeOnDelete();
            $t->foreignId('item_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('qty');
            $t->unsignedInteger('price');
        });

        Schema::create('audits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('by_id')->nullable()->constrained('users')->nullOnDelete();
            $t->unsignedInteger('total')->default(0);
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
        });
        Schema::create('audit_finds', function (Blueprint $t) {
            $t->id();
            $t->foreignId('audit_id')->constrained()->cascadeOnDelete();
            $t->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $t->foreignId('by_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['audit_id', 'asset_id']);
        });

        Schema::create('bills', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $t->string('number', 20)->unique();
            $t->string('plan', 60);
            $t->string('cycle', 5);
            $t->unsignedInteger('amount');
            $t->date('from_on');
            $t->date('to_on');
            $t->date('due_on');
            $t->timestamp('paid_at')->nullable();
            $t->timestamp('nudged_at')->nullable();
            $t->timestamps();
            $t->index(['paid_at', 'due_on']);
            $t->unique(['team_id', 'from_on']);
        });
    }

    public function down(): void
    {
        foreach (['bills', 'audit_finds', 'audits', 'ask_lines', 'asks', 'rules', 'stock_moves', 'stocks', 'items', 'licence_events', 'licence_user', 'licences', 'repairs', 'asset_events', 'assets', 'sessions', 'password_reset_tokens', 'users', 'locations', 'teams', 'plans'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
