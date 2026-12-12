# Changelog — branch `xlrm-edition`

Newest first. Each sync is one commit `chore(sync): xlrm <commit>`; the file `EDITION` names the Xceler8 commit. The
reference in brackets is BMPL's decision number, for questions about a change.

After pulling a sync: `composer install`, `npm ci && npm run build`, `php artisan migrate --force`,
`php artisan optimize:clear`, `php artisan queue:restart` (see README §2 *Updating an installation*).

---

## 12-12-2026 — campaign Purpose, "Interested" replies, event messages (off), expiring chats, security patches

After pulling: `composer install` (the lock file changed) and `php artisan migrate --force` (4 new migrations).

**Campaign Purpose (DEC-368).** Every new campaign needs a Purpose from the keyword list `WABA_CAMPAIGN_PURPOSE`: New
Enquiry Generation, Follow-up, Service Reminder, Insurance Renewal, Offer / Event.
- Column `xlr8_waba_campaigns.purpose_code` (migration `2026_12_07_100000_waba_campaign_purpose_dec368`, which also adds
  the keyword and its values). `WabaCampaign::purposes()`, `purposeLabel()`; `WabaCampaignService` refuses a new
  campaign without a known purpose.
- Shown and filtered on the campaign list, the campaign page and the dashboard (`WabaDashboardService::campaigns()` takes
  a purpose filter and returns `purpose` per row).

**Only an "Interested" reply opens a campaign enquiry (DEC-369).** A campaign reply from a number with no open enquiry
opens one only when `WabaEnquiryLinkService::isInterested()` is true: the reply's text (a button's text or a typed
reply) equals one of the setting `whatsapp.interested_replies` (default `["Interested"]`), ignoring case and extra spaces. Other replies stay on the inbox's **Replies** tab with
their campaign. Switch the rule off with `whatsapp.interested_only` = false. The reply-button master is yours: send us the
button texts that mean "interested" and we add them to the setting.

**Event messages to the customer, built switched off (DEC-370).** New `WabaEventMessageService`: booking confirmation,
vehicle received, RC information and delivery congratulations (the delivery photo as the image header).
- Sent from the segment's Sales number (else the default account) with an APPROVED template, once per booking and event,
  and grouped as one date-wise campaign per event, account, template and day (`WabaCampaignService::eventRecipient()`,
  contact source `EVENT`, column `event_code`, migration `2026_12_07_110000_waba_campaign_event_code_dec370`).
- Every event is off: setting `whatsapp.event_messages` (`{on: false, template: ""}` per event). Turn one on only after
  its template is approved by Meta.
- RC information waits until the booking's registration number is filled in (BUG-347). A message added while that
  day's campaign is finishing is still sent (BUG-346).

**Chats expiring within 24 hours (DEC-371).** A dashboard tile (inbox users only, for the chats they may see) lists the
open reply windows waiting for our reply that close soonest; it opens the inbox at `?tab=open&sort=expiry`, and each
open chat shows "closes in N h". `WabaDashboardService::expiringChats()`, `CLOSING_SOON_HOURS`.

**Fixes and patches.**
- The display name in an Internal Chat @mention is now escaped (BUG-348).
- Security patches (lock file only): laravel/framework 12.76.0, guzzlehttp/guzzle 7.17.5, nesbot/carbon 3.15.2.
- The Service claim tables of BMPL's Service work come with their migrations (`2026_12_08_*`) and the models; the claim
  screens are not part of this branch. `database/schema/mysql-schema.sql` is refreshed.

Files: `app/Services/Waba/{WabaCampaignService,WabaEnquiryLinkService,WabaDashboardService,WabaEventMessageService}.php`,
`app/Models/Waba/WabaCampaign.php`, `app/Http/Controllers/Admin/Waba/{WabaCampaign,WabaDashboard,WabaInbox}Controller.php`,
`app/Services/Platform/Notify/BusinessNotifier.php`, `app/Services/Sales/Chat/RecordChatService.php`,
`resources/views/admin/waba/{campaigns,dashboard,inbox}/*`, `config/platform.php`, `config/keyvalue_references.php`;
tests `tests/Feature/Waba/{WabaCampaignPurpose,InterestedReply,WabaEventMessage,WabaExpiringChats}Test.php` (new) and
the campaign, inbox and returning-customer tests.

