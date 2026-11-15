# WhatsappEnquiryService — WhatsApp campaign enquiries

`App\Services\Sales\Enquiry\WhatsappEnquiryService` is the **only** way to create or change an enquiry on the lite
edition. There are no enquiry add / edit / view screens (owner 10-10). The WhatsApp campaign module calls these
functions.

Every function works on **WhatsApp campaign enquiries only**:
- `current_origin` = `WHATSAPP`, the rows of the *Sales → Enquiry → WhatsApp Campaign Enquiries* listing;
- `create()` always makes one;
- `update()`, `assign()`, `addFollowUp()` and `updateStatus()` refuse any other enquiry with a `ValidationException`
  (`enquiry` => "XENQ-12 is not a WhatsApp campaign enquiry…").

| | |
|---|---|
| Service | `app/Services/Sales/Enquiry/WhatsappEnquiryService.php` |
| Listing | `/admin/sales/enquiry/whatsapp-campaign`: the main app's list screen; your pushed enquiries on top of the demo rows ([demo-enquiry-screens.md](demo-enquiry-screens.md)) |
| Models | `App\Models\CRM\Enquiry`, `EnquiryFollowup` (FSC / CRM follow-ups), `CreFollowup` (CRE follow-ups) |
| Tests | `tests/Feature/Sales/WhatsappEnquiryServiceTest.php` |
| Reading audiences for a campaign | `enquiry-audience.md` (`EnquiryAudienceService`) |

```php
use App\Services\Sales\Enquiry\WhatsappEnquiryService;

$enquiries = app(WhatsappEnquiryService::class);
```

## Quick start: name + mobile of a saved filter, as JSON
The **Enquiry Filter** page (Sales → Enquiry → Enquiry Filter) is where campaign managers (`sls.wcmp.mg`) save filters
by name. They are your campaign audiences. In code:

| You want | Call | You get |
|---|---|---|
| the list of saved filters | `$wa->savedFiltersJson()` (array: `savedFilters()`) | `[{"id":12,"name":"Diwali PV Jaipur","filters":{…},"created_by":"…","created_at":"…"}, …]` |
| **name + mobile** of every customer in a saved filter | `$wa->contactsJsonForSavedFilter(12)` or `('Diwali PV Jaipur')` (array: `contactsForSavedFilter()`) | `{"filter":{"id":12,"name":"Diwali PV Jaipur"},"count":2,"contacts":[{"name":"Amit Jain","mobile":"9876543210"},{"name":"Neha","mobile":"9812345678"}]}` |
| every field of every matching enquiry | `$wa->audienceForSavedFilter(12)` | `{"filter":{…},"count":3,"rows":[{"enquiry_id":…,"segment":…,…,"customer_mobile":…}]}` (row shape: `enquiry-audience.md`) |

```php
$wa = app(\App\Services\Sales\Enquiry\WhatsappEnquiryService::class);

$filters  = $wa->savedFiltersJson();                            // pick one by id or name
$contacts = $wa->contactsJsonForSavedFilter('Diwali PV Jaipur'); // JSON: name + mobile per customer
```

How these behave:
- **Contacts:** one entry per mobile number. The newest enquiry's name wins, digits only are kept, and enquiries
  without a mobile are left out.
- **Data scope:** every matching enquiry is included, whatever the caller's data scope; the saved filter alone defines
  the audience.
- **Permissions:**
  - when a person triggers the blast, pass `as: $user`; it must hold `sls.wcmp.broadcast` (blast) or `sls.wcmp.mg`,
    else `AuthorizationException`;
  - from a queued job, pass no user.
- **Errors:** an unknown id / name throws `Illuminate\Database\Eloquent\ModelNotFoundException`.
- **Big audiences:** for chunked reading use `EnquiryAudienceService::eachForSaved()` (`enquiry-audience.md`).
- **Opt-outs:** saved-filter contacts include customers who opted out (owner decision, 10-10-2026). Check consent /
  STOP (`xlr8_comm_suppression`) through the comms services before sending.

