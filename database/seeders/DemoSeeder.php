<?php

namespace Database\Seeders;

use App\Models\School;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * داده نمونه برای توسعه. در محیط واقعی حتماً رمزها را تغییر دهید یا این seeder را اجرا نکنید.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $school = School::firstOrCreate(['code' => 'demo'], ['name' => 'مدرسه نمونه']);

        $super = User::firstOrCreate(
            ['mobile' => '09120000001'],
            ['name' => 'مدیر کل سامانه', 'email' => 'super@school.test', 'password' => 'password', 'school_id' => null]
        );
        $super->syncRoles(['super-admin']);

        $admin = User::firstOrCreate(
            ['mobile' => '09120000002'],
            ['name' => 'مدیر مدرسه', 'email' => 'admin@school.test', 'password' => 'password', 'school_id' => $school->id]
        );
        $admin->syncRoles(['admin']);
    }
}
