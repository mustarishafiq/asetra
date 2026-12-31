<?php

namespace App\Support;

use App\Models\Ask;
use App\Models\User;
use App\Notifications\Letter;
use Illuminate\Support\Collection;

/** E-mel keluar. Pelayan e-mel yang bermasalah tak boleh menggagalkan kerja orang. */
class Post
{
    /** @param iterable<User>|User|null $to */
    public static function send(iterable|User|null $to, Letter $m): void
    {
        foreach ($to instanceof User ? [$to] : ($to ?? []) as $u) {
            $u->active && $u->email && $u->password && rescue(fn () => $u->loadMissing('team')->notify($m));
        }
    }

    public static function waiting(Ask $a): void
    {
        self::send(Desk::approvers($a), new Letter(['Approval needed: :what', ['what' => $a->title()]], [[':who is waiting for your approval.', ['who' => $a->user->name]], $a->title().', '.$a->sub()], 'Review approvals', route('approvals')));
    }

    public static function decided(Ask $a): void
    {
        $yes = $a->status === 'yes';
        self::send(self::both($a), new Letter([$yes ? 'Approved: :what' : 'Rejected: :what', ['what' => $a->title()]], array_filter([
            [$yes ? 'The request for :what was approved.' : 'The request for :what was rejected.', ['what' => $a->title()]], $a->why,
        ]), 'View request', route('approvals', ['turn' => 'closed'])));
    }

    private static function both(Ask $a): Collection
    {
        return collect([$a->user, $a->by])->filter()->unique('id');
    }
}
