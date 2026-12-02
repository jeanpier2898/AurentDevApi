<?php

namespace App\Http\Controllers;

use App\Models\TaxCatalog;
use Illuminate\Http\JsonResponse;

class CatalogController extends Controller
{
    public function show(string $catalogCode): JsonResponse
    {
        $catalog = TaxCatalog::query()
            ->where('code', $catalogCode)
            ->where('is_active', true)
            ->with(['items' => fn ($query) => $query->where('is_active', true)->orderBy('code')])
            ->firstOrFail();

        return response()->json([
            'data' => [
                'code' => $catalog->code,
                'name' => $catalog->name,
                'source' => $catalog->source,
                'source_version' => $catalog->source_version,
                'items' => $catalog->items->map(fn ($item): array => [
                    'code' => $item->code,
                    'description' => $item->description,
                ]),
            ],
        ]);
    }
}
