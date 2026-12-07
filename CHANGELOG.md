# Changelog — branch `xlrm-edition`

Newest first. Each sync is one commit `chore(sync): xlrm <commit>`; the file `EDITION` names the Xceler8 commit. The
reference in brackets is BMPL's decision number, for questions about a change.

After pulling a sync: `composer install`, `npm ci && npm run build`, `php artisan migrate --force`,
`php artisan optimize:clear`, `php artisan queue:restart` (see README §2 *Updating an installation*).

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
