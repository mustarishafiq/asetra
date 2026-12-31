<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Akaun gateway bayaran milik pemilik sistem. */
class PayLink extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['secret', 'sign'];

    protected function casts(): array
    {
        return ['secret' => 'encrypted', 'sign' => 'encrypted', 'test' => 'boolean', 'ended_at' => 'datetime', 'broken_at' => 'datetime', 'ways' => 'array'];
    }

    public function pays(): HasMany
    {
        return $this->hasMany(Pay::class);
    }

    public function scopeActive(Builder $q): void
    {
        $q->whereNull('ended_at');
    }

    public function name(): string
    {
        return $this->kind === 'demo' ? __('Demo bank') : __(config("asetra.gateways.$this->kind.name"));
    }

    /** Akaun ujian tak pernah ditawarkan kepada pelanggan sebenar. */
    public function open(): bool
    {
        return ! $this->ended_at && ! $this->broken_at && ! (($this->test || $this->kind === 'demo') && app()->isProduction());
    }

    public function news(): string
    {
        return self::url('pay.hook', $this->hook);
    }

    public function back(): string
    {
        return self::url('pay.back', $this->hook);
    }

    /** Dibina daripada APP_URL, sebab di belakang proxy permintaan boleh kelihatan seperti http. */
    private static function url(string $name, string $hook): string
    {
        return rtrim((string) config('app.url'), '/').route($name, $hook, false);
    }

    /** Gateway hanya boleh menghantar berita ke alamat https yang boleh dicapai dari internet. */
    public static function reachable(): bool
    {
        $u = parse_url((string) config('app.url'));
        $h = $u['host'] ?? '';

        return ($u['scheme'] ?? '') === 'https' && ! isset($u['port']) && str_contains($h, '.') && ! filter_var($h, FILTER_VALIDATE_IP) && ! str_ends_with($h, '.test') && ! str_ends_with($h, '.local');
    }
}
