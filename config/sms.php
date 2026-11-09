<?php

return [
    'payment_number' => env('SMS_PAYMENT_NUMBER', '01770033448'),
    'payment_methods' => env('SMS_PAYMENT_METHODS', 'নগদ/বিকাশ'),
    'payment_instruction' => env('SMS_PAYMENT_INSTRUCTION', 'অনুগ্রহ করে দ্রুত পরিশোধ করুন'),

    // The bulk SMS page warns when the gateway balance (BDT) is below this.
    'low_balance' => (float) env('SMS_LOW_BALANCE', 50),

    // Price of one SMS part in BDT (see the gateway price list). When set, the bulk SMS preview shows what a send will cost.
    'rate_per_part' => env('SMS_RATE_PER_PART') !== null && env('SMS_RATE_PER_PART') !== '' ? (float) env('SMS_RATE_PER_PART') : null,
];
