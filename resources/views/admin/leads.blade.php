@extends('admin.layout')
@section('title', 'Requests')
@section('content')
<form id="bulk" method="post" action="{{ route('admin.leads.bulk-delete') }}">@csrf</form>
<div class="mb-3 flex flex-wrap items-center gap-2 text-sm">
    <button form="bulk" class="btn-ghost px-3 py-1.5 text-rose-600" onclick="return confirm('Delete the selected requests? This cannot be undone.')">Delete selected</button>
    <form method="post" action="{{ route('admin.leads.bulk-delete') }}" onsubmit="return confirm('Delete all requests marked Done? This cannot be undone.')">@csrf<input type="hidden" name="handled" value="1"><button class="btn-ghost px-3 py-1.5 text-rose-600">Delete all done</button></form>
</div>
<div class="card overflow-x-auto">
    <table class="tbl">
        <thead><tr><th><input type="checkbox" aria-label="Select all" onclick="document.querySelectorAll('input[name=&quot;ids[]&quot;]').forEach(c => c.checked = this.checked)"></th><th>Date</th><th>Name</th><th>Contacts</th><th>About</th><th>Message</th><th></th></tr></thead>
        <tbody>
        @forelse ($leads as $l)
            <tr class="{{ $l->is_handled ? 'opacity-50' : '' }}">
                <td><input type="checkbox" form="bulk" name="ids[]" value="{{ $l->id }}" aria-label="Select request from {{ $l->name }}"></td>
                <td class="whitespace-nowrap">{{ $l->created_at->format('d.m.Y H:i') }}<div class="muted">{{ $l->locale }}</div></td>
                <td class="font-semibold">{{ $l->name }}</td>
                <td>{{ $l->phone }}<br><a href="mailto:{{ $l->email }}" class="text-sea-700">{{ $l->email }}</a></td>
                <td>@if ($l->subject)<a href="{{ $l->page_url }}" target="_blank" class="text-sea-700">{{ $l->subject->tr('title') ?? $l->subject->tr('name') }}</a>@else<span class="muted">{{ $l->page_url }}</span>@endif</td>
                <td class="max-w-md whitespace-pre-line">{{ $l->message }}</td>
                <td class="whitespace-nowrap">
                    <form method="post" action="{{ route('admin.leads.toggle', $l) }}" class="inline">@csrf<button class="btn-ghost px-2 py-1 text-xs">{{ $l->is_handled ? 'Reopen' : 'Done' }}</button></form>
                    <form method="post" action="{{ route('admin.leads.destroy', $l) }}" class="inline" onsubmit="return confirm('Delete this request? This cannot be undone.')">@csrf @method('delete')<button class="ml-1 px-2 py-1 text-xs text-rose-600">Delete</button></form>
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="p-8 text-center muted">No requests yet.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $leads->links() }}</div>
@endsection
