<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\AdminAuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SettingController extends AdminController
{
    public function __construct(private AdminAuditLogger $auditLogger)
    {
        $this->shareNotifications();
    }
    public function index()
    {
        $settings = [
            'sacco_information' => Setting::getValue('sacco_information', 'Modern Fintech SACCO'),
            'interest_rate' => Setting::getValue('interest_rate', '12%'),
            'loan_rules' => Setting::getValue('loan_rules', 'Standard Loan Rules'),
        ];

        return view('admin.settings.index', compact('settings'));
    }

    public function store(Request $request)
    {
        $allowedSettings = ['sacco_information', 'interest_rate', 'loan_rules'];
        if (!$request->hasAny($allowedSettings)) {
            $this->auditLogger->record(
                $request,
                'settings.update',
                'blocked',
                'Settings update was blocked because no supported setting was provided.'
            );

            return back()->withErrors(['settings' => 'Choose at least one setting to update.']);
        }

        $data = $request->only($allowedSettings);

        $rules = [];
        if (array_key_exists('sacco_information', $data)) {
            $rules['sacco_information'] = ['required', 'string'];
        }
        if (array_key_exists('interest_rate', $data)) {
            $rules['interest_rate'] = ['required', 'string'];
        }
        if (array_key_exists('loan_rules', $data)) {
            $rules['loan_rules'] = ['required', 'string'];
        }

        $validated = $request->validate($rules);

        DB::transaction(function () use ($request, $validated) {
            $changedFields = [];

            foreach ($validated as $key => $value) {
                if (Setting::getValue($key) !== $value) {
                    $changedFields[] = $key;
                }

                Setting::setValue($key, $value);
            }

            $this->auditLogger->record(
                $request,
                'settings.updated',
                $changedFields ? 'success' : 'no_change',
                $changedFields ? 'Updated SACCO settings.' : 'Submitted settings without changing their values.',
                null,
                ['fields' => $changedFields]
            );
        });

        return back()->with('success', 'SACCO settings updated successfully.');
    }
}