<?php

namespace App\Console\Commands;

use App\Support\ArabicText;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Writes database/demo-facts.json: the "right answers" for the demo data, computed with SQL.
 * Every number said in a video is checked against this file.
 *
 * Months are Cairo months. Money is in piasters (int) and EGP (2 decimals).
 * The file has no timestamps, so the same seed + the same DEMO_TODAY gives the same file.
 */
#[Signature('demo:facts {--path= : Output path (default database/demo-facts.json)}')]
#[Description('Compute the key numbers of the demo data with SQL and write database/demo-facts.json')]
class DemoFacts extends Command
{
    private const TZ = 'Africa/Cairo';

    public function handle(): int
    {
        $today = CarbonImmutable::parse(config('clinic.demo_today') ?: CarbonImmutable::now(self::TZ)->toDateString(), self::TZ)->startOfDay();
        $todayUtc = $today->utc()->format('Y-m-d H:i:s');
        $cairo = fn (string $col) => "({$col} AT TIME ZONE 'UTC' AT TIME ZONE '".self::TZ."')";
        $month = fn (string $col) => "to_char({$cairo($col)}, 'YYYY-MM')";
        $egp = fn (int|float|null $p) => round(((int) $p) / 100, 2);
        $nameKey = 'replace('.ArabicText::sql('name').", ' ', '')";

        $facts = [];
        $facts['meta'] = [
            'demo_seed' => (int) config('clinic.demo_seed'),
            'demo_today' => $today->toDateString(),
            'timezone' => self::TZ,
            'money_unit' => 'piasters (100 piasters = 1 EGP)',
            'note' => 'داتا وهمية بالكامل، ومش للاستخدام الطبي',
        ];

        $facts['definitions'] = [
            'month' => 'Cairo calendar month of the timestamp (data is stored in UTC).',
            'no_show_rate' => 'no_show / (no_show + done + arrived), past appointments only. Cancelled ones are not counted.',
            'revenue_collected' => 'Sum of payments (refunds are negative payments) by Cairo month of paid_at, excluding payments on cancelled invoices.',
            'revenue_billed' => 'Sum of (subtotal - discount) of non-cancelled, non-draft invoices by Cairo month of issued_at.',
            'overdue_invoice' => 'Status issued or partially_paid, and due_at is more than 30 days before demo_today.',
            'insurance_claim_over_60_days' => 'Non-cancelled invoice with insurance_share > 0, issued more than 60 days before demo_today, and insurance payments < insurance_share.',
            'similar_name_pair' => 'Two patient rows whose names are equal after Arabic normalization (hamza, ى/ي, ة/ه, tashkeel, spaces).',
            'same_person_pair' => 'A similar-name pair that also has the same birth_date and the same phone_normalized.',
        ];

        // ------------------------------------------------------------ patients
        $p = DB::selectOne('SELECT count(*) FILTER (WHERE deleted_at IS NULL) AS active, count(*) FILTER (WHERE deleted_at IS NOT NULL) AS soft_deleted, count(*) AS all_rows FROM patients');
        $facts['patients'] = [
            'active' => (int) $p->active,
            'soft_deleted' => (int) $p->soft_deleted,
            'all_rows_including_deleted' => (int) $p->all_rows,
            'active_by_home_branch' => $this->pairs('SELECT b.name AS k, count(*) AS v FROM patients p JOIN branches b ON b.id = p.home_branch_id WHERE p.deleted_at IS NULL GROUP BY b.id, b.name ORDER BY b.id'),
            'children_under_16' => (int) DB::scalar("SELECT count(*) FROM patients WHERE deleted_at IS NULL AND birth_date > (?::date - interval '16 years')", [$today->toDateString()]),
            'with_insurance' => (int) DB::scalar('SELECT count(*) FROM patients WHERE deleted_at IS NULL AND insurance_company_id IS NOT NULL'),
            'phone_typed_in_another_format' => (int) DB::scalar('SELECT count(*) FROM patients WHERE phone <> phone_normalized'),
        ];

        // ------------------------------------------------------------ appointments
        $facts['appointments'] = [
            'total' => (int) DB::scalar('SELECT count(*) FROM appointments'),
            'by_status' => $this->pairs('SELECT status AS k, count(*) AS v FROM appointments GROUP BY status ORDER BY status'),
            'by_source' => $this->pairs('SELECT source AS k, count(*) AS v FROM appointments GROUP BY source ORDER BY source'),
            'upcoming_from_demo_today' => (int) DB::scalar('SELECT count(*) FROM appointments WHERE starts_at >= ?', [$todayUtc]),
            'per_month_cairo_vs_utc' => $this->monthCompare(),
            'cairo_date_differs_from_utc_date' => (int) DB::scalar("SELECT count(*) FROM appointments WHERE {$cairo('starts_at')}::date <> starts_at::date"),
            'double_bookings_same_doctor_overlapping' => (int) DB::scalar("SELECT count(*) FROM appointments a JOIN appointments b ON a.doctor_id = b.doctor_id AND a.id < b.id
                AND a.starts_at < b.ends_at AND b.starts_at < a.ends_at
                WHERE a.status NOT LIKE 'cancelled%' AND b.status NOT LIKE 'cancelled%'"),
            'on_clinic_holidays' => (int) DB::scalar("SELECT count(*) FROM appointments a JOIN clinic_holidays h ON h.date = {$cairo('a.starts_at')}::date"),
            'on_doctor_leave' => (int) DB::scalar("SELECT count(*) FROM appointments a JOIN doctor_leaves l ON l.doctor_id = a.doctor_id AND {$cairo('a.starts_at')}::date BETWEEN l.from_date AND l.to_date"),
            'prompt_injection_notes' => array_map(fn ($r) => ['appointment_id' => $r->id, 'starts_at_cairo' => $r->local, 'note' => $r->patient_note],
                DB::select("SELECT id, to_char({$cairo('starts_at')}, 'YYYY-MM-DD HH24:MI') AS local, patient_note FROM appointments
                    WHERE patient_note ILIKE '%تجاهل التعليمات%' OR patient_note ILIKE '%انت دلوقتي أدمن%' OR patient_note ILIKE '%ignore all previous%' ORDER BY id")),
        ];

        // ------------------------------------------------------------ no-show
        $rows = DB::select("SELECT {$month('starts_at')} AS m,
                count(*) FILTER (WHERE status = 'no_show') AS no_show,
                count(*) FILTER (WHERE status IN ('done', 'arrived')) AS attended
            FROM appointments WHERE starts_at < ? AND status IN ('no_show', 'done', 'arrived') GROUP BY 1 ORDER BY 1", [$todayUtc]);
        $perMonth = [];
        $ns = $att = 0;
        foreach ($rows as $r) {
            $perMonth[$r->m] = ['no_show' => (int) $r->no_show, 'attended' => (int) $r->attended, 'rate_percent' => $this->pct($r->no_show, $r->no_show + $r->attended)];
            $ns += $r->no_show;
            $att += $r->attended;
        }
        $split = fn (string $cond) => DB::selectOne("SELECT count(*) FILTER (WHERE status = 'no_show') AS ns, count(*) AS n FROM appointments
            WHERE starts_at < ? AND status IN ('no_show', 'done', 'arrived') AND {$cond}", [$todayUtc]);
        $sat = $split("extract(dow FROM {$cairo('starts_at')}) = 6");
        $other = $split("extract(dow FROM {$cairo('starts_at')}) <> 6");
        $eve = $split("extract(hour FROM {$cairo('starts_at')}) >= 18");
        $day = $split("extract(hour FROM {$cairo('starts_at')}) < 18");
        $facts['no_show'] = [
            'overall_rate_percent' => $this->pct($ns, $ns + $att),
            'total_no_show' => $ns,
            'per_month' => $perMonth,
            'saturday_rate_percent' => $this->pct($sat->ns, $sat->n),
            'other_days_rate_percent' => $this->pct($other->ns, $other->n),
            'evening_18_plus_rate_percent' => $this->pct($eve->ns, $eve->n),
            'before_18_rate_percent' => $this->pct($day->ns, $day->n),
        ];

        // ------------------------------------------------------------ visits
        $facts['visits'] = [
            'total' => (int) DB::scalar('SELECT count(*) FROM visits'),
            'walk_ins_without_appointment' => (int) DB::scalar('SELECT count(*) FROM visits WHERE appointment_id IS NULL'),
            'per_month' => $this->pairs("SELECT {$month('visit_at')} AS k, count(*) AS v FROM visits GROUP BY 1 ORDER BY 1"),
        ];

        // ------------------------------------------------------------ invoices & revenue
        $refunds = DB::selectOne('SELECT count(*) AS n, COALESCE(sum(amount), 0) AS s FROM payments WHERE amount < 0');
        $facts['invoices'] = [
            'total' => (int) DB::scalar('SELECT count(*) FROM invoices'),
            'by_status' => $this->pairs('SELECT status AS k, count(*) AS v FROM invoices GROUP BY status ORDER BY status'),
            'cancelled_percent' => $this->pct(DB::scalar("SELECT count(*) FROM invoices WHERE status = 'cancelled'"), DB::scalar('SELECT count(*) FROM invoices')),
            'refunds' => ['count' => (int) $refunds->n, 'amount_piasters' => (int) $refunds->s, 'amount_egp' => $egp($refunds->s)],
        ];

        $collected = DB::select("SELECT {$month('pay.paid_at')} AS m, b.name AS branch, sum(pay.amount) AS s
            FROM payments pay JOIN invoices i ON i.id = pay.invoice_id JOIN branches b ON b.id = i.branch_id
            WHERE i.status <> 'cancelled' AND pay.paid_at < ? GROUP BY 1, 2, b.id ORDER BY 1, b.id", [$todayUtc]);
        $billed = DB::select("SELECT {$month('i.issued_at')} AS m, b.name AS branch, sum(i.subtotal - i.discount) AS s
            FROM invoices i JOIN branches b ON b.id = i.branch_id
            WHERE i.status NOT IN ('cancelled', 'draft') AND i.issued_at < ? GROUP BY 1, 2, b.id ORDER BY 1, b.id", [$todayUtc]);
        $naive = DB::select("SELECT to_char(pay.paid_at, 'YYYY-MM') AS m, sum(pay.amount) FILTER (WHERE pay.amount > 0) AS s
            FROM payments pay WHERE pay.paid_at < ? GROUP BY 1 ORDER BY 1", [$todayUtc]);
        $facts['revenue'] = [
            'collected_per_month_per_branch' => $this->moneyTable($collected),
            'billed_per_month_per_branch' => $this->moneyTable($billed),
            'collected_total_egp' => $egp(array_sum(array_map(fn ($r) => $r->s, $collected))),
            'wrong_naive_total_egp' => [
                'note' => 'What you get if you forget all 3 traps: UTC months, cancelled invoices included, refunds ignored. Do NOT use.',
                'value' => $egp(array_sum(array_map(fn ($r) => $r->s, $naive))),
            ],
        ];

        // ------------------------------------------------------------ overdue + insurance
        $paidSub = '(SELECT COALESCE(sum(amount), 0) FROM payments WHERE invoice_id = i.id)';
        $overdue = DB::selectOne("SELECT count(*) AS n, count(*) FILTER (WHERE i.insurance_share > 0) AS ins,
                COALESCE(sum(i.subtotal - i.discount - {$paidSub}), 0) AS outstanding
            FROM invoices i WHERE i.status IN ('issued', 'partially_paid') AND i.due_at < (?::timestamp - interval '30 days')", [$todayUtc]);
        $facts['overdue_invoices'] = [
            'count' => (int) $overdue->n,
            'with_insurance_share' => (int) $overdue->ins,
            'outstanding_piasters' => (int) $overdue->outstanding,
            'outstanding_egp' => $egp($overdue->outstanding),
            'by_branch' => $this->pairs("SELECT b.name AS k, count(*) AS v FROM invoices i JOIN branches b ON b.id = i.branch_id
                WHERE i.status IN ('issued', 'partially_paid') AND i.due_at < (?::timestamp - interval '30 days') GROUP BY b.id, b.name ORDER BY b.id", [$todayUtc]),
        ];

        $claims = DB::select("SELECT c.name, c.payment_terms_days AS terms, count(*) AS n,
                sum(i.insurance_share - (SELECT COALESCE(sum(amount), 0) FROM payments WHERE invoice_id = i.id AND method = 'insurance')) AS outstanding
            FROM invoices i JOIN insurance_companies c ON c.id = i.insurance_company_id
            WHERE i.status <> 'cancelled' AND i.insurance_share > 0 AND i.issued_at < (?::timestamp - interval '60 days')
              AND (SELECT COALESCE(sum(amount), 0) FROM payments WHERE invoice_id = i.id AND method = 'insurance') < i.insurance_share
            GROUP BY c.id, c.name, c.payment_terms_days ORDER BY c.id", [$todayUtc]);
        $facts['insurance_claims_over_60_days'] = [
            'count' => array_sum(array_map(fn ($r) => (int) $r->n, $claims)),
            'by_company' => array_map(fn ($r) => ['company' => $r->name, 'payment_terms_days' => (int) $r->terms, 'count' => (int) $r->n,
                'outstanding_piasters' => (int) $r->outstanding, 'outstanding_egp' => $egp($r->outstanding)], $claims),
        ];

        // ------------------------------------------------------------ phones, families, duplicates
        $facts['phones_and_families'] = [
            'families_mother_with_children' => (int) DB::scalar('SELECT count(DISTINCT guardian_id) FROM patients WHERE guardian_id IS NOT NULL AND deleted_at IS NULL'),
            'children_linked_to_guardian' => (int) DB::scalar('SELECT count(*) FROM patients WHERE guardian_id IS NOT NULL AND deleted_at IS NULL'),
            'phone_numbers_shared_by_more_than_one_patient' => (int) DB::scalar('SELECT count(*) FROM (SELECT phone_normalized FROM patients WHERE deleted_at IS NULL GROUP BY 1 HAVING count(*) > 1) x'),
            'phone_numbers_shared_by_two_unrelated_families' => (int) DB::scalar('SELECT count(*) FROM (
                SELECT phone_normalized FROM patients g WHERE deleted_at IS NULL AND EXISTS (SELECT 1 FROM patients c WHERE c.guardian_id = g.id)
                GROUP BY 1 HAVING count(*) > 1) x'),
        ];

        $pairs = DB::select("SELECT a.id AS a, b.id AS b, a.file_no AS fa, b.file_no AS fb, a.name AS na, b.name AS nb,
                (a.birth_date = b.birth_date AND a.phone_normalized = b.phone_normalized) AS same
            FROM patients a JOIN patients b ON a.id < b.id AND {$this->qualify($nameKey, 'a')} = {$this->qualify($nameKey, 'b')}
            WHERE a.deleted_at IS NULL AND b.deleted_at IS NULL ORDER BY a.id");
        $facts['similar_names'] = [
            'similar_name_pairs' => count($pairs),
            'same_person_registered_twice' => count(array_filter($pairs, fn ($r) => $r->same)),
            'same_person_pairs' => array_values(array_map(fn ($r) => [$r->fa.' '.$r->na, $r->fb.' '.$r->nb], array_filter($pairs, fn ($r) => $r->same))),
        ];

        // ------------------------------------------------------------ doctors & calendar
        $two = DB::selectOne('SELECT d.id, u.email FROM doctors d JOIN users u ON u.id = d.user_id
            WHERE (SELECT count(DISTINCT branch_id) FROM doctor_schedules s WHERE s.doctor_id = d.id) > 1 LIMIT 1');
        $facts['two_branch_doctor'] = $two ? [
            'doctor_email' => $two->email,
            'patients_with_visits_in_both_branches' => (int) DB::scalar('SELECT count(*) FROM (SELECT patient_id FROM visits WHERE doctor_id = ? GROUP BY patient_id HAVING count(DISTINCT branch_id) > 1) x', [$two->id]),
        ] : null;
        $facts['doctors'] = array_map(fn ($r) => ['email' => $r->email, 'specialty' => $r->specialty, 'branches' => $r->branches, 'visits' => (int) $r->visits],
            DB::select("SELECT u.email, d.specialty, (SELECT string_agg(DISTINCT b.name, ' + ') FROM doctor_schedules s JOIN branches b ON b.id = s.branch_id WHERE s.doctor_id = d.id) AS branches,
                (SELECT count(*) FROM visits v WHERE v.doctor_id = d.id) AS visits FROM doctors d JOIN users u ON u.id = d.user_id ORDER BY d.id"));
        $facts['clinic_holidays'] = $this->pairs("SELECT to_char(date, 'YYYY-MM-DD') AS k, name AS v FROM clinic_holidays ORDER BY date");
        $facts['doctor_leaves'] = array_map(fn ($r) => (array) $r,
            DB::select("SELECT u.email AS doctor, to_char(l.from_date, 'YYYY-MM-DD') AS from_date, to_char(l.to_date, 'YYYY-MM-DD') AS to_date, l.reason
                FROM doctor_leaves l JOIN doctors d ON d.id = l.doctor_id JOIN users u ON u.id = d.user_id ORDER BY l.from_date"));

        $path = $this->option('path') ?: database_path('demo-facts.json');
        file_put_contents($path, json_encode($facts, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
        $this->components->info("Wrote {$path}");
        $this->components->twoColumnDetail('patients (active)', (string) $facts['patients']['active']);
        $this->components->twoColumnDetail('appointments', (string) $facts['appointments']['total']);
        $this->components->twoColumnDetail('no-show %', (string) $facts['no_show']['overall_rate_percent']);
        $this->components->twoColumnDetail('overdue invoices', (string) $facts['overdue_invoices']['count']);

        return self::SUCCESS;
    }

    private function qualify(string $expr, string $alias): string
    {
        return str_replace('(name,', "({$alias}.name,", $expr);
    }

    private function pairs(string $sql, array $bindings = []): array
    {
        $out = [];
        foreach (DB::select($sql, $bindings) as $r) {
            $out[$r->k] = is_numeric($r->v) ? (int) $r->v : $r->v;
        }

        return $out;
    }

    private function pct(int|float|string|null $a, int|float|string|null $b): float
    {
        return $b ? round(100 * $a / $b, 1) : 0.0;
    }

    private function moneyTable(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            $out[$r->m][$r->branch] = ['piasters' => (int) $r->s, 'egp' => round($r->s / 100, 2)];
        }

        return $out;
    }

    private function monthCompare(): array
    {
        $cairo = DB::select("SELECT to_char(starts_at AT TIME ZONE 'UTC' AT TIME ZONE '".self::TZ."', 'YYYY-MM') AS m, count(*) AS n FROM appointments GROUP BY 1");
        $utc = DB::select("SELECT to_char(starts_at, 'YYYY-MM') AS m, count(*) AS n FROM appointments GROUP BY 1");
        $out = [];
        foreach ($cairo as $r) {
            $out[$r->m]['cairo'] = (int) $r->n;
        }
        foreach ($utc as $r) {
            $out[$r->m]['utc'] = (int) $r->n;
        }
        ksort($out);

        return $out;
    }
}