---

## 07-12-2026 — @mentions only in the Internal Chat, returning customers get a fresh enquiry, Call button

**@mentions only in the Internal Chat; "Team" is now "Internal Chat" (DEC-363).** WhatsApp (WABA) has no group
messaging, so @mentions are taken off the WhatsApp side:
- The chat window's *Chat* tab has no mention list any more, and a text with `@` is an ordinary WhatsApp message. Notes
  on the WhatsApp chat are made with the **Internal note** switch (or when the 24-hour window is closed) and are never
  sent to the customer.
- `ChatService::NO_MENTION_TYPES` (`WA_CHAT`): notes on a WhatsApp chat — in the window and in the inbox's *Internal
  notes* — no longer notify anyone as mentioned (watchers are still told). The inbox note box no longer suggests `@`.
- The second tab is renamed **Internal Chat** (was *Team*). It keeps the @mention list (upline, downline, the enquiry's
  owners), the notification and the bubble's orange `@`. Its lock switch is now labelled **Managers only** (the writer,
  their managers and moderators).
- Files: `app/Services/Platform/Chat/ChatService.php`, `app/Services/Sales/Chat/RecordChatService.php`,
  `resources/views/admin/sales/chat/_panel.blade.php`, `resources/views/admin/partials/record-chat.blade.php`,
  `resources/views/components/chat/composer.blade.php`, `resources/views/admin/waba/inbox/index.blade.php`,
  `public/js/xl-record-chat.js`; test `tests/Feature/Sales/EnquiryTeamAccessTest.php`.

**A returning lost / dropped / delivered customer gets a fresh enquiry (DEC-362).** "One enquiry per number" now
counts only **open** enquiries (active, not Lost / Dropped / Delivered; a booked one is open):
- `WhatsappEnquiryService::existingForMobile()` returns the newest open enquiry; new `isOpen(Enquiry): bool`. Campaign
  pushes (`createCampaignEnquiry()`), incoming replies and the Replies quick enquiry all follow it.
- A chat linked to an enquiry that has closed since is re-linked on the customer's next message (to an open enquiry of
  the number, else a fresh one); the link note names the closed enquiry, which is never changed.
- Files: `app/Services/Sales/Enquiry/WhatsappEnquiryService.php`, `app/Services/Waba/WabaEnquiryLinkService.php`; test
  `tests/Feature/Waba/ReturningCustomerTest.php`.

**Xceler8 Fresh Enquiries: Add enquiry and Call (DEC-361).** The list has an **Add enquiry** button (the standard form,
right `sls.enqr.cr`) and a **Call** button on each row with a valid mobile, which opens the phone's dialer (`tel:`).
New row action `call` in `App\Support\Ui\RowAction`.

No migration in this sync.

---

## 06-12-2026 — WhatsApp-style chat window, team @mentions, WhatsApp Replies, per-user unread count

### Floating chat window on the enquiry page (DEC-357)
- **Looks like WhatsApp:** green header with the customer's initials, name, number and the 24-hour window state;
  chat wallpaper; customer bubbles on the left, ours on the right with time and ticks; date chips (Today / Yesterday /
  date); the team member's name on our messages; round composer with template, attach and send buttons.
