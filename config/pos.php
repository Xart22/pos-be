<?php

return [
    // Jam mulai hari operasional (WIB). Transaksi sebelum jam ini masuk hari sebelumnya.
    'business_day_cutoff' => env('BUSINESS_DAY_CUTOFF', '05:00'),
];
