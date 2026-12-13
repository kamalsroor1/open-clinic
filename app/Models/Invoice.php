<?php

namespace App\Models;

use App\Models\Concerns\HasAccessScope;
use App\Support\Clinic;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    use HasAccessScope;

    protected $guarded = [];

    public const STATUSES = [
        'draft' => 'مسودة',
        'issued' => 'مش مدفوعة',
        'partially_paid' => 'مدفوعة جزئي',
        'paid' => 'مدفوعة',
        'cancelled' => 'ملغية',
    ];

    /** "Overdue" = due more than this many days ago and still not fully paid. */
    public const OVERDUE_AFTER_DAYS = 30;

    protected function casts(): array
    {
        return ['issued_at' => 'datetime', 'due_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    /** owner, accountant: both branches. manager, reception: own branch. doctor: no money at all. */
    public static function applyAccess(Builder $query, User $user): void
    {
        $table = $query->getModel()->getTable();

        if ($user->isBranchLocked()) {
            $query->where("{$table}.branch_id", $user->branch_id);
        } elseif ($user->role === User::DOCTOR) {
            $query->whereRaw('1 = 0');
        }
    }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->whereIn('invoices.status', ['issued', 'partially_paid']);
    }

    public function scopeOverdue(Builder $q): Builder
    {
        return $q->open()->where('invoices.due_at', '<', Clinic::today()->subDays(self::OVERDUE_AFTER_DAYS)->utc());
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function insuranceCompany(): BelongsTo
    {
        return $this->belongsTo(InsuranceCompany::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function total(): int
    {
        return $this->subtotal - $this->discount;
    }

    public function paidAmount(): int
    {
        return (int) $this->payments()->sum('amount');
    }

    public function refreshStatus(): void
    {
        if (in_array($this->status, ['cancelled', 'draft'], true)) {
            return;
        }
        $paid = $this->paidAmount();
        $this->status = $paid >= $this->total() ? 'paid' : ($paid > 0 ? 'partially_paid' : 'issued');
        $this->save();
    }
}
