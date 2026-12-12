# Xceler8 WABA — branch `xlrm-edition`

This branch replaces the code of `main` (16-11-2026) with the current Xceler8 code, cut down to what the WhatsApp work
needs. All further work continues here. The file `EDITION` names the Xceler8 commit this copy was cut from; what each
sync changed is in [`CHANGELOG.md`](CHANGELOG.md).

---

## 1. What changed from the original fork (`main`, 2fee8163)

### Code base
- **The whole application is the current Xceler8 code**, not the 16-11 stand-alone copy. Shared files are identical to
  the main application, so work done here merges straight back.
- **Left out:** pricing and price lists, quotation, booking, cashier and accounts, spares, service, GPS fleet,
  OEM reports and the Excel / Google-sheet imports. Screens, routes and menu entries of these parts are not present.
- **Removed from the old branch:** the `docs/` folder, the demo enquiry rows (`resources/demo/enquiries.json`), the
  browser tests (`tests/E2E`, `playwright.config.ts`) and the old structure file `database/schema/xlrm_waba-schema.sql`.

### WhatsApp Business module (new — it was not in the old branch)
| Screen / part | What it does |
|---|---|
| WhatsApp → Accounts | WhatsApp Business numbers with their provider (Meta Cloud API or JS Coretech) and API key; Check button tests the key |
| WhatsApp → Templates | create, edit, submit and sync message templates with the provider (text, media headers, buttons) |
| WhatsApp → Campaigns | audience from a saved enquiry filter or an uploaded file; a **Purpose** on every new campaign (New Enquiry Generation, Follow-up, Service Reminder, Insurance Renewal, Offer / Event); schedule, test, launch; per-minute send limit; delivery / read / reply counts |
| WhatsApp → Inbox | conversations with the 24-hour reply window, text / media replies, templates outside the window, internal notes, Fresh / Existing enquiry tabs; tab **Replies** = chats without an enquiry, with **Add enquiry** (quick enquiry pop-up) |
| Sales → WhatsApp Replies | menu link above Enquiries that opens the inbox's Replies tab |
| WhatsApp → Dashboard | messages, delivery and replies by account, campaign, purpose and day; tile **Chats expiring within 24 hours** (opens the inbox soonest-closing first, `?tab=open&sort=expiry`) |
| Webhook | `POST /api/waba/webhook` (Meta messages and delivery statuses; `GET` = subscription check) |
| Enquiry linking | a reply joins the open enquiry of that mobile; a campaign reply from a number without one opens a WhatsApp enquiry only when it is **Interested** (settings `whatsapp.interested_only`, `whatsapp.interested_replies`), other replies wait on the Replies tab |
| Event messages | booking confirmation, vehicle received, RC information and delivery congratulations (with the delivery photo) to the customer, sent as date-wise campaigns from the segment's Sales number — **all switched off** until each template is approved (setting `whatsapp.event_messages`) |
| Sending | every part of the application sends through `WhatsApp::send()`; provider code sits only in `app/Services/Platform/Comms/Drivers/WhatsApp` |
| Safe mode | `WABA_MODE=testing` sends every message only to `WABA_TEST_NUMBER` |
| Rights | `waba.wacc.mg` (accounts), `waba.wtpl.mg` (templates), `waba.wcam.mg` (campaigns), `waba.winb.mg` (inbox), `waba.wdsh.vw` (dashboard) |

The work of the `waba-marketing-module` branch (JS Coretech templates, enquiry chat, internal notes, safe sending) is
included in this module.

### Enquiries
- The real enquiry screens and data replace the demo rows: master enquiry list, saved filters (campaign audiences),
  WhatsApp campaign enquiries, unassigned lists, exchange / finance interest lists.
- `WhatsappEnquiryService` keeps `createCampaignEnquiry()`, `forSaved()` audiences and `waba_id($segment, $team)`.
- **Open enquiry of a mobile** (meeting 05-12): `app(WhatsappEnquiryService::class)->openForMobile('+91 98765 43210')`
  returns `has_open`, the open enquiry of each segment (active, not Lost / Dropped / Delivered — a booked one is open)
  and the number's newest conversation with `window_open`. Also on `WabaEnquiryLinkService::openForMobile()`.
- **One open enquiry per number:** a reply, a campaign push or a quick enquiry is attached to the number's open enquiry;
  a customer who comes back after a lost, dropped or delivered enquiry gets a fresh one (`existingForMobile()`,
  `isOpen()`).
