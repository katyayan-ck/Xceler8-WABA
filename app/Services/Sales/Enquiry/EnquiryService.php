<?php

declare(strict_types=1);

namespace App\Services\Sales\Enquiry;

use App\Models\CRM\Enquiry;
use App\Services\KeywordValueService;
use App\Support\Entity\EntityService;
use App\Support\Entity\Field;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

/**
 * Enquiries (`xlr8_crm_enquiries`) — their only write path (DEC-177 / DEC-180, to-do 1.61). `fields()` is the one
 * definition of every enquiry column's format: lengths and types from the live columns, the enquiry form's former rules,
 * and the transforms the model used to declare (trim; names in Title Case; e-mail lower-case; enquiry number, source,
 * sub-source, vehicle codes and vehicle number upper-case; the DMS number with its `EN-` prefix; dates as
 * `Y-m-d H:i:s`). The only always-required field is the mobile (a NOT NULL column).
 *
 * Each entry point keeps the fields it may write and the fields it requires as an **entry profile** (PROFILE_*): the
 * enquiry form (create / edit and the virtual-call fast path), the reference form and the WhatsApp campaign functions.
 * `validateFor()` checks a submission against its profile and the field formats in one pass and returns only the
 * profile's fields; `create()` / `update()` then save them. Internal writes (assignment, counters, follow-up summary,
 * quotation / finance links) call `update()` directly — the field formats apply, no profile.
 *
 *   $svc = app(EnquiryService::class);
 *   $fields = $svc->validateFor(EnquiryService::PROFILE_REFERENCE, $request->all());
 *   $enquiry = $svc->create($fields + ['origin' => 'REFERENCE', 'current_origin' => 'REFERENCE']);
 *   $svc->update($enquiry, ['x8_quotation_no' => '123', 'x8_quotation_date' => now()]);
 *
 * @extends EntityService<Enquiry>
 */
final class EnquiryService extends EntityService
{
    /** The full enquiry form, new enquiry. */
    public const PROFILE_FORM = 'form';

    /** The full enquiry form, editing (the remark and current origin never change, DEC-168; the SC is required). */
    public const PROFILE_FORM_EDIT = 'form_edit';

    /** The enquiry form's fast path for a non-sales virtual call (call nature + mobile). */
    public const PROFILE_VIRTUAL = 'virtual';

    /** The short reference-enquiry form. */
    public const PROFILE_REFERENCE = 'reference';

    /** A WhatsApp campaign enquiry, created by the campaign module (DEC-125 / DEC-128, owner 10-10). */
    public const PROFILE_WHATSAPP = 'whatsapp';

    /** A WhatsApp campaign enquiry, edited: only the given fields; a required one cannot be blanked. */
    public const PROFILE_WHATSAPP_EDIT = 'whatsapp_edit';

    /** Fields of the full enquiry form (the former `EnquiryCrudController::getValidationRules()`, columns only). */
    private const FORM_FIELDS = [
        'enquiry_type', 'source_code', 'sub_source', 'person_code', 'reference_details', 'referred_by', 'referee_phone',
        'referee_name', 'planned_campaign', 'likely_purchase_days', 'cre_likely_purchase_date', 'cre_likely_purchase_days',
        'name', 'care_of_type', 'care_of', 'mobile', 'alternate_mobile', 'email', 'gender', 'zipcode', 'vpo', 'tehsil',
        'district', 'city', 'territory', 'segment_code', 'model_code', 'variant_code', 'color_code', 'usage_area',
        'km_travelled_daily', 'application_type', 'application', 'x8_sc_code', 'x8_sc_mile_id', 'purchase_type_crm',
        'wapp_campaign_name', 'wapp_campaign_date', 'wapp_campaign_segment', 'wapp_campaign_model', 'occupation_type',
        'customer_type', 'occupation_sub_type', 'company_name', 'dob', 'marital_status', 'marriage_date', 'age_group',
        'has_ev', 'purchase_type', 'consid_brand', 'consid_model', 'consid_variant', 'consid_brand2', 'consid_model2',
        'consid_variant2', 'vehicle_no', 'remarks', 'sc_name', 'booking_no', 'otf_no', 'dms_enq_no', 'followup_type',
        'fup_count', 'recent_actual_followup_date', 'test_drive_no', 'td_date', 'lost_reason', 'lost_sub_reason',
        'lost_detail_reason', 'lost_remarks', 'make_year', 'odo_reading', 'expected_price', 'offered_price',
        'exchange_bonus', 'fin_mode', 'financier', 'brand_make', 'brand_model', 'call_nature', 'virtual_no',
        'virtual_call_date', 'call_duration', 'dealer_branch', 'dealer_location',
    ];

