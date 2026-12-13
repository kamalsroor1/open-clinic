<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Branch;
use App\Models\ClinicHoliday;
use App\Models\Doctor;
use App\Models\DoctorSchedule;
use App\Models\User;
use App\Support\Clinic;
use App\Support\Present;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TodayController extends Controller
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ($user->hasRole(User::ACCOUNTANT)) {
            return redirect()->route('invoices.index');
        }

        $date = $request->filled('date')
            ? CarbonImmutable::createFromFormat('Y-m-d', $request->string('date'), Clinic::tz())->startOfDay()
            : Clinic::today();
        $isDoctor = $user->role === User::DOCTOR;
        $branchId = $user->isBranchLocked() ? $user->branch_id : ($isDoctor ? null : (int) $request->input('branch', 1));

        [$from, $to] = Clinic::dayRangeUtc($date);
        $appointments = Appointment::query()
            ->with(['patient', 'doctor.user', 'visit:id,appointment_id'])
            ->where('starts_at', '>=', $from)->where('starts_at', '<', $to)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->orderBy('starts_at')->get();

        $doctorIds = DoctorSchedule::query()->where('weekday', $date->dayOfWeek)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->when($isDoctor, fn ($q) => $q->where('doctor_id', $user->doctorId()))
            ->pluck('doctor_id')->merge($appointments->pluck('doctor_id'))->unique();

        $schedules = DoctorSchedule::query()->whereIn('doctor_id', $doctorIds)->where('weekday', $date->dayOfWeek)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))->get()->groupBy('doctor_id');

        $columns = Doctor::query()->with('user')->whereIn('id', $doctorIds)->orderBy('id')->get()
            ->map(function (Doctor $d) use ($appointments, $schedules, $user) {
                $mine = $appointments->where('doctor_id', $d->id)->values();
                $shift = $schedules->get($d->id)?->first();

                return [
                    'doctor' => ['id' => $d->id, 'name' => $d->user->name, 'specialty' => $d->specialtyLabel(), 'title' => $d->title,
                        'shift' => $shift ? substr($shift->starts_at, 0, 5).' – '.substr($shift->ends_at, 0, 5) : null],
                    'appointments' => $mine->map(fn (Appointment $a) => [
                        ...Present::appointment($a),
                        'patient' => ['id' => $a->patient->id, 'name' => $a->patient->name, 'file_no' => $a->patient->file_no, 'age' => $a->patient->ageYears()],
                        'visit_id' => $a->visit?->id,
                        'can_manage' => $user->can('manage', $a),
                        'can_start' => $user->can('startVisit', $a),
                    ])->values(),
                    'counts' => [
                        'total' => $mine->whereNotIn('status', ['cancelled_by_patient', 'cancelled_by_clinic'])->count(),
                        'arrived' => $mine->where('status', 'arrived')->count(),
                        'done' => $mine->where('status', 'done')->count(),
                        'no_show' => $mine->where('status', 'no_show')->count(),
                    ],
                ];
            })->values();

        $active = $appointments->whereNotIn('status', ['cancelled_by_patient', 'cancelled_by_clinic']);
        $holiday = ClinicHoliday::query()->whereDate('date', $date->toDateString())->value('name');

        return Inertia::render('Today', [
            'date' => $date->toDateString(),
            'dateLabel' => Present::day($date),
            'isToday' => $date->eq(Clinic::today()),
            'prev' => $date->subDay()->toDateString(),
            'next' => $date->addDay()->toDateString(),
            'closed' => $date->dayOfWeek === CarbonImmutable::FRIDAY ? 'الجمعة أجازة العيادة' : ($holiday ? "أجازة: {$holiday}" : null),
            'branchId' => $branchId,
            'branches' => ($user->isBranchLocked() || $isDoctor) ? [] : Branch::query()->orderBy('id')->get(['id', 'name']),
            'columns' => $columns,
            'stats' => [
                'total' => $active->count(),
                'waiting' => $active->whereIn('status', ['booked', 'confirmed'])->count(),
                'arrived' => $active->where('status', 'arrived')->count(),
                'done' => $active->where('status', 'done')->count(),
                'no_show' => $active->where('status', 'no_show')->count(),
                'cancelled' => $appointments->count() - $active->count(),
            ],
        ]);
    }
}
