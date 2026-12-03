<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Lead;

class LeadController extends Controller
{
    public function index()
    {
        return view('admin.leads', ['leads' => Lead::with('subject')->latest()->paginate(50)]);
    }

    public function toggle(Lead $lead)
    {
        $lead->update(['is_handled' => ! $lead->is_handled]);

        return back();
    }
}
