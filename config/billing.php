<?php

return [
    /*
    |--------------------------------------------------------------------------
    | IGV rate
    |--------------------------------------------------------------------------
    |
    | The standard Peruvian IGV rate is configured centrally. Consumers never
    | submit tax rates or calculated totals in invoice requests.
    |
    */
    'igv_rate' => (float) env('BILLING_IGV_RATE', 18),
];

    /*
    |--------------------------------------------------------------------------
    | SUNAT UBL 2.1 schemas
    |--------------------------------------------------------------------------
    |
    | Extract the complete official SUNAT XSD 2.1 archive without changing its
    | directory structure. The invoice schema references other files by
    | relative paths, so the complete bundle must remain together.
    |
    */
    'sunat' => [
        'invoice_xsd' => env(
            'BILLING_SUNAT_INVOICE_XSD',
            base_path('resources/sunat/xsd/maindoc/UBL-Invoice-2.1.xsd')
        ),
    ],
