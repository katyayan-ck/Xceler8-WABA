<?php

declare(strict_types=1);

namespace App\Services\Sales\TestDrive;

use App\Models\CRM\Enquiry;
use App\Models\CRM\TestDrive;
use App\Support\Entity\EntityService;
use App\Support\Entity\Field;
use App\Support\Facades\DataScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Test drives (`xlr8_crm_testdrive`) — their only write path (DEC-050). Restored with the Test Drive screen from the
 * Sales team build (DEC-131): the fields and limits are the ones of that screen. A new test drive gets its number
 * (`TD-…`) and creation date here; the actor columns are stamped by BaseModel (BT-112). DEC-142 (merged DEC-345): a test
 * drive on a fleet trip (`fleet_trip_id`) also keeps its location, tehsil and feedback status, and its enquiry is
 * optional (FRS FLT-TRP-05: linked only when the customer's mobile matches an open enquiry).
 *
 * @extends EntityService<TestDrive>
 */
final class TestDriveService extends EntityService
{
    /** Feedback states of a trip's test drive (DEC-142). */
    public const FEEDBACK = ['PENDING', 'ANSWERED'];

    /** The stages a test drive can be in. */
    public const STAGES = ['Scheduled', 'Completed', 'Cancelled', 'No Show'];

    /** DMS stage codes (keyword TEST_DRIVE_STAGE) → the screen's stage (DEC-181, owner 18-10). */
    public const DMS_STAGES = [
        'TEST_DRIVE_BOOKED' => 'Scheduled',
        'TEST_DRIVE_IN_PROGRESS' => 'Scheduled',
        'TEST_DRIVE_COMPLETED' => 'Completed',
        'TEST_DRIVE_CANCELLED' => 'Cancelled',
        'AUTO_CANCELLED_BY_SYSTEM' => 'Cancelled',
    ];

    protected function model(): string
    {
        return TestDrive::class;
    }

    /** Field definitions of a test drive (DEC-050): enquiry, customer, vehicle, stage, consultant, timings; trip fields (DEC-142). */
    public function fields(): array
    {
        return [
            Field::text('test_drive_no', 50)->label('Test Drive No.')->immutable(),   // numbered here, or the DMS number on import
            Field::date('td_created_date')->label('Created On')->immutable(),
            Field::text('enquiry_no', 50)->label('Enquiry No.')->rules('required_without:fleet_trip_id'),   // DEC-142: optional on a trip
            Field::integer('fleet_trip_id', 1)->label('Fleet trip')->immutable(),
            Field::text('td_location', 150)->label('Test drive location'),
            Field::text('tehsil', 100)->label('Tehsil'),
            Field::choice('feedback_status', self::FEEDBACK)->label('Feedback'),
            Field::integer('enquiry_id')->label('Enquiry')->format('Filled from the enquiry number on save (DEC-216, D-22)'),
            Field::name('customer_name', 200)->label('Customer Name')->required(),
            Field::text('customer_phone', 15)->label('Customer Phone')->required(),
            Field::text('model', 150)->label('Model'),
            Field::text('model_code', 50)->synonyms('Model')->label('Model Code'),
            Field::text('variant', 150)->label('Variant'),
            Field::text('variant_code', 50)->label('Variant Code'),
            Field::choice('stage', self::STAGES)->label('Stage')->required()
                ->transform(fn (string $v): string => self::DMS_STAGES[strtoupper($v)] ?? $v),   // DEC-181: DMS codes → labels
            Field::text('sc_code', 200)->label('Sales Consultant Code'),
            Field::text('sc_mile_id', 100)->label('Sales Consultant Mile ID'),
            Field::make('scheduled_td_start_time')->label('Scheduled Start')->rules('date'),
            Field::make('scheduled_td_end_time')->label('Scheduled End')->rules('date'),
            Field::make('actual_td_start_time')->label('Actual Start')->rules('date'),
            Field::make('actual_td_end_time')->label('Actual End')->rules('date'),
            Field::integer('is_active')->label('Active')->format('1 active, 3 cancelled (DMS)')->default(1),
        ];
    }

    protected function beforeCreate(array &$data): void
    {
        $data['test_drive_no'] = 'TD-'.strtoupper(uniqid());
        $data['td_created_date'] = now()->toDateString();
        $data['enquiry_id'] ??= $this->enquiryIdFor($data['enquiry_no'] ?? null);
    }

    /** @param  TestDrive  $model */
    protected function beforeUpdate(Model $model, array &$data): void
    {
        if (array_key_exists('enquiry_no', $data) || ! $model->getAttribute('enquiry_id')) {
            $data['enquiry_id'] = $this->enquiryIdFor($data['enquiry_no'] ?? $model->getAttribute('enquiry_no')) ?? $model->getAttribute('enquiry_id');
        }
    }

    /**
     * DEC-216 / D-22: the enquiry behind a test drive's enquiry number — the DMS number, the quick-enquiry number or an
     * Xceler8 reference (`XENQ-{id}`) — so enquiries without a DMS number link too; checked without the data scope.
     */
    public function enquiryIdFor(mixed $enquiryNo): ?int
    {
        if ($enquiryNo === null || trim((string) $enquiryNo) === '') {
            return null;
        }
        $enquiry = DataScope::off(fn () => Enquiry::resolveByAnyReference(trim((string) $enquiryNo)), 'test drive enquiry link');

        return $enquiry ? (int) $enquiry->getKey() : null;
    }
}
