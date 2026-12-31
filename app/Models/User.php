<?php

namespace App\Models;

use App\Support\Tenant;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

class User extends Authenticatable implements HasLocalePreference
{
    use Notifiable;

    public const PHONE = '/^\+[1-9]\d{8,14}$/';

    protected $guarded = ['id'];

    protected $attributes = ['active' => true, 'role' => 'staff'];

    protected $hidden = ['password', 'remember_token', 'invite_hash', 'two_secret', 'two_codes', 'two_step'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'active' => 'boolean', 'operator' => 'boolean', 'dark' => 'boolean', 'invite_ends_at' => 'datetime', 'two_secret' => 'encrypted', 'two_codes' => 'encrypted:array', 'two_at' => 'datetime'];
    }

    public function preferredLocale(): string
    {
        return $this->locale ?? config('app.locale');
    }

    /** Model ini tiada skop automatik kerana log masuk berlaku sebelum syarikat diketahui. */
    public function scopeOurs(Builder $q): void
    {
        $q->where($q->qualifyColumn('team_id'), app(Tenant::class)->id ?? 0);
    }

    public function resolveRouteBinding($value, $field = null)
    {
        return static::ours()->whereKey($value)->firstOrFail();
    }

    /** Orang yang sepadan dengan carian nama, jabatan atau nombor staf. */
    public function scopeSeek(Builder $q, string $x): void
    {
        $x === '' || $q->where(fn ($w) => $w->whereRaw("users.name like ? escape '!'", [seperti($x)])->orWhereRaw("users.department like ? escape '!'", [seperti($x)])->orWhereRaw("users.staff_no like ? escape '!'", [seperti($x)]));
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }

    public function licences(): BelongsToMany
    {
        return $this->belongsToMany(Licence::class)->withTimestamps();
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /** Admin semua lokasi. Ketua cawangan hanya lokasinya sendiri. */
    /** Laporan duit untuk admin, kewangan dan pengurus besar. */
    public function reads(): bool
    {
        return $this->isAdmin() || in_array($this->role, ['finance', 'gm'], true);
    }

    public function keeps(?Location $l): bool
    {
        return $l && ($this->isAdmin() || ($this->role === 'branch' && $this->location_id === $l->id));
    }

    public function roleName(): string
    {
        return __(config("asetra.roles.$this->role", 'Staff'));
    }

    public function sub(): string
    {
        return collect([$this->department ? __($this->department) : null, $this->staff_no])->filter()->implode(', ');
    }

    /** Pautan sekali guna untuk tetapkan kata laluan. */
    public function newInvite(): string
    {
        $token = Str::random(40);
        $this->forceFill(['invite_hash' => hash('sha256', $token), 'invite_ends_at' => now()->addDays(7)])->save();

        return route('invite', $token);
    }

    public function initials(): string
    {
        return Str::of($this->name)->squish()->explode(' ')->take(2)->map(fn ($w) => Str::upper(Str::substr($w, 0, 1)))->implode('');
    }

    /** Warna latar gambar, tetap untuk setiap orang. */
    public function hue(): int
    {
        return $this->id % 6;
    }

    /** "012-345 6789" kepada "+60123456789". */
    public static function phone(mixed $s): string
    {
        $n = preg_replace('/[^\d+]/', '', is_string($s) ? $s : '');

        return match (true) {
            $n === '' => '', $n[0] === '+' => $n, $n[0] === '0' => '+6'.$n, default => '+'.$n
        };
    }
}
