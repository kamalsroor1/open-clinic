<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Service;
use App\Models\User;
use App\Models\Visit;
use App\Support\Clinic;
use App\Support\Present;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class VisitController extends Controller
{
    public function show(Request $request, Visit $visit): Response
    {
        $this->authorize('view', $visit);
        /** @var User $user */
        $user = $request->user();
        $visit->load(['patient.insuranceCompany', 'patient.homeBranch', 'doctor.user', 'branch', 'appointment']);
        $canMoney = ! $user->hasRole(User::DOCTOR);

        $invoice = Invoice::query()->withoutGlobalScopes()->with(['items.service', 'payments'])
            ->where('visit_id', $visit->id)->where('status', '<>', 'cancelled')->latest('id')->first();

        $history = Visit::query()->with('doctor.user')->where('patient_id', $visit->patient_id)->where('id', '<>', $visit->id)
            ->latest('visit_at')->limit(6)->get()->map(fn ($v) => Present::visit($user, $v));

        $services = Service::query()->where('is_active', true)
            ->orderByRaw('CASE WHEN specialty = ? THEN 0 WHEN specialty IS NULL THEN 2 ELSE 1 END', [$visit->doctor->specialty])
            ->orderBy('id')->get()
            ->map(fn (Service $s) => ['id' => $s->id, 'name' => $s->name, 'price' => $canMoney ? $s->price : null,
                'mine' => $s->specialty === $visit->doctor->specialty || $s->specialty === null]);

        return Inertia::render('Visit', [
            'visit' => [
                ...Present::visit($user, $visit),
                'appointment' => $visit->appointment ? Present::appointment($visit->appointment) : null,
            ],
            'patient' => [
                ...Present::patientRow($visit->patient),
                'national_id' => Present::nationalId($user, $visit->patient),
                'notes' => $visit->patient->notes,
            ],
            'history' => $history,
            'services' => $services,
            'invoice' => $invoice ? [
                'id' => $invoice->id,
                'number' => $invoice->number,
                'status_label' => Invoice::STATUSES[$invoice->status],
                'items' => $invoice->items->map(fn ($it) => ['name' => $it->service->name, 'qty' => $it->qty, 'unit_price' => $canMoney ? $it->unit_price : null]),
                'total' => $canMoney ? $invoice->subtotal - $invoice->discount : null,
                'insurance_share' => $canMoney ? $invoice->insurance_share : null,
                'patient_share' => $canMoney ? $invoice->patient_share : null,
            ] : null,
            'can' => [
                'edit' => $user->can('update', $visit),
                'invoice' => $user->can('createInvoice', $visit),
                'money' => $canMoney,
            ],
        ]);
    }

    public function update(Request $request, Visit $visit): RedirectResponse
    {
        $this->authorize('update', $visit);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:200'], 'doctor_notes' => ['nullable', 'string', 'max:2000']]);
        $visit->update($data);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'الملاحظات اتحفظت']);

        return back();
    }

    /** «اعمل فاتورة»: services -> invoice, split between patient and insurance. */
    public function invoice(Request $request, Visit $visit): RedirectResponse
    {
        $this->authorize('createInvoice', $visit);
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:10'],
            'items.*.service_id' => ['required', 'integer', 'exists:services,id'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:20'],
        ], ['items.required' => 'اختار خدمة واحدة على الأقل']);

        $invoice = DB::transaction(function () use ($visit, $data) {
            $visit->loadMissing('patient.insuranceCompany');
            $prices = Service::query()->whereIn('id', collect($data['items'])->pluck('service_id'))->pluck('price', 'id');
            $subtotal = collect($data['items'])->sum(fn ($it) => $prices[$it['service_id']] * $it['qty']);
            $company = $visit->patient->insuranceCompany;
            $insurance = $company ? intdiv($subtotal * $company->coverage_percent, 100) : 0;
            $now = Clinic::now()->utc();

            $invoice = Invoice::query()->create([
                'number' => 'TMP-'.uniqid(),
                'visit_id' => $visit->id, 'patient_id' => $visit->patient_id, 'branch_id' => $visit->branch_id,
                'insurance_company_id' => $insurance > 0 ? $company->id : null,
                'subtotal' => $subtotal, 'discount' => 0, 'insurance_share' => $insurance, 'patient_share' => $subtotal - $insurance,
                'status' => 'issued', 'issued_at' => $now, 'due_at' => $company ? $now->copy()->addDays($company->payment_terms_days) : $now,
            ]);
            $invoice->update(['number' => sprintf('INV-%06d', $invoice->id)]);
            foreach ($data['items'] as $it) {
                $invoice->items()->create(['service_id' => $it['service_id'], 'qty' => $it['qty'], 'unit_price' => $prices[$it['service_id']]]);
            }

            return $invoice;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => "اتعملت الفاتورة {$invoice->number}، والريسبشن هيحصّلها"]);

        return back();
    }
}
