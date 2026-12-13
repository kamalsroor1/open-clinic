<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $role owner|branch_manager|doctor|receptionist|accountant
 * @property int|null $branch_id null = all branches
 * @property bool $is_active
 */
#[Fillable(['name', 'email', 'password', 'role', 'branch_id', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const OWNER = 'owner';

    public const BRANCH_MANAGER = 'branch_manager';

    public const DOCTOR = 'doctor';

    public const RECEPTIONIST = 'receptionist';

    public const ACCOUNTANT = 'accountant';

    public const ROLE_LABELS = [
        self::OWNER => 'صاحب العيادة',
        self::BRANCH_MANAGER => 'مدير فرع',
        self::DOCTOR => 'دكتور',
        self::RECEPTIONIST => 'ريسبشن',
        self::ACCOUNTANT => 'محاسب',
    ];

    private ?int $doctorIdCache = null;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function doctor(): HasOne
    {
        return $this->hasOne(Doctor::class);
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    /** Branch managers and receptionists are locked to their branch. */
    public function isBranchLocked(): bool
    {
        return $this->hasRole(self::BRANCH_MANAGER, self::RECEPTIONIST) && $this->branch_id !== null;
    }

    public function doctorId(): ?int
    {
        if ($this->role !== self::DOCTOR) {
            return null;
        }

        return $this->doctorIdCache ??= Doctor::query()->where('user_id', $this->id)->value('id');
    }

    public function roleLabel(): string
    {
        return self::ROLE_LABELS[$this->role] ?? $this->role;
    }
}
