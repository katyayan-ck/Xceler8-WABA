# Sales → Enquiries: the demo list screens

Three list screens with the same design and flow as the main Xceler8 app, so the WhatsApp team can build its
integration into them:

| Menu (Sales → Enquiries) | URL | Rows |
|---|---|---|
| WhatsApp Campaign Enquiries | `/admin/sales/enquiry/whatsapp-campaign` | Enquiries you pushed (on top), then 120 demo rows |
| Unassigned Quick Enquiries | `/admin/sales/enquiry/unassigned-quick` | 85 demo rows (OEM quick enquiries, no consultant yet) |
| Unassigned Long Enquiries | `/admin/sales/enquiry/unassigned-long` | 85 demo rows (OEM long enquiries, no consultant yet) |

They open for `sls.enqr.vw`, `sls.wcmp.mg` or `sls.wcmp.broadcast`. The menu badges show each list's row count.

## What works on the screens

| Part | What it does |
|---|---|
| Smart Search | Searches every column (case-insensitive) |
| Reset | Clears the search, the column filters and the sort |
| Default Headers / All Headers / Customise Headers | Shows the default columns, every column, or the ones you tick (with a search box) |
| Column filters and sort | AG Grid text filters (contains, equals, starts with …, two conditions with AND / OR) and click-to-sort |
| Paging | 50 rows a page, loaded from the server as you scroll or page |
| Excel export | Every row matching the search, filters and sort, in the visible columns |
| PDF export | The rows already loaded in the grid |
| Row: View | A read-only view page with the main app's cards (WhatsApp campaign details, enquiry, vehicle, customer, exchange and finance, consultant, follow-ups, CRE stage) |
| Row: Send (paper plane) | **The WhatsApp integration point** (below) |
| Row: Edit / Quotation / Book | Shown to keep the main app's flow; they only show a notice (those screens are not part of this edition) |

## The data

- **Demo rows:** `resources/demo/enquiries.json` holds 290 fictional enquiries: names, fictional villages and
  districts, fictional models (Aurora, Trekker, Hauler, Pulse EV …), consultants `SC101`–`SC112`. They are not real
  customers. You can edit the file freely; each row needs `id`, `list_type` (`whatsapp`, `unassigned_quick` or
  `unassigned_long`) and the column fields.
- **Demo mobiles start with 5** on purpose. They are not valid Indian mobile numbers, so a test send can never reach a
  real person. Use your own test numbers when you try real sends.
- **Real rows:** WhatsApp campaign enquiries stored in this database (created with
  `WhatsappEnquiryService::createCampaignEnquiry()` or `create()`) are listed first on the WhatsApp list, keyed
  `live-{id}`. Demo rows are keyed `demo-{id}`.
- Code: `App\Services\Sales\Enquiry\Demo\DemoEnquiryListService` (columns, demo rows, search / filter / sort, row
  actions) and `App\Http\Controllers\Admin\Sales\Enquiry\DemoEnquiryListController`. Views:
  `resources/views/admin/sales/enquiry/demo/grid.blade.php` and `view.blade.php`. To swap in another data source,
  change `DemoEnquiryListService::rowsOf()`.

## Integration points

**1. Push a new enquiry** (it appears at the top of *WhatsApp Campaign Enquiries*):

```php
use App\Services\Sales\Enquiry\WhatsappEnquiryService;

$enquiry = app(WhatsappEnquiryService::class)->createCampaignEnquiry(
    'CMP-2026-118',          // campaign id (required)
    '+91 98765 43210',        // customer mobile (required; +91 / 0 / spaces are removed)
    'Ravi Kumar',             // customer name (required)
    ['segment' => 'PV', 'model' => 'MDL1', 'variant' => 'VAR1', 'color' => 'WH', 'campaign_name' => 'Diwali PV'],  // optional
);
```

Details: [whatsapp-enquiry-service.md](whatsapp-enquiry-service.md#createcampaignenquiry).

**2. Send from a row.** The Send icon in a row (and *Send WhatsApp* on the view page) fires a browser event
`waba:send` on `window`, with the row in `event.detail`: `{key, name, mobile, segment, list}`. Until something listens,
the page shows a notice. Your listener calls `event.preventDefault()` to say it has handled the click:

```js
window.addEventListener('waba:send', (event) => {
    event.preventDefault();                      // the page then shows no notice
    const { key, name, mobile, segment } = event.detail;
    openWhatsAppComposer({ to: mobile, name, segment, enquiry: key });   // your code
});
```

Put the listener in a script pushed to `after_scripts` of `resources/views/admin/sales/enquiry/demo/grid.blade.php`
(and `view.blade.php`), or in a shared script the admin layout loads. The sender number for a segment and team is
`waba_id($segment, 'SLS')` (see [whatsapp-enquiry-service.md](whatsapp-enquiry-service.md)).

## Tests

`tests/Feature/Sales/DemoEnquiryScreensTest.php`: the three screens render, paging / search / filter / sort, pushed
enquiries listed first and opening in the view page, demo mobiles never valid.
