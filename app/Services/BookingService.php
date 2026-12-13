<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\ClinicHoliday;
use App\Models\Doctor;
use App\Models\DoctorLeave;
use App\Models\DoctorSchedule;
use App\Support\Clinic;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Free slots = doctor_schedules for that weekday
 *            - clinic holidays and Fridays
 *            - doctor leaves
 *            - slots already taken by an active booking
 *
 * NOTE (on purpose, week 4): the overlap check lives only here, in app code.
 * There is no database constraint, so two requests at the same moment can still double-book.
 */
class BookingService
{
    /**
     * @return array{closed: ?string, slots: list<array{time: string, starts_at: string, branch_id: int, branch: string, free: bool}>}
     */
    public function slots(Doctor $doctor, CarbonImmutable $date, ?int $branchId = null): array
    {
        $date = $date->setTimezone(Clinic::tz())->startOfDay();

        if ($date->dayOfWeek === CarbonImmutable::FRIDAY) {
            return ['closed' => 'الجمعة أجازة العيادة', 'slots' => []];
        }
        $holiday = ClinicHoliday::query()->whereDate('date', $date->toDateString())->first();
        if ($holiday) {
            return ['closed' => "أجازة العيادة: {$holiday->name}", 'slots' => []];
        }
        $leave = DoctorLeave::query()->where('doctor_id', $doctor->id)
            ->whereDate('from_date', '<=', $date->toDateString())->whereDate('to_date', '>=', $date->toDateString())->first();
        if ($leave) {
            return ['closed' => "الدكتور في أجازة ({$leave->reason}) لحد ".CarbonImmutable::parse($leave->to_date)->format('d/m'), 'slots' => []];
        }

        $schedules = DoctorSchedule::query()->with('branch')->where('doctor_id', $doctor->id)->where('weekday', $date->dayOfWeek)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))->orderBy('starts_at')->get();
        if ($schedules->isEmpty()) {
            return ['closed' => 'الدكتور مش بيشتغل اليوم ده'.($branchId ? ' في الفرع ده' : ''), 'slots' => []];
        }

        [$from, $to] = Clinic::dayRangeUtc($date);
        // All of this doctor's bookings that day, in every branch (no access scope here on purpose).
        $taken = Appointment::query()->withoutGlobalScopes()->where('doctor_id', $doctor->id)
            ->whereIn('status', Appointment::ACTIVE)->where('starts_at', '<', $to)->where('ends_at', '>', $from)
            ->get(['starts_at', 'ends_at']);

        $now = Clinic::now();
        $slots = [];
        foreach ($schedules as $s) {
            $t = $date->setTimeFromTimeString($s->starts_at);
            $end = $date->setTimeFromTimeString($s->ends_at);
            for (; $t->lt($end); $t = $t->addMinutes($s->slot_minutes)) {
                $slotEnd = $t->addMinutes($s->slot_minutes);
                $busy = $taken->contains(fn ($a) => $a->starts_at->lt($slotEnd->utc()) && $a->ends_at->gt($t->utc()));
                $slots[] = [
                    'time' => $t->format('H:i'),
                    'starts_at' => $t->utc()->toIso8601String(),
                    'branch_id' => $s->branch_id,
                    'branch' => $s->branch->name,
                    'minutes' => $s->slot_minutes,
                    'free' => ! $busy && $t->gt($now),
                ];
            }
        }

        return ['closed' => null, 'slots' => $slots];
    }

    /** Re-checks everything in app code and creates the booking. */
    public function book(array $data, int $userId): Appointment
    {
        $doctor = Doctor::query()->findOrFail($data['doctor_id']);
        $starts = CarbonImmutable::parse($data['starts_at'])->setTimezone(Clinic::tz());
        $day = $this->slots($doctor, $starts, (int) $data['branch_id']);

        if ($day['closed']) {
            throw ValidationException::withMessages(['starts_at' => $day['closed']]);
        }
        $slot = collect($day['slots'])->first(fn ($s) => CarbonImmutable::parse($s['starts_at'])->eq($starts));
        if (! $slot) {
            throw ValidationException::withMessages(['starts_at' => 'الميعاد ده مش من مواعيد الدكتور']);
        }
        if (! $slot['free']) {
            throw ValidationException::withMessages(['starts_at' => 'الميعاد ده اتحجز أو فات، اختار ميعاد تاني']);
        }

        return Appointment::query()->create([
            'patient_id' => $data['patient_id'],
            'doctor_id' => $doctor->id,
            'branch_id' => $slot['branch_id'],
            'starts_at' => $starts->utc(),
            'ends_at' => $starts->addMinutes($slot['minutes'])->utc(),
            'status' => 'booked',
            'source' => $data['source'],
            'patient_note' => $data['patient_note'] ?? null,
            'created_by' => $userId,
        ]);
    }
}
