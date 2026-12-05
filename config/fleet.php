<?php

use App\Services\Fleet\Gps\Drivers\FakeGpsDriver;
use App\Services\Fleet\Gps\Drivers\GenericHttpGpsDriver;
use App\Services\Fleet\Gps\Drivers\SandboxGpsDriver;

/*
|--------------------------------------------------------------------------
| Fleet / GPS (DEC-136 … DEC-141)
|--------------------------------------------------------------------------
| GPS sits behind a wrapper (owner 11-10, DEC-137 Q8): the module talks only to App\Services\Fleet\Gps\GpsProvider.
| `drivers` maps each provider key (stored on the device) to its driver class; `providers` are the labels shown when a
| device is mapped. Adding a GPS service = one driver class + one line in each list — or no code at all with GENERIC
| (Settings → Fleet / GPS → generic driver). `driver` is the default key. Webhook secret, offline minutes, the
| odometer tolerance, the sandbox switch and the generic driver are site settings.
*/

return [
    /*
     * DEC-345 (owner 29-11): the whole fleet module — menu, screens, app API, GPS webhook and the GPS schedule — is
     * switched on here. Default: on everywhere except production (stage and local are on), until the GPS provider is
     * ready; FLEET_ENABLED=true / false in .env overrides it. Off = the routes answer 404 and the menu hides Fleet.
     */
    'enabled' => (bool) env('FLEET_ENABLED', env('APP_ENV', 'production') !== 'production'),

    /*
     * DEC-142 (FRS FLT-TRP-02 / 08): the photos taken at the start and at the close of a test-drive trip, item => [label,
     * required]. Stored as Docs slots `trip_start_{item}` / `trip_end_{item}`, never replaced. `odometer` is also the
     * photo of the trip's odometer reading; `damage` needs the damage remarks.
     */
    'trip_evidence' => [
        'exterior' => [
            'front' => ['Front', true],
            'co_driver_side' => ['Co-driver side', true],
            'back' => ['Back', true],
            'driver_side' => ['Driver side', true],
            'jack_rod' => ['Jack & rod', true],
            'tyre_front_left' => ['Tyre — front left', true],
            'tyre_front_right' => ['Tyre — front right', true],
            'tyre_rear_left' => ['Tyre — rear left', true],
            'tyre_rear_right' => ['Tyre — rear right', true],
            'stepney' => ['Stepney (skip if none)', false],
            'damage' => ['Damage marks (if any)', false],
        ],
        'interior' => [
            'cabin_floor' => ['Cabin floor', true],
            'cabin_seats' => ['Cabin seats', true],
            'mid_floor' => ['Mid central floor', true],
            'mid_seats' => ['Mid seats', true],
            'rear_floor' => ['Rear floor', true],
            'rear_seats' => ['Rear seats', true],
            'boot' => ['Boot', true],
            'dashboard' => ['Dashboard', true],
            'odometer' => ['Odometer', true],
        ],
    ],

    'gps' => [
        'driver' => env('FLEET_GPS_DRIVER', 'FAKE'),
        'drivers' => [
            'FAKE' => FakeGpsDriver::class,
            'GENERIC' => GenericHttpGpsDriver::class,
            'SANDBOX' => SandboxGpsDriver::class,
        ],
        'providers' => [
            'FAKE' => 'Simulator (tests / local)',
            'GENERIC' => 'GPS service (generic JSON API — Settings → Fleet / GPS)',
            'SANDBOX' => 'Sandbox (simulated movement around Bikaner)',
        ],

        /*
         * DEC-141: the sandbox loops (lat, lng) around Bikaner. speed_kmh while driving; then idle_minutes with the
         * ignition on and park_minutes with it off, at the first point. Roads are approximate — demo only.
         */
        'sandbox' => [
            'routes' => [
                'city' => ['speed_kmh' => 28, 'idle_minutes' => 3, 'park_minutes' => 6, 'points' => [
                    [28.0229, 73.3119], [28.0263, 73.3184], [28.0310, 73.3240], [28.0365, 73.3205], [28.0390, 73.3110],
                    [28.0330, 73.3040], [28.0270, 73.3050],
                ]],
                'jaipur_road' => ['speed_kmh' => 55, 'idle_minutes' => 2, 'park_minutes' => 8, 'points' => [
                    [28.0229, 73.3119], [28.0300, 73.3350], [28.0380, 73.3560], [28.0450, 73.3800], [28.0395, 73.3575],
                    [28.0310, 73.3360],
                ]],
                'gangashahar' => ['speed_kmh' => 32, 'idle_minutes' => 4, 'park_minutes' => 5, 'points' => [
                    [28.0229, 73.3119], [28.0120, 73.3300], [28.0050, 73.3420], [27.9980, 73.3300], [28.0050, 73.3150],
                    [28.0150, 73.3080],
                ]],
                'karni_industrial' => ['speed_kmh' => 40, 'idle_minutes' => 2, 'park_minutes' => 10, 'points' => [
                    [28.0229, 73.3119], [28.0100, 73.2950], [27.9950, 73.2850], [27.9900, 73.2700], [28.0050, 73.2780],
                    [28.0180, 73.2990],
                ]],
                'lalgarh' => ['speed_kmh' => 35, 'idle_minutes' => 3, 'park_minutes' => 4, 'points' => [
                    [28.0229, 73.3119], [28.0400, 73.2960], [28.0480, 73.2850], [28.0560, 73.2950], [28.0450, 73.3060],
                ]],
            ],
        ],
    ],
];
