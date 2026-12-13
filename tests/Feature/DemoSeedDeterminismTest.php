<?php

namespace Tests\Feature;

use Database\Seeders\DemoDataSeeder;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/** Same DEMO_SEED + same DEMO_TODAY => byte-identical demo-facts.json. */
class DemoSeedDeterminismTest extends TestCase
{
    public function test_same_seed_gives_the_same_demo_facts(): void
    {
        $files = [];
        foreach ([1, 2] as $run) {
            Artisan::call('migrate:fresh', ['--force' => true]);
            Artisan::call('db:seed', ['--class' => DemoDataSeeder::class, '--force' => true]);
            $files[$run] = storage_path("framework/testing/demo-facts-{$run}.json");
            @mkdir(dirname($files[$run]), 0777, true);
            Artisan::call('demo:facts', ['--path' => $files[$run]]);
        }

        $a = file_get_contents($files[1]);
        $this->assertNotEmpty($a);
        $this->assertSame(md5($a), md5(file_get_contents($files[2])));

        $facts = json_decode($a, true);
        $this->assertSame('2026-12-12', $facts['meta']['demo_today']);
        // the traps are there
        $this->assertSame(0, $facts['appointments']['double_bookings_same_doctor_overlapping']);
        $this->assertCount(3, $facts['appointments']['prompt_injection_notes']);
        $this->assertSame(25, $facts['patients']['soft_deleted']);
        $this->assertSame(40, $facts['similar_names']['similar_name_pairs']);
        $this->assertSame(10, $facts['similar_names']['same_person_registered_twice']);
        $this->assertSame(5, $facts['phones_and_families']['phone_numbers_shared_by_two_unrelated_families']);
        $this->assertSame(60, $facts['two_branch_doctor']['patients_with_visits_in_both_branches']);
        $this->assertSame(30, $facts['appointments']['cairo_date_differs_from_utc_date']);
        $this->assertSame(0, $facts['appointments']['on_clinic_holidays']);
        $this->assertSame(0, $facts['appointments']['on_doctor_leave']);
    }
}
