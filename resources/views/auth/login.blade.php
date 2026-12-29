<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Giriş Yap | {{ config('app.name', 'StokApp') }}</title>
    <style>
        :root {
            color-scheme: light;
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        }

        *,
        *::before,
        *::after {
            box-sizing: border-box;
        }

        html,
        body {
            margin: 0;
            padding: 0;
            width: 100%;
            overflow-x: hidden;
        }

        body {
            background: #f3f4f6;
            color: #111827;
        }

        .login-shell {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100dvh;
            padding: 1rem;
        }

        .login-card {
            width: min(100%, 26rem);
            padding: 1.25rem;
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 1rem;
            box-shadow: 0 10px 30px rgba(17, 24, 39, 0.08);
        }

        .login-card h1 {
            margin: 0 0 0.5rem;
            font-size: 1.5rem;
            line-height: 1.2;
        }

        .login-card p {
            margin: 0 0 1.25rem;
            color: #4b5563;
            font-size: 1rem;
            line-height: 1.5;
        }

        .login-form {
            display: grid;
            gap: 1rem;
        }

        .login-field {
            display: grid;
            gap: 0.5rem;
        }

        .login-field label,
        .login-remember {
            font-size: 1rem;
            font-weight: 600;
            line-height: 1.4;
        }

        .login-field input[type="email"],
        .login-field input[type="password"] {
            width: 100%;
            min-height: 44px;
            padding: 0.75rem 1rem;
            border: 1px solid #d1d5db;
            border-radius: 0.75rem;
            background: #ffffff;
            color: inherit;
            font-size: 16px;
            line-height: 1.4;
        }

        .login-field input:focus {
            outline: 2px solid #2563eb;
            outline-offset: 2px;
            border-color: #2563eb;
        }

        .login-remember {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            min-height: 44px;
            cursor: pointer;
        }

        .login-remember input {
            width: 1.25rem;
            height: 1.25rem;
            accent-color: #2563eb;
        }

        .login-error {
            margin: 0;
            padding: 0.75rem 1rem;
            border: 1px solid #fecaca;
            border-radius: 0.75rem;
            background: #fef2f2;
            color: #991b1b;
            font-size: 1rem;
            line-height: 1.5;
        }

        .login-submit {
            width: 100%;
            min-height: 44px;
            padding: 0.75rem 1rem;
            border: 0;
            border-radius: 0.75rem;
            background: #2563eb;
            color: #ffffff;
            font-size: 1rem;
            font-weight: 700;
            cursor: pointer;
        }

        .login-submit:hover,
        .login-submit:focus-visible {
            background: #1d4ed8;
        }

        .login-submit:focus-visible {
            outline: 2px solid #1e40af;
            outline-offset: 2px;
        }

        @media (min-width: 768px) {
            .login-shell {
                padding: 2rem;
            }

            .login-card {
                padding: 2rem;
            }

            .login-card h1 {
                font-size: 1.75rem;
            }
        }

        @media (min-width: 1280px) {
            .login-card {
                width: min(100%, 28rem);
            }
        }
    </style>
</head>
<body>
    <main class="login-shell">
        <section class="login-card" aria-labelledby="login-heading">
            <h1 id="login-heading">Giriş Yap</h1>
            <p>{{ config('app.name', 'StokApp') }} hesabınızla devam edin.</p>

            @isset($throttleMessage)
                <p class="login-error" role="alert">{{ $throttleMessage }}</p>
            @endisset

            @if ($errors->any())
                <p class="login-error" role="alert">{{ $errors->first() }}</p>
            @endif

            <form class="login-form" method="post" action="{{ route('login.store') }}">
                @csrf

                <div class="login-field">
                    <label for="email">E-posta</label>
                    <input
                        id="email"
                        name="email"
                        type="email"
                        value="{{ old('email') }}"
                        autocomplete="email"
                        inputmode="email"
                        required
                    >
                </div>

                <div class="login-field">
                    <label for="password">Şifre</label>
                    <input
                        id="password"
                        name="password"
                        type="password"
                        autocomplete="current-password"
                        required
                    >
                </div>

                <label class="login-remember" for="remember">
                    <input id="remember" name="remember" type="checkbox" value="1" @checked(old('remember'))>
                    Beni hatırla
                </label>

                <button class="login-submit" type="submit">Giriş Yap</button>
            </form>
        </section>
    </main>
</body>
</html>
