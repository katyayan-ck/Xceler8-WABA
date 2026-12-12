<?php

use App\Models\Admin\Branch;
use App\Models\Admin\Department;
use App\Models\Admin\Division;
use App\Models\Admin\Location;
use App\Models\Admin\Vertical;
use App\Models\CRM\Campaign;
use App\Models\CRM\CrmFeedback;
use App\Models\CRM\Enquiry;
use App\Models\CRM\Lead;
use App\Models\CRM\OtfBooking;
use App\Models\CRM\OtfLiveBooking;
use App\Models\CRM\Quotation;
use App\Models\CRM\TestDrive;
use App\Models\Fleet\FleetAssignment;
use App\Models\Fleet\FleetDevice;
use App\Models\Fleet\FleetOdometerReading;
use App\Models\Fleet\FleetOfficialRun;
use App\Models\Fleet\FleetPosition;
use App\Models\Fleet\FleetTrip;
use App\Models\Fleet\FleetVehicle;
use App\Models\Module\Booking\Booking;
use App\Models\Module\Booking\BookingAmount;
use App\Models\Module\Booking\BookingDelivery;
use App\Models\Module\Booking\BookingExchange;
use App\Models\Module\Booking\BookingRefund;
use App\Models\Module\Booking\BookingRto;
use App\Models\Module\Finance\BookingFinance;
use App\Models\Module\Insurance\BookingInsurance;
use App\Models\Module\Oem\Concern;
use App\Models\Module\Oem\OemClaim;
use App\Models\Module\Oem\OemFund;
use App\Models\Module\Oem\OemLiveOrder;
use App\Models\Module\Oem\OemOutstanding;
use App\Models\Module\Oem\OemPurchaseInvoice;
use App\Models\Module\Oem\OemRetailInvoice;
use App\Models\Module\Oem\Service;
use App\Models\Vehicle\Segment;
use App\Models\Vehicle\SubSegment;
use App\Models\Vehicle\Variant;
use App\Models\Vehicle\VehicleModel;

/*
|--------------------------------------------------------------------------
| User data scoping (DEC-071)
|--------------------------------------------------------------------------
| One place that says how a user's scope rows (xlr8_admin_user_scopes) become row filters.
|
| trees     — master hierarchies, top level first. Each level names its master model (`'model' => Class::class`,
|             DEC-093) and, for every ancestor level, the column on that model's table holding the ancestor's code. A parent covers all its
|             children unless the user holds codes at a child level; a child restriction applies within the
|             nearest assigned ancestor (PV + THAR → only THAR under PV).
| entities  — the business models that are filtered, with the column that carries each scope level
|             (codes, not ids) or `via` a parent model whose own scope then applies (satellites).
|             A model is scoped only when it uses App\Models\Traits\HasDataScope AND is listed here.
|             Department / division / vertical are listed only where a table actually carries them.
|
| Settings (Utilities → Settings): scope.enabled (master switch), scope.unassigned_rows (visible|hidden —
| what a scoped user sees for a row whose scope column is empty).
*/

