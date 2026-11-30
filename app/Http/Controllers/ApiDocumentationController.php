<?php

namespace App\Http\Controllers;

use Illuminate\Routing\Route as IlluminateRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

class ApiDocumentationController extends Controller
{
    public function __invoke(): View
    {
        return view('swagger.index', [
            'specification' => $this->specification(),
            'apiToken' => session('swagger_api_token'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function specification(): array
    {
        $paths = [];

        foreach (Route::getRoutes() as $route) {
            if (! $route instanceof IlluminateRoute || ! str_starts_with($route->uri(), 'api/')) {
                continue;
            }

            $path = '/'.str_replace('api/', 'api/', $route->uri());
            $parameters = $this->parameters($route->uri());

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $operation = [
                    'operationId' => strtolower($method).'_'.str_replace(['/', '{', '}'], '_', trim($route->uri(), '/')),
                    'summary' => $route->getName() ?? $method.' '.$path,
                    'tags' => ['API'],
                    'responses' => [
                        '200' => ['description' => 'Respuesta exitosa'],
                        '401' => ['description' => 'No autenticado'],
                    ],
                ];

                if ($parameters !== []) {
                    $operation['parameters'] = $parameters;
                }

                $requiresAuthentication = collect($route->middleware())
                    ->contains(fn (string $middleware): bool => in_array($middleware, [
                        'auth',
                        'auth:sanctum',
                        'integration.key',
                    ], true));

                if ($requiresAuthentication) {
                    $operation['security'] = [['bearerAuth' => []]];
                }

                if ($path === '/api/login' && $method === 'POST') {
                    $operation['requestBody'] = [
                        'required' => true,
                        'content' => [
                            'application/json' => [
                                'schema' => [
                                    'type' => 'object',
                                    'required' => ['email', 'password'],
                                    'properties' => [
                                        'email' => ['type' => 'string', 'format' => 'email'],
                                        'password' => ['type' => 'string', 'format' => 'password'],
                                    ],
                                ],
                            ],
                        ],
                    ];
                }

                $paths[$path][strtolower($method)] = $operation;
            }
        }

        return [
            'openapi' => '3.0.3',
            'info' => [
                'title' => config('app.name').' API',
                'version' => '1.0.0',
            ],
            'servers' => [['url' => url('/')]],
            'paths' => $paths,
            'components' => [
                'securitySchemes' => [
                    'bearerAuth' => [
                        'type' => 'http',
                        'scheme' => 'bearer',
                        'bearerFormat' => 'Sanctum token',
                    ],
                ],
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function parameters(string $uri): array
    {
        preg_match_all('/\{([^}]+)}/', $uri, $matches);

        return array_map(
            fn (string $parameter): array => [
                'name' => $parameter,
                'in' => 'path',
                'required' => true,
                'schema' => ['type' => 'string'],
            ],
            $matches[1],
        );
    }
}
