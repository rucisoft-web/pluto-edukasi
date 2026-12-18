<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Region;
use App\Models\School;
use App\Models\TeacherSchoolHistory;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Bab 3: master wilayah dan sekolah; impor dengan pratinjau, validasi per baris, deteksi duplikasi (MD-01, MD-07). */
class MasterData
{
    public const LEVELS = ['paud' => 'PAUD', 'sd' => 'SD', 'smp' => 'SMP', 'sma' => 'SMA', 'smk' => 'SMK', 'slb' => 'SLB', 'nonformal' => 'Nonformal'];
    public const REGION_TYPES = ['provinsi' => 0, 'kabupaten' => 1, 'kota' => 1, 'kecamatan' => 2, 'desa' => 3];
    public const SCHOOL_COLUMNS = ['npsn', 'nama', 'jenjang', 'status', 'kode_kecamatan', 'alamat', 'desa', 'telepon', 'email', 'kepala_sekolah', 'jumlah_guru', 'jumlah_murid', 'tanggal_data', 'sumber'];

    /** Pratinjau/impor wilayah: kolom kode, nama, tipe, kode_induk. */
    public function importRegions(array $rows, string $sourceVersion, bool $commit, User $actor): array
    {
        $header = array_map(fn ($h) => strtolower(trim($h)), array_shift($rows) ?? []);
        $idx = array_flip($header);
        foreach (['kode', 'nama', 'tipe'] as $need) {
            if (! isset($idx[$need])) {
                return ['ok' => false, 'error' => "Kolom '$need' tidak ada. Kolom wajib: kode, nama, tipe, kode_induk."];
            }
        }
        $result = [];
        $known = Region::pluck('type', 'code')->all();
        $pending = [];
        foreach ($rows as $n => $r) {
            $code = trim((string) ($r[$idx['kode']] ?? ''));
            $type = strtolower(trim((string) ($r[$idx['tipe']] ?? '')));
            $parent = trim((string) ($r[$idx['kode_induk']] ?? ''));
            $name = trim((string) ($r[$idx['nama']] ?? ''));
            $errors = [];
            if ($code === '' || ! preg_match('/^[0-9.]+$/', $code)) {
                $errors[] = 'kode wilayah tidak valid';
            }
            if (! isset(self::REGION_TYPES[$type])) {
                $errors[] = 'tipe harus provinsi/kabupaten/kota/kecamatan/desa';
            }
            if ($name === '') {
                $errors[] = 'nama kosong';
            }
            $pType = $known[$parent] ?? ($pending[$parent] ?? null);
            if ($type !== 'provinsi') {
                if ($parent === '' || $pType === null) {
                    $errors[] = 'induk tidak ditemukan';
                } elseif (self::REGION_TYPES[$pType] !== self::REGION_TYPES[$type] - 1 || ! str_starts_with($code, $parent.'.')) {
                    $errors[] = 'relasi induk salah (tingkat atau awalan kode tidak cocok)';
                }
            }
            $action = $errors ? 'gagal' : (isset($known[$code]) ? 'perbarui' : 'baru');
            if (! $errors) {
                $pending[$code] = $type;
            }
            $result[] = ['row' => $n + 2, 'code' => $code, 'name' => $name, 'type' => $type, 'action' => $action, 'errors' => $errors];
        }
        if ($commit) {
            DB::transaction(function () use ($result, $sourceVersion, $rows, $idx) {
                foreach ($result as $i => $r) {
                    if ($r['action'] === 'gagal') {
                        continue;
                    }
                    $parent = trim((string) ($rows[$i][$idx['kode_induk']] ?? ''));
                    Region::updateOrCreate(['code' => $r['code']], [
                        'name' => $r['name'], 'type' => $r['type'], 'source_version' => $sourceVersion,
                        'parent_id' => $parent ? Region::where('code', $parent)->value('id') : null,
                    ]);
                }
            });
            AuditLog::record('impor_wilayah', ['Region', null], null, ['sumber' => $sourceVersion, 'baris' => count($result), 'gagal' => count(array_filter($result, fn ($x) => $x['action'] === 'gagal'))], $actor);
        }
        return ['ok' => true, 'rows' => $result, 'summary' => $this->summary($result)];
    }

