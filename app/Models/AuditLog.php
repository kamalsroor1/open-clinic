<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class AuditLog extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['at' => 'datetime'];
    }

    public static function record(Request $request, string $action, Model $subject): void
    {
        static::query()->create([
            'user_id' => $request->user()?->id,
            'action' => $action,
            'subject_type' => class_basename($subject),
            'subject_id' => $subject->getKey(),
            'ip' => $request->ip(),
            'at' => now(),
        ]);
    }
}
