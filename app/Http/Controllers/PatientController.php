<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\Patient;
use App\Models\User;
use App\Support\ArabicText;
use App\Support\Phone;
use App\Support\Present;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PatientController extends Controller
{
    /**
     * Search by phone (any format; returns everyone on that number = the family),
     * by file number (P-000123 or 123), or by name (Arabic spelling differences ignored).
     */
    public static function search(string $q): Builder
    {
        $q = trim($q);
        $query = Patient::query()->with(['homeBranch', 'guardian', 'insuranceCompany']);

        if (Phone::looksLikePhone($q)) {
            $digits = Phone::normalize($q);

            return strlen($digits) >= 11
                ? $query->where('phone_normalized', $digits)->orderByRaw('guardian_id NULLS FIRST')->orderBy('id')
                : $query->where('phone_normalized', 'like', '%'.$digits.'%')->orderBy('id');
        }

        if (preg_match('/^p-?0*(\d+)$/i', $q, $m)) {
            return $query->where('file_no', sprintf('P-%06d', $m[1]));
        }

        $key = str_replace(' ', '', ArabicText::normalize($q));

        return $query->whereRaw('replace('.ArabicText::sql('patients.name').", ' ', '') LIKE ?", ['%'.$key.'%'])->orderBy('name');
    }

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Patient::class);
        $q = trim((string) $request->string('q'));

        $patients = $q === ''
            ? Patient::query()->with(['homeBranch', 'guardian', 'insuranceCompany'])->latest('id')->paginate(20)
            : self::search($q)->paginate(30)->withQueryString();

        $byPhone = $q !== '' && Phone::looksLikePhone($q);

        return Inertia::render('Patients/Index', [
            'q' => $q,
            'mode' => $q === '' ? 'latest' : ($byPhone ? 'phone' : 'name'),
            'normalized' => $byPhone ? Phone::normalize($q) : null,
            'patients' => $patients->through(fn (Patient $p) => Present::patientRow($p)),
        ]);
    }

    public function show(Request $request, Patient $patient): Response
    {
        $this->authorize('view', $patient);
        /** @var User $user */
        $user = $request->user();
        AuditLog::record($request, 'patient.view', $patient);

        $patient->load(['homeBranch', 'insuranceCompany', 'guardian']);

        // Family: guardian, children, siblings, and anyone else on the same number. Only rows this user may see.
        $family = Patient::query()->with('homeBranch')
            ->where('id', '<>', $patient->id)
            ->where(function (Builder $q) use ($patient) {
                $q->where('guardian_id', $patient->id)
                    ->when($patient->guardian_id, fn ($q) => $q->orWhere('id', $patient->guardian_id)->orWhere('guardian_id', $patient->guardian_id))
                    ->when($patient->phone_normalized, fn ($q) => $q->orWhere('phone_normalized', $patient->phone_normalized));
            })->orderBy('id')->limit(20)->get()
            ->map(fn (Patient $p) => [
                ...Present::patientRow($p),
                'relation' => match (true) {
                    $p->id === $patient->guardian_id => 'ولي الأمر',
                    $p->guardian_id === $patient->id => 'ابن/بنت',
                    $patient->guardian_id && $p->guardian_id === $patient->guardian_id => 'أخ/أخت',
                    default => 'على نفس الرقم',
                },
            ]);

        $appointments = $patient->appointments()->with(['doctor.user', 'branch'])->latest('starts_at')->limit(40)->get();
        $visits = $patient->visits()->with(['doctor.user', 'branch'])->latest('visit_at')->limit(40)->get();
        $canMoney = ! $user->hasRole(User::DOCTOR);
        $invoices = $canMoney
            ? $patient->invoices()->with(['branch', 'insuranceCompany'])->withSum('payments as paid_sum', 'amount')->latest('issued_at')->limit(40)->get()
            : collect();

        return Inertia::render('Patients/Show', [
            'patient' => [
                ...Present::patientRow($patient),
                'birth_date' => $patient->birth_date->format('d/m/Y'),
                'national_id' => Present::nationalId($user, $patient),
                'national_id_masked' => ! $user->can('viewFullNationalId', $patient),
                'notes' => $patient->notes,
                'registered' => Present::when($patient->created_at),
            ],
            'family' => $family,
            'appointments' => $appointments->map(fn ($a) => Present::appointment($a)),
            'visits' => $visits->map(fn ($v) => Present::visit($user, $v)),
            'invoices' => $canMoney ? $invoices->map(fn ($i) => Present::invoice($i)) : null,
            'counts' => [
                'appointments' => $patient->appointments()->count(),
                'visits' => $patient->visits()->count(),
                'no_show' => $patient->appointments()->where('status', 'no_show')->count(),
            ],
            'canBook' => $user->can('create', Appointment::class) && ! $patient->trashed(),
        ]);
    }
}
