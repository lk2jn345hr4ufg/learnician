<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use Illuminate\Http\Request;

class LeadController extends Controller
{
    public function index()
    {
        return view('admin.leads', ['leads' => Lead::with('subject')->latest()->paginate(50)]);
    }

    public function destroy(Lead $lead)
    {
        $lead->delete();

        return back()->with('ok', 'Request deleted.');
    }

    /** Selected requests, or every handled one ("handled=1"). */
    public function bulkDestroy(Request $request)
    {
        $query = $request->boolean('handled')
            ? Lead::where('is_handled', true)
            : Lead::whereIn('id', array_map('intval', (array) $request->input('ids', [])));
        $n = $query->delete();

        return back()->with('ok', trans_choice('{0} Nothing deleted.|{1} 1 request deleted.|[2,*] :count requests deleted.', $n, ['count' => $n]));
    }

    public function toggle(Lead $lead)
    {
        $lead->update(['is_handled' => ! $lead->is_handled]);

        return back();
    }
}
