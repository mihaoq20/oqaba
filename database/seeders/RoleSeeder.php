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
            // Master prompt §10 — the 11 core roles, seeded explicitly.
            ['name' => 'super_admin', 'description' => 'مدیر کل سیستم (super admin)'],
            ['name' => 'support', 'description' => 'پشتیبانی'],
            ['name' => 'accountant', 'description' => 'حسابدار'],
            ['name' => 'finance', 'description' => 'مالی'],
            ['name' => 'ops', 'description' => 'عملیات'],
            ['name' => 'marketing', 'description' => 'بازاریابی'],
            ['name' => 'partner_admin', 'description' => 'مدیر شریک'],
            ['name' => 'partner_ops', 'description' => 'عملیات شریک'],
            ['name' => 'auditor', 'description' => 'ممیزی'],
            ['name' => 'viewer', 'description' => 'دسترسی فقط‌خواندنی'],
        ];

        foreach ($roles as $role) {
            Role::updateOrCreate(['name' => $role['name']], $role);
        }
    }
}
