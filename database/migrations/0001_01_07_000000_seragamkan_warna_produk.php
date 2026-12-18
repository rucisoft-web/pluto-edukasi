<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * v1.3: tema seragam ekosistem Pluto Edukasi (logo P gradasi biru, aksen emas).
 * Warna kartu produk Studio dan Kelas yang masih memakai warna bawaan lama
 * diganti ke palet baru. Warna yang sudah diubah lewat CMS tidak disentuh.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('cms_products')->where('slug', 'pluto-studio')->where('color', '#1769C2')->update(['color' => '#0A6CC2']);
        DB::table('cms_products')->where('slug', 'pluto-kelas')->where('color', '#14A39A')->update(['color' => '#009DDC']);
    }

    public function down(): void
    {
        DB::table('cms_products')->where('slug', 'pluto-studio')->where('color', '#0A6CC2')->update(['color' => '#1769C2']);
        DB::table('cms_products')->where('slug', 'pluto-kelas')->where('color', '#009DDC')->update(['color' => '#14A39A']);
    }
};
