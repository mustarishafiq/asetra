<?php

namespace App\Http\Controllers;

use App\Models\Ask;
use App\Models\Asset;
use App\Models\Licence;
use App\Models\Location;
use App\Models\User;
use App\Support\Desk;
use App\Support\Post;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class AskController extends Controller
{
    /** Barang kosong yang boleh diminta sendiri oleh staf. */
    public function create(Request $r)
    {
        $q = cari($r);
        $lic = $r->input('what') === 'licence';
        $me = $r->user();

        return view('request', ['lic' => $lic, 'me' => $me, 'places' => Location::orderBy('name')->get(), 'steps' => fn ($cost) => Desk::steps($lic ? 'licence' : 'device', $cost), 'rows' => $lic
            ? Licence::whereRaw("name like ? escape '!'", [seperti($q)])->whereDoesntHave('users', fn ($u) => $u->whereKey($me->id))->withCount(['users', 'asks as waiting' => fn ($a) => $a->where('status', 'wait')])->orderBy('name')->paginate(24)->withQueryString()
            : Asset::ready()->whereRaw("name like ? escape '!'", [seperti($q)])->when($r->integer('place'), fn ($x, $id) => $x->where('location_id', $id))
                ->when(is_string($r->input('kind')) && isset(config('asetra.kinds')[$r->input('kind')]), fn ($x) => $x->where('kind', $r->input('kind')))->with('location')->orderBy('name')->paginate(24)->withQueryString()]);
    }

    /** Admin boleh minta bagi pihak orang lain. Orang lain untuk diri sendiri sahaja. */
    private function who(Request $r): User
    {
        if (! $r->user()->isAdmin()) {
            return $r->user();
        }
        $r->validate(['user_id' => 'required|integer'], ['user_id.required' => __('Choose a person.')]);

        return User::ours()->where('active', true)->find($r->integer('user_id')) ?? throw ValidationException::withMessages(['user_id' => __('Choose a person.')]);
    }

    private static function sent(Ask $a, string $done, string $go)
    {
        return siap($a->status === 'yes' ? $done : __('Sent for approval.'), $go);
    }

    public function device(Request $r, Asset $asset)
    {
        $d = $r->validate(['keep' => 'nullable|boolean', 'due_on' => 'required_unless:keep,1|nullable|date|after_or_equal:today|before:+3 years']);
        $u = $this->who($r);
        $a = Desk::device($asset, $u, $r->boolean('keep') ? null : Carbon::parse($d['due_on']));

        return self::sent($a, __('Handed to :who.', ['who' => $u->name]), $r->user()->isAdmin() ? route('assets.show', $asset) : route('approvals'));
    }

    public function licence(Request $r, Licence $licence)
    {
        $u = $this->who($r);
        $a = Desk::licence($licence, $u);

        return self::sent($a, __(':who can use :what now.', ['who' => $u->name, 'what' => $licence->name]), $r->user()->isAdmin() ? route('licences.show', $licence) : route('approvals'));
    }

    public function index(Request $r)
    {
        $me = $r->user();
        $mine = Desk::mine($me);
        $tabs = $me->role === 'staff' ? ['open', 'closed'] : ['mine', 'open', 'closed'];
        $turn = in_array($r->input('turn'), $tabs, true) ? $r->input('turn') : ($mine->isNotEmpty() ? 'mine' : 'open');
        // Bukan admin hanya nampak permohonan sendiri dan yang menunggu keputusannya.
        $see = fn ($q) => $me->isAdmin() ? $q : $q->where(fn ($w) => $w->where('user_id', $me->id)->orWhere('by_id', $me->id));
        $q = cari($r);
        $rows = Ask::query()->when(is_string($r->input('kind')) && isset(config('asetra.rules')[$r->input('kind')]), fn ($x) => $x->where('kind', $r->input('kind')))
            ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->whereHas('user', fn ($u) => $u->whereRaw("name like ? escape '!'", [seperti($q)]))->orWhereHas('asset', fn ($u) => $u->whereRaw("name like ? escape '!'", [seperti($q)]))->orWhereHas('licence', fn ($u) => $u->whereRaw("name like ? escape '!'", [seperti($q)]))->orWhereHas('lines.item', fn ($u) => $u->whereRaw("name like ? escape '!'", [seperti($q)]))));
        $rows = match ($turn) {
            'mine' => $rows->whereIn('id', $mine->pluck('id'))->oldest('id'), 'open' => $see($rows)->where('status', 'wait')->oldest('id'), default => $see($rows)->where('status', '!=', 'wait')->latest('closed_at')->latest('id')
        };

        return view('asks.index', ['rows' => $rows->with(['user', 'by', 'asset', 'licence', 'location', 'to', 'lines.item'])->paginate(20)->withQueryString(), 'turn' => $turn, 'tabs' => $tabs, 'me' => $me,
            'n' => ['mine' => $mine->count(), 'open' => $see(Ask::where('status', 'wait'))->count()], 'mine' => $mine->pluck('id')]);
    }

    public function show(Request $r, Ask $ask)
    {
        $me = $r->user();
        $ask->load(['user', 'by', 'asset.location', 'licence', 'location', 'to', 'lines.item']);
        $may = Desk::mayDecide($me, $ask);
        abort_unless($may || $me->isAdmin() || in_array($me->id, [$ask->user_id, $ask->by_id], true) || collect($ask->steps)->contains('by', $me->id), 404);

        return view('asks.show', ['a' => $ask, 'may' => $may, 'me' => $me, 'next' => $ask->status === 'wait' ? Desk::approvers($ask) : collect()]);
    }

    public function yes(Request $r, Ask $ask)
    {
        $ask->step = $r->integer('step', $ask->step);
        Desk::approve($ask, $r->user());

        return siap(__('Approved.'), route('approvals'));
    }

    public function no(Request $r, Ask $ask)
    {
        $d = $r->validate(['why' => 'nullable|string|max:300']);
        Desk::reject($ask, $r->user(), $d['why'] ?? null);

        return siap(__('Rejected.'), route('approvals'));
    }

    /** Beberapa permohonan sekali gus. Yang dah diputuskan orang lain dilangkau. */
    public function all(Request $r)
    {
        $d = $r->validate(['ids' => 'required|array|max:200', 'ids.*' => 'integer'], ['ids.required' => __('Tick at least one request.')]);
        $ok = 0;
        foreach (Ask::whereIn('id', $d['ids'])->where('status', 'wait')->oldest('id')->get() as $a) {
            try {
                Desk::approve($a, $r->user());
                $ok++;
            } catch (ValidationException) {
            }
        }
        $left = count($d['ids']) - $ok;

        return siap(trans_choice('{0} Nothing was approved.|{1} 1 request approved.|[2,*] :n requests approved.', $ok, ['n' => $ok]).($left ? ' '.__(':n were already decided or cannot be approved now.', ['n' => $left]) : ''), route('approvals'));
    }

    public function cancel(Request $r, Ask $ask)
    {
        abort_unless($r->user()->isAdmin() || in_array($r->user()->id, [$ask->user_id, $ask->by_id], true), 404);
        Desk::cancel($ask);

        return siap(__('Request cancelled.'), route('approvals', ['turn' => 'open']));
    }

    public function nudge(Request $r, Ask $ask)
    {
        abort_unless($r->user()->isAdmin() || in_array($r->user()->id, [$ask->user_id, $ask->by_id], true), 404);
        $ask->status === 'wait' || Desk::no('ask', __('This request was already decided.'));
        $ask->nudged_at?->gt(now()->subHours(12)) && Desk::no('ask', __('A reminder was already sent today.'));
        $ask->update(['nudged_at' => now()]);
        Post::waiting($ask->load(['user', 'asset', 'licence', 'location', 'to', 'lines.item']));

        return siap(__('Reminder sent.'), route('approvals', ['turn' => 'open']));
    }
}