    /** Fields of the virtual-call fast path. */
    private const VIRTUAL_FIELDS = ['call_nature', 'mobile', 'remarks', 'virtual_no', 'virtual_call_date', 'call_duration', 'dealer_branch', 'dealer_location'];

    /** Fields of the reference-enquiry form. */
    private const REFERENCE_FIELDS = [
        'referee_name', 'referee_phone', 'name', 'mobile', 'segment_code', 'model_code', 'referred_by', 'alternate_mobile',
        'email', 'gender', 'zipcode', 'vpo', 'tehsil', 'district', 'city', 'territory', 'variant_code', 'color_code',
        'usage_area', 'km_travelled_daily', 'application_type', 'application', 'x8_sc_code', 'x8_sc_mile_id',
    ];

    /** Fields a WhatsApp campaign enquiry may carry (the former `WhatsappEnquiryService::rules()`). */
    private const WHATSAPP_FIELDS = [
        'mobile', 'lead_datetime', 'wapp_campaign_name', 'wapp_campaign_date', 'name', 'wapp_campaign_segment',
        'wapp_campaign_model', 'wapp_campaign_id', 'enquiry_type', 'sub_source', 'alternate_mobile', 'email', 'gender', 'zipcode', 'vpo',
        'tehsil', 'district', 'city', 'territory', 'segment_code', 'model_code', 'variant_code', 'color_code',
        'purchase_type', 'purchase_type_crm', 'fin_mode', 'financier', 'cre_likely_purchase_days', 'dealer_branch',
        'dealer_location', 'remarks',
    ];

    protected function model(): string
    {
        return Enquiry::class;
    }

    protected function naturalKey(): array
    {
        return ['id'];
    }

