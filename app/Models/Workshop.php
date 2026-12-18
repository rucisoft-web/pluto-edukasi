<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Workshop extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'workshops';
    protected $guarded = [];
    protected $casts = ['start_at' => 'datetime', 'end_at' => 'datetime', 'registration_closes_at' => 'datetime', 'pass_policy' => 'array', 'policy_locked_at' => 'datetime', 'reconciled_at' => 'datetime', 'fee' => 'decimal:2'];

    public function program() { return $this->belongsTo(Program::class); }
    public function organizer() { return $this->belongsTo(Organization::class, 'organizer_id'); }
    public function region() { return $this->belongsTo(Region::class); }
    public function plan() { return $this->belongsTo(MembershipPlan::class, 'plan_id'); }
    public function sessions() { return $this->hasMany(WorkshopSession::class)->orderBy('starts_at'); }
    public function participants() { return $this->hasMany(WorkshopParticipant::class); }
    public function rooms() { return $this->hasMany(Room::class); }
    public function costs() { return $this->hasMany(WorkshopCost::class); }
    /** Berita laporan kegiatan di situs publik. */
    public function reports() { return $this->hasMany(CmsPost::class)->where('kind', 'berita'); }
}
