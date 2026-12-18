<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApiToken extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'api_tokens';
    protected $guarded = [];
    protected $casts = ['abilities' => 'array', 'last_used_at' => 'datetime', 'expires_at' => 'datetime', 'revoked_at' => 'datetime'];
    protected $hidden = ['token_hash'];
    public function user() { return $this->belongsTo(User::class); }
}