    /** Field definitions of an enquiry (DEC-180): every writable column of `xlr8_crm_enquiries`. */
    public function fields(): array
    {
        $upper = fn (string $name, int $max) => Field::text($name, $max)->transform('trim', 'uppercase');

        return [
            Field::text('origin', 50)->label('Origin')->immutable(),   // DEC-168: the origin never changes
            Field::text('current_origin', 50)->label('Current Origin'),
            Field::make('dms_enq_no')->label('DMS Enquiry No')->format('EN-…, upper-case (the prefix is added)')
                ->transform('trim', 'uppercase', fn (string $v): string => self::dmsNumber($v))->rules('string', 'max:50'),
            self::dateTime('x8_enq_assign_date', 'SC Assigned At'),
            $upper('enquiry_no', 50)->label('Enquiry No'),
            self::dateTime('enquiry_date', 'Enquiry Date'),
            self::dateTime('enq_assign_date', 'Enquiry Assigned At'),
            $upper('quick_enquiry_no', 50)->label('Quick Enquiry No'),
            self::dateTime('quick_enquiry_date', 'Quick Enquiry Date'),
            self::dateTime('quick_enq_assign_date', 'Quick Enquiry Assigned At'),
            Field::text('quick_status', 50),
            Field::text('enquiry_type', 50),
            $upper('source_code', 50)->label(__('sales.fields.source_code')),
            $upper('sub_source', 50),
            Field::date('likely_purchase_date'),
            Field::text('likely_purchase_days', 50),
            Field::date('cre_likely_purchase_date')->label('CRE Likely Purchase Date'),
            Field::text('cre_likely_purchase_days', 50)->label('CRE Likely Purchase Days'),
            Field::text('x8_quotation_no', 50)->label('Quotation No'),
            self::dateTime('x8_quotation_date', 'Quotation Date'),
            Field::text('oem_booking_no', 50)->label('OEM Booking No'),
            self::dateTime('oem_booking_date', 'OEM Booking Date'),
            Field::text('oem_otf_no', 50)->label('OEM OTF No'),
            Field::text('x8_booking_no', 50)->label('Booking No'),
            self::dateTime('x8_booking_date', 'Booking Date'),
            Field::text('vh_code', 50)->label('Vehicle Code'),
            Field::text('segment', 20),
            $upper('segment_code', 50)->label(__('sales.fields.segment_code')),
            Field::text('model', 150),
            $upper('model_code', 50)->label(__('sales.fields.model_code')),
            Field::text('variant', 150),
            $upper('variant_code', 50)->label(__('sales.fields.variant_code')),
            Field::text('color', 100),
            $upper('color_code', 50)->label(__('sales.fields.color_code')),
            Field::text('usage_area', 100),
            Field::text('km_travelled_daily', 50),
            Field::text('application_type', 50),
            Field::text('application', 50),
            Field::text('has_ev', 5)->label('Has EV'),
            Field::text('person_code', 100),
            Field::name('name', 100)->label(__('sales.fields.name')),
            Field::make('care_of_type')->rules('integer'),
            Field::name('care_of', 100),
            Field::text('mobile', 15)->label(__('sales.fields.mobile'))->required(),
            Field::text('alternate_mobile', 10),
            Field::email('email')->label(__('sales.fields.email'))->rules('max:150'),
            Field::text('occupation_type', 150),
            Field::text('customer_type', 50),
            Field::text('occupation_sub_type', 150),
            Field::text('company_name', 150),
            Field::text('gender', 20),
            self::dateTime('dob', 'Date of Birth'),
            Field::text('marital_status', 30),
            self::dateTime('marriage_date', 'Marriage Date'),
            Field::text('age_group', 30),
            Field::text('customer_address', 255),
            Field::text('zipcode', 20)->label('Pincode'),
            Field::text('vpo', 100)->label('VPO'),
            Field::text('tehsil', 100),
            Field::text('district', 100),
            Field::text('city', 100),
            Field::text('territory', 100),
            // DEC-216 / D-21: a name or code of the keyword list is saved as its code (unknown values are kept as typed)
            Field::text('purchase_type', 50)->transform(self::keywordCode('PURCHASE_TYPE')),
            Field::text('purchase_type_crm', 100)->label('Purchase Type')->transform(self::keywordCode('PURCHASE_TYPE')),
            Field::text('interested_in_exchange', 5),
            Field::text('brand_make', 100),
            Field::text('brand_model', 100),
            $upper('vehicle_no', 30)->label('Vehicle No'),
            Field::make('make_year')->rules('integer'),
            Field::make('odo_reading')->label('Odometer Reading')->rules('numeric'),
            Field::make('expected_price')->rules('numeric'),
            Field::make('offered_price')->rules('numeric'),
            Field::make('exchange_bonus')->rules('numeric'),
            Field::text('fin_mode', 50)->label(__('sales.fields.fin_mode'))->transform(self::keywordCode('FIN_MODE')),
            Field::make('financier')->label(__('sales.fields.financier'))->rules('integer'),
            Field::text('x8_sc_code', 50)->label('Sales Consultant'),
            Field::text('x8_sc_mile_id', 50)->label('SC Mile ID'),
            Field::text('sc_name', 200)->label('SC Name'),
            Field::text('sc_mile_id', 100)->label('SC Mile ID (DMS)'),
            Field::text('assigned_cre_code', 25)->label('Assigned CRE'),
            self::dateTime('assigned_cre_at', 'CRE Assigned At'),
            Field::text('assigned_crm_code', 25)->label('Assigned CRM'),
            self::dateTime('assigned_crm_at', 'CRM Assigned At'),
            Field::text('consid_brand', 100)->label('Considered Brand'),
            Field::text('consid_model', 100)->label('Considered Model'),
            Field::text('consid_variant', 100)->label('Considered Variant'),
            Field::text('consid_brand2', 100)->label('Considered Brand 2'),
            Field::text('consid_model2', 100)->label('Considered Model 2'),
            Field::text('consid_variant2', 100)->label('Considered Variant 2'),
            Field::make('fup_count')->label('Follow-up Count')->rules('integer'),
            Field::text('followup_type', 50),
            Field::text('followup_remarks_type', 200),
            self::dateTime('first_planned_followup_date', 'First Planned Follow-up'),
            self::dateTime('first_actual_followup_date', 'First Actual Follow-up'),
            self::dateTime('recent_planned_followup_date', 'Recent Planned Follow-up'),
            self::dateTime('recent_actual_followup_date', 'Recent Actual Follow-up'),
            self::dateTime('next_planned_followup_date', 'Next Planned Follow-up'),
            Field::text('first_fup_remarks', 50)->label('First Follow-up Remarks'),
            Field::make('remarks')->label(__('sales.fields.remarks'))->transform('trim')->rules('string'),
            // DEC-216 / D-21: one spelling per stage — the ENQ_STAGE name (Title case, DEC-171), whether a code or a name came in
            Field::text('stage', 50)->transform(self::keywordCode('ENQ_STAGE', asName: true)),
            Field::integer('enq_stage_mismatch')->default(0),
            Field::integer('next_fup_mismatch')->default(0),
            Field::integer('latest_fup_remarks_mismatch')->default(0),
            Field::integer('test_drive_mismatch')->default(0),
            Field::integer('td_count')->label('Test Drive Count'),
            Field::text('test_drive_no', 50),
            self::dateTime('td_date', 'Test Drive Date'),
            Field::text('lost_reason', 100),
            Field::text('lost_sub_reason', 100),
            Field::text('lost_detail_reason', 100),
            Field::text('lost_remarks', 500),
            Field::text('cre_lost_reason', 100)->label('CRE Lost Reason'),
            Field::text('cre_lost_sub_reason', 100)->label('CRE Lost Sub Reason'),
            Field::make('cre_fup_count')->label('CRE Follow-up Count')->rules('integer'),
            Field::text('virtual_no', 50),
            Field::text('call_status', 50),
            Field::text('call_duration', 20),
            self::dateTime('virtual_call_date', 'Virtual Call Date'),
            Field::text('call_nature', 100),
            Field::text('lead_id', 50)->label('Lead ID'),
            self::dateTime('lead_datetime', 'Lead Date & Time'),
            Field::make('call_url')->label('Call URL')->raw()->rules('string'),
            Field::text('call_type', 50),
            Field::text('lead_status', 50),
            Field::text('dealer_code', 50),
            Field::text('client_crm_status', 50)->label('Client CRM Status'),
            Field::text('wapp_campaign_name', 150)->label('Campaign Name'),
            // DEC-271: the WhatsApp campaign module's own campaign id (no campaign table here, so no foreign key)
            Field::text('wapp_campaign_id', 50)->label('Campaign ID')->rules('regex:/^[A-Za-z0-9._:\-\/]+$/'),
            self::dateTime('wapp_campaign_date', 'Campaign Date'),
            Field::text('wapp_campaign_segment', 50)->label('Campaign Segment'),
            Field::text('wapp_campaign_model', 150)->label('Campaign Model'),
            Field::text('reference_details', 255),
            Field::text('referred_by', 50),
            Field::text('referee_phone', 15),
            Field::name('referee_name', 100),
            Field::text('referee_model', 255),
            Field::text('referee_variant', 255),
            Field::text('referee_chassis', 255),
            Field::text('planned_campaign', 100),
            Field::text('dealer_branch', 100),
            Field::text('dealer_location', 100),
            Field::make('delayed')->rules('integer'),
            Field::make('wrong_assign')->rules('integer'),
            Field::text('booking_no', 50),
            Field::text('otf_no', 50)->label('OTF No'),
            Field::make('duplicate')->label('Duplicate History')->raw(),   // JSON text the import keeps (no cast)
            Field::integer('is_active')->label('Active')->format('1 active, 0 inactive, 3 closed (lost / dropped in the DMS)')->default(1),
            Field::make('created_by')->rules('integer'),
            Field::make('updated_by')->rules('integer'),
        ];
    }

