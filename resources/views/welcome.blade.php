<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name', 'StokApp') }}</title>
    @livewireStyles
</head>
<body class="font-sans antialiased">
    <main class="mx-auto flex min-h-screen max-w-md flex-col items-start justify-center gap-4 px-6 py-10">
        <h1 class="text-2xl font-semibold">{{ config('app.name', 'StokApp') }}</h1>
        <p>Tek mağazalık stok, sipariş ve paketleme uygulaması.</p>
        <p class="text-sm text-gray-600">İskelet hazır. Ürün ekranları 1. aşamanın sonraki görevlerinde eklenecek.</p>

        @if (auth()->check())
            <p>{{ auth()->user()->name }} olarak giriş yaptınız.</p>
            <form method="post" action="{{ route('logout') }}">
                @csrf
                <button type="submit">Çıkış Yap</button>
            </form>
        @endif
    </main>
    @livewireScripts
</body>
</html>
