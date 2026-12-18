<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RegistrationOtp extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'registration_otps';
    protected $guarded = [];
    protected $casts = ['payload' => 'array', 'expires_at' => 'datetime', 'used_at' => 'datetime'];
}
