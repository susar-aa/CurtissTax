<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Sri Lankan TIN & VAT Certificate Validation Patterns
    |--------------------------------------------------------------------------
    | TIN: 9 digits per Gazette Extraordinary No. 2481/22 Annexure I §2.1(a).
    | VAT Registration Number: Configurable pattern to accommodate valid IRD
    | certificate formats without hardcoding a single suffix.
    */
    'tin_regex' => env('VAT_TIN_REGEX', '/^\d{9}$/'),
    'vat_number_regex' => env('VAT_NUMBER_REGEX', '/^[A-Za-z0-9\-]{6,30}$/'),

    /*
    |--------------------------------------------------------------------------
    | Statutory Tax Invoice Numbering (Gazette 2481/22 & 2500/106)
    |--------------------------------------------------------------------------
    | Effective date postponed to 2026-10-01 by Gazette No. 2500/106.
    | Default delimiter is '_' per Annexure I §4.1(a) (YYMMM_QQQQ_XXXXX).
    */
    'invoice_serial_effective_date' => '2026-10-01',
    'default_serial_delimiter' => '_',

    /*
    |--------------------------------------------------------------------------
    | Ordinary VAT Registration Thresholds (Documentation – Future Feature)
    |--------------------------------------------------------------------------
    | Per Value Added Tax (Amendment) Act, No. 14 of 2026 (amending Section 10),
    | effective July 1, 2026:
    | - LKR 9,000,000 (Rs. 9 million) per taxable period (quarter)
    | - LKR 36,000,000 (Rs. 36 million) over a 12-month period
    | (Supersedes the prior Rs. 15M / Rs. 60M thresholds; automated threshold
    | tracking is reserved for a future stage and not implemented in Stage 5.)
    */
    'ordinary_thresholds' => [
        'effective_from' => '2026-07-01',
        'quarterly_lkr' => 9000000,
        'annual_lkr' => 36000000,
        'legal_reference' => 'Value Added Tax (Amendment) Act, No. 14 of 2026, amendment to Section 10',
    ],
];
