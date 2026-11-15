# Xceler8 WABA

The WhatsApp campaign edition of **Xceler8**, BMPL's dealership management system. It holds:
- the organisation and vehicle masters (read-only);
- the enquiry data;
- the saved enquiry filters (campaign audiences);
- `WhatsappEnquiryService`, through which the WhatsApp campaign module creates and updates enquiries and reads
  audiences; `createCampaignEnquiry()` pushes a new one with just the campaign id, mobile and name;
- the Sales → Enquiries list screens (WhatsApp Campaign, Unassigned Quick, Unassigned Long) with the main app's
  design and flow, on demo data, ready for the WhatsApp integration;
- each segment's WhatsApp number IDs per team (`waba_id('PV', 'SLS')`).

| Read next | |
|---|---|
| [docs/README.md](docs/README.md) | Features, menus and permissions |
| [docs/whatsapp-enquiry-service.md](docs/whatsapp-enquiry-service.md) | **Start here as a developer:** push / create / update enquiries, get a saved filter's contacts (name + mobile) as JSON, the sender number per segment |
| [docs/whatsapp-integration-dev-guide.md](docs/whatsapp-integration-dev-guide.md) | **What changed on 16-11-2026, for developers:** WhatsApp number per segment, pushing campaign enquiries, the list screens and their `waba:send` hook, test logins, the minimal database |
| [docs/demo-enquiry-screens.md](docs/demo-enquiry-screens.md) | The enquiry list screens: what works, the demo data, and where your WhatsApp code plugs in |
| [docs/enquiry-audience.md](docs/enquiry-audience.md) | Campaign audiences in detail: every field, chunked reads for large audiences |

Built with Laravel 12, Backpack 7 (Tabler theme), Spatie Permission / Media Library, AG Grid, Select2 and flatpickr.

---

## 1. Requirements

| | Version |
|---|---|
| PHP | 8.4 (64-bit) with the extensions `bcmath ctype curl dom exif fileinfo gd iconv intl mbstring openssl pdo_mysql sodium tokenizer xml xmlreader xmlwriter zip zlib` |
| MySQL | 8.4 (8.0 works) |
| Composer | 2.x |
| Web server | `php artisan serve` for development, or Apache / Nginx pointing at `public/` |
| Internet | On first page loads: front-end libraries (Tabler, AG Grid, Select2, flatpickr) are fetched from pinned CDN URLs and cached locally |
| Node.js 20+ | Only for the optional browser tests |

