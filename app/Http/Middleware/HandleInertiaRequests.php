<?php

namespace App\Http\Middleware;

use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\User;
use App\Support\Clinic;
use App\Support\Present;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        /** @var User|null $user */
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('clinic.name'),
            'today' => Present::day(Clinic::today()),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                    'role_label' => $user->roleLabel(),
                    'branch' => $user->branch?->name,
                ] : null,
                'can' => $user ? [
                    'patients' => $user->can('viewAny', Patient::class),
                    'book' => $user->can('create', Appointment::class),
                    'invoices' => $user->can('viewAny', Invoice::class),
                    'today' => ! $user->hasRole(User::ACCOUNTANT),
                    'money' => ! $user->hasRole(User::DOCTOR),
                ] : null,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
