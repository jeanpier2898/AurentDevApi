<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>API Documentation · {{ config('app.name') }}</title>
        <link rel="stylesheet" href="https://unpkg.com/swagger-ui-dist@5/swagger-ui.css">
    </head>
    <body>
        <header style="display:flex;justify-content:flex-end;padding:12px 24px;border-bottom:1px solid #e5e7eb">
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" style="border:0;background:transparent;color:#2563eb;cursor:pointer">Cerrar sesión</button>
            </form>
        </header>
        <div id="swagger-ui"></div>

        <script src="https://unpkg.com/swagger-ui-dist@5/swagger-ui-bundle.js"></script>
        <script>
            const swaggerApiToken = @json($apiToken);

            window.onload = () => {
                window.ui = SwaggerUIBundle({
                    spec: @json($specification),
                    dom_id: '#swagger-ui',
                    deepLinking: true,
                    presets: [SwaggerUIBundle.presets.apis],
                    requestInterceptor: (request) => {
                        request.headers.Authorization = `Bearer ${swaggerApiToken}`;

                        return request;
                    },
                });
            };
        </script>
    </body>
</html>
