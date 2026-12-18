<?php

namespace App\Services;

use App\Models\ActivityEvent;
use App\Models\Alert;
use App\Models\LearningContent;
use App\Models\PlayerDevice;
use App\Models\Region;
use App\Models\School;
use App\Models\SchoolDevice;
use App\Models\Workshop;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** GIS-04/05: data peta terfilter scope, dengan statistik popup dan clustering grid di server. */
class MapData
{
    public const LAYERS = ['terdaftar' => 'Sekolah terdaftar', 'peserta' => 'Peserta workshop', 'akses' => 'Akses aktif', 'aktivitas' => 'Aktivitas guru', 'materi' => 'Materi', 'ifp' => 'IFP', 'pembinaan' => 'Kebutuhan pembinaan'];

    public function __construct(private Scope $scope) {}

    public function schools(array $f): array
    {
        $key = 'map:'.$this->scope->hash().':'.md5(json_encode($f)).':'.(int) (ActivityEvent::max('id') ?? 0); // cache per scope (GOV-03)
        return Cache::remember($key, 300, fn () => $this->build($f));
    }

    private function build(array $f): array
    {
        $q = $this->scope->schools(School::query()->with('region:id,name'), 'aggregate');
        if (! empty($f['region_id'])) {
            $q->whereIn('region_id', Region::descendantIds([(int) $f['region_id']]));
        }
        if (! empty($f['level'])) {
            $q->where('level', $f['level']);
        }
        $schools = $q->get(['id', 'npsn', 'name', 'level', 'region_id', 'lat', 'lng', 'location_status']);
        $ids = $schools->pluck('id')->all();
        $progW = ! empty($f['program_id']) ? Workshop::where('program_id', $f['program_id'])->pluck('id')->all() : null;
        $from = now()->subDays(29)->toDateString();
        $pq = DB::table('workshop_participants')->whereIn('school_id', $ids ?: [0])->whereIn('status', Workshops::SEATED);
        if ($progW !== null) {
            $pq->whereIn('workshop_id', $progW ?: [0]);
        }
        $part = (clone $pq)->groupBy('school_id')->select('school_id', DB::raw('COUNT(DISTINCT user_id) n'))->pluck('n', 'school_id');
        $partUsers = (clone $pq)->select('school_id', 'user_id')->distinct()->get()->groupBy('school_id')->map(fn ($g) => $g->pluck('user_id')->all());
        $today = now()->toDateString();
        $seatUsers = DB::table('membership_seats')->join('memberships', 'memberships.id', '=', 'membership_seats.membership_id')
            ->whereIn('memberships.status', ['active', 'trial'])->where('membership_seats.valid_from', '<=', $today)->where('membership_seats.valid_to', '>=', $today)->pluck('membership_seats.user_id')->flip();
        $active = ActivityEvent::whereIn('school_id', $ids ?: [0])->where('meaningful', true)->where('local_date', '>=', $from)->whereNotNull('user_id')
            ->select('school_id', 'user_id')->distinct()->get()->groupBy('school_id')->map(fn ($g) => $g->pluck('user_id')->flip());
        $contents = LearningContent::whereIn('school_id', $ids ?: [0])->where('excluded', false)->groupBy('school_id')->select('school_id', DB::raw('COUNT(*) n'))->pluck('n', 'school_id');
        $ifp = SchoolDevice::whereIn('school_id', $ids ?: [0])->where('is_ifp', true)->where('status', 'aktif')->groupBy('school_id')->select('school_id', DB::raw('COUNT(*) n'))->pluck('n', 'school_id');
        $sync = PlayerDevice::whereIn('school_id', $ids ?: [0])->groupBy('school_id')->select('school_id', DB::raw('MAX(last_sync_at) m'))->pluck('m', 'school_id');
        $alerts = Alert::whereIn('school_id', $ids ?: [0])->whereNotIn('status', ['diabaikan', 'selesai'])->groupBy('school_id')->select('school_id', DB::raw('COUNT(*) n'))->pluck('n', 'school_id');

        $layer = $f['layer'] ?? 'aktivitas';
        $out = [];
        $unmapped = 0;
        foreach ($schools as $s) {
            $users = $partUsers[$s->id] ?? [];
            $eligible = array_values(array_filter($users, fn ($u) => isset($seatUsers[$u])));
            $act = $active[$s->id] ?? collect();
            $activeEligible = count(array_filter($eligible, fn ($u) => isset($act[$u])));
            $pct = count($eligible) ? round($activeEligible / count($eligible) * 100, 1) : null;
            $row = ['id' => $s->id, 'npsn' => $s->npsn, 'name' => $s->name, 'level' => $s->level, 'kecamatan' => $s->region?->name,
                'participants' => (int) ($part[$s->id] ?? 0), 'access_active' => count($eligible), 'active_30' => count($act), 'active_pct' => $pct,
                'contents' => (int) ($contents[$s->id] ?? 0), 'ifp' => (int) ($ifp[$s->id] ?? 0), 'last_sync' => $sync[$s->id] ?? null, 'alerts' => (int) ($alerts[$s->id] ?? 0),
                'color' => Geo::color($pct)];
            $include = match ($layer) {
                'peserta' => $row['participants'] > 0, 'akses' => $row['access_active'] > 0, 'aktivitas' => $row['participants'] > 0,
                'materi' => $row['contents'] > 0, 'ifp' => $row['ifp'] > 0, 'pembinaan' => $row['alerts'] > 0, default => true,
            };
            if (! empty($f['ifp_only']) && ! $row['ifp']) {
                $include = false;
            }
            if (! $include) {
                continue;
            }
            if ($s->location_status !== 'verified' || $s->lat === null) {
                $unmapped++;
                continue; // GIS-06: tidak dipetakan memakai titik pusat kecamatan
            }
            $out[] = $row + ['lat' => (float) $s->lat, 'lng' => (float) $s->lng];
        }
        return ['schools' => $out, 'unmapped' => $unmapped, 'layer' => $layer, 'period' => ['from' => $from, 'to' => now()->toDateString()], 'generated_at' => now()->toIso8601String()];
    }

    /** Clustering grid server-side untuk zoom rendah (GET /government/maps?bbox&zoom). */
    public function clustered(array $f, ?array $bbox, int $zoom): array
    {
        $data = $this->schools($f);
        $pts = array_filter($data['schools'], fn ($s) => ! $bbox || ($s['lat'] >= $bbox[1] && $s['lat'] <= $bbox[3] && $s['lng'] >= $bbox[0] && $s['lng'] <= $bbox[2]));
        if ($zoom >= 13) {
            return $data + ['clusters' => [], 'points' => array_values($pts)];
        }
        $cell = 360 / (2 ** $zoom) / 4;
        $g = [];
        foreach ($pts as $p) {
            $k = floor($p['lat'] / $cell).':'.floor($p['lng'] / $cell);
            $g[$k][] = $p;
        }
        $clusters = [];
        $points = [];
        foreach ($g as $items) {
            if (count($items) === 1) {
                $points[] = $items[0];
                continue;
            }
            $el = array_sum(array_column($items, 'access_active'));
            $clusters[] = ['lat' => array_sum(array_column($items, 'lat')) / count($items), 'lng' => array_sum(array_column($items, 'lng')) / count($items), 'count' => count($items),
                'participants' => array_sum(array_column($items, 'participants')), 'color' => Geo::color($el ? round(array_sum(array_map(fn ($i) => ($i['active_pct'] ?? 0) * $i['access_active'] / 100, $items)) / $el * 100, 1) : null)];
        }
        unset($data['schools']);
        return $data + ['clusters' => $clusters, 'points' => $points];
    }
}
