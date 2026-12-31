<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Support\Report;
use App\Support\Sheet;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class ReportController extends Controller
{
    public function index(Request $r)
    {
        $x = Report::make($r);
        $n = 25;
        $p = max(1, min($r->integer('page', 1), (int) ceil(count($x['table']['rows']) / $n) ?: 1));

        return view('reports.index', $x + [
            'places' => Location::orderBy('name')->pluck('name', 'id'), 'keep' => $r->only('tab', 'per', 'from', 'to', 'place'),
            'page' => (new LengthAwarePaginator(array_slice($x['table']['rows'], ($p - 1) * $n, $n), count($x['table']['rows']), $n, $p, ['path' => $r->url()]))->withQueryString(),
        ]);
    }

    public function export(Request $r)
    {
        $x = Report::make($r);
        $t = $x['table'];
        $cell = fn ($v, $k) => $k === 'rm' ? ($v === null ? null : Sheet::rm($v)) : ($k === 'pct' ? ($v === null ? null : $v.'%') : $v);
        $rows = array_map(fn ($y) => array_map($cell, $y['cells'], array_column($t['head'], 1)), $t['rows']);
        if ($t['sum'] ?? null) {
            $rows[] = array_map($cell, $t['sum'], array_column($t['head'], 1));
        }

        return Sheet::csv('report-'.$x['tab'], array_column($t['head'], 0), $rows);
    }
}
