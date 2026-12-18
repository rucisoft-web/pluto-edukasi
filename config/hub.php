<?php

return [
    // Panel "Coba sebagai…" di halaman masuk. Matikan (false) setelah uji coba.
    'demo_login' => (bool) env('PLUTO_DEMO_LOGIN', false),
    'demo_password' => env('PLUTO_DEMO_PASSWORD', 'PlutoDemo2026'),
    'demo_domains' => ['pluto-demo.id', 'sdnharapan.sch.id', 'smpcahaya.sch.id', 'smabintang.sch.id', 'smkkarya.sch.id', 'guru.pluto-demo.id', 'jabarprov.pluto-demo.id', 'bandungkab.pluto-demo.id', 'eo.pluto-demo.id',
        'jakartaprov.pluto-demo.id', 'jakut.pluto-demo.id', 'guru-jakut.pluto-demo.id', 'bahari.eo.pluto-demo.id',
        'bengkuluprov.pluto-demo.id', 'kotabengkulu.pluto-demo.id', 'guru-bengkulu.pluto-demo.id', 'raflesia.eo.pluto-demo.id', 'bumirafflesia.eo.pluto-demo.id'],
    // Mode demo: kode MFA ditampilkan di layar untuk akun demo (jangan dipakai di produksi)
    'demo_mfa_hint' => (bool) env('HUB_DEMO_MFA_HINT', false),
    'demo_seed' => env('HUB_DEMO_SEED', true),

    'studio_url' => env('PLUTO_STUDIO_URL', 'https://studio.rucisoft.id'),
    'player_url' => env('PLUTO_PLAYER_URL', 'https://studio.rucisoft.id/player'),
    'kelas_url' => env('PLUTO_KELAS_URL', 'https://kelas.rucisoft.id'),
    'marketplace_url' => env('PLUTO_MARKETPLACE_URL', 'https://market.rucisoft.id'),
    'bimbel_url' => env('PLUTO_BIMBEL_URL', 'https://bimbel.rucisoft.id'),

    // Google Maps (GIS-07). Kosong = peta memakai OpenStreetMap dan geocoding dinonaktifkan.
    'google_maps_browser_key' => env('GOOGLE_MAPS_BROWSER_KEY'),
    'google_maps_server_key' => env('GOOGLE_MAPS_SERVER_KEY'),
    'geocode_daily_limit' => (int) env('HUB_GEOCODE_DAILY_LIMIT', 500),

    // Telemetri (Bab 10)
    'events_max_batch' => 500,
    'clock_skew_minutes' => (int) env('HUB_CLOCK_SKEW_MINUTES', 10),
    'late_event_hours' => (int) env('HUB_LATE_EVENT_HOURS', 24),
    'max_retry' => 3,

    // Hak layanan offline (MEM-07)
    'offline_token_days' => (int) env('HUB_OFFLINE_TOKEN_DAYS', 14),
    'offline_grace_days' => (int) env('HUB_OFFLINE_GRACE_DAYS', 7),

    // Billing (Bab 8). Pajak 0 sampai divalidasi finance.
    'tax_rate' => (float) env('HUB_TAX_RATE', 0),
    'invoice_due_days' => (int) env('HUB_INVOICE_DUE_DAYS', 30),
    'payment_webhook_secret' => env('HUB_PAYMENT_WEBHOOK_SECRET'),

    // QR kehadiran (ATT-01): masa berlaku token (menit)
    'attendance_qr_minutes' => (int) env('HUB_ATTENDANCE_QR_MINUTES', 30),

    // Laporan & unduhan bertanda tangan (menit)
    'signed_url_minutes' => 15,

    'support_sla_hours' => ['tinggi' => 8, 'sedang' => 24, 'rendah' => 72],
];