    /**
     * Check a submission against an entry profile (its required fields and their rules) and the field formats, in one
     * pass, and return only the profile's fields — the raw values; `create()` / `update()` format them. On edit a value
     * left as stored is not re-checked against the formats (legacy data never blocks an edit, DEC-054).
     *
     * @param  array<string, mixed>  $input  the whole submission
     * @param  array<string, mixed>  $extraRules  rules of fields saved elsewhere in the same submission (the CRE follow-up)
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validateFor(string $profile, array $input, ?Enquiry $current = null, array $extraRules = []): array
    {
        $given = Arr::only($input, self::profileFields($profile));
        $data = $this->normalise($given);
        $formats = $this->rules(array_merge($current ? $current->getAttributes() : [], $data), $current);

        $rules = [];
        foreach ($data as $name => $value) {
            if ($current && (string) $value === (string) ($current->getAttributes()[$name] ?? null)) {
                continue;
            }
            $rules[$name] = array_values(array_filter($formats[$name] ?? [], fn ($r) => $r !== 'required'));
        }
        foreach ($this->profileRules($profile, $input) as $name => $profileRules) {
            $rules[$name] = array_merge($profileRules, $rules[$name] ?? []);
        }

        Validator::make(array_merge($input, $data), $rules + $extraRules, [], $this->labels())->validate();

        return $given;
    }

    /**
     * The fields an entry profile may write.
     *
     * @return list<string>
     */
    public static function profileFields(string $profile): array
    {
        return match ($profile) {
            self::PROFILE_FORM => self::FORM_FIELDS,
            self::PROFILE_FORM_EDIT => array_values(array_diff(self::FORM_FIELDS, ['remarks'])),   // DEC-168
            self::PROFILE_VIRTUAL => self::VIRTUAL_FIELDS,
            self::PROFILE_REFERENCE => self::REFERENCE_FIELDS,
            self::PROFILE_WHATSAPP, self::PROFILE_WHATSAPP_EDIT => self::WHATSAPP_FIELDS,
            default => throw new \InvalidArgumentException("Unknown enquiry entry profile [{$profile}]."),
        };
    }

