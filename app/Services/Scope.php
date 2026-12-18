<?php

namespace App\Services;

use App\Models\GovernmentAccessScope;
use App\Models\Region;
use App\Models\School;
use App\Models\User;
use App\Models\Workshop;
use Illuminate\Database\Eloquent\Builder;

/**
 * Scope akses pemerintah (ARC-02, GOV-03, SEC-02): diterapkan sebelum query, default deny.
 * Pengguna internal PT SEN tidak dibatasi wilayah (dibatasi RBAC); guru/EO tidak punya scope wilayah.
 */
class Scope
{
    public bool $all = false;
    /** @var array<int, array{regions: int[]|null, school_id: int|null, level: string|null, program_id: int|null, perm: string, region_id: int|null}> */
    public array $rows = [];
    private static array $memo = [];

    public static function for(?User $u): self
    {
        if (! $u) {
            return new self;
        }
        $key = $u->id.':'.($u->updated_at?->timestamp ?? 0);
        if (isset(self::$memo[$key])) {
            return self::$memo[$key];
        }
        $s = new self;
        if ($u->isInternal() && $u->status === 'aktif') {
            $s->all = true;
        } elseif ($u->isGov() && $u->status === 'aktif') {
            $ids = $u->activeAssignments()->pluck('id');
            foreach (GovernmentAccessScope::whereIn('assignment_id', $ids)->get() as $r) {
                $s->rows[] = [
                    'region_id' => $r->region_id,
                    'regions' => $r->region_id ? Region::descendantIds([$r->region_id]) : null,
                    'school_id' => $r->school_id,
                    'level' => $r->education_level,
                    'program_id' => $r->program_id,
                    'perm' => $r->permission,
                ];
            }
        }
        return self::$memo[$key] = $s;
    }

    public static function forget(): void { self::$memo = []; }

    private static function satisfies(string $rowPerm, string $need): bool
    {
        return $rowPerm === $need || ($need === 'aggregate' && $rowPerm === 'detail');
    }

    public function rowsFor(string $perm): array
    {
        return array_values(array_filter($this->rows, fn ($r) => self::satisfies($r['perm'], $perm)));
    }

    public function has(string $perm): bool
    {
        return $this->all || count($this->rowsFor($perm)) > 0;
    }

    /** Batasi query sekolah (kolom id, region_id, level pada $alias). */
    public function schools(Builder $q, string $perm = 'aggregate', string $alias = 'schools'): Builder
    {
        if ($this->all) {
            return $q;
        }
        $rows = $this->rowsFor($perm);
        if (! $rows) {
            return $q->whereRaw('1 = 0');
        }
        return $q->where(function ($w) use ($rows, $alias) {
            foreach ($rows as $r) {
                $w->orWhere(function ($x) use ($r, $alias) {
                    if ($r['school_id']) {
                        $x->where("$alias.id", $r['school_id']);
                    } elseif ($r['regions']) {
                        $x->whereIn("$alias.region_id", $r['regions']);
                    } else {
                        $x->whereRaw('1 = 0');
                    }
                    if ($r['level']) {
                        $x->where("$alias.level", $r['level']);
                    }
                });
            }
        });
    }

    /** Subquery ID sekolah yang diizinkan. */
    public function schoolIdsQuery(string $perm = 'aggregate'): Builder
    {
        return $this->schools(School::query()->select('schools.id'), $perm);
    }

    /** Batasi query yang memiliki kolom school_id (+ opsional workshop_id untuk scope program). */
    public function bySchoolColumn(Builder $q, string $perm = 'aggregate', string $schoolCol = 'school_id', ?string $workshopCol = null, ?string $programCol = null): Builder
    {
        if ($this->all) {
            return $q;
        }
        $rows = $this->rowsFor($perm);
        if (! $rows) {
            return $q->whereRaw('1 = 0');
        }
        return $q->where(function ($w) use ($rows, $schoolCol, $workshopCol, $programCol) {
            foreach ($rows as $r) {
                $w->orWhere(function ($x) use ($r, $schoolCol, $workshopCol, $programCol) {
                    $sq = School::query()->select('id');
                    if ($r['school_id']) {
                        $sq->where('id', $r['school_id']);
                    } elseif ($r['regions']) {
                        $sq->whereIn('region_id', $r['regions']);
                    } else {
                        $sq->whereRaw('1 = 0');
                    }
                    if ($r['level']) {
                        $sq->where('level', $r['level']);
                    }
                    $x->whereIn($schoolCol, $sq);
                    if ($r['program_id']) {
                        if ($workshopCol) {
                            $x->whereIn($workshopCol, Workshop::select('id')->where('program_id', $r['program_id']));
                        } elseif ($programCol) {
                            $x->where($programCol, $r['program_id']);
                        }
                    }
                });
            }
        });
    }

    /** null = semua program; array = daftar program yang diizinkan. */
    /**
     * Wilayah yang terkait dengan kewenangan: wilayah scope, turunannya, dan induknya (agar program tingkat
     * kabupaten/provinsi tetap cocok untuk pengawas kecamatan atau kepala sekolah). null = semua.
     */
    public function relatedRegionIds(string $perm = 'aggregate'): ?array
    {
        if ($this->all) {
            return null;
        }
        $ids = [];
        foreach ($this->rowsFor($perm) as $r) {
            $base = $r['region_id'] ?? ($r['school_id'] ? \App\Models\School::whereKey($r['school_id'])->value('region_id') : null);
            if (! $base) {
                continue;
            }
            $ids = array_merge($ids, $r['regions'] ?? [], array_map(fn ($x) => $x->id, \App\Models\Region::find($base)?->chain() ?? []));
        }
        return array_values(array_unique(array_map('intval', $ids)));
    }

    public function programIds(string $perm = 'aggregate'): ?array
    {
        if ($this->all) {
            return null;
        }
        $rows = $this->rowsFor($perm);
        if (! $rows) {
            return [];
        }
        $ids = [];
        foreach ($rows as $r) {
            if (! $r['program_id']) {
                return null;
            }
            $ids[] = $r['program_id'];
        }
        return array_values(array_unique($ids));
    }

    public function canSchool(int $schoolId, string $perm = 'aggregate'): bool
    {
        return $this->all || $this->schools(School::query()->where('schools.id', $schoolId), $perm)->exists();
    }

    /** Region (wilayah tertinggi) dalam scope untuk drill-down peta/dashboard. */
    public function rootRegionIds(): array
    {
        if ($this->all) {
            return Region::whereNull('parent_id')->pluck('id')->all();
        }
        return array_values(array_unique(array_filter(array_column($this->rows, 'region_id'))));
    }

    public function hash(): string
    {
        if ($this->all) {
            return hash('sha256', 'internal-all');
        }
        $r = array_map(fn ($x) => [$x['region_id'], $x['school_id'], $x['level'], $x['program_id'], $x['perm']], $this->rows);
        sort($r);
        return hash('sha256', json_encode($r));
    }

    public function describe(): array
    {
        if ($this->all) {
            return [['text' => 'Seluruh data (internal PT SEN)', 'perm' => 'semua']];
        }
        $out = [];
        foreach ($this->rows as $r) {
            $where = $r['school_id'] ? (School::find($r['school_id'])?->name ?? 'sekolah') : (Region::find($r['region_id'])?->name ?? 'wilayah');
            $out[] = ['text' => $where.($r['level'] ? ' · '.strtoupper($r['level']) : ' · semua jenjang').($r['program_id'] ? ' · program #'.$r['program_id'] : ''), 'perm' => $r['perm']];
        }
        return $out;
    }
}
