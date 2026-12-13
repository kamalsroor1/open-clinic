<?php

namespace App\Models;

use App\Models\Concerns\HasAccessScope;
use App\Support\Clinic;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Builder as QueryBuilder;

class Patient extends Model
{
    use HasAccessScope, SoftDeletes;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['birth_date' => 'date'];
    }

    protected static function booted(): void
    {
        // phone stays as typed (trap); phone_normalized is what search uses.
        static::saving(function (Patient $p) {
            $p->phone_normalized = Phone::normalize($p->phone);
        });
    }

    /**
     * owner, accountant: everything.
     * branch_manager, receptionist: patients of their branch (home branch, or any booking/visit there).
     * doctor: patients who have a booking or a visit with him.
     */
    public static function applyAccess(Builder $query, User $user): void
    {
        $table = $query->getModel()->getTable();

        if ($user->isBranchLocked()) {
            $branch = $user->branch_id;
            $query->where(function (Builder $q) use ($table, $branch) {
                $q->where("{$table}.home_branch_id", $branch)
                    ->orWhereExists(fn (QueryBuilder $s) => $s->selectRaw('1')->from('appointments')
                        ->whereColumn('appointments.patient_id', "{$table}.id")->where('appointments.branch_id', $branch))
                    ->orWhereExists(fn (QueryBuilder $s) => $s->selectRaw('1')->from('visits')
                        ->whereColumn('visits.patient_id', "{$table}.id")->where('visits.branch_id', $branch));
            });
        } elseif ($user->role === User::DOCTOR) {
            $doctor = $user->doctorId() ?? 0;
            $query->where(function (Builder $q) use ($table, $doctor) {
                $q->whereExists(fn (QueryBuilder $s) => $s->selectRaw('1')->from('appointments')
                    ->whereColumn('appointments.patient_id', "{$table}.id")->where('appointments.doctor_id', $doctor))
                    ->orWhereExists(fn (QueryBuilder $s) => $s->selectRaw('1')->from('visits')
                        ->whereColumn('visits.patient_id', "{$table}.id")->where('visits.doctor_id', $doctor));
            });
        }
    }

    public function homeBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'home_branch_id');
    }

    public function insuranceCompany(): BelongsTo
    {
        return $this->belongsTo(InsuranceCompany::class);
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'guardian_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Patient::class, 'guardian_id');
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function ageYears(): int
    {
        return (int) $this->birth_date->diffInYears(Clinic::today());
    }
}
