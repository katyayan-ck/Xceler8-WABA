<?php

namespace App\Services\Sales\Enquiry;

use App\Models\CRM\Enquiry;
use App\Models\Module\Booking\Booking;
use App\Models\Module\Finance\BookingFinance;
use App\Services\EnquiryReferenceService;
use App\Services\OrgService;
use App\Services\Platform\Notify\BusinessNotifier;
use App\Services\Sales\Booking\Records\FinanceRecordService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Enquiry → Finance edit (BUG-257, DEC-150): the server-side rules of the finance form and its save, moved out of
 * `EnquiryCrudController::financeEnquiryUpdate()`.
 *
 * The rules are the ones the form's script (`finance-edit.blade.php`, `applyLogic()` / `showFinanceFields()`) applies
 * in the browser, so a direct or scripted request can no longer save what the screen would refuse:
 * - finance mode and case status are always required;
 * - Cash / Customer Self: no loan status and no financier (the case is closed as lost);
 * - every other mode: loan status and financier required;
 * - In-house: the case cannot be "lost"; "In House Finance Done" (case 2) needs loan status Complete, the instrument
 *   type, the reference (Financier Payment / Delivery Order), a proof (unless one is stored), the loan amount and the
 *   file charge.
 * The save itself is unchanged: Cash / Customer Self / Yet to decide / Purchase plan cancelled store no loan fields
 * (for Customer Self this is an open owner question — BUG-257 note in `docs/final-status-13-10-2026.md` (removed 21-10, DEC-208 — in git history)).
 *
 * DEC-172 (owner 17-10): the form is the booking Finance page in enquiry mode — it posts the Finance Mode **name** and
 * `remark`; the finance row keeps the name, the enquiry's `fin_mode` the keyword code; a new row has no `bid` until a
 * booking takes it over (it used to get the enquiry id there).
 */
class EnquiryFinanceService
{
    /** Finance modes (upper-case keyword text) that close the finance case: no financier, no loan status. */
    public const CLOSING_MODES = ['CASH', 'CUSTOMER SELF'];

    /** Finance modes whose loan fields are not stored (today's save rule). */
    public const NOT_INTERESTED_MODES = ['CASH', 'CUSTOMER SELF', 'YET TO DECIDE', 'PURCHASE PLAN CANCELLED'];

    /** Case status "In House Finance Done". */
    public const CASE_DONE = 2;

    /** Inject `EnquiryReferenceService`, `EnquiryService` and `EnquiryFollowupService`. */
    public function __construct(
        protected EnquiryReferenceService $enquiryRef,
        protected EnquiryService $enquiries,
        protected EnquiryFollowupService $followups,
    ) {}

    /** Upper-case text of a FIN_MODE keyword code (the code itself when it is not a known keyword). */
    public function modeText(?string $code): string
    {
        $mode = collect(OrgService::keywordValueByCode('FIN_MODE'))->firstWhere('code', $code);

        return strtoupper(trim((string) ($mode['value'] ?? $code)));
    }

    /**
     * DEC-172: the FIN_MODE keyword code of a mode given as code or name (`IN_HOUSE` / `In-house` → `IN_HOUSE`); the
     * value itself when it is neither.
     */
    public function modeCode(?string $mode): ?string
    {
        $row = collect(OrgService::keywordValueByCode('FIN_MODE'))
            ->first(fn ($m) => strcasecmp((string) $m['code'], (string) $mode) === 0 || strcasecmp(trim((string) $m['value']), trim((string) $mode)) === 0);

        return $row['code'] ?? $mode;
    }

    /** DEC-172: the Finance Mode name a finance row stores (`IN_HOUSE` / `In-house` → `In-house`). */
    public function modeName(?string $mode): ?string
    {
        $row = collect(OrgService::keywordValueByCode('FIN_MODE'))->firstWhere('code', $this->modeCode($mode));

        return $row['value'] ?? $mode;
    }

    /** The key the enquiry's finance row and follow-ups are filed under: its DMS number, else `XENQ-{id}`. */
    public function keyFor(Enquiry $enquiry): string
    {
        return (string) ($enquiry->enquiry_no ?: $this->enquiryRef->toReference($enquiry->id));   // `oem_enquiry_no` is not a column (always null)
    }

    /** The enquiry's finance row (null before the first save), its mode shown as the name. */
    public function rowFor(Enquiry $enquiry): ?BookingFinance
    {
        $row = BookingFinance::where('enq_no', $this->keyFor($enquiry))->first();
        if ($row) {
            $row->fin_mode = $this->modeName($row->fin_mode);   // display only, never saved here
        }

        return $row;
    }

    /** DEC-172: the latest booking made from the enquiry that is not cancelled / refunded — it owns the finance page. */
    public function bookingFor(Enquiry $enquiry): ?Booking
    {
        $refs = array_values(array_filter([(string) $enquiry->id, $this->enquiryRef->toReference($enquiry->id), $enquiry->enquiry_no]));

        return Booking::query()->whereIn('enq_no', $refs)->whereNotIn('status', [3, 5])->latest('id')->first();
    }

    /** True for the In-house finance mode ("IN-HOUSE" / "IN HOUSE"). */
    public function isInHouse(string $modeText): bool
    {
        return in_array($modeText, ['IN-HOUSE', 'IN HOUSE'], true);
    }

