<?php

use App\Models\Admin\Branch;
use App\Models\Admin\Department;
use App\Models\Admin\Designation;
use App\Models\Admin\Division;
use App\Models\Admin\Employee;
use App\Models\Admin\Location;
use App\Models\Admin\UserScope;
use App\Models\Admin\Vertical;
use App\Models\Approval\ApprovalRule;
use App\Models\Approval\ApprovalTopic;
use App\Models\Fleet\FleetVehicle;
use App\Models\IAM\AccessRule;
use App\Models\User;
use App\Models\Utilities\Docs\DocAccess;
use App\Models\Utilities\Docs\DocGroup;
use App\Models\Utilities\Docs\Document;
use App\Models\Utilities\KeyValue\Keyvalue;
use App\Models\Utilities\KeyValue\KeywordMaster;
use App\Models\Vehicle\Pricing\Addon;
use App\Models\Vehicle\Pricing\DealerCharge;
use App\Models\Vehicle\Pricing\Discount;
use App\Models\Vehicle\Pricing\InsAddon;
use App\Models\Vehicle\Pricing\InsAddonRate;
use App\Models\Vehicle\Pricing\InsBaseRule;
use App\Models\Vehicle\Pricing\InsCompany;
use App\Models\Vehicle\Pricing\InsDefault;
use App\Models\Vehicle\Pricing\InsIdvSlot;
use App\Models\Vehicle\Pricing\PermitMap;
use App\Models\Vehicle\Pricing\RtoRule;
use App\Models\Vehicle\Pricing\TcsConfig;
use App\Models\Vehicle\Segment;
use App\Models\Vehicle\SubSegment;
use App\Models\Vehicle\Variant;
use App\Models\Vehicle\VehicleModel;
use App\Support\Audit\UserResolver;
use OwenIt\Auditing\Models\Audit;
use OwenIt\Auditing\Resolvers\IpAddressResolver;
use OwenIt\Auditing\Resolvers\UrlResolver;
use OwenIt\Auditing\Resolvers\UserAgentResolver;   // DEC-117: the real superadmin while "Login As" is active

