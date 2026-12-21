<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\Project;
use App\Models\Property;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class LeadController extends Controller
{
    public function store(Request $request)
    {
        if ($request->filled('website')) {      // honeypot
            return back()->with('lead_sent', true);
        }
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'nullable|email|max:190|required_without:phone',
            'phone' => 'nullable|string|max:40|required_without:email',
            'message' => 'nullable|string|max:3000',
            'subject_type' => 'nullable|in:property,project',
            'subject_id' => 'nullable|integer',
        ]);
        $subject = match ($data['subject_type'] ?? null) {
            'property' => Property::find($data['subject_id'] ?? 0),
            'project' => Project::find($data['subject_id'] ?? 0),
            default => null,
        };

        $lead = Lead::create([
            'name' => $data['name'], 'email' => $data['email'] ?? null, 'phone' => $data['phone'] ?? null,
            'message' => $data['message'] ?? null, 'locale' => app()->getLocale(),
            'page_url' => url()->previous(), 'ip' => $request->ip(),
        ] + ($subject ? ['subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->id] : []));

        if ($to = config('mail.leads_to')) {
            try {
                Mail::raw(
                    "New request from {$lead->name}\nEmail: {$lead->email}\nPhone: {$lead->phone}\nPage: {$lead->page_url}\n\n{$lead->message}",
                    fn ($m) => $m->to($to)->subject(config('app.brand') . ': new request' . ($subject ? ' — ' . ($subject->tr('title') ?? $subject->tr('name')) : ''))
                );
            } catch (\Throwable $e) {
                Log::warning('Lead email failed: ' . $e->getMessage());
            }
        }

        return back()->with('lead_sent', true);
    }
}
