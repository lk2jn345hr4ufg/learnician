@extends('admin.layout')
@section('title', $title)
@section('actions')<a href="{{ route("admin.{$route}.create") }}" class="btn-primary py-1.5">+ New</a>@endsection
@section('content')
@if ($searchable || $filters)
<form method="get" class="mb-4 flex flex-wrap gap-2">
    @if ($searchable)<input name="q" value="{{ request('q') }}" placeholder="Search…" class="input w-64">@endif
    @foreach ($filters as $name => $options)
        <select name="{{ $name }}" class="input w-auto" onchange="this.form.submit()">
            @foreach ($options as $v => $l)<option value="{{ $v }}" @selected(request($name) == $v && request($name) !== null)>{{ $l }}</option>@endforeach
        </select>
    @endforeach
    <button class="btn-ghost py-2">Filter</button>
</form>
@endif
<div class="card overflow-x-auto">
    <table class="tbl">
        <thead><tr>@foreach ($columns as $key => $col)<th>{{ is_string($col) ? $col : ucfirst($key) }}</th>@endforeach<th></th></tr></thead>
        <tbody>
        @forelse ($records as $r)
            <tr>
                @foreach ($columns as $key => $col)
                    <td>{!! $col instanceof Closure ? $col($r) : e(is_array($r->{$key}) ? implode(' / ', $r->{$key}) : $r->{$key}) !!}</td>
                @endforeach
                <td class="whitespace-nowrap text-right"><a href="{{ route("admin.{$route}.edit", $r) }}" class="font-semibold text-sea-700">Edit</a></td>
            </tr>
        @empty
            <tr><td colspan="99" class="p-8 text-center text-slate-400">Nothing here yet.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $records->links() }}</div>
@endsection
