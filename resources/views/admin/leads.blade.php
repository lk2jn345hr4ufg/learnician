@extends('admin.layout')
@section('title', 'Requests')
@section('content')
<div class="card overflow-x-auto">
    <table class="tbl">
        <thead><tr><th>Date</th><th>Name</th><th>Contacts</th><th>About</th><th>Message</th><th></th></tr></thead>
        <tbody>
        @forelse ($leads as $l)
            <tr class="{{ $l->is_handled ? 'opacity-50' : '' }}">
                <td class="whitespace-nowrap">{{ $l->created_at->format('d.m.Y H:i') }}<div class="muted">{{ $l->locale }}</div></td>
                <td class="font-semibold">{{ $l->name }}</td>
                <td>{{ $l->phone }}<br><a href="mailto:{{ $l->email }}" class="text-sea-700">{{ $l->email }}</a></td>
                <td>@if ($l->subject)<a href="{{ $l->page_url }}" target="_blank" class="text-sea-700">{{ $l->subject->tr('title') ?? $l->subject->tr('name') }}</a>@else<span class="muted">{{ $l->page_url }}</span>@endif</td>
                <td class="max-w-md whitespace-pre-line">{{ $l->message }}</td>
                <td><form method="post" action="{{ route('admin.leads.toggle', $l) }}">@csrf<button class="btn-ghost px-2 py-1 text-xs">{{ $l->is_handled ? 'Reopen' : 'Done' }}</button></form></td>
            </tr>
        @empty
            <tr><td colspan="6" class="p-8 text-center muted">No requests yet.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $leads->links() }}</div>
@endsection
