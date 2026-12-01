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

                $routeMiddleware = collect($route->middleware());
                $usesIntegrationKey = $routeMiddleware->contains('integration.key');
                $usesSanctum = $routeMiddleware->contains(fn (string $middleware): bool => in_array($middleware, ['auth', 'auth:sanctum'], true));

                if ($usesIntegrationKey) {
                    $operation['security'] = [['integrationApiKey' => []]];
                } elseif ($usesSanctum) {
                    $operation['security'] = [['bearerAuth' => []]];
                }

                if ($path === '/api/v1/invoices' && $method === 'POST') {
                    $operation['summary'] = 'Crear borrador de factura';
                    $operation['description'] = 'Los precios de catálogo incluyen IGV para afectación 10. Los importes se redondean por línea a dos decimales. totals.discount representa el descuento bruto (incluye su parte de IGV) y ya está reflejado en los importes netos; no debe restarse nuevamente. subtotal es la base neta después del descuento y total = subtotal + igv. Afectaciones soportadas: 10 (gravado), 20 (exonerado) y 30 (inafecto).';
                    $operation['parameters'] = [[
                        'name' => 'Idempotency-Key',
                        'in' => 'header',
                        'required' => true,
                        'schema' => ['type' => 'string', 'minLength' => 8, 'maxLength' => 100],
                    ]];
                    $operation['requestBody'] = [
                        'required' => true,
                        'content' => [
                            'application/json' => [
                                'schema' => [
                                    'type' => 'object',
                                    'required' => ['company_id', 'series', 'issue_date', 'currency', 'customer_id', 'items'],
                                    'properties' => [
                                        'company_id' => ['type' => 'integer'],
                                        'series' => ['type' => 'string', 'example' => 'F001'],
                                        'issue_date' => ['type' => 'string', 'format' => 'date'],
                                        'currency' => ['type' => 'string', 'enum' => ['PEN', 'USD']],
                                        'customer_id' => ['type' => 'integer'],
                                        'items' => [
                                            'type' => 'array',
                                            'minItems' => 1,
                                            'items' => [
                                                'type' => 'object',
                                                'required' => ['product_id', 'quantity'],
                                                'properties' => [
                                                    'product_id' => ['type' => 'integer'],
                                                    'quantity' => ['type' => 'number', 'minimum' => 0, 'exclusiveMinimum' => true, 'multipleOf' => 0.0001],
                                                    'discount_percent' => ['type' => 'number', 'minimum' => 0, 'maximum' => 100, 'multipleOf' => 0.01],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ];
                    $operation['responses'] = [
                        '201' => ['description' => 'Borrador creado'],
                        '401' => ['description' => 'API key inválida o ausente'],
                        '403' => ['description' => 'La integración no tiene acceso a la empresa'],
                        '409' => ['description' => 'Conflicto de idempotencia'],
                        '422' => ['description' => 'Datos de entrada inválidos'],
                    ];
                }

                if ($path === '/api/v1/invoices/{document}/xml' && $method === 'GET') {
                    $operation['summary'] = 'Obtener XML UBL 2.1 de una factura';
                    $operation['description'] = 'Genera el XML UBL 2.1 a partir del snapshot comercial de la factura. El acceso queda limitado a la integración que creó el documento y que mantiene acceso activo a la empresa. Esta salida inicial todavía no está validada contra los XSD oficiales de SUNAT, no está firmada digitalmente y no se envía a SUNAT.';
                    $operation['parameters'] = [[
                        'name' => 'document',
                        'in' => 'path',
                        'required' => true,
                        'schema' => ['type' => 'integer'],
                    ]];
                    $operation['responses'] = [
                        '200' => [
                            'description' => 'XML UBL 2.1 generado',
                            'content' => ['application/xml' => ['schema' => ['type' => 'string']]],
                        ],
                        '401' => ['description' => 'API key inválida o ausente'],
                        '404' => ['description' => 'Documento no encontrado o no accesible para esta integración'],
                    ];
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
                    'integrationApiKey' => [
                        'type' => 'http',
                        'scheme' => 'bearer',
                        'bearerFormat' => 'Integration API key',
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
