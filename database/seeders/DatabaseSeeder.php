<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            PermissionSeeder::class,
            DemoSeeder::class,
            StudentTestSeeder::class,
            ContentTestSeeder::class,
            BehaviorTestSeeder::class,
            ReportsTestSeeder::class,
            ServicesTestSeeder::class,
            InventoryTestSeeder::class,
            WorkflowTestSeeder::class,
        ]);
    }
}
