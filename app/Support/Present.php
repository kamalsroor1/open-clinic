<?php

namespace App\Support;

use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;

/** Turns models into arrays for the screens, with Cairo times and role-based hiding. */
class Present
{
    public const DAYS = ['الأحد', 'الاتنين', 'التلات', 'الأربع', 'الخميس', 'الجمعة', 'السبت'];

    public static function day(CarbonImmutable $d): string
    {
        return self::DAYS[$d->dayOfWeek].' '.$d->format('d/m/Y');
    }

    public static function when(?\DateTimeInterface $utc): ?array
    {
        $l = Clinic::local($utc);

        return $l ? ['date' => $l->format('d/m/Y'), 'time' => $l->format('H:i'), 'day' => self::DAYS[$l->dayOfWeek], 'iso' => $l->toIso8601String()] : null;
    }

    public static function patientRow(Patient $p): array
    {
        return [
            'id' => $p->id,
            'file_no' => $p->file_no,
            'name' => $p->name,
            'gender' => $p->gender,
            'age' => $p->ageYears(),
            'phone' => $p->phone,
            'phone_normalized' => $p->phone_normalized,
            'branch' => $p->homeBranch?->name,
            'insurance' => $p->insuranceCompany?->name,
            'guardian' => $p->guardian_id ? ['id' => $p->guardian_id, 'name' => $p->guardian?->name] : null,
            'deleted' => $p->trashed(),
        ];
    }

    public static function nationalId(User $user, Patient $p): ?string
    {
        return $user->can('viewFullNationalId', $p) ? $p->national_id : NationalId::mask($p->national_id);
    }

    public static function appointment(Appointment $a): array
    {
        return [
            'id' => $a->id,
            'when' => self::when($a->starts_at),
            'ends' => Clinic::local($a->ends_at)?->format('H:i'),
            'status' => $a->status,
            'status_label' => Appointment::STATUSES[$a->status] ?? $a->status,
            'source' => Appointment::SOURCES[$a->source] ?? $a->source,
            'patient_note' => $a->patient_note,
            'doctor' => $a->doctor?->user?->name,
            'doctor_id' => $a->doctor_id,
            'specialty' => $a->doctor?->specialtyLabel(),
            'branch' => $a->branch?->name,
            'cancelled_reason' => $a->cancelled_reason,
        ];
    }

    public static function visit(User $user, Visit $v): array
    {
        $canNotes = $user->can('viewNotes', $v);

        return [
            'id' => $v->id,
            'when' => self::when($v->visit_at),
            'reason' => $v->reason,
            'doctor' => $v->doctor?->user?->name,
            'specialty' => $v->doctor?->specialtyLabel(),
            'branch' => $v->branch?->name,
            'walk_in' => $v->appointment_id === null,
            'can_open' => $user->can('view', $v),
            // null = not allowed to see; '' = allowed but empty
            'doctor_notes' => $canNotes ? (string) $v->doctor_notes : null,
        ];
    }

    public static function invoice(Invoice $i, ?int $paid = null): array
    {
        $paid ??= (int) ($i->paid_sum ?? $i->payments->sum('amount'));
        $total = $i->subtotal - $i->discount;
        $overdue = in_array($i->status, ['issued', 'partially_paid'], true)
            && $i->due_at && $i->due_at->lt(Clinic::today()->subDays(Invoice::OVERDUE_AFTER_DAYS)->utc());

        return [
            'id' => $i->id,
            'number' => $i->number,
            'patient' => $i->patient ? ['id' => $i->patient->id, 'name' => $i->patient->name, 'file_no' => $i->patient->file_no] : null,
            'branch' => $i->branch?->name,
            'insurance' => $i->insuranceCompany?->name,
            'issued' => self::when($i->issued_at),
            'due' => self::when($i->due_at),
            'subtotal' => $i->subtotal,
            'discount' => $i->discount,
            'total' => $total,
            'insurance_share' => $i->insurance_share,
            'patient_share' => $i->patient_share,
            'paid' => $paid,
            'remaining' => $i->status === 'cancelled' ? 0 : max(0, $total - $paid),
            'status' => $i->status,
            'status_label' => Invoice::STATUSES[$i->status] ?? $i->status,
            'overdue' => $overdue,
            'days_overdue' => $overdue ? (int) $i->due_at->diffInDays(Clinic::today()->utc()) : null,
            'cancelled_reason' => $i->cancelled_reason,
        ];
    }
}
