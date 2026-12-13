<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Support\Clinic;
use App\Support\Present;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class InvoiceController extends Controller
{
    public const FILTERS = [
        'all' => 'الكل',
        'overdue' => 'متأخرة',
        'unpaid' => 'مش مدفوعة',
        'insurance' => 'تأمين',
        'cancelled' => 'ملغية',
    ];

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Invoice::class);
        /** @var User $user */
        $user = $request->user();
        $filter = array_key_exists($request->input('filter'), self::FILTERS) ? $request->input('filter') : 'all';
        $branchId = $user->isBranchLocked() ? null : ($request->integer('branch') ?: null);
        $q = trim((string) $request->string('q'));

        $base = fn () => Invoice::query()->when($branchId, fn ($b) => $b->where('invoices.branch_id', $branchId));
        $apply = function (Builder $b, string $f) {
            return match ($f) {
                'overdue' => $b->overdue(),
                'unpaid' => $b->open(),
                'insurance' => $b->where('insurance_share', '>', 0)->where('status', '<>', 'cancelled'),
                'cancelled' => $b->where('status', 'cancelled'),
                default => $b,
            };
        };

        $invoices = $apply($base(), $filter)
            ->with(['patient', 'branch', 'insuranceCompany'])
            ->withSum('payments as paid_sum', 'amount')
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('number', 'ilike', "%{$q}%")
                ->orWhereHas('patient', fn ($p) => $p->withTrashed()->where('name', 'ilike', "%{$q}%")->orWhere('file_no', 'ilike', "%{$q}%"))))
            ->when($filter === 'overdue', fn ($b) => $b->orderBy('due_at'), fn ($b) => $b->latest('issued_at'))
            ->paginate(25)->withQueryString();

        $paidSub = '(SELECT COALESCE(sum(amount), 0) FROM payments WHERE payments.invoice_id = invoices.id)';
        $openStats = $base()->open()->selectRaw("count(*) AS n, COALESCE(sum(subtotal - discount - {$paidSub}), 0) AS amount")->first();
        $overdueStats = $base()->overdue()->selectRaw("count(*) AS n, COALESCE(sum(subtotal - discount - {$paidSub}), 0) AS amount")->first();

        return Inertia::render('Invoices', [
            'filter' => $filter,
            'filters' => self::FILTERS,
            'q' => $q,
            'branchId' => $branchId,
            'branches' => $user->isBranchLocked() ? [] : Branch::query()->orderBy('id')->get(['id', 'name']),
            'invoices' => $invoices->through(fn (Invoice $i) => [
                ...Present::invoice($i),
                'can_collect' => $user->can('collect', $i),
                'can_cancel' => $user->can('cancel', $i),
            ]),
            'stats' => [
                'open' => ['count' => (int) $openStats->n, 'amount' => (int) $openStats->amount],
                'overdue' => ['count' => (int) $overdueStats->n, 'amount' => (int) $overdueStats->amount],
            ],
            'methods' => collect(Payment::METHODS),
        ]);
    }

    public function collect(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('collect', $invoice);
        $remaining = $invoice->total() - $invoice->paidAmount();
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'method' => ['required', Rule::in(array_keys(Payment::METHODS))],
        ]);
        $amount = (int) round($data['amount'] * 100);
        if ($amount > $remaining) {
            return back()->withErrors(['amount' => 'المبلغ أكبر من الباقي ('.number_format($remaining / 100, 2).' ج.م)']);
        }

        DB::transaction(function () use ($invoice, $amount, $data, $request) {
            $invoice->payments()->create(['amount' => $amount, 'method' => $data['method'], 'received_by' => $request->user()->id, 'paid_at' => Clinic::now()->utc()]);
            $invoice->refreshStatus();
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => 'اتحصّل '.number_format($amount / 100, 2).' ج.م على '.$invoice->number]);

        return back();
    }

    public function cancel(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('cancel', $invoice);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:200']], ['reason.required' => 'لازم تكتب سبب الإلغاء']);

        $invoice->update(['status' => 'cancelled', 'cancelled_reason' => $data['reason'], 'cancelled_by' => $request->user()->id, 'cancelled_at' => Clinic::now()->utc()]);
        AuditLog::record($request, 'invoice.cancel', $invoice);
        Inertia::flash('toast', ['type' => 'success', 'message' => "الفاتورة {$invoice->number} اتلغت"]);

        return back();
    }
}