    /** MD-07: impor sekolah. Sekolah terverifikasi tidak ditimpa tanpa izin ($overwrite). */
    public function importSchools(array $rows, bool $commit, bool $overwrite, User $actor, string $source = 'impor'): array
    {
        $header = array_map(fn ($h) => strtolower(str_replace(' ', '_', trim($h))), array_shift($rows) ?? []);
        $idx = array_flip($header);
        foreach (['npsn', 'nama', 'jenjang', 'kode_kecamatan'] as $need) {
            if (! isset($idx[$need])) {
                return ['ok' => false, 'error' => "Kolom '$need' tidak ada. Kolom yang dikenali: ".implode(', ', self::SCHOOL_COLUMNS).'.'];
            }
        }
        $g = fn ($r, $k) => isset($idx[$k]) ? trim((string) ($r[$idx[$k]] ?? '')) : '';
        $regions = Region::whereIn('type', ['kecamatan'])->pluck('id', 'code')->all();
        $existing = School::get(['id', 'npsn', 'status', 'name'])->keyBy('npsn');
        $seen = [];
        $result = [];
        foreach ($rows as $n => $r) {
            $npsn = $g($r, 'npsn');
            $errors = [];
            if (! preg_match('/^[0-9A-Z]{8}$/', $npsn)) {
                $errors[] = 'NPSN harus 8 karakter angka/huruf (disimpan sebagai teks)';
            }
            if (isset($seen[$npsn])) {
                $errors[] = 'NPSN ganda di berkas (baris '.$seen[$npsn].')';
            }
            $level = strtolower($g($r, 'jenjang'));
            if (! isset(self::LEVELS[$level])) {
                $errors[] = 'jenjang tidak dikenal';
            }
            $own = strtolower($g($r, 'status') ?: 'negeri');
            if (! in_array($own, ['negeri', 'swasta'], true)) {
                $errors[] = 'status harus negeri/swasta';
            }
            $kec = $g($r, 'kode_kecamatan');
            if (! isset($regions[$kec])) {
                $errors[] = 'kode kecamatan tidak ditemukan di master wilayah';
            }
            if ($g($r, 'nama') === '') {
                $errors[] = 'nama kosong';
            }
            foreach (['jumlah_guru', 'jumlah_murid'] as $k) {
                if ($g($r, $k) !== '' && ! ctype_digit($g($r, $k))) {
                    $errors[] = "$k harus bilangan bulat";
                }
            }
            $ex = $existing[$npsn] ?? null;
            $action = $errors ? 'gagal' : ($ex ? (($ex->status === 'terverifikasi' && ! $overwrite) ? 'dilewati' : 'perbarui') : 'baru');
            $seen[$npsn] = $n + 2;
            $result[] = ['row' => $n + 2, 'npsn' => $npsn, 'name' => $g($r, 'nama'), 'action' => $action, 'errors' => $errors,
                'note' => $action === 'dilewati' ? 'data terverifikasi tidak ditimpa (centang izin menimpa)' : null,
                'data' => $errors ? null : [
                    'name' => $g($r, 'nama'), 'level' => $level, 'ownership' => $own, 'region_id' => $regions[$kec],
                    'address' => $g($r, 'alamat') ?: null, 'village' => $g($r, 'desa') ?: null, 'phone' => $g($r, 'telepon') ?: null,
                    'email' => $g($r, 'email') ?: null, 'principal_name' => $g($r, 'kepala_sekolah') ?: null,
                    'teacher_count' => $g($r, 'jumlah_guru') !== '' ? (int) $g($r, 'jumlah_guru') : null,
                    'student_count' => $g($r, 'jumlah_murid') !== '' ? (int) $g($r, 'jumlah_murid') : null,
                    'counts_as_of' => $g($r, 'tanggal_data') ?: null, 'source' => $g($r, 'sumber') ?: $source,
                ]];
        }
        if ($commit) {
            DB::transaction(function () use (&$result, $actor) {
                foreach ($result as &$r) {
                    if (! in_array($r['action'], ['baru', 'perbarui'], true)) {
                        continue;
                    }
                    $s = School::lockForUpdate()->where('npsn', $r['npsn'])->first();
                    if ($s) {
                        $before = $s->only(array_keys($r['data']));
                        $s->fill($r['data'])->save();
                        AuditLog::record('sekolah_diperbarui_impor', $s, $before, $r['data'], $actor);
                    } else {
                        $s = School::create($r['data'] + ['npsn' => $r['npsn'], 'status' => 'terverifikasi', 'verified_at' => now()]);
                        AuditLog::record('sekolah_dibuat_impor', $s, null, $r['data'], $actor);
                    }
                    unset($r['data']);
                }
            });
        }
        foreach ($result as &$r) {
            unset($r['data']);
        }
        return ['ok' => true, 'rows' => $result, 'summary' => $this->summary($result)];
    }

    private function summary(array $rows): array
    {
        $s = ['baru' => 0, 'perbarui' => 0, 'dilewati' => 0, 'gagal' => 0];
        foreach ($rows as $r) {
            $s[$r['action']] = ($s[$r['action']] ?? 0) + 1;
        }
        return $s;
    }

    /** MD-04: pindah sekolah dengan tanggal efektif. Laporan lama tetap memakai sekolah lama. */
    public function placeTeacher(User $teacher, School $school, string $from, ?User $actor, string $reason = 'penempatan'): TeacherSchoolHistory
    {
        return DB::transaction(function () use ($teacher, $school, $from, $actor, $reason) {
            $fromDate = Carbon::parse($from)->toDateString();
            $cur = TeacherSchoolHistory::where('user_id', $teacher->id)->whereNull('valid_to')->lockForUpdate()->first();
            if ($cur && $cur->school_id === $school->id) {
                return $cur;
            }
            if ($cur) {
                if ($cur->valid_from->toDateString() >= $fromDate) {
                    abort(422, 'Tanggal efektif harus setelah penempatan sebelumnya ('.$cur->valid_from->format('d-m-Y').').');
                }
                $cur->update(['valid_to' => Carbon::parse($fromDate)->subDay()->toDateString()]);
            }
            $h = TeacherSchoolHistory::create(['user_id' => $teacher->id, 'school_id' => $school->id, 'valid_from' => $fromDate, 'reason' => $reason, 'actor_id' => $actor?->id]);
            AuditLog::record('penempatan_guru', $teacher, $cur ? ['school_id' => $cur->school_id] : null, ['school_id' => $school->id, 'valid_from' => $fromDate, 'alasan' => $reason], $actor);
            return $h;
        });
    }
}
