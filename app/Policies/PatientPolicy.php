<?php

namespace App\Policies;

use App\Models\Patient;
use App\Models\User;

class PatientPolicy
{
    /** Patients screen (search): reception, managers, doctors, owner. */
    public function viewAny(User $user): bool
    {
        return $user->hasRole(User::OWNER, User::BRANCH_MANAGER, User::RECEPTIONIST, User::DOCTOR);
    }

    /** Profile: anyone whose access scope includes this patient (accountant: for billing). */
    public function view(User $user, Patient $patient): bool
    {
        return Patient::query()->withTrashed()->whereKey($patient->getKey())->exists();
    }

    /** Receptionists see 29••••••••••12 instead of the full national ID. */
    public function viewFullNationalId(User $user, Patient $patient): bool
    {
        return ! $user->hasRole(User::RECEPTIONIST);
    }
}
