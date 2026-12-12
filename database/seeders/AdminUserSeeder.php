<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class AdminUserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $adminRole = Role::where('name', 'admin')->first();

        User::updateOrCreate(
            ['email' => 'admin@oqaba.ir'],
            [
                'name' => 'Admin',
                'password' => bcrypt('password'),
                'phone' => '+989123456789',
                'role_id' => $adminRole->id,
                'referral_code' => Str::upper(Str::random(8)),
            ]
        );
    }
}
