# WhatsApp integration — developer guide (changes of 16-11-2026)

For developers building the WhatsApp campaign module on Xceler8 WABA. It covers everything added on 16-11-2026, how to
set it up, how to call it, and where your code plugs in. The older guides stay valid:
[whatsapp-enquiry-service.md](whatsapp-enquiry-service.md) (every enquiry function) and
[enquiry-audience.md](enquiry-audience.md) (saved filters / audiences).

| # | What | Use it for |
|---|---|---|
| 1 | [Set-up after pulling](#1-set-up-after-pulling) | Migrations, the minimal database, test logins |
| 2 | [WhatsApp number per segment and team](#2-whatsapp-number-per-segment-and-team) | Which number to send from: `waba_id()` |
| 3 | [Push a campaign enquiry](#3-push-a-campaign-enquiry-createcampaignenquiry) | `createCampaignEnquiry()`: campaign id + mobile + name |
| 4 | [Sales → Enquiries list screens](#4-sales--enquiries-list-screens) | The three lists, the demo data, the `waba:send` hook |
| 5 | [Enquiry Filter (campaign audiences)](#5-enquiry-filter-campaign-audiences) | Fixed for strict MySQL; demo enquiries to filter |
| 6 | [Test logins](#6-test-logins) | One login per team for live testing |
| 7 | [The minimal database](#7-the-minimal-database) | What the shared dump holds, and why |
| 8 | [Tests](#8-tests) | What is covered, how to run it |
| 9 | [File map](#9-file-map) | Every file added or changed |
| 10 | [Troubleshooting](#10-troubleshooting) | Known symptoms and fixes |

---

## 1. Set-up after pulling

```bash
composer install
php artisan migrate               # guarded: adds only what your database lacks (see below)
php artisan optimize:clear
php artisan permission:cache-reset
php artisan waba:test-users       # optional: one login per team, passwords in TEST-ACCOUNTS.local.md
```

`php artisan migrate` adds two things. Both migrations check first, so they do nothing on a dump that already has them:

| Migration | Adds |
|---|---|
| `2026_11_16_100000_segment_waba_ids_dec270` | `xlr8_vehicle_segment.sales_waba_id`, `service_waba_id`, `insurance_waba_id` (varchar 15, indexed) |
| `2026_11_16_110000_enquiry_wapp_campaign_id_dec271` | `xlr8_crm_enquiries.wapp_campaign_id` (varchar 50, indexed) |

**New installation:** import the minimal dump (`xlrm_waba.sql.zip` → `xlrm_waba.sql`) into a database named
`xlrm_waba`, as in the [README](../README.md#3-set-up); it already has both migrations.

---

## 2. WhatsApp number per segment and team

Each vehicle segment (PV, CV, LMM, BEV …) holds the **WhatsApp Business phone number ID** that each of its CRM teams
sends from:

| Team code | Team | Column |
|---|---|---|
| `SLS` | Sales | `sales_waba_id` |
| `SRV` | Service | `service_waba_id` |
| `INS` | Insurance | `insurance_waba_id` |

Values are letters and digits, at most 15 characters; blank means "not set". There is no table of WhatsApp numbers in
this app (they live in your WhatsApp Business account), so the column holds the ID itself and has no foreign key.

### Read it in code

```php
waba_id('PV', 'SLS');                     // '109876543210123' (the Sales number of segment PV)
waba_id($enquiry->segment_code, 'ins');   // team code in any case
waba_id('PV', 'SRV');                     // null: not set for that team → do not send
waba_id('NOPE', 'SLS');                   // null: unknown segment
waba_id('PV', 'HR');                      // throws InvalidArgumentException: team must be SLS, SRV or INS

// the same, without the global helper
app(\App\Services\Vehicle\SegmentService::class)->wabaId('PV', 'SLS');
\App\Services\Vehicle\SegmentService::WABA_COLUMNS;   // ['SLS' => 'sales_waba_id', 'SRV' => …, 'INS' => …]
```

- Segment codes are matched case-insensitively and trimmed.
- Inactive segments still answer, because older enquiries keep their segment.
- The function reads the database on each call (four segments, indexed); cache the result yourself if you call it in a
  tight loop.

### Set it on screen

**Admin → Vehicles Info → Segments** shows the three IDs as columns. Users with `veh.seg.ed` get an **Edit** icon per row.
It opens a form where only the three IDs can change; code, name and status come from the main app and stay read-only.
Invalid values (longer than 15, or with spaces, `+` or `-`) are refused with a message under the field.

### Set it in code

```php
app(\App\Services\Vehicle\SegmentService::class)->update($segment, ['sales_waba_id' => '109876543210123']);
```

Always go through `SegmentService`: it is the only write path, and it applies the format rules.

---

## 3. Push a campaign enquiry: `createCampaignEnquiry()`

When a customer answers a campaign, create the enquiry with what the reply gives you. The enquiry appears at the top of
**Sales → Enquiries → WhatsApp Campaign Enquiries**.

```php
use App\Services\Sales\Enquiry\WhatsappEnquiryService;

$wa = app(WhatsappEnquiryService::class);

// the minimum: campaign id, customer mobile, customer name
$enquiry = $wa->createCampaignEnquiry('CMP-2026-118', '+91 98765 43210', 'Ravi Kumar');

// with optional details
$enquiry = $wa->createCampaignEnquiry('CMP-2026-118', '9876543210', 'Ravi Kumar', [
    'segment'        => 'PV',            // segment code
    'model'          => 'MDL1',          // model code
    'variant'        => 'VAR1',          // variant code
    'color'          => 'WH',            // colour code ('colour' works too)
    'campaign_name'  => 'Diwali PV',     // default: the campaign id
    'campaign_date'  => '2026-11-01',    // default: now
    'lead_datetime'  => '2026-11-16 10:30',  // default: now
    'pincode'        => '334001',
    'email'          => 'ravi@example.com',
    'remarks'        => 'Asked for the on-road price',
]);

$enquiry->id;                 // the new enquiry
'XENQ-'.$enquiry->id;         // its reference (find() accepts it)
```

### Signature

```php
createCampaignEnquiry(string $campaignId, string $mobile, string $name, array $optional = [], ?User $actor = null): Enquiry
```

| Argument | Rule |
|---|---|
| `$campaignId` | Required. Your campaign's id: letters, digits and `. _ : - /`, max 50. Stored in `wapp_campaign_id` |
| `$mobile` | Required. 10 digits after clean-up: spaces, dashes, `+91`, `91` and a leading `0` are removed |
| `$name` | Required. Max 100 |
| `$optional` | Any field `create()` accepts (see [whatsapp-enquiry-service.md](whatsapp-enquiry-service.md#fields-rules)), or the short names below |
| `$actor` | The user recorded as creator; defaults to the signed-in user. Pass one from a queue job or API |

Short names accepted in `$optional` (`WhatsappEnquiryService::CAMPAIGN_ALIASES`):

| Short name | Field |
|---|---|
| `segment`, `model`, `variant`, `color` / `colour` | `segment_code`, `model_code`, `variant_code`, `color_code` |
| `campaign_name`, `campaign_date`, `campaign_segment`, `campaign_model` | `wapp_campaign_name`, `wapp_campaign_date`, `wapp_campaign_segment`, `wapp_campaign_model` |
| `pincode` | `zipcode` |

Null or empty optional values are ignored, so you can pass your payload as it is.

### What happens

1. The three required values are checked. A failure throws `Illuminate\Validation\ValidationException`, with errors
   keyed `wapp_campaign_id`, `mobile` or `name`.
2. Defaults are added: Lead Date & Time and campaign date = now; campaign name = the campaign id.
3. `create()` runs: the same validation as before, origin and source `WHATSAPP`, enquiry type `DIGITAL` unless given,
   and an entry on the enquiry's timeline.

### Errors

```php
use Illuminate\Validation\ValidationException;

try {
    $wa->createCampaignEnquiry($campaignId, $mobile, $name, $payload);
} catch (ValidationException $e) {
    $e->errors();   // ['mobile' => ['The customer mobile field must be 10 digits.'], …]
}
```

### Helpers

```php
WhatsappEnquiryService::normaliseMobile('+91 98765-43210');   // '9876543210'
$wa->whatsappList(0, 50);   // rows now include 'campaign_id'
```

`create()` and `update()` also accept `wapp_campaign_id` directly.

---

## 4. Sales → Enquiries list screens

| Menu | URL | Rows |
|---|---|---|
| WhatsApp Campaign Enquiries | `/admin/sales/enquiry/whatsapp-campaign` | Enquiries stored in the database (yours) on top, then 120 demo rows |
| Unassigned Quick Enquiries | `/admin/sales/enquiry/unassigned-quick` | 85 demo rows |
| Unassigned Long Enquiries | `/admin/sales/enquiry/unassigned-long` | 85 demo rows |

They open for `sls.enqr.vw`, `sls.wcmp.mg` or `sls.wcmp.broadcast`. They have the design and flow of the main app's lists,
on demo data, so you can build the WhatsApp features straight into them. The menu badges show the row counts.

### What the screens do

| Part | Behaviour |
|---|---|
| Smart Search | Matches any column (case-insensitive), after a 0.4 s pause in typing |
| Reset | Clears search, column filters and sort |
| Default / All / Customise Headers | Default columns, every column, or the ticked ones (searchable list) |
| Column filters | AG Grid text filters: contains, equals, not equal, starts / ends with, blank, not blank; two conditions with AND / OR |
| Sort | Click a header |
| Paging | 50 rows a page, fetched from the server |
| Excel | Every row matching the search, filters and sort, in the visible columns (built in the browser) |
| PDF | The rows already loaded in the grid |
| Row: View | Read-only page with the main app's cards (campaign, enquiry, vehicle, customer, exchange and finance, consultant, follow-ups, CRE stage) |
| Row: Send (paper plane), view page: *Send WhatsApp* | **Your integration point**, below |
| Row: Edit, Quotation, Book | Kept to show the main app's flow; they only show a notice |

### Your integration point: the `waba:send` event

Clicking Send fires a cancelable browser event on `window`:

```js
event.type   === 'waba:send'
event.detail === { key: 'demo-900001' | 'live-61305', name: 'Ravi Kumar', mobile: '9876543210', segment: 'PV', list: 'whatsapp' }
```

Until something calls `event.preventDefault()`, the page shows "No listener is connected yet". Add your listener:

```blade
{{-- resources/views/admin/sales/enquiry/demo/grid.blade.php (and view.blade.php), inside @push('after_scripts') --}}
<script>
    window.addEventListener('waba:send', (event) => {
        event.preventDefault();                                   // tells the page it is handled
        const { key, name, mobile, segment, list } = event.detail;
        // e.g. open your composer, then POST to your own route that sends through the segment's number:
        //   server side: $from = waba_id($segment, 'SLS');  if ($from === null) { … no number set … }
        openWhatsAppComposer({ to: mobile, name, segment, enquiryKey: key });
    });
</script>
```

- `key` is `demo-{id}` for a demo row and `live-{id}` for an enquiry stored in the database (`{id}` = the enquiry id,
  `XENQ-{id}` its reference).
- `segment` is the row's segment (for live rows, the campaign segment you stored), the input for `waba_id()`.
- Pick the team (`SLS` / `SRV` / `INS`) from your own context: which inbox or team is sending.

### The data behind the screens

| Source | Where | Notes |
|---|---|---|
| Demo rows | `resources/demo/enquiries.json` (290 rows) | Fictional people, villages, models and consultants. Edit freely: each row needs `id` (unique, ≥ 900001), `list_type` (`whatsapp`, `unassigned_quick`, `unassigned_long`) and the column fields |
| Your enquiries | `xlr8_crm_enquiries`, WhatsApp campaign enquiries in the viewer's data scope (newest first, up to 500) | Shown only on the WhatsApp list, above the demo rows |

**Demo mobiles start with 5 on purpose.** They are not valid Indian mobile numbers, so a test send can never reach a real
person. Use your own test numbers for real sends.

### How it is built

```
Browser (AG Grid, infinite model)
   │  POST /admin/sales/enquiry/grid-data   {list_type, startRow, endRow, searchText, sortModel, filterModel}
   ▼
DemoEnquiryListController::data()   ── gate: EnquiryAudienceService::canOpenPage()
   ▼
DemoEnquiryListService::page()      ── rowsOf(list) → search → filter → sort → slice → serial no. + action icons
   │                                    rowsOf('whatsapp') = liveRows() (WhatsappEnquiryService::whatsappList) + demo JSON
   ▼
{ rows: [...], lastRow: 205 }
```

`DemoEnquiryListService` public methods:

| Method | Returns |
|---|---|
| `columns(string $list)` | Grid column definitions (the main app's sets; WhatsApp list adds *Whatsapp Campaign ID*) |
| `defaultColumns(string $list)` | Fields shown before the user customises |
| `page(string $list, array $q)` | `['rows' => [...], 'lastRow' => int]`; without `endRow`, every matching row (Excel export) |
| `find(string $key)` | One row (`demo-…` / `live-…`) or null |
| `sections(array $row)` | The view page's cards: title ⇒ [field ⇒ label] |
| `counts()` | Rows per list (menu badges) |
| `isList(string $list)` | Whether the list type exists |

**To move a list onto real data later,** change `rowsOf()` (return rows with the same keys as the JSON) and keep the
rest; search, filter, sort, export and the view page work on any row array.

---

## 5. Enquiry Filter (campaign audiences)

**Sales → Enquiries → Enquiry Filter** builds the campaign audiences (saved filters) that
`contactsJsonForSavedFilter()` turns into name + mobile lists (see [enquiry-audience.md](enquiry-audience.md)).

- **Fixed:** the filter's counts failed on MySQL servers with strict GROUP BY checking (`ONLY_FULL_GROUP_BY`, error 1055).
  The count query now groups by its column aliases instead of repeating the expressions, so it runs under strict
  MySQL 5.7+, 8.x and MariaDB.
- **Demo enquiries:** the minimal database holds 2,000 fictional enquiries (names end in "(Demo)", mobiles start with 5)
  with real segment / model / variant names, districts, tehsils, pincodes, origins, sources, purchase types and stages,
  spread over the last six months. Every filter has values to try, including the date range and the State facet.

```php
$wa = app(\App\Services\Sales\Enquiry\WhatsappEnquiryService::class);
$wa->savedFiltersJson();                          // the saved audiences
$wa->contactsJsonForSavedFilter('My audience');   // {"filter":{…},"count":12,"contacts":[{"name":"…","mobile":"5…"}]}
```

---

## 6. Test logins

```bash
php artisan waba:test-users                       # create / reset; new random passwords each run
php artisan waba:test-users --password=Secret123  # one password for all
php artisan waba:test-users --disable             # switch them off after testing
```

### Logins in the minimal database (`xlrm_waba.sql.zip` of 16-11-2026)

Sign in at `{APP_URL}/admin`.

| Username | Password | Team (designation) | Sales → Enquiries screens |
|---|---|---|---|
| `SUP001` | `N6e0SAkPw8U5zA` | Superadmin: every screen and action | yes |
| `waba-test-sales` | `PTyXarOEgklC1w` | Sales (Sales Manager) | yes |
| `waba-test-fsc` | `xJGlCLe3SQ4pWU` | FSC, field sales consultant (Sales Consultant) | yes |
| `waba-test-crm` | `rltkGAxmhQvW6n` | CRM (Customer Relationship Manager) | yes |
| `waba-test-cre` | `GKN3vChCmCbNJh` | CRM (Customer Relationship Executive) | yes |
| `waba-test-insurance` | `gjy7JATzimPIpQ` | Insurance (Insurance Manager) | no: that designation has no enquiry rights |
| `waba-test-ceo` | `vlgFC4R5FF0nZc` | CEO | yes |

These are **test accounts for test databases only**. Before any database with real data goes live, change them:
`php artisan waba:test-users` (new random passwords for the six test logins, written to the git-ignored
`TEST-ACCOUNTS.local.md`), `php artisan waba:test-users --disable` (switch them off), and
`php artisan waba:admin --username=SUP001` (new superadmin password). After a reset, the passwords above no longer work.

- Each test account holds only its team's designation, so the menu shows what that team would see.
- Only the superadmin can open every screen, including the segments' Edit icon (`veh.seg.ed`).
- `php artisan waba:admin` also creates a superadmin of your own (`waba-admin` by default).
- To give a test login more rights: `php artisan tinker` →
  `Spatie\Permission\Models\Role::findByName('Insurance Manager')->givePermissionTo('sls.enqr.vw')`, then
  `php artisan permission:cache-reset`.

---

## 7. The minimal database

`xlrm_waba.sql.zip` holds every table's structure and only the data the app needs:

| With data | Empty |
|---|---|
| Permissions, modules, processes, designations and their grants | Real enquiries, follow-ups, test drives, leads, campaigns, saved filters |
| Branch, location, department, division, vertical | People, employees, contacts, user scopes |
| Segment, sub-segment, model, variant (WhatsApp IDs blank) | Audit, documents, chats, notifications, tickets, tasks, import logs |
| Keyword values, synonyms, settings (dealership details are demo values), message templates, pincodes, financiers, lead sources | Sessions, cache, jobs |
| 2,000 fictional enquiries (§5) | |
| `SUP001` and the six `waba-test-*` logins | Every other user |

Consequences for testing:
- **No employees:** assigning an enquiry to an FSC / CRE / CRM (`assign()`) has nobody to assign to.
- **Blank WhatsApp IDs:** `waba_id()` returns null until you set them on the segments screen.
- The dump holds the password hashes of the logins above; keep it out of git (`*.sql.zip` is already ignored).

---

## 8. Tests

```bash
php artisan test --compact --filter='SegmentWabaIdTest|WhatsappEnquiryServiceTest|DemoEnquiryScreensTest'
php artisan test                                  # everything
```

Tests run on a second database, `xlrm_waba_testing` ([README §5](../README.md#5-running-the-tests)); after importing it,
run `DB_DATABASE=xlrm_waba_testing php artisan migrate`. Tests that need employees or org data skip or fail on the minimal
dump; use a fuller copy for the whole suite.

| Test | Covers |
|---|---|
| `tests/Feature/Vehicle/SegmentWabaIdTest.php` | `waba_id()` per team, blanks, unknown segment / team, the 15-character rule, the segments list and edit (only the IDs change), no edit without `veh.seg.ed` |
| `tests/Feature/Sales/WhatsappEnquiryServiceTest.php` | `createCampaignEnquiry()`: minimum input, mobile clean-up, defaults, aliases, campaign id on the list, required-field errors (plus the earlier service tests) |
| `tests/Feature/Sales/DemoEnquiryScreensTest.php` | The three screens render; paging, search, filter, sort; pushed enquiries first; view page; demo mobiles never valid |
| `tests/Feature/Admin/ReadOnlyListingsTest.php` | The remaining read-only lists (segments and the enquiry lists left it) |

---

## 9. File map

**Added**

| File | Purpose |
|---|---|
| `database/migrations/2026_11_16_100000_segment_waba_ids_dec270.php` | Segment WhatsApp ID columns |
| `database/migrations/2026_11_16_110000_enquiry_wapp_campaign_id_dec271.php` | Enquiry campaign id column |
| `app/Services/Sales/Enquiry/Demo/DemoEnquiryListService.php` | Columns, demo + live rows, search / filter / sort, row actions |
| `app/Http/Controllers/Admin/Sales/Enquiry/DemoEnquiryListController.php` | The three list pages, grid data, view page |
| `app/Console/Commands/CreateWabaTestUsers.php` | `php artisan waba:test-users` |
| `resources/demo/enquiries.json` | The demo rows |
| `resources/views/admin/sales/enquiry/demo/grid.blade.php`, `view.blade.php` | List and view pages (the `waba:send` hook lives here) |
| `resources/views/admin/vehicle/segment/edit.blade.php`, `_waba_fields.blade.php` | Segment WhatsApp ID form |
| `tests/Feature/Vehicle/SegmentWabaIdTest.php`, `tests/Feature/Sales/DemoEnquiryScreensTest.php` | Tests |
| `docs/demo-enquiry-screens.md`, this guide | Docs |

**Changed**

| File | Change |
|---|---|
| `app/Services/Vehicle/SegmentService.php` | Three ID fields, `WABA_COLUMNS`, `wabaId()` |
| `app/Support/helpers.php` | `waba_id()` |
| `app/Models/Vehicle/Segment.php` | Fillable / PHPDoc for the IDs |
| `app/Http/Controllers/Admin/Vehicle/Segment/SegmentCrudController.php`, `routes/backpack/vehicle/segment.php` | ID columns, Edit icon, `edit()` / `update()` (`veh.seg.ed`) |
| `resources/views/admin/vehicle/segment/list.blade.php` | ID and action columns shown |
| `app/Services/Sales/Enquiry/WhatsappEnquiryService.php` | `createCampaignEnquiry()`, `CAMPAIGN_ALIASES`, `normaliseMobile()`, `wapp_campaign_id` rule, `campaign_id` in `whatsappList()` |
| `app/Services/Sales/Enquiry/EnquiryAudienceService.php` | Facet counts group by aliases (strict MySQL) |
| `routes/backpack/sales/enquiry.php` | The three list routes, grid data, view page (replaces the old plain WhatsApp grid) |
| `resources/views/vendor/backpack/ui/inc/menu_items.blade.php` | Sales → Enquiries: three lists with count badges, then Enquiry Filter |
| `app/Support/Ui/RowAction.php`, `resources/lang/en/ui.php` | `quote` and `book` row actions |
| `resources/lang/en/vehicle.php` | ID labels |
| `config/response_codes.php`, `resources/lang/en/response_codes.php` | Numbers / names for the activities in the current permission set |
| `database/schema/xlrm_waba-schema.sql` | Segment ID columns (static analysis) |
| `.gitignore` | `*.local.md` |

**Removed:** `WhatsappEnquiryController.php` and `whatsapp-campaign.blade.php` (the old plain WhatsApp grid; same URL and
route name now open the new screen).

---

## 10. Troubleshooting

| Symptom | Fix |
|---|---|
| `Unknown database 'xlrm_waba'` | Create the database and import the dump (README §3), or point `DB_DATABASE` in `.env` at yours |
| `Unknown column 'sales_waba_id'` / `'wapp_campaign_id'` | `php artisan migrate` |
| Segments list has no WhatsApp ID columns / no Edit icon | Hard-refresh the page; the Edit icon needs `veh.seg.ed` |
| `waba_id()` always null | Set the IDs on Vehicles Info → Segments |
| Send icon only shows "No listener is connected yet" | Your `waba:send` listener is not loaded, or does not call `event.preventDefault()` |
| A pushed enquiry is not on the WhatsApp list | The list shows enquiries in the viewer's data scope; check with the superadmin. Also check `current_origin` = `WHATSAPP` |
| Old dealership name still in the title after an import | `php artisan cache:clear` (settings are cached) |
| `1055 … isn't in GROUP BY` on the Enquiry Filter | Pull these changes (fixed in `EnquiryAudienceService`) |
| Tests refuse to start | `php artisan config:clear`; tests only run on `xlrm_waba_testing` |
