<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BusinessUnitMembership extends Model
{
    use HasFactory;

    public const ROLE_MANAGER = 'manager';

    public const ROLE_REGISTRAR = 'registrar';

    public const ROLE_VIEWER = 'viewer';

    public const ROLES = [
        self::ROLE_MANAGER,
        self::ROLE_REGISTRAR,
        self::ROLE_VIEWER,
    ];

    /** 通常のメンバー管理画面から指定できる role */
    public const ASSIGNABLE_ROLES = [
        self::ROLE_MANAGER,
        self::ROLE_REGISTRAR,
        self::ROLE_VIEWER,
    ];

    // role は mass assignment で書き換わらないよう $fillable から除外する。
    protected $fillable = [
        'business_unit_id',
        'user_id',
    ];

    protected static function booted(): void
    {
        // 責任者の membership は role を manager 以外に降格できない。
        // 責任者の変更経路は将来の transferResponsibility() に限定するため、
        // 通常の save で不変条件が崩れるのを塞ぐ。
        static::updating(function (BusinessUnitMembership $membership): void {
            if (! $membership->isDirty('role')) {
                return;
            }

            if ($membership->role === self::ROLE_MANAGER) {
                return;
            }

            if ($membership->isResponsibleUserMembership()) {
                throw new DomainException(
                    '責任者の membership は manager 以外に変更できません。'
                    .'責任者を変更する場合は責任者移譲の経路を利用してください。'
                );
            }
        });

        // 責任者の membership は単独では削除できない。
        static::deleting(function (BusinessUnitMembership $membership): void {
            if ($membership->isResponsibleUserMembership()) {
                throw new DomainException(
                    '責任者の membership は削除できません。'
                    .'責任者を変更する場合は責任者移譲の経路を利用してください。'
                );
            }
        });

        // membership を失ったユーザーが同じ BusinessUnit を選択したまま
        // 残らないよう、current_business_unit_id を掃除する。
        // 認可判定は selectedBusinessUnit アクセサ側でも検証しているため、
        // これは housekeeping であり最後の砦ではない。
        static::deleted(function (BusinessUnitMembership $membership): void {
            User::query()
                ->where('id', $membership->user_id)
                ->where('current_business_unit_id', $membership->business_unit_id)
                ->update(['current_business_unit_id' => null]);
        });
    }

    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isResponsibleUserMembership(): bool
    {
        if ($this->business_unit_id === null || $this->user_id === null) {
            return false;
        }

        return BusinessUnit::query()
            ->whereKey($this->business_unit_id)
            ->where('responsible_user_id', $this->user_id)
            ->exists();
    }

    public function isManager(): bool
    {
        return $this->role === self::ROLE_MANAGER;
    }

    public function canRegister(): bool
    {
        return in_array($this->role, [self::ROLE_MANAGER, self::ROLE_REGISTRAR], true);
    }

    public function canManageMembers(): bool
    {
        return $this->role === self::ROLE_MANAGER;
    }
}
