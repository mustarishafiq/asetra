<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\Audit;
use App\Models\AuditFind;
use App\Models\Location;
use App\Support\Sheet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AuditController extends Controller
{
    private function open(): ?Audit
    {
        return Audit::whereNull('closed_at')->latest('id')->first();
    }

    /** Jumlah dan yang dah dijumpai bagi setiap lokasi. */
    private function by(?Audit $a)
    {
        return Asset::alive()->selectRaw('location_id, count(*) n, sum(case when exists (select 1 from audit_finds f where f.audit_id = ? and f.asset_id = assets.id) then 1 else 0 end) got', [$a?->id ?? 0])->groupBy('location_id')->get()->keyBy('location_id');
    }

    public function index(Request $r)
    {
        $a = $this->open();
        $by = $this->by($a);
        $places = Location::whereIn('id', $by->keys())->orderByRaw("kind = 'hq' desc")->orderBy('name')->get();
        $at = $places->firstWhere('id', $r->integer('at')) ?? $places->first() ?? Location::first();
        $rows = null;
        if ($a) {
            $got = fn ($q) => $q->selectRaw('max(id)')->from('audit_finds')->whereColumn('asset_id', 'assets.id')->where('audit_id', $a->id);
            $show = $r->input('show');
            // Yang baru diimbas di atas, kemudian yang belum dijumpai.
            $rows = Asset::alive()->where('location_id', $at->id)->select('assets.*')->selectSub($got, 'got')->when(cari($r) !== '', fn ($q) => $q->where(fn ($w) => $w->whereRaw("name like ? escape '!'", [seperti(cari($r))])->orWhereRaw("tag like ? escape '!'", [seperti(cari($r))])))
                ->when($show === 'got', fn ($q) => $q->whereExists(fn ($x) => $got($x)->groupBy('asset_id')))->when($show === 'left', fn ($q) => $q->whereNotExists(fn ($x) => $got($x)->groupBy('asset_id')))
                ->orderByRaw('got is null')->orderByDesc('got')->orderBy('name')->orderBy('id')->paginate(7)->withQueryString();
        }

        return view('audit.index', ['a' => $a, 'at' => $at, 'rows' => $rows, 'total' => $by->sum('n'), 'got' => $by->sum('got'), 'all' => $by->sum('n'), 'by' => $by, 'places' => $places,
            'past' => Audit::whereNotNull('closed_at')->withCount('finds')->with('by')->latest('id')->take(6)->get()]);
    }

    public function places(Request $r)
    {
        $by = $this->by($this->open() ?? abort(404));

        return view('audit.places', ['by' => $by, 'at' => $r->integer('at'), 'places' => Location::whereIn('id', $by->keys())->orderByRaw("kind = 'hq' desc")->orderBy('name')->get()]);
    }

    public function start(Request $r)
    {
        DB::transaction(fn () => $this->open() ?? Audit::create(['by_id' => $r->user()->id, 'total' => Asset::alive()->count()]));

        return siap(__('Audit started. Scan each device.'), route('audit'));
    }

    /** Satu imbasan. Dijawab dengan JSON supaya kamera terus terbuka. */
    public function find(Request $r)
    {
        $a = $this->open() ?? abort(404);
        $code = $r->validate(['code' => 'required|string|max:300'])['code'];
        $code = preg_match('~/q/([a-z0-9]{12})\b~i', $code, $m) ? $m[1] : trim($code);
        $x = Asset::with('location')->where(fn ($q) => $q->where('code', strtolower($code))->orWhere('tag', strtoupper($code)))->first();
        if (! $x || $x->status === 'retired') {
            return response()->json(['message' => $x ? __(':what is retired.', ['what' => $x->tag]) : __('No asset has this code.')], 422);
        }
        $new = AuditFind::firstOrCreate(['audit_id' => $a->id, 'asset_id' => $x->id], ['by_id' => $r->user()->id])->wasRecentlyCreated;

        return response()->json(['new' => $new, 'name' => $x->name, 'tag' => $x->tag, 'place' => $x->location->name, 'art' => "i-$x->kind", 'message' => $new ? __('Found') : __('Already scanned')]);
    }

    public function close()
    {
        $a = $this->open() ?? abort(404);
        $a->update(['closed_at' => now(), 'total' => Asset::alive()->count()]);

        return siap(__('Audit finished.'), route('audit'));
    }

    public function missing(Audit $audit)
    {
        return Sheet::csv('not-found', [__('Tag'), __('Name'), __('Location'), __('Holder'), __('Status')], Asset::alive()->whereNotIn('id', $audit->finds()->select('asset_id'))->where('created_at', '<=', $audit->closed_at ?? now())->with(['location', 'user'])->orderBy('tag')->get()->map(fn ($a) => [$a->tag, $a->name, $a->location->name, $a->user?->name, $a->badge()[0]]));
    }
}
