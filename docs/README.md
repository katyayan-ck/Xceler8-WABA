# Xceler8 WABA — features and developer guides

Xceler8 WABA is a stripped edition of BMPL's dealership system. It holds the organisation and vehicle masters (read
only) and the enquiry data for **WhatsApp campaigns**.

## Developer guides
| Guide | For |
|---|---|
| [whatsapp-enquiry-service.md](whatsapp-enquiry-service.md) | `WhatsappEnquiryService`: create / update / assign / follow up / change the status of WhatsApp campaign enquiries, and read a saved filter's contacts (name + mobile) as JSON |
| [enquiry-audience.md](enquiry-audience.md) | `EnquiryAudienceService`: the saved enquiry filters (campaign audiences), every field of an audience, chunked reads for large audiences |
| [whatsapp-integration-dev-guide.md](whatsapp-integration-dev-guide.md) | Everything added on 16-11-2026: set-up, `waba_id()`, `createCampaignEnquiry()`, the list screens and the `waba:send` hook, test logins, the minimal database, tests, file map, troubleshooting |
| [demo-enquiry-screens.md](demo-enquiry-screens.md) | The three Sales → Enquiries list screens on demo data: what works, the demo JSON, and the integration points (`createCampaignEnquiry()`, the `waba:send` event) |

## Features
### Admin panel (`/admin`)
| Area | What it does |
|---|---|
| Sign-in | Username + password; the account locks after repeated wrong passwords; idle lock screen |
| Dashboard | The signed-in user's details |
| My account | Profile, photo, password, signed-in browsers / devices, read-only view of own permissions and data scope |
| My communications | The user's own notifications and messages |
| Foundation | Branch, Location, Department, Division, Designation, User: **read-only** paginated lists |
| Vehicles Info | Segment, Sub Segment, Vehicle Model, Variant: **read-only** paginated lists |
| Sales → Enquiries → WhatsApp Campaign Enquiries | The main app's list screen: pushed WhatsApp campaign enquiries on top of 120 demo rows; smart search, column filters and sort, header chooser, Excel / PDF export, row actions (View, Send = integration point) and a read-only view page ([demo-enquiry-screens.md](demo-enquiry-screens.md)) |
| Sales → Enquiries → Unassigned Quick Enquiries | The same screen on 85 demo OEM quick enquiries without a consultant |
| Sales → Enquiries → Unassigned Long Enquiries | The same screen on 85 demo OEM long enquiries without a consultant |
| Sales → Enquiries → Enquiry Filter | Filter all enquiries with 15 cascading multi-select filters and a date range (live count). Campaign managers save filter combinations by name; these are the campaign audiences |
| Vehicles Info → Segments | Also shows each segment's Sales / Service / Insurance WhatsApp number ID (`waba_id()`); the row's Edit icon (`veh.seg.ed`) changes only those three IDs |

The Foundation and Vehicles lists have no export and no row actions, except the segments' Edit icon for the WhatsApp
number IDs (owner 16-11). The three enquiry lists keep the main app's
toolbar and actions, on demo data (owner 16-11). Enquiries are created and changed only through
`WhatsappEnquiryService` (no enquiry forms).

### Permissions
| Permission | Allows |
|---|---|
| `sls.enqr.vw` | Open the enquiry lists |
| `sls.wcmp.mg` | Manage saved filters (campaign audiences); read audiences in code |
| `sls.wcmp.broadcast` | Read audiences in code (for the person sending a blast) |
| `org.entity.mg`, `org.user.vw`, `veh.seg.vw`, `veh.mdl.vw`, `veh.var.vw` | The Foundation / Vehicles lists |

Roles are designations, and the superadmin role passes every check. There is no screen to edit users or grants:
create the admin with `php artisan waba:admin`, and grant permissions to a role in `php artisan tinker` (see the main
README).

### Mobile API (`/api/v1`, Sanctum tokens)
OTP sign-in, devices, notifications / alerts, messages, entity history, documents, system settings, vehicle compare, and
the communications webhook (`/api/webhooks/comms/{channel}`). Every answer uses one response envelope (`ApiResponse`).

## Set-up
See the [main README](../README.md): requirements, importing the shared database dump, the `waba:admin` account,
running the tests and troubleshooting.
