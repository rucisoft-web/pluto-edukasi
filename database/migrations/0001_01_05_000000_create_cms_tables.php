<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** CMS situs publik Pluto Edukasi: halaman produk, berita & halaman statis, pustaka media, pesan masuk, riwayat revisi. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cms_media', function (Blueprint $t) {
            $t->id();
            $t->string('disk_path', 255)->unique();
            $t->string('original_name', 200);
            $t->string('mime', 60);
            $t->unsignedInteger('size');
            $t->unsignedSmallInteger('width')->nullable();
            $t->unsignedSmallInteger('height')->nullable();
            $t->string('alt', 250)->nullable();
            $t->foreignId('uploaded_by')->nullable()->constrained('users');
            $t->timestamps();
        });

        Schema::create('cms_products', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 80)->unique();
            $t->string('name', 120);
            $t->string('kind', 20)->default('aplikasi'); // aplikasi | format
            $t->string('tagline', 200)->nullable();
            $t->text('summary')->nullable();
            $t->longText('body')->nullable(); // Markdown
            $t->string('icon', 16)->nullable();
            $t->string('color', 7)->default('#0A6CC2');
            $t->string('app_url', 255)->nullable();
            $t->string('cta_label', 60)->nullable();
            $t->json('audiences')->nullable();
            $t->json('features')->nullable();
            $t->json('faqs')->nullable();
            $t->foreignId('hero_media_id')->nullable()->constrained('cms_media')->nullOnDelete();
            $t->json('gallery')->nullable(); // [media_id]
            $t->string('seo_title', 120)->nullable();
            $t->string('seo_description', 200)->nullable();
            $t->unsignedSmallInteger('sort')->default(0);
            $t->string('status', 10)->default('draf'); // draf | terbit
            $t->timestamp('published_at')->nullable();
            $t->foreignId('updated_by')->nullable()->constrained('users');
            $t->timestamps();
            $t->index(['status', 'sort']);
        });

        Schema::create('cms_posts', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 10); // berita | halaman
            $t->string('slug', 120);
            $t->string('title', 200);
            $t->text('excerpt')->nullable();
            $t->longText('body')->nullable();
            $t->foreignId('cover_media_id')->nullable()->constrained('cms_media')->nullOnDelete();
            $t->foreignId('product_id')->nullable()->constrained('cms_products')->nullOnDelete();
            $t->boolean('in_menu')->default(false);
            $t->string('seo_title', 120)->nullable();
            $t->string('seo_description', 200)->nullable();
            $t->string('status', 10)->default('draf');
            $t->timestamp('published_at')->nullable();
            $t->foreignId('author_id')->nullable()->constrained('users');
            $t->foreignId('updated_by')->nullable()->constrained('users');
            $t->timestamps();
            $t->unique(['kind', 'slug']);
            $t->index(['kind', 'status', 'published_at']);
        });

        Schema::create('cms_revisions', function (Blueprint $t) {
            $t->id();
            $t->string('entity_type', 20); // produk | post
            $t->unsignedBigInteger('entity_id');
            $t->json('snapshot');
            $t->string('note', 200)->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users');
            $t->timestamp('created_at')->useCurrent();
            $t->index(['entity_type', 'entity_id', 'id']);
        });

        Schema::create('cms_inquiries', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('email', 150);
            $t->string('phone', 30)->nullable();
            $t->string('institution', 150)->nullable();
            $t->string('role', 40)->nullable();
            $t->foreignId('product_id')->nullable()->constrained('cms_products')->nullOnDelete();
            $t->text('message');
            $t->string('status', 20)->default('baru'); // baru | diproses | selesai | spam
            $t->text('note')->nullable();
            $t->foreignId('handled_by')->nullable()->constrained('users');
            $t->timestamp('handled_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['cms_inquiries', 'cms_revisions', 'cms_posts', 'cms_products', 'cms_media'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
