<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LearningContent extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'learning_contents';
    protected $guarded = [];
    protected $casts = ['validated_at' => 'datetime', 'published_at' => 'datetime', 'source_created_at' => 'datetime', 'excluded' => 'boolean'];
    public function creator() { return $this->belongsTo(User::class, 'creator_id'); }
    public function school() { return $this->belongsTo(School::class); }
    public function versions() { return $this->hasMany(ContentVersion::class, 'content_id'); }
}
