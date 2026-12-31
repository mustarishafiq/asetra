<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\Repair;
use App\Models\Supplier;
use App\Support\Desk;
use App\Support\Sheet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RepairController extends Controller
{
    public function index(Request $r)
    {
        $q = cari($r);
        $base = fn (string $s) => Repair::where('status', $s)->with(['asset.location'])->when($s === 'done', fn ($x) => $x->where('done_at', '>', now()->subDays(30))->latest('done_at'), fn ($x) => $x->oldest('id'))
            ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->whereRaw("problem like ? escape '!'", [seperti($q)])->orWhereHas('asset', fn ($a) => $a->whereRaw("(name like ? escape '!' or tag like ? escape '!')", [seperti($q), seperti($q)])->orWhereHas('location', fn ($l) => $l->whereRaw("name like ? escape '!'", [seperti($q)])))));
        $take = min(500, max(6, $r->integer('n', 6)));
        $cols = [];
        foreach (['new' => [__('Needs repair'), 'alert', 'amber'], 'doing' => [__('Being repaired'), 'wrench', 'blue'], 'done' => [__('Done in the last 30 days'), 'check', 'green']] as $k => $c) {
            $cols[$k] = ['c' => $c, 'n' => $base($k)->count(), 'rows' => $base($k)->take($take)->get()];
        }

        return view('repairs.index', ['cols' => $cols, 'take' => $take]);
    }

    public function export()
    {
        $say = ['new' => __('Needs repair'), 'doing' => __('Being repaired'), 'done' => __('Done')];

        return Sheet::csv('repairs', [__('Tag'), __('Name'), __('Location'), __('Problem'), __('Status'), __('Repaired by'), __('Reported on'), __('Started on'), __('Done on'), __('Cost')],
            Repair::with(['asset.location', 'supplier'])->orderBy('id')->lazy()->map(fn ($x) => [$x->asset->tag, $x->asset->name, $x->asset->location->name, $x->problem, $say[$x->status], $x->supplier?->name, $x->created_at->toDateString(), $x->started_at?->toDateString(), $x->done_at?->toDateString(), Sheet::rm($x->cost)]));
    }

    public function create(Asset $asset)
    {
        return view('repairs.new', ['a' => $asset]);
    }

    public function store(Request $r, Asset $asset)
    {
        $d = $r->validate(['problem' => 'required|string|max:200']);
        DB::transaction(function () use ($asset, $d) {
            Asset::whereKey($asset->id)->lockForUpdate()->first();
            $asset->repair()->exists() && Desk::no('problem', __('A problem was already reported for this device.'));
            in_array($asset->status, ['retired', 'pending'], true) && Desk::no('problem', __('This device cannot be repaired right now.'));
            $asset->repairs()->create($d + ['team_id' => $asset->team_id, 'by_id' => auth()->id()]);
            $asset->log('fault', note: $d['problem']);
        });

        return siap(__('Added to the repair list.'), route('repairs'));
    }

    public function show(Repair $repair)
    {
        return view('repairs.show', ['x' => $repair->load(['asset.location', 'asset.user', 'by', 'supplier'])]);
    }

    public function update(Request $r, Repair $repair)
    {
        $d = $r->validate(['do' => 'required|in:start,done,drop', 'cost' => 'nullable|numeric|min:0|max:1000000']);
        DB::transaction(function () use ($r, $repair, $d) {
            $x = Repair::whereKey($repair->id)->lockForUpdate()->with('asset')->firstOrFail();
            $a = $x->asset;
            $x->status === ['start' => 'new', 'done' => 'doing', 'drop' => 'new'][$d['do']] || Desk::no('do', __('This repair was already updated. Refresh the page.'));
            if ($d['do'] === 'drop') {
                $x->delete();
            } elseif ($d['do'] === 'start') {
                $a->status === 'pending' && Desk::no('do', __('This device is waiting for approval. Decide the request first.'));
                $x->update(['status' => 'doing', 'started_at' => now(), 'supplier_id' => Supplier::from($r, 'repairs')]);
                $a->update(['status' => 'repair']);
                $a->log('repair');
            } else {
                $x->update(['status' => 'done', 'done_at' => now(), 'cost' => sen($d['cost'] ?? 0), 'supplier_id' => Supplier::from($r, 'repairs')]);
                // Peranti kembali kepada pemegang asal kalau ada.
                $a->update(['status' => $a->user_id ? 'used' : 'free']);
                $a->log('fixed');
            }
        });

        return siap(['start' => __('Repair started.'), 'done' => __('Repair done.'), 'drop' => __('Removed from the repair list.')][$d['do']], route('repairs'));
    }
}