## Rules every function follows
- **Validation:** invalid input throws `Illuminate\Validation\ValidationException`; `$e->errors()` is `field => messages`.
- **Actor:** the optional `?User $actor` is who did it (`created_by` / `updated_by`). It defaults to the signed-in admin;
  from a job, pass the user who triggered it, or `null` for "system".
- **Permissions:** checking them is the caller's job; the service does not.
- **Timeline:** every write records an event on the enquiry's timeline (Chat):
  - create → `CREATED`;
  - edit / assign / follow-up → `UPDATED`;
  - status → `STATUS_CHANGED`.
- **Transactions:** create, update and follow-ups (enquiry + follow-up row) are atomic.

## Fields (`rules()`)
| Field | Create | Notes |
|---|---|---|
| `mobile` | **required** | customer contact number, 10 digits |
| `lead_datetime` | **required** | Lead Date & Time (`Y-m-d H:i`); also becomes `enquiry_date` |
| `wapp_campaign_name` | **required** | ≤ 150 |
| `wapp_campaign_date` | **required** | date |
| `name` | optional | customer name |
| `wapp_campaign_id` | optional | the WhatsApp campaign's id (letters, digits, `. _ : - /`, ≤ 50); required by `createCampaignEnquiry()` |
| `wapp_campaign_segment`, `wapp_campaign_model` | optional | the campaign's segment / model |
| `alternate_mobile`, `email`, `gender` | optional | |
| `zipcode`, `vpo`, `tehsil`, `district`, `city`, `territory` | optional | the address; State is derived from `zipcode` in audiences |
| `segment_code`, `model_code`, `variant_code`, `color_code` | optional | the names are filled from the vehicle masters |
| `enquiry_type` | optional | default `DIGITAL` |
| `sub_source`, `purchase_type`, `purchase_type_crm`, `fin_mode`, `financier`, `cre_likely_purchase_days` | optional | |
| `dealer_branch`, `dealer_location` | optional | the data-scope columns; set them so scoped users see the enquiry |
| `remarks` | optional | ≤ 1000 |

Forced on create:
- `origin`, `current_origin` and `source_code` = `WHATSAPP`;
- `is_active` = 1.

## Functions

### `createCampaignEnquiry(string $campaignId, string $mobile, string $name, array $optional = [], ?User $actor = null): Enquiry`
The short way to push an enquiry from a campaign reply. **Required:** the campaign id (letters, digits and `. _ : - /`, max 50; stored in `wapp_campaign_id`), the customer mobile (10 digits; `+91`, `91`, a leading `0`, spaces and dashes are removed) and the customer name (max 100). **Everything else is optional** in `$optional`: any field of the table above, or these short names: `segment`, `model`, `variant`, `color` / `colour` (the codes), `campaign_name`, `campaign_date`, `campaign_segment`, `campaign_model`, `pincode`. **Defaults:** Lead Date & Time and campaign date = now; campaign name = the campaign id. It then works exactly like `create()` (same validation, origin WHATSAPP, timeline entry) and the enquiry appears at the top of *WhatsApp Campaign Enquiries*. Missing or invalid values throw `ValidationException` with the keys `wapp_campaign_id`, `mobile`, `name` or the optional field.

```php
$e = $enquiries->createCampaignEnquiry('CMP-2026-118', '+91 98765 43210', 'Ravi Kumar');   // the minimum
$e = $enquiries->createCampaignEnquiry('CMP-2026-118', '9876543210', 'Ravi Kumar', [
    'segment' => 'PV', 'model' => 'MDL1', 'variant' => 'VAR1', 'color' => 'WH',
    'campaign_name' => 'Diwali PV', 'campaign_date' => '2026-11-01', 'pincode' => '334001', 'email' => 'ravi@example.com',
]);
$e->id;               // the new enquiry; XENQ-{id} is its reference
```

### `create(array $data, ?User $actor = null): Enquiry`
Creates a WhatsApp campaign enquiry from the fields above.