    /**
     * The required fields (and stricter rules) of an entry profile — unchanged from each entry point's former rules.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, list<string>>
     */
    private function profileRules(string $profile, array $input): array
    {
        $required = fn (string ...$names): array => array_fill_keys($names, ['required']);

        if ($profile === self::PROFILE_VIRTUAL) {
            return ['call_nature' => ['required', 'string'], 'mobile' => ['required']];
        }
        if ($profile === self::PROFILE_REFERENCE) {
            return $required('referee_name', 'name', 'segment_code', 'model_code')
                + ['referee_phone' => ['required', 'numeric', 'digits:10'], 'mobile' => ['required', 'numeric', 'digits:10']];
        }
        if ($profile === self::PROFILE_WHATSAPP || $profile === self::PROFILE_WHATSAPP_EDIT) {
            $req = $profile === self::PROFILE_WHATSAPP ? ['required'] : ['sometimes', 'required'];
            $rules = [
                'mobile' => [...$req, 'digits:10'], 'lead_datetime' => $req, 'wapp_campaign_name' => $req,
                'wapp_campaign_date' => $req, 'alternate_mobile' => ['nullable', 'digits:10'], 'zipcode' => ['nullable', 'max:10'],
                'segment_code' => ['nullable', 'max:25'], 'model_code' => ['nullable', 'max:25'], 'variant_code' => ['nullable', 'max:40'],
                'color_code' => ['nullable', 'max:40'], 'dealer_branch' => ['nullable', 'max:25'], 'dealer_location' => ['nullable', 'max:25'],
                'remarks' => ['nullable', 'max:1000'],
            ];

            return $profile === self::PROFILE_WHATSAPP ? $rules : array_intersect_key($rules, $input);
        }

        // the full form (create / edit)
        $isReference = strtoupper((string) ($input['source_code'] ?? '')) === 'REFERENCE';
        $rules = $required('enquiry_type', 'name', 'mobile', 'gender', 'zipcode', 'tehsil', 'district', 'city', 'territory',
            'segment_code', 'model_code', 'variant_code', 'purchase_type_crm');
        if (array_key_exists('source_code', $input)) {   // a disabled source (e.g. walk-in) is not sent
            $rules['source_code'] = ['required'];
        }
        if ($isReference) {
            $rules += $required('referred_by', 'referee_phone', 'referee_name');
        }
        if ($profile === self::PROFILE_FORM_EDIT) {
            $rules['x8_sc_code'] = ['required'];
        }

        return $rules;
    }

