<?php

namespace App\Models;

use App\Models\Concerns\HasAccessScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Visit extends Model
{
    use HasAccessScope;

    protected $guarded = [];

    protected $hidden = ['doctor_notes']; // never serialized by accident; presenters add it when allowed

    protected function casts(): array
    {
        return ['visit_at' => 'datetime'];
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

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }
}
