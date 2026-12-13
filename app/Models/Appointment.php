<?php

namespace App\Models;

use App\Models\Concerns\HasAccessScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Appointment extends Model
{
    use HasAccessScope;

    protected $guarded = [];

    public const STATUSES = [
        'pending_approval' => 'مستني موافقة',
        'booked' => 'محجوز',
        'confirmed' => 'متأكد',
        'arrived' => 'وصل',
        'done' => 'خلص',
        'no_show' => 'مجاش',
        'cancelled_by_patient' => 'لغاه المريض',
        'cancelled_by_clinic' => 'لغته العيادة',
    ];

    public const SOURCES = [
        'reception' => 'الريسبشن',
        'phone' => 'تليفون',
        'whatsapp' => 'واتساب',
        'ai_agent' => 'الـ AI',
    ];

    /** Statuses that still hold the slot. */
    public const ACTIVE = ['pending_approval', 'booked', 'confirmed', 'arrived', 'done'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    public static function applyAccess(Builder $query, User $user): void
    {
        $table = $query->getModel()->getTable();

        if ($user->isBranchLocked()) {
            $query->where("{$table}.branch_id", $user->branch_id);
        } elseif ($user->role === User::DOCTOR) {
            $query->where("{$table}.doctor_id", $user->doctorId() ?? 0);
        }
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function visit(): HasOne
    {
        return $this->hasOne(Visit::class);
    }
}
