# Enquiry audience — saved enquiry filters for WhatsApp campaigns

**Who this is for:** the WhatsApp campaign / marketing team. Your module reads an audience in code, through
`App\Services\Sales\Enquiry\EnquiryAudienceService`. There is no HTTP API.

| Piece | Where |
|---|---|
| Screen | Sales → Enquiries → **Enquiry Filter** (`/admin/sales/enquiry-filter`): saved-filter radios (6 columns), the filter card (15 Select2 multi-selects + a flatpickr date range, 6 columns, live count, cascading, empty filters disabled), a plain paginated AG Grid list (25 / 50 / 100 a page; no actions or export, owner 10-10) |
| Saved filters | table `xlr8_crm_enquiry_filters` (model `App\Models\CRM\EnquiryFilter`) |
| Writes | `App\Services\Sales\Enquiry\EnquiryFilterService` (entity service) |
| Reads, the contract | `App\Services\Sales\Enquiry\EnquiryAudienceService` |

> **WhatsApp team:** the same audiences are available from `WhatsappEnquiryService` (`savedFiltersJson()`,
> `contactsJsonForSavedFilter()` = name + mobile, `audienceForSavedFilter()`) — see `whatsapp-enquiry-service.md`.

## Permissions (owner 09-10)
| Permission | Who | May |
|---|---|---|
| `sls.wcmp.mg` | campaign managers | open the page, filter, **save / update / delete** saved filters, read audiences |
| `sls.wcmp.broadcast` | people who blast messages | open the page, filter, apply saved filters, **read audiences** (no changes) |

- Both are minted by `add_whatsapp_campaign_permissions_dec123` and granted to superadmin only. Grant them to a
  designation (role) in `php artisan tinker` (main README, section 4); this edition has no permission screen.
- Constants: `EnquiryAudienceService::MANAGE`, `::BROADCAST`. Checks: `canSee(?User)` (either permission) and
  `canManage(?User)`.
- Owner 09-10: the page is the lite edition's one enquiry list, so `sls.enqr.vw` also opens it
  (`canOpenPage()`); the list is a plain paginated listing (owner 10-10). Saving still needs `sls.wcmp.mg`; reading an audience in code still
  needs `.mg` or `.broadcast`.

## Filters
Saved as a JSON object. Every key is optional; an empty filter matches every active enquiry.

| Key | Label | Value | Enquiry column / rule |
|---|---|---|---|
| `segment`, `model`, `variant` | Segment / Model / Variant | list | the code, else the legacy text name (`COALESCE(NULLIF(model_code, ''), model)`): imported enquiries carry names only |
| `territory`, `district`, `tehsil` | Territory / District / Tehsil | list | same-name columns |
| `state` | State | list of state names | the enquiry's `zipcode` is a pincode of that state (pincode master `bmpl_pincodes`) |
| `origin` | Enquiry Origin | list | `origin` |
| `enquiry_type` | Enquiry Type | list of `ENQ_TYPE` codes | `enquiry_type` |
| `source` | Enquiry Source | list of `ENQ_SOURCE` codes | `source_code` |
| `purchase_type` | Purchase Type | list of `PURCHASE_TYPE` codes | `purchase_type` |
| `fin_mode` | Finance Mode | list of `FIN_MODE` codes | `fin_mode` |
| `financier` | Financier Name | list of financier ids | `financier` |
| `lpid` | LPID | list | `cre_likely_purchase_days` (owner 09-10; labels from the `LIKELY_PURCHASE_DAY` keyword) |
| `stage` | Enquiry Stage | list | `stage` |
| `enquiry_date` | Enquiry Date Range | `{"from": "YYYY-MM-DD", "to": "YYYY-MM-DD"}` (either end optional); the page's range picker may also send `"YYYY-MM-DD to YYYY-MM-DD"` | `enquiry_date` |

How the filters combine:
- values inside one key are OR-ed;
- the keys themselves are AND-ed;
- only `is_active = 1` enquiries count.

Example of a saved filter:
```json
{"segment": ["PV"], "state": ["RAJASTHAN"], "source": ["HYPERLOCAL", "NEWSPAPER"], "enquiry_date": {"from": "2026-04-01"}}
```

## Output row
Every method that returns enquiries returns rows of this shape, newest enquiry first:
```json
{
  "enquiry_id": 60922, "enquiry_no": "XENQ-60922",
  "segment": "Passenger", "model": "Thar", "variant": "Thar LX 4WD AT", "territory": "Jaipur East",
  "state": "RAJASTHAN", "district": "JAIPUR", "tehsil": "SANGANER",
  "enquiry_origin": "QUICK", "enquiry_type": "Walk In", "enquiry_source": "Newspaper", "enquiry_stage": "Enquiry",
  "enquiry_date": "2026-10-01",
  "assigned_fsc": "Ravi Kumar", "assigned_cre": "Neha Sharma", "assigned_crm": "",
  "customer_name": "Amit Jain", "customer_email": "amit@example.com", "customer_mobile": "98XXXXXXXX"
}
```

Where each value comes from:
- **Names:** segment / model / variant come from the vehicle masters; type / source use their keyword labels.
- **`assigned_fsc`:** the Xceler8 sales consultant (`x8_sc_code`, else `x8_sc_mile_id`), else the OEM `sc_name`.
- **`assigned_cre`:** the assigned CRE (`assigned_cre_code`), else the user who made the latest CRE follow-up
  (`xlr8_cre_enquiry_fup`); `""` if neither.
