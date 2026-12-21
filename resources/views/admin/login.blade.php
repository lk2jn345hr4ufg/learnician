<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>Login — {{ config('app.brand') }}</title>@vite(['resources/css/app.css'])</head>
<body class="grid min-h-screen place-items-center bg-sea-900 font-sans">
<form method="post" action="{{ route('login') }}" class="card w-full max-w-sm space-y-4 p-6">
    @csrf
    <div class="text-lg font-extrabold">{{ config('app.brand') }} admin</div>
    <div><label class="label">Email</label><input name="email" type="email" value="{{ old('email') }}" required autofocus class="input"></div>
    <div><label class="label">Password</label><input name="password" type="password" required class="input"></div>
    @error('email')<div class="text-sm text-rose-600">{{ $message }}</div>@enderror
    <button class="btn-primary w-full">Log in</button>
</form>
</body></html>