    /** A date-and-time field stored as `Y-m-d H:i:s` (any parseable date, or an Excel serial number). */
    private static function dateTime(string $name, string $label): Field
    {
        return Field::make($name)->label($label)->format('Date and time (stored YYYY-MM-DD HH:MM:SS)')
            ->transform(function (string $value): string {
                try {
                    if (is_numeric($value) && (float) $value > 1000 && (float) $value < 100000) {
                        return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value))->format('Y-m-d H:i:s');
                    }

                    return Carbon::parse($value)->format('Y-m-d H:i:s');
                } catch (Throwable) {
                    return $value;
                }
            })
            ->rules('date');
    }

    /** The DMS enquiry number with its `EN-` prefix; a bare `EN-` is blank. */
    private static function dmsNumber(string $value): string
    {
        if ($value === 'EN-') {
            return '';
        }

        return str_starts_with($value, 'EN-') ? $value : 'EN-'.preg_replace('/^E?N?-?/', '', $value);
    }

    /**
     * The enquiry import's refresh of one origin (the Hyperlocal sheet replaces all HYPERLOCAL enquiries): every row of
     * that origin is removed for good before the sheet is read. Returns the number removed.
     */
    public function purgeOrigin(string $origin): int
    {
        return Enquiry::withoutGlobalScopes()->toBase()->where('origin', $origin)->delete();
    }

    /** @param  Enquiry  $model */
    protected function beforeUpdate(Model $model, array &$data): void
    {
        unset($data['created_by']);
    }

    /**
     * DEC-216 / D-21: a transform that turns a keyword value given by its code or its name (any case, extra spaces) into
     * the code — or, with `$asName`, into the list's own name — so a field holds one spelling. A value the list does not
     * know is kept as typed (never lost); blank stays blank.
     *
     *   Field::text('fin_mode', 50)->transform(self::keywordCode('FIN_MODE'));   // 'In-house' → 'IN_HOUSE'
     */
    public static function keywordCode(string $keyword, bool $asName = false): \Closure
    {
        return static function (mixed $value) use ($keyword, $asName): mixed {
            if (! is_string($value) || trim($value) === '') {
                return $value;
            }
            $norm = fn (string $v): string => (string) preg_replace('/[^a-z0-9]+/', '', strtolower($v));
            $wanted = $norm($value);
            foreach (KeywordValueService::getEnum($keyword, false) as $code => $name) {
                if ($norm((string) $code) === $wanted || $norm((string) $name) === $wanted) {
                    return $asName ? (string) $name : (string) $code;
                }
            }

            return trim($value);
        };
    }
}
