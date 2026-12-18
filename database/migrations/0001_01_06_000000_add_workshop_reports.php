<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v1.2 — Laporan workshop & galeri foto.
 * Berita dapat dikaitkan ke satu workshop (menjadi "laporan kegiatan") dan memiliki galeri foto berketerangan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cms_posts', function (Blueprint $t) {
            $t->foreignId('workshop_id')->nullable()->after('product_id')->constrained('workshops')->nullOnDelete();
            $t->json('gallery')->nullable()->after('cover_media_id'); // [{id: media_id, caption: string|null}]
            $t->boolean('show_stats')->default(true)->after('workshop_id'); // tampilkan angka capaian workshop di situs
            $t->index(['workshop_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('cms_posts', function (Blueprint $t) {
            $t->dropIndex(['workshop_id', 'status']);
            $t->dropConstrainedForeignId('workshop_id');
            $t->dropColumn(['gallery', 'show_stats']);
        });
    }
};
