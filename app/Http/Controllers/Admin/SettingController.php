<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function index(): View
    {
        $settings = Setting::all()->keyBy('key');

        $defaults = [
            'store_name' => 'Oqaba',
            'store_description' => 'Your trusted online marketplace',
            'currency' => 'SAR',
            'contact_email' => 'support@oqaba.com',
            'contact_phone' => '+966 50 000 0000',
            'referral_reward_amount' => '10',
            'referral_min_order_amount' => '100',
        ];

        return view('admin.settings.index', compact('settings', 'defaults'));
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'store_name' => ['required', 'string', 'max:255'],
            'store_description' => ['nullable', 'string'],
            'currency' => ['required', 'string', 'max:10'],
            'contact_email' => ['nullable', 'email'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'referral_reward_amount' => ['required', 'numeric', 'min:0'],
            'referral_min_order_amount' => ['required', 'numeric', 'min:0'],
        ]);

        foreach ($data as $key => $value) {
            Setting::set($key, $value);
        }

        return redirect()->route('admin.settings.index')->with('success', 'Settings updated successfully.');
    }
}