return [

    'enabled' => env('AUDITING_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Audit Implementation
    |--------------------------------------------------------------------------
    |
    | Define which Audit model implementation should be used.
    |
    */

    'implementation' => Audit::class,

    /*
    |--------------------------------------------------------------------------
    | User Morph prefix & Guards
    |--------------------------------------------------------------------------
    |
    | Define the morph prefix and authentication guards for the User resolver.
    |
    */

    'user' => [
        'morph_prefix' => 'user',
        'guards' => [
            'backpack',   // BUG-239: admins sign in through this guard; without it audits had no actor
            'web',
            'api',
        ],
        'resolver' => UserResolver::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Audit Resolvers
    |--------------------------------------------------------------------------
    |
    | Define the IP Address, User Agent and URL resolver implementations.
    |
    */
    'resolvers' => [
        'ip_address' => IpAddressResolver::class,
        'user_agent' => UserAgentResolver::class,
        'url' => UrlResolver::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Audit Events
    |--------------------------------------------------------------------------
    |
    | The Eloquent events that trigger an Audit.
    |
    */

    'events' => [
        'created',
        'updated',
        'deleted',
        'restored',
    ],

    /*
    |--------------------------------------------------------------------------
    | Strict Mode
    |--------------------------------------------------------------------------
    |
    | Enable the strict mode when auditing?
    |
    */

    'strict' => false,

    /*
    |--------------------------------------------------------------------------
    | Global exclude
    |--------------------------------------------------------------------------
    |
    | Have something you always want to exclude by default? - add it here.
    | Note that this is overwritten (not merged) with local exclude
    |
    */

    // DEC-108: never stored in an audit — secrets, the actor stamps (the audit row has its own actor) and person_code
    // (PAN / Aadhaar values until BUG-206 is decided)
    // DEC-108: the audited models and their labels in System → Audit log (the record-type filter). A model is
    // audited by implementing OwenIt\Auditing\Contracts\Auditable; list it here too (AuditTrailTest checks it).
    'viewer_types' => [
        Branch::class => 'Branch',
        Location::class => 'Location',
        Department::class => 'Department',
        Division::class => 'Division',
        Vertical::class => 'Vertical',
        Designation::class => 'Designation',
        Employee::class => 'Employee',
        User::class => 'User',
        UserScope::class => 'User data scope',
        AccessRule::class => 'Access rule',   // DEC-179
        ApprovalTopic::class => 'Approval topic',
        ApprovalRule::class => 'Approval rule',
        Keyvalue::class => 'Look-up value',
        KeywordMaster::class => 'Look-up keyword',
        Segment::class => 'Segment',
        SubSegment::class => 'Sub-segment',
        VehicleModel::class => 'Vehicle model',
        Variant::class => 'Variant',
        FleetVehicle::class => 'Fleet vehicle',   // DEC-139 (FLT-VEH-04)
        RtoRule::class => 'Pricing · RTO rule',
        TcsConfig::class => 'Pricing · TCS',
        PermitMap::class => 'Pricing · Permit map',
        DealerCharge::class => 'Pricing · Dealer charge',
        Addon::class => 'Pricing · Add-on',
        Discount::class => 'Pricing · Discount',
        InsCompany::class => 'Pricing · Insurance company',
        InsAddon::class => 'Pricing · Insurance add-on',
        InsAddonRate::class => 'Pricing · Insurance add-on rate',
        InsBaseRule::class => 'Pricing · Insurance base rule',
        InsIdvSlot::class => 'Pricing · Insurance IDV slot',
        InsDefault::class => 'Pricing · Insurance default',
        Document::class => 'Document',
        DocGroup::class => 'Document group',
        DocAccess::class => 'Document access',    ],

    'exclude' => ['password', 'remember_token', 'api_token', 'two_factor_secret', 'two_factor_recovery_codes',
        'created_by', 'updated_by', 'deleted_by', 'person_code'],

    /*
    |--------------------------------------------------------------------------
    | Empty Values
    |--------------------------------------------------------------------------
    |
    | Should Audit records be stored when the recorded old_values & new_values
    | are both empty?
    |
    | Some events may be empty on purpose. Use allowed_empty_values to exclude
    | those from the empty values check. For example when auditing
    | model retrieved events which will never have new and old values.
    |
    |
    */

    'empty_values' => true,
    'allowed_empty_values' => [
        'retrieved',
    ],

    /*
    |--------------------------------------------------------------------------
    | Allowed Array Values
    |--------------------------------------------------------------------------
    |
    | Should the array values be audited?
    |
    | By default, array values are not allowed. This is to prevent performance
    | issues when storing large amounts of data. You can override this by
    | setting allow_array_values to true.
    */
    'allowed_array_values' => false,

    /*
    |--------------------------------------------------------------------------
    | Audit Timestamps
    |--------------------------------------------------------------------------
    |
    | Should the created_at, updated_at and deleted_at timestamps be audited?
    |
    */

    'timestamps' => false,

    /*
    |--------------------------------------------------------------------------
    | Audit Threshold
    |--------------------------------------------------------------------------
    |
    | Specify a threshold for the amount of Audit records a model can have.
    | Zero means no limit.
    |
    */

    'threshold' => 0,

    /*
    |--------------------------------------------------------------------------
    | Audit Driver
    |--------------------------------------------------------------------------
    |
    | The default audit driver used to keep track of changes.
    |
    */

    'driver' => 'database',

    /*
    |--------------------------------------------------------------------------
    | Audit Driver Configurations
    |--------------------------------------------------------------------------
    |
    | Available audit drivers and respective configurations.
    |
    */

    'drivers' => [
        'database' => [
            'table' => 'audits',
            'connection' => null,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Audit Queue Configurations
    |--------------------------------------------------------------------------
    |
    | Available audit queue configurations.
    |
    */

    'queue' => [
        'enable' => false,
        'connection' => 'sync',
        'queue' => 'default',
        'delay' => 0,
    ],

    /*
    |--------------------------------------------------------------------------
    | Audit Console
    |--------------------------------------------------------------------------
    |
    | Whether console events should be audited (eg. php artisan db:seed).
    |
    */

    'console' => false,
];