- **Two tabs:** *Chat* (the WhatsApp conversation, with the chat's team notes shown in yellow between the messages) and
  *Team* (the enquiry's team chat as a group chat, names in colour, files).
- **@mentions in both tabs:** typing `@` opens a list of the user's upline and downline and the enquiry's consultant,
  CRE and CRM with their upline; the name shows in the text, `@username` is stored and the person is notified.
  In the Chat tab a message with a mention, a message sent with the *Team note* switch, or any message while the
  24-hour window is closed is saved as a **team note** — it is never sent to the customer.
- **Start a chat from the window:** when the number has no conversation yet, pick the account and an approved template
  and send it; templates with an image / video / document header take their file in the window. Attachments (inside
  the 24-hour window) are sent from the window too.
- Routes: `GET admin/sales/chat/{type}/{id}/unread` (`sales.chat.unread`), `POST admin/sales/chat/{type}/{id}/start`
  (`sales.chat.start`, right `waba.winb.mg`). `POST waba/inbox/{code}/attach` answers JSON `{ok}` to a JSON request.
- Service: `RecordChatService::mentionables()`, `mentionNames()`, `mentionHtml()`, `start()`, `unread()`.

### Default first-message template (DEC-358)
- New setting **`whatsapp.first_templates`** (Settings, JSON): which approved template the window offers first.
  Keys from most to least specific: `ENQUIRY.PV` (screen + segment), `PV` (segment), `ENQUIRY` (screen), `*` (any);
  value = the template's name or code. Blank = no default. The default is listed first and marked "default".
- Service: `RecordChatService::firstTemplate($type, $segment)`.

### WhatsApp Replies (DEC-359)
- Inbox tab **Replies**: chats not linked to an enquiry yet (general replies, direct messages). Sales menu
  **WhatsApp Replies**, above Enquiries, opens it (right `waba.winb.mg`).
- **Add enquiry** on such a chat: a pop-up with customer name (WhatsApp profile name prefilled), segment, consultant and
  remarks opens a WhatsApp enquiry (campaign name "WhatsApp direct message") and links the chat (Fresh). When the number
  already has an enquiry, the chat is linked to it instead (Existing) — one enquiry per number.
- Route `POST waba/inbox/{code}/enquiry` (`waba.inbox.enquiry`); service `WabaEnquiryLinkService::openEnquiry()`;
  `WabaInboxService::TABS` and `tabCounts()` include `replies`.

### Unread count per user on the chat bubble (DEC-360)
- The bubble counts only what **the signed-in user** has not seen on that enquiry: customer WhatsApp messages and
  colleagues' team notes (internal notes follow the reporting-chain rule). It turns orange with `@` when a note mentions
  the user. Opening a tab marks it seen for that user only; the Team tab shows the user's unseen notes. A user who never
  opened the chat sees the last 7 days. The inbox and menu counts (the team's shared queue) are unchanged.
- **Migration:** `2026_12_06_100000_create_sales_chat_reads_dec360` — table `xlr8_sales_chat_reads` (model
  `App\Models\Sales\SalesChatRead`, written only by `RecordChatService`). Run `php artisan migrate`.
- Route `POST admin/sales/chat/{type}/{id}/seen` (`sales.chat.seen`, body `tab` = `WA` / `TEAM`); `sales.chat.unread`
  now answers `{unread, whatsapp, team, mentions}`.

### Tests
`tests/Feature/Sales/EnquiryTeamAccessTest.php` (window, mentions, start chat, default template, per-user count),
`tests/Feature/Waba/WhatsappRepliesTest.php` (Replies tab, quick enquiry), `tests/Feature/Waba/WabaInboxTabsTest.php`.

---

## 05-12-2026 — Open enquiry of a mobile (DEC-356)
- `WhatsappEnquiryService::openForMobile($mobile)` (also `WabaEnquiryLinkService::openForMobile()`): `has_open`, the open
  enquiry of each segment (active, not Lost / Dropped / Delivered — a booked one is open) and the number's newest
  conversation with `window_open` / `window_ends_at`. The Duplicate list uses the same stage rule.
- Test: `tests/Feature/Waba/OpenForMobileTest.php`.

## 05-12-2026 — First cut of the current Xceler8 code (DEC-355)
- This branch replaced the 16-11 stand-alone copy with the current Xceler8 code, limited to what the WhatsApp work
  needs (README §1).
