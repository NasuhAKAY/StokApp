<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Giriş Yap | {{ config('app.name', 'StokApp') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen overflow-x-clip bg-gray-100 font-sans text-base text-gray-900 antialiased">
    <main class="flex min-h-dvh items-center justify-center p-4 md:p-8">
        <section aria-labelledby="login-heading" class="w-full max-w-md rounded-2xl border border-gray-200 bg-white p-5 shadow-lg md:p-8 xl:max-w-lg">
            <h1 id="login-heading" class="m-0 text-2xl leading-tight font-semibold md:text-3xl">Giriş Yap</h1>
            <p class="mt-2 mb-5 text-base leading-6 text-gray-600">{{ config('app.name', 'StokApp') }} hesabınızla devam edin.</p>

            @isset($throttleMessage)
                <p role="alert" class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-base leading-6 text-red-800">{{ $throttleMessage }}</p>
            @endisset

            @if ($errors->any())
                <p role="alert" class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-base leading-6 text-red-800">{{ $errors->first() }}</p>
            @endif

            <form method="post" action="{{ route('login.store') }}" class="grid gap-5">
                @csrf

                <div class="grid gap-2">
                    <label for="email" class="text-base leading-6 font-semibold">E-posta</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" inputmode="email" required
                           class="min-h-11 w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-base leading-6 text-gray-900 focus:border-blue-600 focus:outline-2 focus:outline-blue-600">
                </div>

                <div class="grid gap-2">
                    <label for="password" class="text-base leading-6 font-semibold">Şifre</label>
                    <input id="password" name="password" type="password" autocomplete="current-password" required
                           class="min-h-11 w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-base leading-6 text-gray-900 focus:border-blue-600 focus:outline-2 focus:outline-blue-600">
                </div>

                <label for="remember" class="flex min-h-11 cursor-pointer items-center gap-3 text-base leading-6 font-semibold">
                    <input id="remember" name="remember" type="checkbox" value="1" @checked(old('remember')) class="h-5 w-5 accent-blue-600">
                    Beni hatırla
                </label>

                <button type="submit" class="min-h-11 w-full cursor-pointer rounded-xl bg-blue-600 px-4 py-3 text-base font-bold text-white hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-blue-800">Giriş Yap</button>
            </form>
        </section>
    </main>
</body>
</html>
