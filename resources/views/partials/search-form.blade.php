{{-- $action, $filters, $types, $cityOptions, $developersList?, $compact --}}
@php $filters = $filters ?? []; @endphp
<form method="get" action="{{ $action }}" class="grid gap-3 {{ ($compact ?? false) ? 'sm:grid-cols-2 lg:grid-cols-6' : '' }}" {{ ($compact ?? false) ? '' : 'data-autosubmit' }}>
    <div class="{{ ($compact ?? false) ? 'lg:col-span-1' : '' }}">
        <label class="label">{{ __('site.type') }}</label>
        <select name="type" class="input">
            <option value="">{{ __('site.all_types') }}</option>
            @foreach ($types as $t)<option value="{{ $t->id }}" @selected(($filters['type'] ?? null) == $t->id)>{{ $t->tr('name') }}</option>@endforeach
        </select>
    </div>
    <div>
        <label class="label">{{ __('site.city') }}</label>
        <select name="city" class="input">
            <option value="">{{ __('site.all_cities') }}</option>
            @foreach ($cityOptions as $c)<option value="{{ $c->id }}" @selected(($filters['city'] ?? null) == $c->id)>{{ $c->tr('name') }}</option>@endforeach
        </select>
    </div>
    <div>
        <label class="label">{{ __('site.bedrooms') }}</label>
        <select name="beds" class="input">
            <option value="">{{ __('site.any') }}</option>
            @foreach ([1, 2, 3, 4] as $b)<option value="{{ $b }}" @selected(($filters['beds'] ?? null) == $b)>{{ $b }}{{ $b === 4 ? '+' : '' }}</option>@endforeach
        </select>
    </div>
    <div>
        <label class="label">{{ __('site.price_from') }}, €</label>
        <input type="number" name="price_min" min="0" step="10000" value="{{ $filters['price_min'] ?? '' }}" class="input" placeholder="0">
    </div>
    <div>
        <label class="label">{{ __('site.price_to') }}, €</label>
        <input type="number" name="price_max" min="0" step="10000" value="{{ $filters['price_max'] ?? '' }}" class="input" placeholder="∞">
    </div>
    @if (! ($compact ?? false) && isset($developersList))
        <div>
            <label class="label">{{ __('site.developer') }}</label>
            <select name="developer" class="input">
                <option value="">{{ __('site.all_developers') }}</option>
                @foreach ($developersList as $d)<option value="{{ $d->id }}" @selected(($filters['developer'] ?? null) == $d->id)>{{ $d->name }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="label">{{ __('site.sort') }}</label>
            <select name="sort" class="input">
                <option value="newest">{{ __('site.sort_newest') }}</option>
                <option value="price_asc" @selected(($filters['sort'] ?? '') === 'price_asc')>{{ __('site.sort_price_asc') }}</option>
                <option value="price_desc" @selected(($filters['sort'] ?? '') === 'price_desc')>{{ __('site.sort_price_desc') }}</option>
            </select>
        </div>
    @endif
    <div class="flex items-end">
        <button class="btn-primary w-full">{{ __('site.search') }}</button>
    </div>
</form>
