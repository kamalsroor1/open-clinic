<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Fortify::authenticateUsing(function (Request $request) {
            $user = User::query()->where('email', $request->string('email'))->first();

            return $user && $user->is_active && Hash::check((string) $request->string('password'), $user->password) ? $user : null;
        });

        // Login page with «ادخل كـ...» buttons for the demo users.
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/Login', [
            'status' => $request->session()->get('status'),
            'demoPassword' => (string) config('clinic.demo_password'),
            'demoUsers' => User::query()->whereIn('email', [
                'owner@demo.test', 'manager.a@demo.test', 'doctor.a@demo.test',
                'reception.a@demo.test', 'reception.b@demo.test', 'accountant@demo.test',
            ])->with('branch')->get()->sortBy(fn ($u) => array_search($u->role, array_keys(User::ROLE_LABELS)))->values()
                ->map(fn (User $u) => [
                    'email' => $u->email,
                    'name' => $u->name,
                    'role' => $u->roleLabel(),
                    'branch' => $u->branch?->name ?? 'الفرعين',
                ]),
        ]));

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(30)->by($throttleKey);
        });
    }
}
