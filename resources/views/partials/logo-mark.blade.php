@php($bg = $bg ?? '#0F7A88')
@php($fg = $fg ?? '#FFFFFF')
@php($ac = $ac ?? '#D8A95B')
<svg viewBox="0 0 48 48" class="{{ $class ?? 'size-8' }} shrink-0" aria-hidden="true"><rect width="48" height="48" rx="11" fill="{{ $bg }}"/><path d="M24 9 39 21v18H9V21z" fill="{{ $fg }}" stroke="{{ $fg }}" stroke-width="2" stroke-linejoin="round"/><circle cx="24" cy="27" r="4.2" fill="{{ $ac }}"/><path d="M22 29.5h4l1.2 6.5h-6.4z" fill="{{ $ac }}"/></svg>
