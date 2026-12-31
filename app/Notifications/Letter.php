<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Satu bentuk e-mel untuk semua makluman. Ayat dibina semasa dihantar, ikut bahasa penerima. */
class Letter extends Notification
{
    /** @param array{0:string,1:array}|list<array{0:string,1:array}> $lines ayat English dan isinya */
    public function __construct(public array $subject, public array $lines, public ?string $button = null, public ?string $url = null) {}

    public function via(object $to): array
    {
        return ['mail'];
    }

    public function toMail(object $to): MailMessage
    {
        $m = (new MailMessage)->subject(__(...$this->subject))->greeting(__('Hi :who', ['who' => $to->name]));
        foreach ($this->lines as $l) {
            $m->line(is_array($l) ? __(...$l) : $l);
        }
        $this->url && $m->action(__($this->button), $this->url);

        return $m->salutation($to->team->brandName());
    }
}
