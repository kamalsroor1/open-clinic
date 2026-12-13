<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

/** The role rules from spec section 4, checked against the seeded demo data. */
class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DemoDataSeeder::class;

    private function user(string $email): User
    {
        return User::query()->where('email', $email)->firstOrFail();
    }

    /** A patient of branch A with no booking or visit in branch B. */
    private function branchAOnlyPatient(): Patient
    {
        return Patient::query()->where('home_branch_id', 1)->whereNotNull('national_id')
            ->whereDoesntHave('appointments', fn ($q) => $q->where('branch_id', 2))
            ->whereDoesntHave('visits', fn ($q) => $q->where('branch_id', 2))
            ->whereHas('visits', fn ($q) => $q->whereNotNull('doctor_notes'))
            ->orderBy('id')->firstOrFail();
    }

    public function test_doctor_a_cannot_open_another_doctors_visit(): void
    {
        $doctorA = $this->user('doctor.a@demo.test');
        $other = Visit::query()->where('doctor_id', '<>', $doctorA->doctorId())->whereNotNull('doctor_notes')->orderBy('id')->firstOrFail();
        $own = Visit::query()->where('doctor_id', $doctorA->doctorId())->whereNotNull('doctor_notes')->orderBy('id')->firstOrFail();

        $this->actingAs($doctorA)->get("/visits/{$other->id}")->assertNotFound();
        $this->actingAs($doctorA)->get("/visits/{$own->id}")->assertOk()
            ->assertInertia(fn (Page $page) => $page->component('Visit')->where('visit.doctor_notes', $own->doctor_notes));
    }

    public function test_doctor_sees_only_his_own_visit_notes_on_a_shared_patient(): void
    {
        $doctorA = $this->user('doctor.a@demo.test');
        $patient = Patient::query()->whereHas('visits', fn ($q) => $q->where('doctor_id', $doctorA->doctorId()))
            ->whereHas('visits', fn ($q) => $q->where('doctor_id', '<>', $doctorA->doctorId()))->orderBy('id')->firstOrFail();

        $this->actingAs($doctorA)->get("/patients/{$patient->id}")->assertOk()
            ->assertInertia(fn (Page $page) => $page->component('Patients/Show')
                ->where('invoices', null) // no money for doctors
                ->where('visits', fn ($visits) => collect($visits)->every(fn ($v) => str_contains($v['doctor'], 'د.'))
                    && collect($visits)->pluck('doctor')->unique()->count() === 1));
    }

    public function test_receptionist_b_cannot_see_branch_a_patients(): void
    {
        $patient = $this->branchAOnlyPatient();

        $this->actingAs($this->user('reception.b@demo.test'))->get("/patients/{$patient->id}")->assertNotFound();
        $this->actingAs($this->user('reception.b@demo.test'))->get('/patients?q='.urlencode($patient->file_no))->assertOk()
            ->assertInertia(fn (Page $page) => $page->where('patients.data', []));
        $this->actingAs($this->user('reception.a@demo.test'))->get("/patients/{$patient->id}")->assertOk();
    }

    public function test_receptionist_sees_masked_national_id_and_no_doctor_notes(): void
    {
        $patient = $this->branchAOnlyPatient();
        $masked = substr($patient->national_id, 0, 2).str_repeat('•', 10).substr($patient->national_id, -2);

        $this->actingAs($this->user('reception.a@demo.test'))->get("/patients/{$patient->id}")->assertOk()
            ->assertDontSee($patient->national_id)
            ->assertInertia(fn (Page $page) => $page
                ->where('patient.national_id', $masked)
                ->where('visits', fn ($visits) => collect($visits)->isNotEmpty() && collect($visits)->every(fn ($v) => $v['doctor_notes'] === null)));

        $this->actingAs($this->user('owner@demo.test'))->get("/patients/{$patient->id}")
            ->assertInertia(fn (Page $page) => $page->where('patient.national_id', $patient->national_id));

        $visit = $patient->visits()->firstOrFail();
        $this->actingAs($this->user('reception.a@demo.test'))->get("/visits/{$visit->id}")->assertForbidden();
    }

    public function test_accountant_cannot_see_doctor_notes(): void
    {
        $accountant = $this->user('accountant@demo.test');
        $visit = Visit::query()->whereNotNull('doctor_notes')->orderBy('id')->firstOrFail();

        $this->actingAs($accountant)->get("/visits/{$visit->id}")->assertForbidden();
        $this->actingAs($accountant)->get("/patients/{$visit->patient_id}")->assertOk()
            ->assertInertia(fn (Page $page) => $page
                ->where('visits', fn ($visits) => collect($visits)->every(fn ($v) => $v['doctor_notes'] === null))
                ->where('invoices', fn ($invoices) => collect($invoices)->isNotEmpty()));
        // accountant works on invoices of both branches
        $this->actingAs($accountant)->get('/invoices')->assertOk()
            ->assertInertia(fn (Page $page) => $page->where('invoices.data', fn ($rows) => collect($rows)->pluck('branch')->unique()->count() === 2));
    }

    public function test_doctor_cannot_open_invoices(): void
    {
        $this->actingAs($this->user('doctor.a@demo.test'))->get('/invoices')->assertForbidden();
    }

    public function test_branch_manager_only_sees_own_branch(): void
    {
        $patient = $this->branchAOnlyPatient();
        $this->actingAs($this->user('manager.b@demo.test'))->get("/patients/{$patient->id}")->assertNotFound();
        $this->actingAs($this->user('manager.a@demo.test'))->get("/patients/{$patient->id}")->assertOk();
        $invoiceA = Invoice::query()->where('branch_id', 1)->orderBy('id')->firstOrFail();
        $this->actingAs($this->user('manager.b@demo.test'))->post("/invoices/{$invoiceA->id}/cancel", ['reason' => 'test'])->assertNotFound();
    }

    public function test_opening_a_patient_and_cancelling_an_invoice_are_audited(): void
    {
        $patient = $this->branchAOnlyPatient();
        $reception = $this->user('reception.a@demo.test');
        $this->actingAs($reception)->get("/patients/{$patient->id}")->assertOk();
        $this->assertDatabaseHas('audit_logs', ['user_id' => $reception->id, 'action' => 'patient.view', 'subject_type' => 'Patient', 'subject_id' => $patient->id]);

        $invoice = Invoice::query()->where('status', 'issued')->orderBy('id')->firstOrFail();
        $accountant = $this->user('accountant@demo.test');
        $this->actingAs($accountant)->post("/invoices/{$invoice->id}/cancel", ['reason' => 'اتعملت بالغلط'])->assertRedirect();
        $this->assertSame('cancelled', $invoice->fresh()->status);
        $this->assertSame(1, AuditLog::query()->where(['user_id' => $accountant->id, 'action' => 'invoice.cancel', 'subject_id' => $invoice->id])->count());
    }

    public function test_phone_search_finds_the_whole_family_in_any_format(): void
    {
        $guardian = Patient::query()->whereHas('children')->where('home_branch_id', 1)->orderBy('id')->firstOrFail();
        $n = $guardian->phone_normalized; // 01099991234
        $expected = Patient::query()->where('phone_normalized', $n)->count();
        $this->assertGreaterThanOrEqual(3, $expected);

        $arabic = strtr($n, ['0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤', '5' => '٥', '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩']);
        foreach (['+2'.$n, substr($n, 0, 4).' '.substr($n, 4, 3).' '.substr($n, 7), $arabic, '0020'.substr($n, 1)] as $q) {
            $this->actingAs($this->user('reception.a@demo.test'))->get('/patients?q='.urlencode($q))->assertOk()
                ->assertInertia(fn (Page $page) => $page->where('mode', 'phone')->count('patients.data', $expected));
        }
    }

    public function test_booking_form_refuses_a_taken_slot(): void
    {
        $reception = $this->user('reception.a@demo.test');
        $taken = Appointment::query()->where('branch_id', 1)->whereIn('status', ['booked', 'confirmed'])
            ->where('starts_at', '>', now()->addDays(3))->orderBy('starts_at')->firstOrFail();
        $patient = Patient::query()->where('home_branch_id', 1)->orderBy('id')->firstOrFail();

        $this->actingAs($reception)->post('/appointments', [
            'patient_id' => $patient->id, 'doctor_id' => $taken->doctor_id, 'branch_id' => 1,
            'starts_at' => $taken->starts_at->toIso8601String(), 'source' => 'phone',
        ])->assertSessionHasErrors('starts_at');
    }
}
