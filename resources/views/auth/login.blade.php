<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Iniciar sesión · {{ config('app.name') }}</title>
        <style>
            :root { color-scheme: light; font-family: Inter, ui-sans-serif, system-ui, sans-serif; }
            * { box-sizing: border-box; }
            body { min-height: 100vh; margin: 0; display: grid; place-items: center; padding: 24px; background: #f4f7fb; color: #172033; }
            .card { width: min(100%, 420px); padding: 40px; background: #fff; border: 1px solid #e5eaf2; border-radius: 20px; box-shadow: 0 20px 50px rgba(23, 32, 51, .08); }
            .eyebrow { margin: 0 0 10px; color: #4169e1; font-size: 12px; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; }
            h1 { margin: 0; font-size: 30px; letter-spacing: -.04em; }
            .subtitle { margin: 10px 0 28px; color: #65718a; line-height: 1.5; }
            label { display: block; margin: 18px 0 8px; font-size: 14px; font-weight: 600; }
            input { width: 100%; padding: 13px 14px; border: 1px solid #d7deea; border-radius: 10px; color: #172033; font: inherit; }
            input:focus { outline: 3px solid rgba(65, 105, 225, .15); border-color: #4169e1; }
            .remember { display: flex; align-items: center; gap: 8px; margin: 18px 0 24px; color: #65718a; font-size: 14px; }
            .remember input { width: auto; }
            button { width: 100%; padding: 13px 16px; border: 0; border-radius: 10px; background: #4169e1; color: #fff; cursor: pointer; font: inherit; font-weight: 700; }
            button:hover { background: #3156ca; }
            .error { margin: 16px 0 0; padding: 12px 14px; border-radius: 10px; background: #fff1f1; color: #b42318; font-size: 14px; }
        </style>
    </head>
    <body>
        <main class="card">
            <p class="eyebrow">API Explorer</p>
            <h1>Iniciar sesión</h1>
            <p class="subtitle">Accede a la documentación interactiva de tus rutas API.</p>

            @if ($errors->any())
                <div class="error">{{ $errors->first() }}</div>
            @endif

            <form method="POST" action="{{ route('login.store') }}">
                @csrf
                <label for="email">Correo electrónico</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus>

                <label for="password">Contraseña</label>
                <input id="password" name="password" type="password" required>

                <label class="remember" for="remember">
                    <input id="remember" name="remember" type="checkbox" value="1">
                    Mantener la sesión iniciada
                </label>

                <button type="submit">Entrar a Swagger</button>
            </form>
        </main>
    </body>
</html>
