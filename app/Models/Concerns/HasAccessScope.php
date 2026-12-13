<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * Row-level access as a global scope: every query made while a user is logged in
 * only sees the rows that user's role and branch allow (section 4 of the spec).
 * Console commands and seeders run without a user, so they see everything.
 */
trait HasAccessScope
{
    public static function bootHasAccessScope(): void
    {
        static::addGlobalScope('access', function (Builder $query) {
            $user = Auth::guard('web')->hasUser() ? Auth::guard('web')->user() : null;

            if ($user instanceof User) {
                static::applyAccess($query, $user);
            }
        });
    }

    abstract public static function applyAccess(Builder $query, User $user): void;
}
