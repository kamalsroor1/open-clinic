<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(DemoDataSeeder::class);

        // The "right answers" file is rebuilt from the fresh data every time.
        $this->command?->call('demo:facts');
    }
}
