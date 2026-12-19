<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Exceptions\PhysicalDeletionNotAllowed;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected static function booted(): void
    {
        // User の物理削除は初期実装ではサポートしない。
        // 監査ログ (actor_id) や会計データが長期保存対象になるため、
        // 削除は「退会」「無効化」「匿名化」の別フローとして設計する必要がある。
        // 現状はドメイン上の禁則として fail-closed で拒否する。
        static::deleting(function (User $user): void {
            throw new PhysicalDeletionNotAllowed(
                'User の物理削除は許可されていません。'
                .'退会や無効化は将来の専用フローで扱います。',
            );
        });
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'current_business_unit_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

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
        ];
    }

    public function businessUnits(): BelongsToMany
    {
        return $this->belongsToMany(BusinessUnit::class, 'business_unit_memberships')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function businessUnitMemberships(): HasMany
    {
        return $this->hasMany(BusinessUnitMembership::class);
    }

    public function sandboxSessions(): HasMany
    {
        return $this->hasMany(SandboxSession::class);
    }

    public function passwordlessLoginLinks(): HasMany
    {
        return $this->hasMany(PasswordlessLoginLink::class);
    }

    /**
     * @return HasMany<McpAccessToken, $this>
     */
    public function mcpAccessTokens(): HasMany
    {
        return $this->hasMany(McpAccessToken::class);
    }

    public function createBusinessUnitWithDefaults(array $attributes): BusinessUnit
    {
        return \DB::transaction(function () use ($attributes) {
            $bu = BusinessUnit::createWithDefaultAccounts(
                array_merge($attributes, ['responsible_user_id' => $this->id])
            );

            $this->current_business_unit_id = $bu->id;
            $this->save();

            return $bu;
        });
    }

    public function selectedBusinessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class, 'current_business_unit_id');
    }

    /**
     * `$user->selectedBusinessUnit` プロパティアクセスをアクセサで包み、
     * membership を失った BusinessUnit が漏れないようにする。
     * 関係自体は eager load 可能なまま残しつつ、読み取り側で必ず所属を検証する。
     */
    protected function getSelectedBusinessUnitAttribute(): ?BusinessUnit
    {
        /** @var BusinessUnit|null $businessUnit */
        $businessUnit = $this->getRelationValue('selectedBusinessUnit');

        if ($businessUnit === null) {
            return null;
        }

        if (! $businessUnit->hasMember($this)) {
            $this->unsetRelation('selectedBusinessUnit');

            return null;
        }

        return $businessUnit;
    }

    public function selectedBusinessUnitOrFail(): BusinessUnit
    {
        $businessUnit = $this->selectedBusinessUnit;

        if ($businessUnit === null) {
            throw new AuthorizationException('選択中の事業体がありません。');
        }

        return $businessUnit;
    }

    public function setSelectedBusinessUnit(BusinessUnit $unit): void
    {
        if (! $unit->hasMember($this)) {
            throw new \InvalidArgumentException('所属していない事業体は選択できません');
        }

        $this->update([
            'current_business_unit_id' => $unit->id,
        ]);
    }
}