return [

    'trees' => [
        'org_branch' => [
            'branch' => ['model' => Branch::class, 'ancestors' => []],
            'location' => ['model' => Location::class, 'ancestors' => ['branch' => 'branch_code']],
        ],
        'org_department' => [
            'department' => ['model' => Department::class, 'ancestors' => []],
            'division' => ['model' => Division::class, 'ancestors' => ['department' => 'dept_code']],
        ],
        'vertical' => [
            'vertical' => ['model' => Vertical::class, 'ancestors' => []],
        ],
        'vehicle' => [
            'segment' => ['model' => Segment::class, 'ancestors' => []],
            'sub_segment' => ['model' => SubSegment::class, 'ancestors' => ['segment' => 'segment_code']],
            'model' => ['model' => VehicleModel::class, 'ancestors' => ['segment' => 'segment_code', 'sub_segment' => 'sub_segment_code']],
            'variant' => ['model' => Variant::class, 'ancestors' => ['segment' => 'segment_code', 'sub_segment' => 'sub_segment_code', 'model' => 'model_code']],
        ],
    ],

    'entities' => [
        Enquiry::class => [
            'branch' => 'dealer_branch',
            'location' => 'dealer_location',
            'segment' => 'segment_code',
            'model' => 'model_code',
            'variant' => 'variant_code',
        ],
        Lead::class => [
            'segment' => 'segment_code',
            'model' => 'model_code',
            'variant' => 'variant_code',
        ],
        Campaign::class => [
            'branch' => 'branch_code',
            'location' => 'location_code',
            'segment' => 'segment_code',
            'model' => 'model_code',
        ],
        // quotations store the enquiry id in enquiry_no
        Quotation::class => [
            'via' => ['column' => 'enquiry_no', 'parent' => Enquiry::class, 'parent_key' => 'id'],
        ],
        // DEC-148: CRM feedback rows carry the branch / location of their enquiry or booking
        CrmFeedback::class => [
            'branch' => 'branch_code',
            'location' => 'location_code',
        ],
        // DEC-099: test drives follow their enquiry — by its id (DEC-216 / D-22, also Xceler8 enquiries without a DMS
        // number), else by the enquiry number
        TestDrive::class => [
            'via' => [
                ['column' => 'enquiry_id', 'parent' => Enquiry::class, 'parent_key' => 'id'],
                ['column' => 'enquiry_no', 'parent' => Enquiry::class, 'parent_key' => 'enquiry_no'],
            ],
        ],
        // DEC-099: OEM OTF bookings follow their linked booking (x8_booking_no = booking id) or enquiry (x8_enq_no = id)
        OtfBooking::class => [
            'via' => [
                ['column' => 'x8_booking_no', 'parent' => Booking::class, 'parent_key' => 'id'],
                ['column' => 'x8_enq_no', 'parent' => Enquiry::class, 'parent_key' => 'id'],
            ],
        ],
        // DEC-296: the live bookings, scoped like the total bookings
        OtfLiveBooking::class => [
            'via' => [
                ['column' => 'x8_booking_no', 'parent' => Booking::class, 'parent_key' => 'id'],
                ['column' => 'x8_enq_no', 'parent' => Enquiry::class, 'parent_key' => 'id'],
            ],
        ],
        Booking::class => [
            'branch' => 'branch_code',
            'location' => 'location_code',
            'segment' => 'segment_code',
            'sub_segment' => 'sub_segment_code',
            'model' => 'model_code',
            'variant' => 'variant_code',
        ],
        BookingAmount::class => [
            'via' => ['column' => 'bid', 'parent' => Booking::class, 'parent_key' => 'id'],
        ],
        BookingFinance::class => [
            'via' => ['column' => 'bid', 'parent' => Booking::class, 'parent_key' => 'id'],
        ],
        BookingExchange::class => [
            'via' => ['column' => 'bid', 'parent' => Booking::class, 'parent_key' => 'id'],
        ],
        BookingDelivery::class => [
            'via' => ['column' => 'bid', 'parent' => Booking::class, 'parent_key' => 'id'],
        ],
        BookingInsurance::class => [
            'via' => ['column' => 'bid', 'parent' => Booking::class, 'parent_key' => 'id'],
        ],
        BookingRto::class => [
            'via' => ['column' => 'bid', 'parent' => Booking::class, 'parent_key' => 'id'],
        ],
        BookingRefund::class => [
            'via' => ['column' => 'entity_id', 'parent' => Booking::class, 'parent_key' => 'id'],
        ],
        // DEC-265: the OEM report tables carry the branch of their OEM dealer code (Rules sheet); retail also its location
        OemFund::class => ['branch' => 'branch_code'],
        OemOutstanding::class => ['branch' => 'branch_code'],
        OemLiveOrder::class => ['branch' => 'branch_code'],
        OemPurchaseInvoice::class => ['branch' => 'branch_code'],
        OemClaim::class => ['branch' => 'branch_code'],
        OemRetailInvoice::class => ['branch' => 'branch_code', 'location' => 'location_code'],
        // DEC-267: the Sarathi service tables carry the branch and location of their dealer code / dealer-system location
        Service\SvcRoOpen::class => ['branch' => 'branch_code', 'location' => 'location_code'],
        Service\SvcLabour::class => ['branch' => 'branch_code', 'location' => 'location_code'],
        Service\SvcBill::class => ['branch' => 'branch_code', 'location' => 'location_code'],
        Service\SvcPartIssue::class => ['branch' => 'branch_code', 'location' => 'location_code'],
        Service\SvcPartReturn::class => ['branch' => 'branch_code', 'location' => 'location_code'],
        Service\SvcPendingRo::class => ['branch' => 'branch_code', 'location' => 'location_code'],
        Service\SvcWapFeedback::class => ['branch' => 'branch_code', 'location' => 'location_code'],
        Service\SvcConcern::class => ['branch' => 'branch_code', 'location' => 'location_code'],   // DEC-294
        Service\SvcClaimLine::class => ['branch' => 'branch_code', 'location' => 'location_code'],   // DEC-364
        Service\SvcWarrantyClaim::class => ['branch' => 'branch_code', 'location' => 'location_code'],   // DEC-364
        Service\SvcFscClaim::class => ['branch' => 'branch_code', 'location' => 'location_code'],   // DEC-364
        Service\SvcClaimStatus::class => ['branch' => 'branch_code', 'location' => 'location_code'],   // DEC-364
        // DEC-296: the Concern Data workbook of the Sales page (ITC rows carry no location)
        Concern\PreSalesConcern::class => ['branch' => 'branch_code', 'location' => 'location_code'],
        Concern\PostSalesConcern::class => ['branch' => 'branch_code', 'location' => 'location_code'],
        Concern\ItcInteraction::class => ['branch' => 'branch_code', 'location' => 'location_code'],
        // DEC-139 / DEC-345 (GPS fleet): fleet vehicles by branch / location; their devices, assignments, readings, trips,
        // official runs and positions follow their vehicle
        FleetVehicle::class => ['branch' => 'branch_code', 'location' => 'location_code'],
        FleetDevice::class => ['via' => ['column' => 'vehicle_id', 'parent' => FleetVehicle::class, 'parent_key' => 'id']],
        FleetAssignment::class => ['via' => ['column' => 'vehicle_id', 'parent' => FleetVehicle::class, 'parent_key' => 'id']],
        FleetOdometerReading::class => ['via' => ['column' => 'vehicle_id', 'parent' => FleetVehicle::class, 'parent_key' => 'id']],
        FleetOfficialRun::class => ['via' => ['column' => 'vehicle_id', 'parent' => FleetVehicle::class, 'parent_key' => 'id']],
        FleetTrip::class => ['via' => ['column' => 'vehicle_id', 'parent' => FleetVehicle::class, 'parent_key' => 'id']],
        FleetPosition::class => ['via' => ['column' => 'vehicle_id', 'parent' => FleetVehicle::class, 'parent_key' => 'id']],
    ],

    /** master lists are cached this long (seconds); scope rows themselves are read fresh once per request */
    'master_cache_seconds' => 600,
];
