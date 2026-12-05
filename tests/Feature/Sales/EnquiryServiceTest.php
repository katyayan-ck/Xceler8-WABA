<?php

namespace Tests\Feature\Sales;

use App\Models\CRM\Enquiry;
use App\Models\User;
use App\Services\Sales\Enquiry\EnquiryFollowupService;
use App\Services\Sales\Enquiry\EnquiryService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * The enquiry write path (DEC-180): every save is formatted by `EnquiryService` (Title Case names, lower-case e-mail,
 * upper-case codes, the DMS `EN-` prefix, dates as date-times); a stored legacy value never blocks an edit; an entry
 * profile keeps only its own fields and its required ones; a CRE follow-up keeps the enquiry's CRE count.
 */
class EnquiryServiceTest extends TestCase
{
    use DatabaseTransactions;

    private EnquiryService $enquiries;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::whereHas('roles', fn ($q) => $q->where('name', 'superadmin'))->firstOrFail(), 'backpack');
        $this->enquiries = app(EnquiryService::class);
    }

    private function mobile(): string
    {
        return '9'.random_int(100000000, 999999999);
    }

    public function test_every_save_is_formatted_the_same_way(): void
    {
        $enquiry = $this->enquiries->create([
            'mobile' => ' '.$this->mobile().' ', 'name' => '  asha   devi ', 'email' => ' Asha@Example.COM ',
            'source_code' => 'walkin', 'segment_code' => 'pv', 'vehicle_no' => 'rj07 ab 1234', 'dms_enq_no' => 'en-123',
            'wapp_campaign_date' => '2026-10-08',
        ]);

        $this->assertSame('Asha Devi', $enquiry->name);
        $this->assertSame('asha@example.com', $enquiry->email);
        $this->assertSame(['WALKIN', 'PV', 'RJ07 AB 1234', 'EN-123'], [$enquiry->source_code, $enquiry->segment_code, $enquiry->vehicle_no, $enquiry->dms_enq_no]);
        $this->assertSame('2026-10-08 00:00:00', (string) $enquiry->getRawOriginal('wapp_campaign_date'));

        $this->enquiries->update($enquiry, ['dms_enq_no' => '456']);
        $this->assertSame('EN-456', $enquiry->fresh()->dms_enq_no, 'the prefix is added on edit too');
    }

    /** DEC-216 / D-21: purchase type and finance mode are saved as keyword codes, the stage as its one ENQ_STAGE name. */
    public function test_keyword_fields_are_saved_in_one_spelling(): void
    {
        $enquiry = $this->enquiries->create(['mobile' => $this->mobile(), 'name' => 'Code Check', 'purchase_type' => 'first time buy',
            'purchase_type_crm' => 'Exchange Buy', 'fin_mode' => 'In-house', 'stage' => 'LOST']);
        $saved = Enquiry::withoutDataScope()->findOrFail($enquiry->id);

        $this->assertSame(['FIRST_TIME_BUY', 'EXCHANGE_BUY', 'IN_HOUSE', 'Lost'],
            [$saved->purchase_type, $saved->purchase_type_crm, $saved->fin_mode, $saved->stage]);

        $this->enquiries->update($saved, ['fin_mode' => 'Something Else']);
        $this->assertSame('Something Else', $saved->fresh()->fin_mode, 'a value the list does not know is kept');
    }

    public function test_a_stored_legacy_value_never_blocks_an_edit(): void
    {
        $enquiry = $this->enquiries->create(['mobile' => $this->mobile(), 'name' => 'Legacy Row']);
        $enquiry->forceFill(['email' => 'not-an-email'])->saveQuietly();   // arrange: a value saved before the rules

        $fields = $this->enquiries->validateFor(EnquiryService::PROFILE_WHATSAPP_EDIT, ['email' => 'not-an-email', 'city' => 'Bikaner'], $enquiry->fresh());
        $this->enquiries->update($enquiry->fresh(), $fields);

        $this->assertSame('Bikaner', $enquiry->fresh()->city);
        $this->expectException(ValidationException::class);
        $this->enquiries->validateFor(EnquiryService::PROFILE_WHATSAPP_EDIT, ['email' => 'still-not-an-email'], $enquiry->fresh());
    }

    public function test_a_profile_keeps_only_its_fields_and_requires_its_own(): void
    {
        $fields = $this->enquiries->validateFor(EnquiryService::PROFILE_VIRTUAL, [
            'call_nature' => 'Service', 'mobile' => $this->mobile(), 'x8_booking_no' => 'B-1', 'origin' => 'HACK',
        ]);
        $this->assertSame(['call_nature', 'mobile'], array_keys($fields), 'fields outside the profile are never saved');

        try {
            $this->enquiries->validateFor(EnquiryService::PROFILE_REFERENCE, ['name' => 'Ravi', 'mobile' => '12345']);
            $this->fail('the reference form needs its referee and a 10-digit mobile');
        } catch (ValidationException $e) {
            $this->assertEqualsCanonicalizing(['referee_name', 'referee_phone', 'mobile', 'segment_code', 'model_code'], array_keys($e->errors()));
        }
    }

    public function test_a_cre_follow_up_keeps_the_enquirys_cre_count(): void
    {
        $enquiry = $this->enquiries->create(['mobile' => $this->mobile(), 'name' => 'Cre Count']);
        $followups = app(EnquiryFollowupService::class);

        $followups->recordCre($enquiry, ['cre_enq_stage' => 'HOT', 'cre_fup_remarks' => 'first']);
        $followups->recordCre($enquiry->fresh(), ['cre_fup_remarks' => 'second']);

        $this->assertSame(2, (int) Enquiry::query()->withoutGlobalScopes()->find($enquiry->id)->cre_fup_count);
    }
}
