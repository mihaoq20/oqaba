<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $settings = [
            ['key' => 'site_name', 'value' => 'Oqaba'],
            ['key' => 'site_description', 'value' => 'Your trusted online marketplace'],
            ['key' => 'currency', 'value' => 'IRR'],
            ['key' => 'referral_reward_percentage', 'value' => '10'],
            ['key' => 'min_order_amount', 'value' => '100000'],
            ['key' => 'max_order_amount', 'value' => '10000000'],
            ['key' => 'support_email', 'value' => 'support@oqaba.ir'],
            ['key' => 'support_phone', 'value' => '+982112345678'],
            ['key' => 'vendor_commission_percent', 'value' => '10'],
            ['key' => 'vendor_min_withdrawal', 'value' => '50000'],
        ];

        foreach ($settings as $setting) {
            Setting::updateOrCreate(['key' => $setting['key']], $setting);
        }

        // Explicit per-type reward defaults (master prompt §17 «مقدار پیش‌فرض صریح»):
        // every reward type exists with an explicit 0% rate, so no code path can
        // ever read a missing setting and fall back implicitly.
        foreach (\App\Services\RewardEngineService::REWARD_TYPES as $type) {
            Setting::firstOrCreate(['key' => "{$type}_percent"], ['value' => 0]);
        }

        // Financial rule version recorded on every ledger entry.
        Setting::firstOrCreate(['key' => 'financial_rule_version'], ['value' => '1.0.0']);
    }
}