- **Xceler8 Fresh Enquiries:** an *Add enquiry* button and a *Call* button on each row (opens the phone's dialer).
- Conversations follow the enquiry's team: the owner (consultant / CRE / CRM), everyone above them, and the creator.
- A floating chat window on the enquiry pages, laid out like WhatsApp: *Chat* tab (the conversation, with the chat's
  internal notes in yellow) and *Internal Chat* tab (the enquiry's internal group chat). @mentions of the upline,
  downline and the enquiry's owners only in the Internal Chat — WhatsApp has no group messaging, so the Chat tab and
  the inbox's chat notes have none. The first template (also with an
  image / video / document) and attachments are sent from the window; the default first template comes from the setting
  `whatsapp.first_templates` (screen / segment).
- The chat bubble shows what the signed-in user has not seen on that enquiry (customer messages + colleagues' Internal Chat messages;
  orange `@` when mentioned), cleared per user.

### Notifications and utilities (new)
Bell and **My inbox** (business notifications for enquiries, follow-ups and WhatsApp replies), **My communications**,
tasks, tickets, documents, chat, approvals and Settings.

### Users and rights
Designations (roles) with the permission tree, per-user data scope (branch / location / segment), account lock, login
as. `php artisan waba:admin` and `php artisan waba:test-users` create the logins — **the old shared logins and
passwords (including `SUP001`) are no longer used**; set new passwords with these commands.

### Database
- The complete structure of the main application: `database/schema/mysql-schema.sql` (tables only, no rows), loaded by
  `php artisan migrate`, followed by any newer migration.
- The old `xlrm_waba.sql` dump is replaced by a reference-data file (organisation, designations and rights, keyword
  values, vehicles, message templates) that BMPL shares privately. It holds no personal data and never goes into git.

---

## 2. Deployment

### Requirements
| | Version |
|---|---|
| PHP | 8.4 (64-bit) with `bcmath ctype curl dom exif fileinfo gd iconv intl mbstring openssl pdo_mysql sodium tokenizer xml xmlreader xmlwriter zip zlib` (`redis` when Redis is used) |
| MySQL | 8.4, with the `mysql` command-line client on the PATH (the schema is loaded with it) |
| Composer | 2.x |
| Node.js | 20+ (front-end build) |
| Web server | Apache or Nginx with the document root on `public/`; `php artisan serve` for local work |
| Queue worker + scheduler | required: campaigns, enquiry linking and notifications run on the queue |
| HTTPS | required on a server for the Meta webhook |

### First installation
```bash
git clone -b xlrm-edition https://github.com/katyayan-ck/Xceler8-WABA.git xceler8-waba
cd xceler8-waba
composer install --no-dev --optimize-autoloader        # local development: composer install
npm ci && npm run build
cp .env.example .env
php artisan key:generate
```

Edit `.env`:
```dotenv
APP_ENV=production            # local for development
APP_DEBUG=false
APP_URL=https://your-domain   # the address users open
DB_DATABASE=xlrm_waba
DB_USERNAME=…
DB_PASSWORD=…
QUEUE_CONNECTION=database     # or redis (also SESSION_DRIVER / CACHE_STORE=redis)
MAIL_MAILER=smtp              # and the MAIL_* values of your mail server
WABA_MODE=testing             # live only after the go-live checks below
WABA_TEST_NUMBER=91XXXXXXXXXX # every message goes only here while testing
WABA_WEBHOOK_VERIFY_TOKEN=…   # any long random text; the same value goes into the Meta app
```

Database and first login:
```bash
mysql -u root -p -e "CREATE DATABASE xlrm_waba CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
php artisan migrate --force                              # loads the structure, then newer migrations
mysql -u root -p xlrm_waba < edition-reference-data.sql  # the file BMPL shares privately
php artisan storage:link
php artisan permission:cache-reset
php artisan waba:admin                                   # administrator "waba-admin"; asks for a password
php artisan waba:test-users                              # optional: one login per team → TEST-ACCOUNTS.local.md (git-ignored)
php artisan optimize
php artisan basset:cache
```
Open `{APP_URL}/admin` and sign in as `waba-admin`.

### Queue worker and scheduler (server)
Supervisor program (Linux):
```ini
[program:xceler8-waba-queue]
command=php /var/www/xceler8-waba/artisan queue:work --sleep=3 --tries=3 --timeout=660
autostart=true
autorestart=true
user=www-data
stopwaitsecs=680
```
Cron (every minute): `* * * * * cd /var/www/xceler8-waba && php artisan schedule:run >> /dev/null 2>&1`
(it starts scheduled campaigns every minute and polls JS Coretech delivery statuses every two minutes).
On cPanel: a cron job for `schedule:run`, and `php artisan queue:work --stop-when-empty` every minute when no
supervisor is available.

### WhatsApp set-up
1. WhatsApp → Accounts → add the number: provider, display number, phone number ID, WABA ID, access token (API key),
   and for Meta the app ID, app secret and webhook verify token → **Check**.
2. Meta Cloud API accounts: in the Meta app set the webhook URL `https://your-domain/api/waba/webhook` and the same
   verify token as on the account (or `WABA_WEBHOOK_VERIFY_TOKEN`), and subscribe to *messages*. The app secret on the
   account checks the webhook signatures. JS Coretech accounts send only (no webhook).
3. Templates → create / sync, and wait for Meta's approval.
4. Test with `WABA_MODE=testing` (everything goes to `WABA_TEST_NUMBER`).
5. Go live: `WABA_MODE=live`, then `php artisan optimize` and `php artisan queue:restart`.

### Updating an installation
```bash
php artisan down
git pull origin xlrm-edition
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan permission:cache-reset
php artisan optimize:clear && php artisan optimize
php artisan basset:cache
php artisan queue:restart
php artisan up
```
Take a database backup before `migrate` (`mysqldump xlrm_waba > backup.sql`).

### Tests
Tests run only on a database named `xlrm_testing`: create it the same way (structure + reference data), then
`php artisan test --compact` (all) or `php artisan test --compact tests/Feature/Waba`.

---

## 3. Working on this branch
- Work on feature branches from `xlrm-edition` and open pull requests into it. Each pull request says what changed,
  the migrations it adds, new settings or permissions, and how it was tested.
- Change only the WhatsApp module and your own new files; a change to a shared file is agreed with BMPL first. Never
  edit a shipped migration or `database/schema/mysql-schema.sql` — add a new migration.
- BMPL applies merged pull requests to the main application and later sends the next version of this code as one commit
  `chore(sync): xlrm <commit>` on this branch. Pull it before starting new work.
- Never commit `.env`, `TEST-ACCOUNTS.local.md`, database dumps or any customer data.
