<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $roles = [
            [
                'name' => 'admin',
                'description' => 'Site administrator with full access'
            ],
            [
                'name' => 'seller',
                'description' => 'Product seller who can manage their products'
            ],
            [
                'name' => 'partner',
                'description' => 'MLM partner who can earn referral rewards'
            ],
            [
                'name' => 'buyer',
                'description' => 'Regular customer who can purchase products'
            ],
        ];

        foreach ($roles as $role) {
            Role::updateOrCreate(['name' => $role['name']], $role);
        }
    }
}
