{{-- $subject (Property|Project|null), $title --}}
<div class="card p-5" id="lead">
    <h3 class="text-lg font-bold text-slate-900">{{ __('site.lead_title') }}</h3>
    @if (session('lead_sent'))
        <div class="mt-4 rounded-xl bg-emerald-50 p-4 text-sm font-semibold text-emerald-800">{{ __('site.lead_thanks') }}</div>
    @else
        <form method="post" action="{{ route('lead') }}#lead" class="mt-4 grid gap-3">
            @csrf
            <input type="hidden" name="subject_type" value="{{ $subject?->getMorphClass() }}">
            <input type="hidden" name="subject_id" value="{{ $subject?->id }}">
            <input type="text" name="website" class="hidden" tabindex="-1" autocomplete="off">
            <input name="name" required class="input" placeholder="{{ __('site.lead_name') }}" value="{{ old('name') }}">
            <input name="phone" class="input" placeholder="{{ __('site.lead_phone') }}" value="{{ old('phone') }}">
            <input name="email" type="email" class="input" placeholder="{{ __('site.lead_email') }}" value="{{ old('email') }}">
            <textarea name="message" rows="3" class="input">{{ old('message', __('site.lead_default', ['title' => $title])) }}</textarea>
            @if ($errors->any())<div class="text-sm text-rose-600">{{ $errors->first() }}</div>@endif
            <button class="btn-primary">{{ __('site.lead_send') }}</button>
        </form>
    @endif
</div>