    /**
     * Validates a finance form submission with the form's own rules.
     *
     * @param  array<string, mixed>  $input  the request input (files included under `instrument_proof`)
     * @param  bool  $hasStoredProof  a proof is already stored, so case 2 needs no new upload
     * @return array<string, mixed> the validated fields
     *
     * @throws ValidationException
     */
    public function validate(array $input, bool $hasStoredProof): array
    {
        $input = $this->normalise($input);
        $codes = array_column(OrgService::keywordValueByCode('FIN_MODE'), 'code');
        $modeText = $this->modeText(isset($input['fin_mode']) ? (string) $input['fin_mode'] : null);
        $closing = in_array($modeText, self::CLOSING_MODES, true);
        $inHouse = $this->isInHouse($modeText);
        $done = $inHouse && (int) ($input['case_status'] ?? 0) === self::CASE_DONE;
        $type = (string) ($input['instrument_type'] ?? '');

        $rules = [
            'fin_mode' => ['required', Rule::in($codes)],
            'case_status' => ['required', Rule::in($inHouse ? [1, 2] : [1, 2, 3])],
            'loan_status' => [$closing ? 'nullable' : 'required', Rule::in($done ? ['Complete'] : ['Pending', 'Complete'])],
            'financier' => [$closing ? 'nullable' : 'required'],
            'instrument_type' => [$done ? 'required' : 'nullable', Rule::in([1, 2, 3, 4, 5, 6, 7, 8])],   // DEC-172: the booking page's list
            'instrument_ref_no' => [$done && in_array($type, ['1', '2'], true) ? 'required' : 'nullable', 'string', 'max:100'],
            'instrument_proof' => [$done && ! $hasStoredProof ? 'required' : 'nullable', 'file', 'mimes:jpg,jpeg,png,pdf'],
            'loan_amount' => [$done ? 'required' : 'nullable', 'numeric', 'min:0'],
            'margin_money' => ['nullable', 'numeric', 'min:0'],
            'file_charge' => [$done ? 'required' : 'nullable', 'numeric', 'min:0'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ];

        return Validator::make($input, $rules, [], __('sales.fields'))->validate();
    }

    /**
     * Saves the finance details of one enquiry (enquiry mode / financier, the `xlr8_booking_finance` row, the proof and
     * a follow-up remark). Same writes as before BUG-257; call `validate()` first.
     *
     * @param  array<string, mixed>  $input  the request input
     * @return bool true when the mode is a "not interested" one (the caller returns to that list)
     */
    public function save(Enquiry $enquiry, string $enqNo, array $input, ?UploadedFile $proof, ?int $userId): bool
    {
        $input = $this->normalise($input);

        $this->enquiries->update($enquiry, [   // DEC-180
            'fin_mode' => $input['fin_mode'] ?? null,
            'financier' => $input['financier'] ?? null,
        ]);

        $finance = BookingFinance::firstOrNew(['enq_no' => $enqNo]);

        // DEC-172: no enquiry id in `bid` any more — a booking sets it when it takes the row over
        $finance->fin_mode = $this->modeName($input['fin_mode'] ?? null);
        $finance->financier = $input['financier'] ?? null;
        $finance->loan_status = $input['loan_status'] ?? null;
        $finance->case_status = $input['case_status'] ?? 1;
        $finance->verification_status = $input['verification_status'] ?? 1;
        $finance->case_lost_reason = $input['case_lost_reason'] ?? null;

        $modeText = $this->modeText(isset($input['fin_mode']) ? (string) $input['fin_mode'] : null);
        $notInterested = in_array($modeText, self::NOT_INTERESTED_MODES, true);

        $finance->instrument_type = $notInterested ? null : ($input['instrument_type'] ?? null);
        $finance->instrument_ref_no = $notInterested ? null : ($input['instrument_ref_no'] ?? null);
        $finance->loan_amount = $notInterested ? null : ($input['loan_amount'] ?? null);
        $finance->margin = $notInterested ? null : ($input['margin_money'] ?? null);
        $finance->file_charge = $notInterested ? null : ($input['file_charge'] ?? null);

        $finance->updated_by = $userId;
        $finance->status = ($this->isInHouse($modeText) && (int) $finance->case_status === self::CASE_DONE) ? 2 : 1;
        app(FinanceRecordService::class)->save($finance);

        if ($proof) {
            $finance->replaceDocument('instrument_proof', $proof, [], 'instrument_proof');   // Docs (DEC-069)
        }

        if (filled($input['remarks'] ?? null)) {
            $this->followups->addRemark($enqNo, EnquiryFollowupService::REMARK_FINANCE, (string) $input['remarks'], $userId);
        }
        if (! $notInterested) {
            app(BusinessNotifier::class)->enquiryInterest($enquiry, 'finance');   // DEC-214 S6
        }

        return $notInterested;
    }

    /**
     * DEC-172: the booking page's field names and values → this service's (mode as the keyword code, `remark` → `remarks`).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function normalise(array $input): array
    {
        if (isset($input['fin_mode'])) {
            $input['fin_mode'] = $this->modeCode((string) $input['fin_mode']);
        }
        if (! filled($input['remarks'] ?? null) && filled($input['remark'] ?? null)) {
            $input['remarks'] = $input['remark'];
        }

        return $input;
    }
}
