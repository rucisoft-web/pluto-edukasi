<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(BaseSeeder::class);
        $this->call(CmsSeeder::class);
        if (config('hub.demo_seed', true)) {
            $this->call(DemoSeeder::class);
        }
    }
}
