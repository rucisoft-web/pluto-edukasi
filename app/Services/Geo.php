<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\GeocodeRequest;
use App\Models\School;
use App\Models\SchoolLocationChange;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Bab 9: geocoding dan verifikasi lokasi sekolah.
 * Tidak pernah memakai titik pusat kecamatan sebagai lokasi sekolah (GIS-06). Hasil ambigu wajib dikonfirmasi di peta (GIS-02).
 */
class Geo
{
    public function enabled(): bool
    {
        return (bool) config('hub.google_maps_server_key');
    }

    public function fullAddress(School $s): string
    {
        $chain = $s->region ? array_map(fn ($r) => $r->name, $s->region->chain()) : [];
        return trim(implode(', ', array_filter([$s->address, $s->village ? 'Desa/Kel. '.$s->village : null, ...array_reverse($chain), 'Indonesia'])));
    }

    /** GIS-01: geocode alamat lengkap (atau nama sekolah). Mengembalikan kandidat untuk dikonfirmasi; tidak langsung mengubah sekolah. */
    public function geocode(School $s, ?User $actor, ?string $query = null): GeocodeRequest
    {
        if (! $s->address && ! $query) {
            abort(422, 'Alamat sekolah wajib diisi sebelum verifikasi geografis.');
        }
        $q = $query ?: ($s->name.', '.$this->fullAddress($s));
        $req = GeocodeRequest::create(['school_id' => $s->id, 'query' => $q, 'provider' => $this->enabled() ? 'google_geocoding' : 'manual', 'status' => 'antre', 'requested_by' => $actor?->id]);
        if (! $this->enabled()) {
            $req->forceFill(['status' => 'nonaktif', 'error' => 'Google Maps belum dikonfigurasi. Tentukan titik secara manual di peta (fallback verifikasi manual).'])->save();
            $this->markPending($s);
            return $req;
        }
        $key = 'geocode-count:'.now()->toDateString();
        if ((int) Cache::get($key, 0) >= config('hub.geocode_daily_limit')) {
            $req->forceFill(['status' => 'antre', 'error' => 'Kuota harian geocoding tercapai; permintaan diantrekan untuk dicoba ulang.'])->save();
            $this->markPending($s);
            return $req;
        }
        Cache::increment($key);
        Cache::put($key, Cache::get($key), now()->endOfDay());
        try {
            $resp = Http::timeout(10)->retry(2, 500)->get('https://maps.googleapis.com/maps/api/geocode/json', [
                'address' => $q, 'region' => 'id', 'language' => 'id', 'key' => config('hub.google_maps_server_key'),
            ]);
            $json = $resp->json();
            $cands = [];
            foreach (($json['results'] ?? []) as $r) {
                $cands[] = [
                    'lat' => $r['geometry']['location']['lat'], 'lng' => $r['geometry']['location']['lng'],
                    'address' => $r['formatted_address'] ?? '', 'accuracy' => $r['geometry']['location_type'] ?? null,
                    'partial' => (bool) ($r['partial_match'] ?? false), 'place_id' => $r['place_id'] ?? null,
                    'types' => $r['types'] ?? [],
                ];
            }
            $status = match (true) {
                ($json['status'] ?? '') === 'ZERO_RESULTS' || ! $cands => 'kosong',
                count($cands) === 1 && ! $cands[0]['partial'] && $cands[0]['accuracy'] === 'ROOFTOP' => 'tunggal',
                default => 'kandidat',
            };
            if (! in_array($json['status'] ?? '', ['OK', 'ZERO_RESULTS'], true)) {
                $status = 'gagal';
            }
            $req->forceFill(['status' => $status, 'candidates' => $cands, 'error' => $status === 'gagal' ? ($json['error_message'] ?? $json['status'] ?? 'gagal') : null])->save();
        } catch (\Throwable $e) {
            $req->forceFill(['status' => 'antre', 'error' => 'Gagal menghubungi Google: '.$e->getMessage()])->save();
        }
        $this->markPending($s);
        return $req;
    }

    private function markPending(School $s): void
    {
        if ($s->location_status === 'none' || $s->location_status === 'rejected') {
            $s->forceFill(['location_status' => 'pending'])->save();
        }
    }

    /** GIS-02/03: konfirmasi atau pindahkan pin; selalu dicatat nilai lama/baru, alasan, waktu, pelaksana. */
    public function setLocation(School $s, float $lat, float $lng, string $source, string $reason, User $actor, ?string $accuracy = null): School
    {
        if ($lat < -11.5 || $lat > 6.5 || $lng < 94.5 || $lng > 141.5) {
            abort(422, 'Koordinat berada di luar wilayah Indonesia.');
        }
        if (mb_strlen(trim($reason)) < 5) {
            abort(422, 'Alasan perubahan lokasi wajib (min. 5 karakter).');
        }
        return DB::transaction(function () use ($s, $lat, $lng, $source, $reason, $actor, $accuracy) {
            $s = School::lockForUpdate()->findOrFail($s->id);
            SchoolLocationChange::create([
                'school_id' => $s->id, 'old_lat' => $s->lat, 'old_lng' => $s->lng, 'new_lat' => $lat, 'new_lng' => $lng,
                'old_status' => $s->location_status, 'new_status' => 'verified', 'source' => $source, 'reason' => $reason, 'actor_id' => $actor->id, 'created_at' => now(),
            ]);
            $before = ['lat' => $s->lat, 'lng' => $s->lng, 'status' => $s->location_status];
            $s->forceFill(['lat' => $lat, 'lng' => $lng, 'location_status' => 'verified', 'location_source' => $source, 'location_accuracy' => $accuracy ?? 'dikonfirmasi_operator',
                'location_verified_at' => now(), 'location_verified_by' => $actor->id])->save();
            AuditLog::record('lokasi_sekolah', $s, $before, ['lat' => $lat, 'lng' => $lng, 'sumber' => $source, 'alasan' => $reason], $actor);
            return $s;
        });
    }

    public function rejectLocation(School $s, string $reason, User $actor): School
    {
        SchoolLocationChange::create(['school_id' => $s->id, 'old_lat' => $s->lat, 'old_lng' => $s->lng, 'new_lat' => null, 'new_lng' => null,
            'old_status' => $s->location_status, 'new_status' => 'rejected', 'source' => 'operator', 'reason' => $reason, 'actor_id' => $actor->id, 'created_at' => now()]);
        $s->forceFill(['lat' => null, 'lng' => null, 'location_status' => 'rejected', 'location_verified_at' => null])->save();
        AuditLog::record('lokasi_ditolak', $s, null, ['alasan' => $reason], $actor);
        return $s;
    }

    /** Warna indikator (proporsi guru aktif): hijau ≥75, kuning 50–<75, merah <50, abu-abu belum cukup data. */
    public static function color(?float $pct): string
    {
        if ($pct === null) {
            return 'abu';
        }
        return $pct >= 75 ? 'hijau' : ($pct >= 50 ? 'kuning' : 'merah');
    }
}
