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
