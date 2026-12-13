<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorSchedule;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use App\Services\BookingService;
use App\Support\Clinic;
use App\Support\Present;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AppointmentController extends Controller
{
    /** Screen 5: patient -> doctor -> day -> free slots. */
    public function create(Request $request, BookingService $booking): Response
    {
        $this->authorize('create', Appointment::class);
        /** @var User $user */
        $user = $request->user();

        $patient = $request->filled('patient') ? Patient::query()->with(['homeBranch', 'guardian', 'insuranceCompany'])->find($request->integer('patient')) : null;
        $results = [];
        if (! $patient && $request->filled('q')) {
            $results = PatientController::search((string) $request->string('q'))->limit(8)->get()->map(fn ($p) => Present::patientRow($p))->values();
        }

        $branchId = $user->isBranchLocked() ? $user->branch_id : ($request->integer('branch') ?: 1);
        $doctorIds = DoctorSchedule::query()->where('branch_id', $branchId)->distinct()->pluck('doctor_id');
        $doctors = Doctor::query()->with(['user', 'schedules'])->whereIn('id', $doctorIds)->orderBy('id')->get()
            ->map(fn (Doctor $d) => [
                'id' => $d->id, 'name' => $d->user->name, 'specialty' => $d->specialtyLabel(), 'fee' => $d->consultation_fee,
                'days' => $d->schedules->where('branch_id', $branchId)->pluck('weekday')->unique()->sort()->map(fn ($w) => Present::DAYS[$w])->values(),
            ]);

        $doctor = $request->filled('doctor') ? Doctor::query()->with('user')->find($request->integer('doctor')) : null;
        $date = $request->filled('date') ? CarbonImmutable::createFromFormat('Y-m-d', $request->string('date'), Clinic::tz())->startOfDay() : Clinic::today();
        $slots = $doctor ? $booking->slots($doctor, $date, $branchId) : null;

        $days = [];
        for ($i = 0; $i < 28; $i++) {   // 4 weeks, same as the seeded bookings ahead
            $d = Clinic::today()->addDays($i);
            $days[] = ['date' => $d->toDateString(), 'day' => Present::DAYS[$d->dayOfWeek], 'label' => $d->format('d/m'), 'friday' => $d->dayOfWeek === CarbonImmutable::FRIDAY];
        }

        return Inertia::render('Booking', [
            'patient' => $patient ? Present::patientRow($patient) : null,
            'results' => $results,
            'q' => $request->string('q'),
            'branchId' => $branchId,
            'branches' => $user->isBranchLocked() ? [] : Branch::query()->orderBy('id')->get(['id', 'name']),
            'doctors' => $doctors,
            'doctorId' => $doctor?->id,
            'date' => $date->toDateString(),
            'dateLabel' => Present::day($date),
            'days' => $days,
            'slots' => $slots,
            'sources' => collect(Appointment::SOURCES)->except('ai_agent'),
        ]);
    }

    public function store(Request $request, BookingService $booking): RedirectResponse
    {
        $this->authorize('create', Appointment::class);
        $data = $request->validate([
            'patient_id' => ['required', 'integer', Rule::exists('patients', 'id')->whereNull('deleted_at')],
            'doctor_id' => ['required', 'integer', 'exists:doctors,id'],
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'starts_at' => ['required', 'date'],
            'source' => ['required', Rule::in(['reception', 'phone', 'whatsapp'])],
            'patient_note' => ['nullable', 'string', 'max:500'],
        ]);
        abort_unless(Patient::query()->whereKey($data['patient_id'])->exists(), 404);
        if ($request->user()->isBranchLocked() && (int) $data['branch_id'] !== $request->user()->branch_id) {
            abort(403);
        }

        $a = $booking->book($data, $request->user()->id);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'اتحجز الميعاد: '.Present::when($a->starts_at)['day'].' '.Present::when($a->starts_at)['time']]);

        return redirect()->route('patients.show', $data['patient_id']);
    }

    public function checkIn(Appointment $appointment): RedirectResponse
    {
        $this->authorize('manage', $appointment);
        abort_unless(in_array($appointment->status, ['booked', 'confirmed', 'no_show'], true), 422);
        $appointment->update(['status' => 'arrived']);

        return $this->done('اتسجّل وصول '.$appointment->patient->name);
    }

    public function noShow(Appointment $appointment): RedirectResponse
    {
        $this->authorize('manage', $appointment);
        abort_unless(in_array($appointment->status, ['booked', 'confirmed'], true), 422);
        $appointment->update(['status' => 'no_show']);

        return $this->done('اتسجّل إنه مجاش');
    }

    public function cancel(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('manage', $appointment);
        abort_unless(in_array($appointment->status, ['booked', 'confirmed', 'pending_approval'], true), 422);
        $data = $request->validate(['by' => ['required', Rule::in(['patient', 'clinic'])], 'reason' => ['required', 'string', 'max:200']]);
        $appointment->update(['status' => 'cancelled_by_'.$data['by'], 'cancelled_reason' => $data['reason']]);

        return $this->done('الميعاد اتلغى');
    }

    public function startVisit(Appointment $appointment): RedirectResponse
    {
        $this->authorize('startVisit', $appointment);
        $visit = Visit::query()->create([
            'appointment_id' => $appointment->id,
            'patient_id' => $appointment->patient_id,
            'doctor_id' => $appointment->doctor_id,
            'branch_id' => $appointment->branch_id,
            'visit_at' => Clinic::now()->utc(),
            'reason' => 'كشف',
        ]);
        $appointment->update(['status' => 'done']);

        return redirect()->route('visits.show', $visit);
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
