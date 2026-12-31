<?php

namespace Tests;

use App\Http\Controllers\AuthController;
use App\Models\Asset;
use App\Models\Item;
use App\Models\Licence;
use App\Models\Location;
use App\Models\Plan;
use App\Models\Rule;
use App\Models\Stock;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Notification;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /** @var array<string,true> ayat yang belum ada bahasa Melayu */
    protected array $missing = [];

    protected function setUp(): void
    {
        parent::setUp();
        Request::setTrustedHosts([]);
        Notification::fake();
        Lang::handleMissingKeysUsing(function (string $k, array $r, ?string $l) {
            if ($l === 'ms') {
                $this->missing[$k] = true;
            }

            return $k;
        });
    }

    /** Orang lain bermaksud pelayar lain, jadi sesi bermula semula. */
    public function actingAs($user, $guard = null)
    {
        auth()->id() === $user->id || session()->flush();

        return parent::actingAs($user, $guard);
    }

    /** Syarikat baharu dengan seorang admin. */
    protected function company(string $name = 'Satu', string $plan = 'Growth'): User
    {
        $u = AuthController::open(['plan' => Plan::where('name', $plan)->value('id'), 'cycle' => 'month', 'team' => $name, 'name' => "Admin $name", 'email' => strtolower($name).'@example.com', 'password' => 'rahsia123']);
        $this->in($u);

        return $u->refresh();
    }

    /** Baca data syarikat orang ini di luar permintaan web. */
    protected function in(User $u): void
    {
        app(Tenant::class)->id = $u->team_id;
    }

    protected function person(User $boss, string $role = 'staff', array $more = []): User
    {
        static $n = 0;
        $n++;

        return User::create($more + ['team_id' => $boss->team_id, 'name' => "Orang $n", 'email' => "o$n@example.com", 'staff_no' => "S-$n", 'password' => 'rahsia123', 'role' => $role, 'department' => 'Sales', 'location_id' => $boss->location_id]);
    }

    protected function device(User $boss, array $more = []): Asset
    {
        $this->in($boss);

        return Asset::create($more + ['name' => 'Laptop', 'kind' => 'laptop', 'tag' => Asset::nextTag('laptop'), 'location_id' => $boss->location_id, 'price' => 390000, 'bought_on' => today(), 'life' => 5])->refresh();
    }

    protected function licence(User $boss, int $seats = 2): Licence
    {
        $this->in($boss);

        return Licence::create(['name' => 'Figma', 'key' => 'ABCD-EFGH-1234', 'seats' => $seats, 'cost' => 100000, 'ends_on' => today()->addDays(40)])->refresh();
    }

    protected function item(User $boss, int $qty = 20, int $price = 1000): Item
    {
        $this->in($boss);
        $i = Item::create(['name' => 'Kertas A4 '.$price, 'pic' => 'kertas', 'shelf' => 'paper', 'unit' => 'reams', 'min' => 5, 'max' => 40, 'price' => $price]);
        Stock::updateOrCreate(['item_id' => $i->id, 'location_id' => $boss->location_id], ['qty' => $qty]);

        return $i;
    }

    protected function rule(User $boss, string $kind, array $steps, int $min = 0): void
    {
        $this->in($boss);
        Rule::updateOrCreate(['kind' => $kind], ['on' => (bool) $steps, 'min' => $min, 'steps' => $steps ?: ['admin']]);
    }

    protected function branch(User $boss, string $name = 'Utara'): Location
    {
        $this->in($boss);

        return Location::create(['name' => $name, 'kind' => 'branch', 'stocked' => true]);
    }
}
