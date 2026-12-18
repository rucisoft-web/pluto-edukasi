<?php

namespace App\Models\Concerns;

use Illuminate\Support\Carbon;

/**
 * Semua kolom waktu disimpan sebagai waktu dinding zona aplikasi (WIB).
 * Nilai yang datang dengan offset lain (mis. ISO-8601 "Z" dari API/klien) dikonversi lebih dulu
 * agar tidak bergeser saat dibaca kembali.
 */
trait LocalDates
{
    public function fromDateTime($value)
    {
        if (empty($value)) {
            return $value;
        }
        $c = $this->asDateTime($value);
        if ($c instanceof \DateTimeInterface) {
            $c = Carbon::instance($c)->setTimezone(config('app.timezone'));
        }
        return $c->format($this->getDateFormat());
    }

    /** Kolom bertipe tanggal disimpan "Y-m-d" agar perbandingan konsisten di MySQL/MariaDB maupun SQLite. */
    public function setAttribute($key, $value)
    {
        $r = parent::setAttribute($key, $value);
        $cast = $this->getCasts()[$key] ?? null;
        if ($value !== null && is_string($cast) && ($cast === 'date' || $cast === 'immutable_date' || str_starts_with($cast, 'date:') || str_starts_with($cast, 'immutable_date:')) && is_string($this->attributes[$key] ?? null)) {
            $this->attributes[$key] = substr($this->attributes[$key], 0, 10);
        }
        return $r;
    }
}
