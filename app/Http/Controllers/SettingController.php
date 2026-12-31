<?php

namespace App\Http\Controllers;

use App\Models\Ask;
use App\Models\Asset;
use App\Models\Location;
use App\Models\Rule as Approval;
use App\Models\Stock;
use App\Models\Team;
use App\Models\User;
use App\Notifications\Letter;
use App\Support\Desk;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SettingController extends Controller
{
    // ---------- kelulusan ----------

    public function rules()
    {
        return view('settings.rules', ['rules' => Approval::get()->keyBy('kind'), 'n' => User::ours()->where('active', true)->selectRaw('role, count(*) n')->groupBy('role')->pluck('n', 'role'), 'wait' => Ask::where('status', 'wait')->selectRaw('kind, count(*) n')->groupBy('kind')->pluck('n', 'kind')]);
    }

    public function saveRule(Request $r, string $kind)
    {
        abort_unless(isset(config('asetra.rules')[$kind]), 404);
        $d = $r->validate(['on' => 'nullable|boolean', 'min' => 'nullable|numeric|min:0|max:1000000', 'steps' => 'required_if:on,1|array|max:4', 'steps.*' => ['distinct', Rule::in(['branch', 'hod', 'finance', 'gm', 'admin'])]], ['steps.required_if' => __('Add at least one approver.'), 'steps.*.distinct' => __('Each approver can only appear once.')]);
        Approval::updateOrCreate(['kind' => $kind], ['on' => $r->boolean('on'), 'min' => sen($d['min'] ?? 0), 'steps' => array_values($d['steps'] ?? ['admin'])]);

        return siap(__('Approval setting saved.'));
    }

    // ---------- staf ----------

    public function staff(Request $r)
    {
        return view('settings.staff', ['rows' => User::ours()->seek(cari($r))->when($r->input('role'), fn ($q, $x) => $x === 'off' ? $q : $q->where('role', is_string($x) ? $x : ''))->where('active', $r->input('role') !== 'off')
            ->when($r->input('role') !== 'off' && $r->integer('place'), fn ($q) => $q->where('location_id', $r->integer('place')))->with(['location', 'assets' => fn ($a) => $a->orderBy('kind')])->withCount(['assets', 'licences'])->orderBy('name')->paginate(25)->withQueryString(), 'places' => Location::orderBy('name')->get(), 'total' => User::ours()->where('active', true)->count(), 'room' => $r->user()->team->room('staff')]);
    }

    public function newStaff()
    {
        return view('settings.person', ['u' => new User(['role' => 'staff']), 'places' => Location::orderBy('name')->get(), 'depts' => $this->depts()]);
    }

    public function editStaff(User $user)
    {
        return view('settings.person', ['u' => $user, 'places' => Location::orderBy('name')->get(), 'depts' => $this->depts()]);
    }

    private function depts()
    {
        return PeopleController::depts()->concat(config('asetra.departments'))->unique()->values();
    }

    private function person(Request $r, ?User $u = null): array
    {
        $r->merge(['email' => is_string($r->input('email')) ? Str::lower(trim($r->input('email'))) : null]);
        $team = $r->user()->team_id;

        return $r->validate([
            'name' => 'required|string|max:80', 'staff_no' => ['nullable', 'string', 'max:30', Rule::unique('users')->where('team_id', $team)->ignore($u)], 'email' => ['nullable', 'required_unless:role,staff', 'email', 'max:190', Rule::unique('users')->ignore($u)],
            'department' => 'nullable|required_if:role,hod|string|max:60', 'role' => ['required', Rule::in(array_keys(config('asetra.roles')))], 'location_id' => ['nullable', 'required_if:role,branch', Rule::exists('locations', 'id')->where('team_id', $team)],
        ], ['email.required_unless' => __('This role needs an email to log in.'), 'department.required_if' => __('Choose the department this person heads.'), 'location_id.required_if' => __('Choose the branch this person manages.')]);
    }

    public function addStaff(Request $r)
    {
        $d = $this->person($r) + ['email' => null];
        $u = DB::transaction(function () use ($r, $d) {
            $r->user()->team->room('staff') === 0 && Desk::no('name', __('Your plan is full. Change the plan to add more staff.'));

            return User::create($d + ['team_id' => $r->user()->team_id]);
        });
        if (! $u->email) {
            return siap(__(':who added.', ['who' => $u->name]), route('settings.staff'));
        }

        return $this->invite($u);
    }

    public function saveStaff(Request $r, User $user)
    {
        $d = $this->person($r, $user);
        $user->isAdmin() && $d['role'] !== 'admin' && $this->keepAdmin($user);
        // E-mel log masuk yang bertukar membatalkan pautan jemputan lama.
        $user->update($d + ($user->email !== $d['email'] ? ['invite_hash' => null] : []));

        return siap(__('Changes saved.'));
    }

    private function keepAdmin(User $u): void
    {
        User::ours()->where('role', 'admin')->where('active', true)->where('id', '!=', $u->id)->whereNotNull('password')->exists() || Desk::no('role', __('At least one IT admin must stay.'));
    }

    /** Pautan dihantar melalui e-mel, dan ditunjuk sekali untuk disalin. */
    public function invite(User $user)
    {
        $user->email || Desk::no('email', __('Add an email first.'));
        $user->active && ! $user->password || Desk::no('email', __(':who can already log in.', ['who' => $user->name]));
        $url = $user->newInvite();
        rescue(fn () => $user->load('team')->notify(new Letter(['You are invited to :team', ['team' => $user->team->name]], [['Set a password to see your devices and send requests.', []]], 'Set password', $url)));
        session()->flash('link', $url);

        return siap(__('Invitation ready for :who.', ['who' => $user->name]), route('settings.staff'));
    }

    public function off(Request $r, User $user)
    {
        if (! $user->active) {
            $r->user()->team->room('staff') === 0 && Desk::no('name', __('Your plan is full. Change the plan to add more staff.'));
            $user->update(['active' => true]);

            return siap(__(':who is active again.', ['who' => $user->name]));
        }
        $user->is($r->user()) && Desk::no('name', __('You cannot close your own account.'));
        $user->isAdmin() && $this->keepAdmin($user);
        $n = $user->assets()->count();
        $n && Desk::no('name', trans_choice('{1} :who still has 1 device. Take it back first.|[2,*] :who still has :n devices. Take them back first.', $n, ['who' => $user->name, 'n' => $n]));
        DB::transaction(function () use ($user) {
            foreach (Ask::where('user_id', $user->id)->where('status', 'wait')->get() as $a) {
                Desk::cancel($a);
            }
            $user->licences()->detach();
            $user->forceFill(['active' => false, 'invite_hash' => null, 'remember_token' => null])->save();
            DB::table('sessions')->where('user_id', $user->id)->delete();
        });

        return siap(__(':who was closed. Their history is kept and licence seats are free.', ['who' => $user->name]));
    }

    // ---------- lokasi ----------

    public function locations(Request $r)
    {
        $q = cari($r);

        return view('settings.locations', ['rows' => Location::whereRaw("name like ? escape '!'", [seperti($q)])->withCount(['assets' => fn ($a) => $a->alive()])->orderByRaw("kind = 'hq' desc")->orderBy('name')->get(), 'staff' => User::ours()->where('active', true)->selectRaw('location_id, count(*) n')->groupBy('location_id')->pluck('n', 'location_id'), 'total' => Location::count(), 'room' => $r->user()->team->room('locations')]);
    }

    public function newLocation()
    {
        return view('settings.location', ['l' => new Location(['kind' => 'branch', 'stocked' => true])]);
    }

    public function editLocation(Location $location)
    {
        return view('settings.location', ['l' => $location]);
    }

    private function place(Request $r, ?Location $l = null): array
    {
        return $r->validate(['name' => ['required', 'string', 'max:60', Rule::unique('locations')->where('team_id', $r->user()->team_id)->ignore($l)], 'kind' => ['required', Rule::in(array_keys(config('asetra.places')))]]) + ['stocked' => $r->boolean('stocked')];
    }

    public function addLocation(Request $r)
    {
        $d = $this->place($r);
        $r->user()->team->room('locations') === 0 && Desk::no('name', __('Your plan is full. Change the plan to add more locations.'));
        Location::create($d);

        return siap(__(':what added.', ['what' => $d['name']]), route('settings.locations'));
    }

    public function saveLocation(Request $r, Location $location)
    {
        $d = $this->place($r, $location);
        ! $d['stocked'] && $location->stocked && $this->emptyShelves($location);
        $location->update($d);

        return siap(__('Changes saved.'));
    }

    private function emptyShelves(Location $l): void
    {
        Stock::where('location_id', $l->id)->where('qty', '>', 0)->exists() && Desk::no('stocked', __('There is still stationery here. Move it to another place first.'));
    }

    public function dropLocation(Location $location)
    {
        Asset::where('location_id', $location->id)->exists() && Desk::no('name', __('There are still devices here. Move them to another place first.'));
        $this->emptyShelves($location);
        Location::count() < 2 && Desk::no('name', __('At least one location must stay.'));
        Ask::where('status', 'wait')->where(fn ($q) => $q->where('location_id', $location->id)->orWhere('to_id', $location->id))->exists() && Desk::no('name', __('A request for this place is waiting. Decide it first.'));
        $location->delete();

        return siap(__(':what deleted.', ['what' => $location->name]), route('settings.locations'));
    }

    // ---------- jenama ----------

    public function brand(Request $r)
    {
        return view('settings.brand', ['t' => $r->user()->team]);
    }

    public function saveBrand(Request $r)
    {
        $t = $r->user()->team;
        $d = $r->validate(['name' => 'required|string|max:80', 'brand' => 'nullable|string|max:40', 'colour' => ['required', Rule::in(array_keys(config('asetra.colours')))], 'logo' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:1024|dimensions:max_width=3000,max_height=3000']);
        unset($d['logo']);
        $d['brand'] ??= null;
        if ($r->hasFile('logo') || $r->boolean('nologo')) {
            $t->logo && Storage::disk('local')->delete($t->logo);
            $d['logo'] = $r->hasFile('logo') ? $r->file('logo')->store("logos/$t->id", 'local') : null;
        }
        $t->update($d);

        return siap(__('Brand saved.'));
    }

    /** Logo syarikat sendiri sahaja. Pemilik sistem boleh lihat semua. */
    public function logo(Request $r, Team $team)
    {
        abort_unless($team->logo && ($team->id === $r->user()->team_id || $r->user()->operator) && Storage::disk('local')->exists($team->logo), 404);

        return Storage::disk('local')->response($team->logo, null, ['Cache-Control' => 'private, max-age=86400']);
    }
}
