<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Region extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'regions';
    protected $guarded = [];
    protected $casts = ['center_lat' => 'float', 'center_lng' => 'float'];

    public function parent() { return $this->belongsTo(Region::class, 'parent_id'); }
    public function children() { return $this->hasMany(Region::class, 'parent_id'); }
    /** ID wilayah ini beserta seluruh turunannya. */
    public static function descendantIds(array $ids): array
    {
        $all = $ids; $frontier = $ids;
        while ($frontier) {
            $frontier = static::whereIn('parent_id', $frontier)->pluck('id')->all();
            $all = array_merge($all, $frontier);
        }
        return array_values(array_unique(array_map('intval', $all)));
    }
    /** Rantai induk (provinsi > kabupaten > kecamatan). */
    public function chain(): array
    {
        $out = []; $r = $this;
        while ($r) { array_unshift($out, $r); $r = $r->parent_id ? static::find($r->parent_id) : null; }
        return $out;
    }
}
