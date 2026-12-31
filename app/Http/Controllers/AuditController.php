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

    public function index(Request $r)
    {
        $a = $this->open();
        $by = $a ? Asset::alive()->selectRaw('location_id, count(*) n, sum(case when exists (select 1 from audit_finds f where f.audit_id = ? and f.asset_id = assets.id) then 1 else 0 end) got', [$a->id])->groupBy('location_id')->get()->keyBy('location_id') : collect();

        return view('audit.index', ['a' => $a, 'total' => Asset::alive()->count(), 'got' => $by->sum('got'), 'all' => $by->sum('n'), 'by' => $by, 'places' => Location::whereIn('id', $by->keys())->orderBy('name')->get(),
            'finds' => $a ? $a->finds()->with(['asset.location', 'by'])->latest('id')->take(8)->get() : collect(), 'past' => Audit::whereNotNull('closed_at')->withCount('finds')->with('by')->latest('id')->take(6)->get()]);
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