- **`assigned_crm`:** the assigned CRM (`assigned_crm_code`); `""` if none.
- **Missing values** are `""`, never `null`. The one exception is `enquiry_date`, which is `null` when unknown.

## Methods
```php
use App\Services\Sales\Enquiry\EnquiryAudienceService;

$audience = app(EnquiryAudienceService::class);
```

| Method | Returns | Notes |
|---|---|---|
| `forSaved(int\|string $idOrName, ?User $as = null)` | `['filter' => ['id', 'name', 'filters'], 'count' => int, 'rows' => list<row>]` | **All** matching enquiries, ignoring anyone's data scope. Throws `ModelNotFoundException` (no active filter with that id / name) and `AuthorizationException` (`$as` holds neither permission). |
| `jsonForSaved(int\|string $idOrName, ?User $as = null)` | JSON text of `forSaved()` | UTF-8, unescaped slashes. |
| `eachForSaved(int\|string\|EnquiryFilter $filter, callable $callback, int $chunk = 500, ?User $as = null)` | — | Calls `$callback(list<row>)` once per chunk. Use it for large audiences: memory stays flat. |
| `saved()` | `list<['id', 'name', 'filters', 'created_by', 'created_by_id', 'created_at']>` | The active saved filters, newest first. |
| `savedFilter(int\|string $idOrName)` | `EnquiryFilter` | A name is matched exactly as saved; names are kept as typed. |
| `filters()` | `[key => ['label', 'kind' => list\|date_range]]` | The filter definitions (all list filters are multi-selects). |
| `facets(array $filters)` | `['count' => int, 'options' => [key => list<['value', 'label', 'count']>]]` | The page's cascade: for each list filter, the values still possible under the **other** filters, with counts; a chosen value stays listed; `count` = enquiries under all filters. One grouped scan for the unselected filters + one per selected filter (≈0.3–0.5 s on 60k enquiries). Caller's data scope. |
| `options()` | `[key => [value => label]]` | Choices for each list filter, cached for 10 minutes. |
| `normalise(array $input)` | clean filter array | Drops unknown keys, blanks and invalid dates. |
| `query(array $filters)` / `rows(array $filters, ?int $limit, int $offset)` / `count(array $filters)` | builder / rows / int | Ad-hoc filters; these run inside the caller's data scope (the page uses them). |
| `canSee(?User)` / `canManage(?User)` | bool | The permission checks above. |

Data scope:
- **`forSaved` / `jsonForSaved` / `eachForSaved`** ignore it, because the saved filter alone defines the audience.
  - Pass `as: $user` when a person triggers the blast: the user must hold `sls.wcmp.broadcast` (or `.mg`).
  - Pass nothing from trusted code (a queued job, the console).
- **`query()` / `rows()` / `count()`** follow the signed-in user's data scope.

## Use cases

**1. Blast to a saved audience from a queued job (no user check)**
```php
$audience->eachForSaved('Diwali PV Jaipur', function (array $rows) use ($campaign): void {
    foreach ($rows as $row) {
        if ($row['customer_mobile'] !== '') {
            $campaign->queueMessage($row['customer_mobile'], ['name' => $row['customer_name'], 'model' => $row['model']]);
        }
    }
});
```

**2. A person presses "Send" on your screen: check their permission, then read**
```php
try {
    $result = $audience->forSaved($request->integer('filter_id'), as: backpack_user());
} catch (\Illuminate\Auth\Access\AuthorizationException) {
    abort(403);
} catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
    abort(404, 'That audience no longer exists.');
}
$count = $result['count'];   // show "Send to 1,240 customers?"
```

**3. Hand the JSON to another component**
```php
$json = $audience->jsonForSaved(12);   // {"filter":{"id":12,"name":"…","filters":{…}},"count":…,"rows":[…]}
```

**4. Offer the saved filters in your campaign form**
```php
$choices = collect($audience->saved())->pluck('name', 'id');   // [12 => 'Diwali PV Jaipur', …]
```

**5. Show only the people allowed to blast**
```php
if (! $audience->canSee(backpack_user())) {
    abort(403);
}
```

**6. Count before sending (ad hoc, in the user's scope)**
```php
$filters = $audience->normalise(['state' => ['RAJASTHAN'], 'stage' => ['Enquiry']]);
$n = $audience->count($filters);
```

**7. Save or change a saved filter from code (managers' work; normally done on the screen)**
```php
use App\Services\Sales\Enquiry\EnquiryFilterService;

$filter = app(EnquiryFilterService::class)->create([
    'name' => 'Diwali PV Jaipur',
    'filters' => $audience->normalise(['segment' => ['PV'], 'district' => ['JAIPUR']]),
    'is_active' => true,
]);
app(EnquiryFilterService::class)->update($filter, ['filters' => $audience->normalise(['segment' => ['PV', 'CV']])]);
```
- Names are unique.
- A duplicate name throws `ValidationException`.

## Notes and limits
- **Consent / opt-outs:** rows are enquiries, not consents. Before sending WhatsApp messages, check
  `xlr8_comm_consent` / `xlr8_comm_suppression` through the comms services. The audience itself does **not** drop
  customers who opted out (owner decision, 10-10-2026): the sending module must skip customers who replied STOP.
- **Duplicates:** one customer can have several enquiries, so the same mobile can appear in several rows. De-duplicate
  by `customer_mobile` before sending.
- **State:** derived from the enquiry's pincode. An enquiry with a missing or unknown pincode has no state and never
  matches a State filter.
- **Caches:** state lookup 1 day; filter options and financier names 10 minutes.
- **Tests:** `tests/Feature/Sales/EnquiryAudienceTest.php`.
