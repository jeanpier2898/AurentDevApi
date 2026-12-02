<?php

namespace Database\Seeders;

use App\Models\TaxCatalog;
use Illuminate\Database\Seeder;

class SunatCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $catalog = TaxCatalog::query()->updateOrCreate(
            ['code' => '01'],
            [
                'name' => 'Tipo de documento',
                'source' => 'SUNAT',
                'source_version' => 'UBL 2.1',
                'is_active' => true,
            ],
        );

        foreach ([
            '01' => 'Factura',
            '03' => 'Boleta de venta',
            '07' => 'Nota de crédito',
            '08' => 'Nota de débito',
        ] as $code => $description) {
            $catalog->items()->updateOrCreate(
                ['code' => $code],
                ['description' => $description, 'is_active' => true],
            );
        }
    }
}
