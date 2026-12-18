<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DataSharingAgreement extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'data_sharing_agreements';
    protected $guarded = [];
    protected $casts = ['allowed_fields' => 'array', 'effective_from' => 'date', 'effective_to' => 'date'];
    public function organization() { return $this->belongsTo(Organization::class); }
}
