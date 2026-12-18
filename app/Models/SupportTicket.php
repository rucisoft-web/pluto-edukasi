<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupportTicket extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'support_tickets';
    protected $guarded = [];
    protected $casts = ['sla_due_at' => 'datetime', 'resolved_at' => 'datetime'];
    public function user() { return $this->belongsTo(User::class); }
    public function assignee() { return $this->belongsTo(User::class, 'assigned_to'); }
    public function messages() { return $this->hasMany(TicketMessage::class, 'ticket_id')->orderBy('id'); }
}
