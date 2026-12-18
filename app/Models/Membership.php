<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Membership extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'memberships';
    protected $guarded = [];
    protected $casts = ['period_start' => 'date', 'period_end' => 'date', 'price' => 'decimal:2', 'approved_at' => 'datetime', 'auto_renew' => 'boolean'];

    public function plan() { return $this->belongsTo(MembershipPlan::class, 'plan_id'); }
    public function payerOrg() { return $this->belongsTo(Organization::class, 'payer_org_id'); }
    public function payerUser() { return $this->belongsTo(User::class, 'payer_user_id'); }
    public function school() { return $this->belongsTo(School::class); }
    public function workshop() { return $this->belongsTo(Workshop::class); }
    public function seats() { return $this->hasMany(MembershipSeat::class); }
    public function invoices() { return $this->hasMany(Invoice::class); }
    /** MEM-04: "segera berakhir" adalah flag turunan, bukan status. */
    public function getExpiringSoonAttribute(): bool
    {
        return in_array($this->status, ['active', 'trial']) && $this->period_end && $this->period_end->between(now()->startOfDay(), now()->addDays(30));
    }
}