On Windows, [Laragon](https://laragon.org) provides PHP, MySQL and Apache in one install.

## 2. The database dump

The data is **not** in this repository. BMPL shares it privately as `xlrm_waba.sql.zip`; it holds `xlrm_waba.sql`,
the **minimal** database (16-11-2026): every table's structure, and data only where the app needs it.

| Has data | Empty |
|---|---|
| Permissions, modules, processes, designations (roles) and their grants | Enquiries, follow-ups, test drives, leads, campaigns, saved filters |
| Org masters: branch, location, department, division, vertical | People, employees, contacts, user scopes |
| Vehicle masters: segment, sub-segment, model, variant (WhatsApp number IDs blank) | Audit, documents, chats, notifications, tickets, tasks, import logs |
| Keyword values, synonyms, settings (dealership details replaced by demo values), message templates, pincodes, financiers, lead sources | Sessions, cache, jobs |
| Logins: `SUP001` (superadmin) and the six `waba-test-*` team accounts | Every other user |

The enquiry list screens show demo rows from `resources/demo/enquiries.json`; enquiries you push with
`createCampaignEnquiry()` are stored in the database and listed on top.

> Keep the dump out of git (`.gitignore` already blocks `*.sql`, `*.sql.zip` and `*.sql.gz`). It holds the login
> password hashes of the accounts above.

`database/schema/xlrm_waba-schema.sql` is the structure only, with no rows. It is used by static analysis and as a
reference; the application needs the dump.

## 3. Set-up

```bash
# 1. Get the code and the PHP packages
git clone https://github.com/katyayan-ck/Xceler8-WABA.git
cd Xceler8-WABA
composer install

# 2. Environment
cp .env.example .env              # Windows: copy .env.example .env
php artisan key:generate
#    then edit .env: APP_URL, DB_DATABASE (default xlrm_waba), DB_USERNAME, DB_PASSWORD

# 3. Database: create it and import the dump
mysql -u root -p -e "CREATE DATABASE xlrm_waba CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
unzip xlrm_waba.sql.zip           # gives xlrm_waba.sql
mysql -u root -p xlrm_waba < xlrm_waba.sql
#    (or phpMyAdmin / HeidiSQL: select the database → Import → the .sql file)

# 4. Files and caches
php artisan storage:link
php artisan optimize:clear
php artisan permission:cache-reset

# 5. Schema additions (safe to re-run) and your administrator account
php artisan migrate               # adds the columns added after the dump was taken; does nothing on a newer dump
php artisan waba:admin            # creates "waba-admin" with the superadmin role; asks for a password (8+ characters)

# 6. Optional: one test login per team (Sales, FSC, CRM, CRE, Insurance, CEO) — see "Test logins" below
php artisan waba:test-users

# 7. Run it
php artisan serve                 # http://127.0.0.1:8000
```

Open **`{APP_URL}/admin`** and sign in as `waba-admin` with the password you just set.
- Run `php artisan waba:admin` again at any time to reset that password.
- `--username=…` creates a differently named admin.

The dump is the complete database; there are no seeders. `php artisan migrate` only adds what came after the dump
(16-11-2026: the segments' WhatsApp number IDs and the enquiries' WhatsApp campaign id); every migration is guarded,
so it changes nothing on a newer dump.

### Test logins
`php artisan waba:test-users` creates (or resets) one login per team, each with that team's designation, so you see the
menu and screens as that team would:

| Username | Team (designation) | Sees the Sales → Enquiries screens |
|---|---|---|
| `waba-test-sales` | Sales (Sales Manager) | yes |
| `waba-test-fsc` | FSC, field sales consultant (Sales Consultant) | yes |
| `waba-test-crm` | CRM (Customer Relationship Manager) | yes |
| `waba-test-cre` | CRM (Customer Relationship Executive) | yes |
| `waba-test-insurance` | Insurance (Insurance Manager) | no: that designation has no enquiry rights |
| `waba-test-ceo` | CEO | yes |

- The logins and passwords of the shared minimal dump (including `SUP001`) are listed in
  [docs/whatsapp-integration-dev-guide.md](docs/whatsapp-integration-dev-guide.md#6-test-logins).
- The passwords are random and new on every run. They are written to **`TEST-ACCOUNTS.local.md`** in the project
  folder, which git ignores. `--password=…` gives every account the same password.
- Real employees' accounts are never changed.
- After testing, `php artisan waba:test-users --disable` switches the accounts off.
- On a shared or live server, keep the file private and delete it once the testers have their logins.

### Apache / Laragon instead of `php artisan serve`
Point the virtual host's document root at the project's `public/` folder (Laragon: put the project in `www/` and use
`http://xceler8-waba.test`). Set `APP_URL` to that address.

### Background work (optional)
Notifications and some housekeeping run on the queue and the scheduler. Neither is needed to browse or to call the
services; for a full set-up run:

```bash
php artisan queue:work --tries=3       # keep running (Supervisor / a Windows service on a server)
php artisan schedule:work              # or cron: * * * * * php /path/to/artisan schedule:run
```

## 4. Using it

| Menu | What you get |
|---|---|
| Dashboard | Your user details |
| Admin → Foundation | Branch, Location, Department, Division, Designation, User: read-only lists |
| Admin → Vehicles Info | Segment, Sub Segment, Vehicle Model, Variant: read-only lists; segments show their Sales / Service / Insurance WhatsApp number IDs, which users with `veh.seg.ed` edit from the row's Edit icon |
| Sales → Enquiries → WhatsApp Campaign Enquiries | The main app's list screen: enquiries you pushed on top, then demo rows. Smart search, filters, sort, header chooser, Excel / PDF, View page, Send icon (integration point) |
| Sales → Enquiries → Unassigned Quick Enquiries | The same screen on demo OEM quick enquiries without a consultant |
| Sales → Enquiries → Unassigned Long Enquiries | The same screen on demo OEM long enquiries without a consultant |
| Sales → Enquiries → Enquiry Filter | Filter all enquiries (15 cascading filters + date range, live count) and save combinations by name, the campaign audiences |

**Lists:** the Foundation and Vehicles lists are read-only, without export or row actions. The three enquiry lists
keep the main app's design and actions on **demo data** (`resources/demo/enquiries.json`: fictional people; mobiles start
with 5, so they can never reach a real phone). Details and integration points:
[docs/demo-enquiry-screens.md](docs/demo-enquiry-screens.md). Enquiries are created and changed only in code, through
the service.

**In code:**

```php
use App\Services\Sales\Enquiry\WhatsappEnquiryService;

$wa = app(WhatsappEnquiryService::class);

$filters  = $wa->savedFiltersJson();                             // the saved filters: id, name, …
$contacts = $wa->contactsJsonForSavedFilter('Diwali PV Jaipur'); // {"filter":{…},"count":2,"contacts":[{"name":"…","mobile":"98…"}]}

// push a new enquiry from a campaign reply: campaign id, mobile and name are required, everything else optional
$enquiry = $wa->createCampaignEnquiry('CMP-2026-118', '+91 98765 43210', 'Ravi Kumar', ['segment' => 'PV', 'model' => 'MDL1']);

// the full form (lead date-time and campaign name / date given explicitly)
$enquiry = $wa->create([
    'mobile' => '9876543210', 'lead_datetime' => '2026-10-10 11:30',
    'wapp_campaign_name' => 'Diwali PV', 'wapp_campaign_date' => '2026-10-08',
]);

// which WhatsApp number a segment's team sends from (SLS / SRV / INS); null when not set
$sender = waba_id('PV', 'SLS');
```

In the browser, the Send icon on every enquiry row fires a `waba:send` event with the customer's details; that is
where the WhatsApp module plugs in (see [docs/demo-enquiry-screens.md](docs/demo-enquiry-screens.md)).

Every function, its rules, return shapes and errors: [docs/whatsapp-enquiry-service.md](docs/whatsapp-enquiry-service.md).
Try things quickly with `php artisan tinker`.

**Permissions** (`sls.wcmp.mg`, `sls.wcmp.broadcast`, `sls.enqr.vw` …) are listed in [docs/README.md](docs/README.md).
- Roles are designations.
- This edition has no screen to edit users or grants. Give a role a permission in `php artisan tinker`:
  `Spatie\Permission\Models\Role::findByName('<designation>')->givePermissionTo('sls.wcmp.broadcast')`. Then run
  `php artisan permission:cache-reset`.

## 5. Running the tests

The tests run against a **second copy** of the dump named `xlrm_waba_testing`, never your working database. Each
test rolls back its changes.

```bash
mysql -u root -p -e "CREATE DATABASE xlrm_waba_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql -u root -p xlrm_waba_testing < xlrm_waba.sql
DB_DATABASE=xlrm_waba_testing php artisan migrate   # the same schema additions as the working database

php artisan test                       # all tests
php artisan test --filter=WhatsappEnquiryServiceTest
```

- **Credentials:** the test database uses `root` with an empty password (`phpunit.xml`). Change the `DB_*` values
  there if yours differ.
- **Config cache:** never run `php artisan config:cache` on a machine that runs the tests. The tests refuse to start
  on a cached config, so they cannot hit the working database by accident.

Static analysis: `composer analyse` (PHPStan / Larastan). Code style: `vendor/bin/pint`.

## 6. Troubleshooting

| Symptom | Fix |
|---|---|
| Blank or unstyled pages | The first load fetches the front-end libraries: check the internet connection. Then run `php artisan basset:clear` and reload |
| "Target class … does not exist" or old settings after editing `.env` | `php artisan optimize:clear` |
| 403 on a menu | Your role lacks the permission: use the `waba-admin` account, or grant it (section 4) |
| Uploaded images do not show | `php artisan storage:link`, and check that `APP_URL` matches the address in the browser |
| Tests stop with "Tests refused" | Run `php artisan config:clear`, and create `xlrm_waba_testing` (section 5) |
