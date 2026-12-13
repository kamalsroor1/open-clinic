<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Doctor extends Model
{
    protected $guarded = [];

    public const SPECIALTIES = [
        'internal' => 'باطنة',
        'pediatrics' => 'أطفال',
        'dental' => 'أسنان',
        'dermatology' => 'جلدية',
        'gynecology' => 'نسا',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(DoctorSchedule::class);
    }

    public function leaves(): HasMany
    {
        return $this->hasMany(DoctorLeave::class);
    }

    public function specialtyLabel(): string
    {
        return self::SPECIALTIES[$this->specialty] ?? $this->specialty;
    }
}
