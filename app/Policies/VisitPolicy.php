<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Visit;

class VisitPolicy
{
    /** Visit screen: the visit's own doctor, the branch manager, the owner. Never reception or accountant. */
    public function view(User $user, Visit $visit): bool
    {
        if ($user->role === User::DOCTOR) {
            return $visit->doctor_id === $user->doctorId();
        }

        return $user->hasRole(User::OWNER, User::BRANCH_MANAGER) && Visit::query()->whereKey($visit->getKey())->exists();
    }

    /** doctor_notes: same people as the visit screen. Reception and accountant never see them. */
    public function viewNotes(User $user, Visit $visit): bool
    {
        return $this->view($user, $visit);
    }

    /** Only the visit's own doctor writes the notes. */
    public function update(User $user, Visit $visit): bool
    {
        return $user->role === User::DOCTOR && $visit->doctor_id === $user->doctorId();
    }

    public function createInvoice(User $user, Visit $visit): bool
    {
        return $this->view($user, $visit)
            && ! $visit->invoices()->withoutGlobalScopes()->where('status', '<>', 'cancelled')->exists();
    }
}
