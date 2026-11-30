<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

class InvoiceController
{
    public function store(StoreInvoiceRequest $request): JsonResponse
    {
        return response()->json([
            'message' => 'Payload validado. Pipeline de emision pendiente de implementacion.',
            'status' => 'not_implemented',
            'request_id' => (string) Str::uuid(),
        ], 501);
    }
}
