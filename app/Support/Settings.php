<?php

namespace App\Support;

use App\Models\Setting;

/** Parameter yang dapat dikonfigurasi (bukan kontrak): kelulusan, klasifikasi aktivitas, aturan alert. */
class Settings
{
    public const DEFAULTS = [
        'pass_policy' => ['attendance_pct' => 90, 'post_min' => 70, 'min_tasks' => 2, 'microteaching' => true, 'microteaching_min' => 70],
        'activity' => ['very_active_days' => 12, 'active_days' => 4, 'low_days' => 1, 'dormant_days' => 60, 'window_days' => 30],
        'alert_rules' => [
            'belum_aktivasi' => ['on' => true, 'days' => 7, 'cooldown_days' => 7],
            'belum_login_7' => ['on' => true, 'days' => 7, 'cooldown_days' => 7],
            'belum_materi_14' => ['on' => true, 'days' => 14, 'cooldown_days' => 14],
            'tidak_aktif_30' => ['on' => true, 'days' => 30, 'cooldown_days' => 30],
            'sinkron_terlambat' => ['on' => true, 'hours' => 72, 'cooldown_days' => 7],
            'akses_berakhir' => ['on' => true, 'days' => [30, 14, 7, 1]],
            'escalate_after_days' => 7,
        ],
        'kpi_targets' => [],
        // Situs publik (CMS): teks beranda dan kontak
        'site' => [
            'hero_eyebrow' => 'Ekosistem pembelajaran digital untuk sekolah Indonesia',
            'hero_title' => 'Dari menyusun materi sampai mengajar di kelas, dalam satu ekosistem',
            'hero_text' => 'Pluto Edukasi menghubungkan Pluto Studio, Pluto Kelas, Pluto Marketplace, dan Pluto Bimbel. Guru menyusun materi interaktif, membagikannya, lalu memakainya di layar interaktif kelas, bahkan tanpa internet.',
            'contact_email' => 'halo@rucisoft.id',
            'contact_phone' => '',
            'whatsapp' => '',
            'address' => '',
            'company' => 'PT Sarana E Commerce Nusantara',
            'gov_title' => 'Untuk dinas pendidikan dan pemerintah daerah',
            'gov_text' => 'Program pelatihan guru, peta implementasi sekolah, dan Government Portal untuk memantau pemanfaatan sesuai kewenangan.',
        ],
    ];

    private static array $cache = [];

    public static function get(string $key)
    {
        if (! array_key_exists($key, self::$cache)) {
            $row = Setting::find($key);
            self::$cache[$key] = $row ? array_replace_recursive(self::DEFAULTS[$key] ?? [], (array) $row->value) : (self::DEFAULTS[$key] ?? null);
        }
        return self::$cache[$key];
    }

    public static function put(string $key, $value, ?int $by = null): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $by]);
        self::$cache = [];
    }

    public static function flush(): void { self::$cache = []; }
}