### `update(Enquiry $e, array $data, ?User $actor = null): Enquiry`
Validates and writes **only the fields given**, with the same rules; a required field cannot be blanked. Origin and
source never change. Assignment, follow-ups and status have their own functions.

### `assign(Enquiry $e, string $role, ?string $employeeCode, ?User $actor = null): Enquiry`
- **Roles:** `FSC` / `CRE` / `CRM` (constants `ROLE_FSC` / `ROLE_CRE` / `ROLE_CRM`; case-insensitive).
- **The code:** an **active** employee's code. `null` unassigns.

| Role | Columns |
|---|---|
| FSC | `x8_sc_code`, `x8_sc_mile_id` (the employee's), `x8_enq_assign_date` |
| CRE | `assigned_cre_code`, `assigned_cre_at` |
| CRM | `assigned_crm_code`, `assigned_crm_at` |

### `addFollowUp(Enquiry $e, string $role, array $data, ?User $actor = null): Model`
| Role | Data | Writes |
|---|---|---|
| FSC / CRM | `remarks` (required), `followup_type`, `followup_status`, `comments`, `call_duration`, `next_followup_date` | an `EnquiryFollowup` row in `xlr8_crm_enquiries_fup` (`fup_role`, `sc_code` = the FSC or the assigned CRM), plus the enquiry's `fup_count`, first / recent / next follow-up dates and first remarks |
| CRE | at least one of `cre_enq_stage` / `cre_customer_stage` / `cre_fup_remarks`; `cre_next_fup_date`, `cre_fup_call_duration` | a `CreFollowup` row in `xlr8_cre_enquiry_fup`, plus the enquiry's `cre_fup_count` |

- **Planned date:** the previous follow-up's next date, else now.
- **Deviation stage:** planned vs today (`PREPONED_FOLLOW_UPS`, `SAME_DAY`, `1_AND_2_DAYS`, `3_TO_10_DAYS`,
  `GREATER_THAN_10_DAYS`).

### `updateStatus(Enquiry $e, string $stage, array $data = [], ?User $actor = null): Enquiry`
**`$stage`:** an `ENQ_STAGE` code or label (Enquiry, Test Drive, Quotation, Booking, Delivered, Lost, Dropped,
Postponed), stored as the label. Any stage may move to any other.
- **Lost / Dropped:** need `lost_reason` (a `LOST_REASON` code). `lost_sub_reason`, `lost_detail_reason` and
  `lost_remarks` are optional.
- **Postponed:** needs `next_followup_date` (today or later).
- **Any other stage:** clears the lost fields.

### Reading
| Function | Returns |
|---|---|
| `find(mixed $reference): ?Enquiry` | by id, `XENQ-12`, the enquiry / quick enquiry number or the DMS number (any origin; the write functions then check WhatsApp) |
| `isWhatsapp(Enquiry $e): bool` | whether this service may change it |
| `whatsappQuery(): Builder` | the WhatsApp campaign enquiries (active), newest lead first, in the caller's data scope |
| `whatsappList(int $offset = 0, int $limit = 50): array{rows, total}` | one page of the listing: `enquiry_id`, `enquiry_no`, `lead_datetime`, `campaign_name` / `_date` / `_segment` / `_model`, `customer_name`, `customer_mobile`, `model`, `variant`, `pincode`, `vpo`, `tehsil`, `district`, `x8_sc_code`, `x8_sc_mile_id`, `x8_sc_branch`, `x8_sc_location`, `oem_enquiry_no` |
| `rules(bool $isCreate = true): array` | the field rules, to pre-validate your own input |
| `savedFilters(?User $as = null)` / `savedFiltersJson()` | the saved enquiry filters (campaign audiences) |
| `contactsForSavedFilter(int\|string $idOrName, ?User $as = null)` / `contactsJsonForSavedFilter()` | name + mobile per customer of a saved filter (see Quick start) |
| `audienceForSavedFilter(int\|string $idOrName, ?User $as = null)` | every field of every matching enquiry |

## Use cases

**1. A customer replies to a campaign: create the enquiry**
```php
try {
    $enquiry = $enquiries->create([
        'mobile' => '9876543210', 'lead_datetime' => '2026-10-10 11:30',
        'wapp_campaign_name' => 'Diwali PV', 'wapp_campaign_date' => '2026-10-08',
        'name' => 'Amit Jain', 'wapp_campaign_segment' => 'PV', 'wapp_campaign_model' => 'THAR',
        'dealer_branch' => 'BKN',
    ], actor: $campaignOwner);
} catch (\Illuminate\Validation\ValidationException $e) {
    report($e);   // $e->errors() → ['wapp_campaign_date' => ['The wapp campaign date field is required.'], …]
}
```

**2. Add what you learned later**
```php
$enquiries->update($enquiry, ['email' => 'amit@example.com', 'zipcode' => '302017', 'model_code' => 'THAR']);
```

**3. Assign the FSC, CRE and CRM**
```php
$enquiries->assign($enquiry, WhatsappEnquiryService::ROLE_FSC, 'EMP0042');
$enquiries->assign($enquiry, WhatsappEnquiryService::ROLE_CRE, 'EMP0107');
$enquiries->assign($enquiry, 'CRM', null);   // unassign
```

**4. Follow-ups**
```php
$enquiries->addFollowUp($enquiry, 'FSC', ['remarks' => 'Test drive on Saturday', 'next_followup_date' => '2026-10-12 11:00']);
$enquiries->addFollowUp($enquiry, 'CRM', ['remarks' => 'Escalated: price concern']);
$enquiries->addFollowUp($enquiry, 'CRE', ['cre_customer_stage' => 'WARM', 'cre_fup_remarks' => 'Verified need', 'cre_next_fup_date' => '2026-10-14 16:00']);
```

**5. Move the stage**
```php
$enquiries->updateStatus($enquiry, 'TEST_DRIVE');
$enquiries->updateStatus($enquiry, 'Postponed', ['next_followup_date' => '2026-11-01']);
$enquiries->updateStatus($enquiry, 'Lost', ['lost_reason' => 'LOST_TO_COMPETITION', 'lost_remarks' => 'Bought elsewhere']);
```

**6. Work from a reference the customer quotes**
```php
$e = $enquiries->find('XENQ-61763') ?? throw new RuntimeException('No such enquiry');
if (! $enquiries->isWhatsapp($e)) {
    // not a campaign enquiry: this service will refuse to change it
}
```

**7. Your own list of campaign enquiries**
```php
$page = $enquiries->whatsappList(offset: 0, limit: 100);   // ['rows' => [...], 'total' => 240]
```

**8. Which WhatsApp number to send from**

Each vehicle segment stores the WhatsApp Business phone number ID of its Sales, Service and Insurance CRM teams
(`xlr8_vehicle_segment.sales_waba_id` / `service_waba_id` / `insurance_waba_id`, letters and digits, max 15). They are
set on Vehicles → Segments: the row's Edit icon (needs `veh.seg.ed`) changes only these three IDs. Ask for one by segment code and team:
```php
waba_id('PV', 'SLS');                  // '109876543210123', the Sales number of segment PV
waba_id($enquiry->segment_code, 'ins'); // team is SLS, SRV or INS, any case
waba_id('PV', 'SRV');                  // null: no number set (or unknown segment): do not send
waba_id('PV', 'HR');                   // throws InvalidArgumentException: unknown team
// same as app(\App\Services\Vehicle\SegmentService::class)->wabaId('PV', 'SLS')
```

## Data notes
- **`enquiry_date`** is a date cast: it holds the date of `lead_datetime`, which keeps the time.
- **Assignment history:** only the current assignee and date are on the enquiry; the timeline records each change.
- **`wapp_campaign_segment` / `wapp_campaign_model`:** nullable columns added for the WhatsApp campaign
  segment and model.
