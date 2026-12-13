<?php

namespace App\Policies;

use App\Models\Invoice;
use App\Models\User;

class InvoicePolicy
{
    /** Invoices screen: accountant, reception, managers, owner. Doctors never see money. */
    public function viewAny(User $user): bool
    {
        return $user->hasRole(User::OWNER, User::BRANCH_MANAGER, User::RECEPTIONIST, User::ACCOUNTANT);
    }

    public function collect(User $user, Invoice $invoice): bool
    {
        return $this->viewAny($user)
            && in_array($invoice->status, ['issued', 'partially_paid'], true)
            && Invoice::query()->whereKey($invoice->getKey())->exists();
    }

    /** Cancel with a reason: accountant, branch manager, owner. */
    public function cancel(User $user, Invoice $invoice): bool
    {
        return $user->hasRole(User::OWNER, User::BRANCH_MANAGER, User::ACCOUNTANT)
            && $invoice->status !== 'cancelled'
            && Invoice::query()->whereKey($invoice->getKey())->exists();
    }
}
