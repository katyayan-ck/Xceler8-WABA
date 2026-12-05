<?php

/**
 * Path: config/pricing.php
 *
 * The price-list sheet → segment map. 14-10 (to-do 1.54): the process_log keys went with the unused
 * PricingProcessLogger.
 *
 * DEC-106: nine keys nothing read were removed (progress_cache_ttl_hours, detect_chunk, price_import_chunk,
 * job_timeout, abandoned_session_days, tcs_limit, tcs_rate, calc_batch_chunk, header_aliases). TCS comes from the
 * TCS master (Admin → Pricing → TCS), chunks / timeouts live on the jobs, headers in SheetHeaderService + synonyms.
 */

return [

    /*
     | Price List sheet title token → segment.code
     | First token after "PRICE LIST" in the sheet name.
     */
    'sheet_segment_map' => [
        'PV' => 'PV',
        'CV' => 'CV',
        'BEV' => 'BEV',
        'LMM' => 'LMM',
        'TZU' => 'LMM',
        'CSD' => 'CSD',
        'TAXI' => 'PV',
    ],
];
