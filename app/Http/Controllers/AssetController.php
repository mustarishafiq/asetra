<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\Location;
use App\Models\Supplier;
use App\Models\User;
use App\Notifications\Letter;
use App\Support\Desk;
use App\Support\Post;
use App\Support\Sheet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AssetController extends Controller
{
    public function index(Request $r)
    {
        $groups = Asset::alive()->selectRaw('kind, count(*) n')->groupBy('kind')->pluck('n', 'kind');

        return view('assets.index', [
            'rows' => $this->filter($r)->with(['location', 'user', 'repair'])->paginate($r->input('view') === 'table' ? 25 : 20)->withQueryString(),
            'groups' => collect(config('asetra.groups'))->map(fn ($g, $k) => $groups->filter(fn ($n, $kind) => config("asetra.kinds.$kind.1") === $k)->sum()), 'places' => Location::orderBy('name')->get(), 'from' => $r->integer('supplier') ? Supplier::find($r->integer('supplier')) : null,
        ]);
    }

    private function filter(Request $r)
    {
        $q = cari($r);
        $kinds = array_keys(array_filter(config('asetra.kinds'), fn ($k) => $k[1] === $r->input('group')));

        return Asset::query()->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->whereRaw("name like ? escape '!'", [seperti($q)])->orWhereRaw("tag like ? escape '!'", [seperti($q)])->orWhereRaw("serial like ? escape '!'", [seperti($q)])->orWhereHas('user', fn ($u) => $u->whereRaw("name like ? escape '!'", [seperti($q)]))))
            ->when($kinds, fn ($x) => $x->whereIn('kind', $kinds))->when($r->integer('place'), fn ($x, $id) => $x->where('location_id', $id))->when($r->integer('supplier'), fn ($x, $id) => $x->where('supplier_id', $id))
            ->when(true, fn ($x) => match ($r->input('status')) {
                'late' => $x->late(), 'free', 'pending', 'used', 'repair', 'retired' => $x->where('status', $r->input('status')), default => $x->alive()
            })->orderByDesc('id');
    }

    public function export(Request $r)
    {
        return Sheet::csv('assets', [__('Tag'), __('Name'), __('Type'), __('Status'), __('Location'), __('Holder'), __('Staff no.'), __('Serial no.'), __('Supplier'), __('Bought on'), __('Purchase price'), __('Current value'), __('Return date')],
            $this->filter($r)->with(['location', 'user', 'supplier'])->lazy()->map(fn ($a) => [$a->tag, $a->name, __(config("asetra.kinds.$a->kind.0")), $a->badge()[0], $a->location->name, $a->user?->name, $a->user?->staff_no, $a->serial, $a->supplier?->name, $a->bought_on?->toDateString(), Sheet::rm($a->price), Sheet::rm($a->value()), $a->due_on?->toDateString()]));
    }

    /** Pelekat QR untuk dicetak pada kertas A4. */
    public function labels(Request $r)
    {
        $ids = array_filter(array_map('intval', explode(',', is_string($r->input('ids')) ? $r->input('ids') : '')));

        return view('assets.labels', ['rows' => ($ids ? Asset::whereIn('id', $ids) : $this->filter($r))->reorder('tag')->take(500)->get(), 'team' => $r->user()->team]);
    }

    public function create(Request $r)
    {
        $m = in_array($r->input('what'), ['device', 'licence', 'stationery'], true) ? $r->input('what') : 'device';

        return view('add', ['what' => $m, 'places' => Location::orderBy('name')->get(), 'room' => $r->user()->team->room('assets')]);
    }

    private function rules(?Asset $a = null): array
    {
        return [
            'name' => 'required|string|max:80', 'kind' => ['required', Rule::in(array_keys(config('asetra.kinds')))], 'price' => 'required|numeric|min:0|max:10000000',
            'location_id' => ['required', Rule::exists('locations', 'id')->where('team_id', auth()->user()->team_id)], 'serial' => 'nullable|string|max:80', 'bought_on' => 'nullable|date|before_or_equal:today', 'warranty_on' => 'nullable|date',
            'life' => 'nullable|integer|min:1|max:30', 'note' => 'nullable|string|max:500', 'tag' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9][A-Za-z0-9\-\/.]*$/', Rule::unique('assets')->where('team_id', auth()->user()->team_id)->ignore($a)],
        ];
    }

    public function store(Request $r)
    {
        $d = $r->validate($this->rules() + ['count' => 'nullable|integer|min:1|max:50']);
        $n = $d['count'] ?? 1;
        unset($d['count']);
        $ids = DB::transaction(function () use ($r, $d, $n) {
            $from = Supplier::from($r, 'devices');
            $room = $r->user()->team->room('assets');
            $room !== null && $n > $room && Desk::no('name', __('Your plan has room for :n more assets. Change the plan to add more.', ['n' => $room]));
            $n > 1 && ! empty($d['tag']) && Desk::no('tag', __('Leave the tag empty to add several at once.'));
            $ids = [];
            for ($i = 1; $i <= $n; $i++) {
                $a = Asset::create(['price' => sen($d['price']), 'tag' => ($d['tag'] ?? null) ? strtoupper($d['tag']) : Asset::nextTag($d['kind']), 'name' => $d['name'].($n > 1 ? " $i" : ''), 'life' => $d['life'] ?? config("asetra.kinds.$d[kind].3"), 'bought_on' => $d['bought_on'] ?? today(), 'supplier_id' => $from] + $d);
                $a->log('add');
                $ids[] = $a->id;
            }

            return $ids;
        });

        return siap($n > 1 ? __(':n devices added.', ['n' => $n]) : __('Device added.'), route('assets'));
    }

    public function show(Asset $asset)
    {
        return view('assets.show', ['a' => $asset->load(['location', 'user.licences', 'repair', 'supplier']), 'events' => $asset->events()->with(['user', 'by'])->latest('id')->take(30)->get()]);
    }

    public function edit(Asset $asset)
    {
        return view('assets.edit', ['a' => $asset, 'places' => Location::orderBy('name')->get()]);
    }

    public function update(Request $r, Asset $asset)
    {
        $d = $r->validate(['tag' => ['required'] + $this->rules($asset)['tag']] + $this->rules($asset));
        $from = $asset->location_id;
        $asset->update(['price' => sen($d['price']), 'tag' => strtoupper($d['tag']), 'life' => $d['life'] ?? $asset->life, 'supplier_id' => Supplier::from($r, 'devices')] + $d);
        $asset->log($from !== $asset->location_id ? 'move' : 'edit', note: $from !== $asset->location_id ? $asset->location()->value('name') : null);

        return siap(__('Changes saved.'));
    }

    // ---------- serah dan pulang ----------

    public function give(Request $r, Asset $asset)
    {
        $who = $r->integer('who') ? User::ours()->where('active', true)->find($r->integer('who')) : null;

        return view('assets.give', ['a' => $asset, 'who' => $who, 'steps' => Desk::steps('device', $asset->price)]);
    }

    public function returning(Asset $asset)
    {
        abort_unless((bool) $asset->user_id, 404);

        return view('assets.back', ['a' => $asset->load(['user', 'location']), 'places' => Location::orderBy('name')->get()]);
    }

    public function back(Request $r, Asset $asset)
    {
        $d = $r->validate(['location_id' => ['required', Rule::exists('locations', 'id')->where('team_id', $asset->team_id)], 'problem' => 'nullable|string|max:200']);
        DB::transaction(function () use ($asset, $d) {
            $a = Asset::whereKey($asset->id)->whereNotNull('user_id')->lockForUpdate()->with(['user', 'repair'])->first() ?? Desk::no('location_id', __('This device was already returned.'));
            $a->log('back', $a->user);
            // Peranti yang sedang dibaiki kekal dalam servis selepas dilepaskan daripada pemegangnya.
            $a->update(['user_id' => null, 'lent_on' => null, 'due_on' => null, 'location_id' => $d['location_id'], 'status' => $a->status === 'repair' ? 'repair' : 'free']);
            if (! empty($d['problem']) && ! $a->repair) {
                $a->repairs()->create(['team_id' => $a->team_id, 'by_id' => auth()->id(), 'problem' => $d['problem']]);
                $a->log('fault', note: $d['problem']);
            }
        });

        return siap(__(':what was returned.', ['what' => $asset->name]));
    }

    public function extend(Request $r, Asset $asset)
    {
        $d = $r->validate(['due_on' => 'required|date|after_or_equal:today|before:+3 years']);
        abort_unless($asset->status === 'used', 404);
        $asset->update($d);
        $asset->log('extend', note: $asset->due_on->toDateString());

        return siap(__('Return date changed.'));
    }

    public function retire(Asset $asset)
    {
        if ($asset->status === 'retired') {
            $room = $asset->team_id ? auth()->user()->team->room('assets') : null;
            $room === 0 && Desk::no('asset', __('Your plan has room for :n more assets. Change the plan to add more.', ['n' => 0]));
            $asset->update(['status' => 'free']);
            $asset->log('revive');

            return siap(__(':what is back in service.', ['what' => $asset->name]));
        }
        $asset->status === 'free' || Desk::no('asset', __('Only a device that is available can be retired.'));
        DB::transaction(function () use ($asset) {
            $asset->repairs()->where('status', 'new')->delete();
            $asset->update(['status' => 'retired']);
            $asset->log('retire');
        });

        return siap(__(':what was retired. Its history is kept.', ['what' => $asset->name]));
    }

    public function loans(Request $r)
    {
        return view('assets.loans', ['rows' => $this->lent($r)->paginate(20)->withQueryString()]);
    }

    public function loansExport(Request $r)
    {
        return Sheet::csv('loans', [__('Tag'), __('Name'), __('Borrower'), __('Staff no.'), __('Department'), __('Location'), __('Handed over'), __('Return date'), __('Status')],
            $this->lent($r)->lazy()->map(fn ($a) => [$a->tag, $a->name, $a->user?->name, $a->user?->staff_no, $a->user?->department ? __($a->user->department) : null, $a->location->name, $a->lent_on?->toDateString(), $a->due_on->toDateString(), $a->dueText()]));
    }

    private function lent(Request $r)
    {
        $q = cari($r);

        return Asset::where('status', 'used')->whereNotNull('due_on')->with(['user', 'location'])
            ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->whereRaw("name like ? escape '!'", [seperti($q)])->orWhereRaw("tag like ? escape '!'", [seperti($q)])->orWhereHas('user', fn ($u) => $u->whereRaw("name like ? escape '!'", [seperti($q)]))))
            ->when($r->input('when') === 'late', fn ($x) => $x->late())->when($r->input('when') === 'week', fn ($x) => $x->whereBetween('due_on', [today(), today()->addDays(7)->endOfDay()]))->when($r->input('when') === 'later', fn ($x) => $x->whereDate('due_on', '>', today()->addDays(7)))
            ->orderBy('due_on')->orderBy('id');
    }

    public function nudge(Asset $asset)
    {
        $asset->load('user.team');
        abort_unless((bool) $asset->user, 404);
        $asset->user->email && $asset->user->password || Desk::no('asset', __(':who has no login yet, so no email can be sent.', ['who' => $asset->user->name]));
        self::remind($asset);

        return siap(__('A reminder was sent to :who.', ['who' => $asset->user->name]));
    }

    public static function remind(Asset $a): void
    {
        Post::send($a->user, new Letter(['Please return :what', ['what' => $a->name]], [[':what (:tag) was due back on :date.', ['what' => $a->name, 'tag' => $a->tag, 'date' => $a->due_on->format('d/m/Y')]], ['Return it to your IT admin, or ask for more time.', []]]));
    }

    // ---------- imbas ----------

    public function scanner()
    {
        return view('scan');
    }

    /** Kod QR pada pelekat, atau nombor aset yang ditaip. */
    public function scan(Request $r, string $code)
    {
        $a = Asset::where('code', strtolower($code))->orWhere('tag', strtoupper($code))->first();
        if (! $a) {
            return redirect()->route('scanner')->withErrors(['code' => __('No asset has this code.')]);
        }

        return $r->user()->isAdmin() ? redirect()->route('assets.show', $a) : view('assets.card', ['a' => $a->load('location')]);
    }
}
