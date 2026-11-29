<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Observers\UserObserver;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

#[ObservedBy(UserObserver::class)]
#[Fillable(['role_id', 'name', 'email', 'password', 'is_active'])]
#[Hidden(['password', 'remember_token', 'api_key'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    // ---- リレーション ----

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(Log::class);
    }

    public function checkItems(): HasMany
    {
        return $this->hasMany(CheckItem::class);
    }

    public function people(): HasMany
    {
        return $this->hasMany(Person::class);
    }

    // ---- ヘルパ ----

    public function isAdmin(): bool
    {
        return $this->role?->code === 'admin';
    }

    // ---- 外部連携 API キー ----

    /** API キーの接頭辞（このアプリのキーだと見分けるための目印） */
    public const API_KEY_PREFIX = 'ml_';

    /**
     * 推測できない乱数で API キーを1つ生成する（保存はしない）。
     */
    public static function generateApiKey(): string
    {
        return self::API_KEY_PREFIX.Str::random(48);
    }

    /**
     * API キーを作り直して保存する。古いキーはすぐ使えなくなる。
     */
    public function regenerateApiKey(): string
    {
        $this->forceFill(['api_key' => self::generateApiKey()])->save();

        return $this->api_key;
    }
}
