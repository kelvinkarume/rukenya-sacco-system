<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class ActivityLogController extends Controller
{
    public function index(Request $request)
    {
        $activityLogs = $request->user()
            ->activityLogs()
            ->latest()
            ->paginate(20);

        return view('member.activity-log', compact('activityLogs'));
    }
}
