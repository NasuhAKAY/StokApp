<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? config('app.name', 'StokApp') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{-- Livewire 4, betikleri ve stilleri otomatik ekler (@livewireStyles/@livewireScripts yok). --}}
</head>
<body class="min-h-screen overflow-x-clip bg-gray-100 font-sans text-base text-gray-900 antialiased">
    <header class="bg-gray-900 text-white">
        <div class="mx-auto flex min-h-14 w-full max-w-2xl items-center justify-between gap-4 px-4 py-2 md:max-w-3xl xl:max-w-5xl">
            <a href="{{ route('home') }}" class="flex min-w-0 items-center gap-3 text-inherit no-underline">
                <strong class="whitespace-nowrap text-lg font-semibold">{{ config('app.name', 'StokApp') }}</strong>
                <span class="hidden truncate text-sm text-gray-300 sm:block">{{ auth()->user()->name ?? '' }}</span>
            </a>
            <nav aria-label="Ana menü" class="hidden items-center gap-2 md:flex">
                <a href="{{ route('orders.index') }}"
                   class="inline-flex min-h-11 items-center justify-center rounded-lg px-3 text-base font-semibold text-white hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-white {{ request()->routeIs('orders.*') ? 'bg-blue-600' : '' }}">
                    Siparişler
                </a>
                <a href="{{ route('orders.pack.search') }}"
                   class="inline-flex min-h-11 items-center justify-center rounded-lg px-3 text-base font-semibold text-white hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-white {{ request()->routeIs('orders.pack*') ? 'bg-blue-600' : '' }}">
                    Paketle
                </a>
                <a href="{{ route('products.index') }}"
                   class="inline-flex min-h-11 items-center justify-center rounded-lg px-3 text-base font-semibold text-white hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-white {{ request()->routeIs('products.*') ? 'bg-blue-600' : '' }}">
                    Ürünler
                </a>
                <form method="post" action="{{ route('logout') }}" class="m-0">
                    @csrf
                    <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-lg border border-gray-600 px-3 text-base font-semibold text-white hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-white">Çıkış Yap</button>
                </form>
            </nav>
        </div>
    </header>

    <main class="mx-auto w-full max-w-2xl px-4 pt-4 pb-24 md:max-w-3xl md:pt-6 md:pb-8 xl:max-w-5xl">
        @if (session('success'))
            <p role="status" class="mb-4 rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-base leading-6 text-green-800">{{ session('success') }}</p>
        @endif

        @if (session('error'))
            <p role="alert" class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-base leading-6 text-red-800">{{ session('error') }}</p>
        @endif

        {{ $slot }}
    </main>

    <nav aria-label="Mobil menü" class="fixed inset-x-0 bottom-0 z-10 flex gap-2 bg-gray-900 p-2 md:hidden">
        <a href="{{ route('orders.index') }}" class="flex min-h-11 flex-1 items-center justify-center rounded-xl border border-gray-600 text-base font-semibold text-white {{ request()->routeIs('orders.*') && ! request()->routeIs('orders.pack*') ? 'border-blue-600 bg-blue-600' : '' }}">Siparişler</a>
        <a href="{{ route('orders.pack.search') }}" class="flex min-h-11 flex-1 items-center justify-center rounded-xl border border-gray-600 text-base font-semibold text-white {{ request()->routeIs('orders.pack*') ? 'border-blue-600 bg-blue-600' : '' }}">Paketle</a>
        <a href="{{ route('products.index') }}" class="flex min-h-11 flex-1 items-center justify-center rounded-xl border border-gray-600 text-base font-semibold text-white {{ request()->routeIs('products.*') ? 'border-blue-600 bg-blue-600' : '' }}">Ürünler</a>
        <details class="relative flex-1">
            <summary class="flex min-h-11 cursor-pointer list-none items-center justify-center rounded-xl border border-gray-600 text-base font-semibold text-white [&::-webkit-details-marker]:hidden">Diğer</summary>
            <div class="absolute inset-x-0 bottom-full mb-2 flex flex-col gap-2 rounded-2xl bg-gray-900 p-2 shadow-xl">
                <a href="{{ route('home') }}" class="flex min-h-11 items-center justify-center rounded-xl border border-gray-600 text-base font-semibold text-white">Ana Sayfa</a>
                <a href="{{ route('orders.create') }}" class="flex min-h-11 items-center justify-center rounded-xl border border-gray-600 text-base font-semibold text-white">Yeni Sipariş</a>
                <a href="{{ route('products.import.index') }}" class="flex min-h-11 items-center justify-center rounded-xl border border-gray-600 text-base font-semibold text-white">Ürün Aktar</a>
                <form method="post" action="{{ route('logout') }}" class="m-0">
                    @csrf
                    <button type="submit" class="min-h-11 w-full cursor-pointer rounded-xl border border-gray-600 text-base font-semibold text-white">Çıkış Yap</button>
                </form>
            </div>
        </details>
    </nav>
</body>
</html>
