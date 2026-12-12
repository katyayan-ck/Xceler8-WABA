<?php

use App\Models\CRM\Enquiry;
use App\Models\Module\Booking\Booking;
use App\Models\Module\Booking\BookingRto;
use App\Models\Module\Insurance\BookingInsurance;
use App\Models\Utilities\CommHistory\CommThread;
use App\Models\Utilities\Docs\Document;
use App\Models\Vehicle\Pricing\Profile;
use App\Models\Vehicle\Variant;
use App\Models\Waba\WabaCampaign;

/*
|--------------------------------------------------------------------------
| Where key values are referenced (DEC-280) — read by KeyvalueMergeService
|--------------------------------------------------------------------------
| Project rule: relations and references use the CODE, never the id. A keyword's duplicate values can be merged only
| when every column that stores its codes is listed under `codes` (an empty list = the keyword's codes are stored
| nowhere — the values are read as labels, or the keyword is not used). A keyword with duplicates that is not listed
| is reported and skipped until its columns are added here.
|
| `legacy_ids` are the older columns that still hold the key-value id (any keyword — ids are unique); they are moved too
| and are due to become code columns.
|
| `synonyms`: keyword => the Utilities → Synonyms entity type whose `canonical` is the key-value code.
*/

return [
    'codes' => [
        // DEC-279: bookings and the pricing profile store the BODY_TYPE code (the RTO rules store the label)
        'BODY_TYPE' => [
            [Booking::class, 'body_type'],
            [BookingInsurance::class, 'vh_body_type'],
            [Profile::class, 'body_type'],
        ],
        // enquiries store the lost sub-reason code (ImportEnquiriesJob::resolveKeyValue(), the enquiry form)
        'LOST_SUBREASON' => [
            [Enquiry::class, 'lost_sub_reason'],
            [Enquiry::class, 'cre_lost_sub_reason'],
        ],
        // DEC-368: WhatsApp campaigns store their purpose code
        'WABA_CAMPAIGN_PURPOSE' => [
            [WabaCampaign::class, 'purpose_code'],
        ],
        // stored on vehicles and rules as the text label ("Manual", "FWD"), not as a code
        'TRANSMISSION' => [],
        'DRIVETRAIN' => [],
        // segments and sub segments are their own masters (xlr8_vehicle_segment / _subsegment); these keywords are unused
        'SEGMENT' => [],
        'SUB_SEGMENT' => [],
    ],

    'legacy_ids' => [
        [Variant::class, 'permit_id'],
        [Variant::class, 'fuel_type_id'],
        [Variant::class, 'body_type_id'],
        [Variant::class, 'body_make_id'],
        [Variant::class, 'status_id'],
        [BookingRto::class, 'body_type'],   // an INT column
        [Document::class, 'category_id'],
        [CommThread::class, 'action_id'],
    ],

    'synonyms' => [
        'FUEL_TYPE' => 'Fuel',
        'PERMIT' => 'Permit',
    ],
];
