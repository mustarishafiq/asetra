<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Exception\OpenSpoutException;
use OpenSpout\Reader\CSV\Reader as Csv;
use OpenSpout\Reader\XLSX\Reader as Xlsx;

class Sheet
{
    /** @param iterable<array> $rows */
    public static function csv(string $name, array $head, iterable $rows)
    {
        return response()->streamDownload(function () use ($head, $rows) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF");
            fputcsv($f, $head, escape: '');
            foreach ($rows as $r) {
                // Teks yang bermula dengan = boleh jadi formula dalam Excel.
                fputcsv($f, array_map(fn ($v) => is_string($v) && ! is_numeric($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v, $r), escape: '');
            }
            fclose($f);
        }, $name.'-'.today()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Sen kepada nombor biasa supaya boleh dijumlah dalam Excel. */
    public static function rm(int $sen): string
    {
        return number_format($sen / 100, 2, '.', '');
    }

    /** @return list<array<string,string>> baris pertama jadi nama lajur */
    public static function read(UploadedFile $f, int $max): array
    {
        $x = strtolower($f->getClientOriginalExtension()) === 'xlsx' ? new Xlsx : new Csv;
        $out = [];
        $head = null;
        try {
            $x->open($f->getRealPath());
            foreach ($x->getSheetIterator() as $s) {
                foreach ($s->getRowIterator() as $row) {
                    $v = array_map(fn ($c) => $c instanceof \DateTimeInterface ? $c->format('Y-m-d') : trim((string) (is_float($c) && floor($c) === $c ? (int) $c : $c)), $row->toArray());
                    if ($head === null) {
                        $head = array_map(fn ($h) => preg_replace('/[^a-z]/', '', strtolower($h)), $v);

                        continue;
                    }
                    if (implode('', $v) === '') {
                        continue;
                    }
                    $out[] = array_combine($head, array_slice(array_pad($v, count($head), ''), 0, count($head)));
                    count($out) > $max && Desk::no('file', __('This file has more than :n rows. Split it into smaller files.', ['n' => number_format($max)]));
                }
                break;
            }
        } catch (OpenSpoutException|\ValueError $e) {
            Desk::no('file', __('This file cannot be read. Save it as .xlsx or .csv and try again.'));
        } finally {
            $x->close();
        }

        return $out;
    }
}
