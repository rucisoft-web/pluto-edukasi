<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TicketMessage extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'ticket_messages';
    protected $guarded = [];
    protected $casts = ['internal' => 'boolean'];
    public function author() { return $this->belongsTo(User::class, 'author_id'); }
}
