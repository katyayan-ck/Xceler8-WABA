<?php

namespace App\Services\Sales\Enquiry;

use App\Models\CRM\Enquiry;
use App\Services\Platform\Notify\BusinessNotifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The enquiry form's writes (DEC-169 slice B2, to-do 2.5): create, edit, reference enquiry, exchange details and the CRE
 * follow-up that an edit may carry. DEC-180: the rules live in `EnquiryService` (fields + entry profiles) and
 * `EnquiryFollowupService` (the CRE follow-up); this service picks the profile, adds the form's own values (origin,
 * assignment date, mismatch counters) and saves in one transaction. The controller keeps the permission checks and the
 * redirects.
 */
class EnquiryWriteService
{
    /** Inject `EnquiryService` and `EnquiryFollowupService`. */
    public function __construct(
        protected EnquiryService $enquiries,
        protected EnquiryFollowupService $followups,
    ) {}

    /**
     * A new enquiry from the full form (or its virtual-call fast path): vehicle codes only (DEC-171), origin REFERENCE
     * (source Reference) or Xceler8, then the first CRE follow-up when the form carries one.
     *
     * @param  array<string, mixed>  $input  the whole request
     *
     * @throws ValidationException
     */
    public function create(array $input): Enquiry
    {
        $profile = $this->formProfile($input, false);
        $fields = $this->enquiries->validateFor($profile, $input, null, $this->followups->creFormRules(false));

        // Reference leads get REFERENCE immediately, otherwise standard new CRM enquiries get Xceler8
        $isRef = strtoupper((string) ($fields['source_code'] ?? '')) === 'REFERENCE';
        $fields['origin'] = $isRef ? 'REFERENCE' : 'Xceler8';
        $fields['current_origin'] = $fields['origin'];
        $fields['x8_enq_assign_date'] = now();

        return DB::transaction(function () use ($fields, $input): Enquiry {
            $enquiry = $this->enquiries->create($fields);
            if ($this->followups->hasCre($input)) {
                $this->followups->recordCre($enquiry, $input);
            }
            app(BusinessNotifier::class)->enquiryCreated($enquiry, (string) $fields['origin']);   // DEC-214 S1

            return $enquiry;
        });
    }

    /**
     * Save an edited enquiry. The origin, current origin and the first remark never change (DEC-168); a new SC resets
     * the assignment date; the comparison table's "mismatch" boxes add one to their counters; a CRE follow-up is
     * recorded when given.
     *
     * @param  array<string, mixed>  $input  the whole request (CRE follow-up fields and the mismatch boxes)
     *
     * @throws ValidationException
     */
    public function update(Enquiry $enquiry, array $input): Enquiry
    {
        $profile = $this->formProfile($input, true);
        $fields = $this->enquiries->validateFor($profile, $input, $enquiry, $this->followups->creFormRules(true));
        unset($fields['remarks']);   // DEC-168: the remark is entered on create only (the virtual fast path too)

        if (isset($fields['x8_sc_code']) && $enquiry->x8_sc_code !== $fields['x8_sc_code']) {
            $fields['x8_enq_assign_date'] = now();
        }

        // Mismatch tracking — only when the comparison table was rendered and submitted; a ticked box = "unmatched"
        if (array_key_exists('comparison_rendered', $input)) {
            foreach (['mismatch_enq_stage' => 'enq_stage_mismatch', 'mismatch_next_fup' => 'next_fup_mismatch', 'mismatch_fup_remarks' => 'latest_fup_remarks_mismatch'] as $box => $counter) {
                if (array_key_exists($box, $input)) {
                    $fields[$counter] = (int) $enquiry->{$counter} + 1;
                }
            }
            if (! empty($enquiry->test_drive_no) && array_key_exists('mismatch_test_drive', $input)) {
                $fields['test_drive_mismatch'] = (int) $enquiry->test_drive_mismatch + 1;
            }
        }

        $before = ['consultant' => $enquiry->x8_sc_code, 'CRE' => $enquiry->assigned_cre_code, 'CRM' => $enquiry->assigned_crm_code, 'stage' => $enquiry->stage];

        return DB::transaction(function () use ($enquiry, $fields, $input, $before): Enquiry {
            $this->enquiries->update($enquiry, $fields);
            if ($this->followups->hasCre($input)) {
                $this->followups->recordCre($enquiry, $input);
            }
            // DEC-214 S2 / S5: a new consultant / CRE / CRM, or the enquiry marked lost
            $notifier = app(BusinessNotifier::class);
            foreach (['consultant' => 'x8_sc_code', 'CRE' => 'assigned_cre_code', 'CRM' => 'assigned_crm_code'] as $role => $column) {
                if ((string) $enquiry->{$column} !== '' && (string) $enquiry->{$column} !== (string) $before[$role]) {
                    $notifier->enquiryAssigned($enquiry, $role, (string) $enquiry->{$column}, (string) $before[$role]);
                }
            }
            if (strcasecmp((string) $enquiry->stage, 'Lost') === 0 && strcasecmp((string) $before['stage'], 'Lost') !== 0) {
                $notifier->enquiryLost($enquiry);
            }

            return $enquiry;
        });
    }

    /**
     * A reference enquiry (telephone, source Reference, origin REFERENCE) from the short reference form.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function createReference(array $input): Enquiry
    {
        $fields = $this->enquiries->validateFor(EnquiryService::PROFILE_REFERENCE, $input);

        $enquiry = $this->enquiries->create($fields + [
            'enquiry_type' => 'TELEPHONE',
            'source_code' => 'REFERENCE',
            'origin' => 'REFERENCE',
            'current_origin' => 'REFERENCE',
        ]);
        app(BusinessNotifier::class)->enquiryCreated($enquiry, 'reference');   // DEC-214 S1

        return $enquiry;
    }

    /**
     * The exchange details of an enquiry and, with a remark, the next numbered exchange follow-up (remark type 2) under the
     * enquiry's number (DMS / OEM number, else its `XENQ-` reference).
     *
     * @param  array<string, mixed>  $details  brand_make, brand_model, consid_brand2, consid_model2, vehicle_no, make_year, odo_reading, expected_price, offered_price, exchange_bonus
     *
     * @throws ValidationException
     */
    public function saveExchange(Enquiry $enquiry, array $details, ?string $remarks): Enquiry
    {
        return DB::transaction(function () use ($enquiry, $details, $remarks): Enquiry {
            $this->enquiries->update($enquiry, $details);
            app(BusinessNotifier::class)->enquiryInterest($enquiry, 'exchange');   // DEC-214 S6
            if (filled($remarks)) {
                $this->followups->addRemark($this->followups->financeKey($enquiry), EnquiryFollowupService::REMARK_EXCHANGE, (string) $remarks, backpack_user()?->id);
            }

            return $enquiry;
        });
    }

    /**
     * Which form was submitted: the virtual-call fast path when only a call nature is sent (no vehicle), else the full
     * form (create or edit).
     *
     * @param  array<string, mixed>  $input
     */
    private function formProfile(array $input, bool $isEdit): string
    {
        $fullForm = array_key_exists('segment_code', $input) || ! array_key_exists('call_nature', $input);
        if (! $fullForm) {
            return EnquiryService::PROFILE_VIRTUAL;
        }

        return $isEdit ? EnquiryService::PROFILE_FORM_EDIT : EnquiryService::PROFILE_FORM;
    }
}
