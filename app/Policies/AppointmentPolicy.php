<?php

namespace App\Policies;

use App\Models\Appointment;
use App\Models\User;

class AppointmentPolicy
{
    public function create(User $user): bool
    {
        return $user->hasRole(User::OWNER, User::BRANCH_MANAGER, User::RECEPTIONIST);
    }

    /** Check-in, no-show, cancel: front desk of that branch. */
    public function manage(User $user, Appointment $appointment): bool
    {
        return $this->create($user) && $this->inScope($appointment);
    }

    /** The doctor opens the visit for his own arrived patient. */
    public function startVisit(User $user, Appointment $appointment): bool
    {
        return $appointment->status === 'arrived'
            && ($user->hasRole(User::OWNER, User::BRANCH_MANAGER) || $appointment->doctor_id === $user->doctorId())
            && $this->inScope($appointment);
    }

    private function inScope(Appointment $appointment): bool
    {
        return Appointment::query()->whereKey($appointment->getKey())->exists();
    }
}
