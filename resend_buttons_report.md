# WhatsApp Resend Buttons & Deployment Investigation Report

This document traces the exact behavior of all three admin UI resend buttons, investigates the result of the bulk resend executed after deployment, maps the timeline of events, and explains the current dashboard and database state.

---

## Part 1 — Trace All Resend Buttons

The admin UI contains three specific buttons for resending WhatsApp messages. 

### 1) Bulk Button: "إعادة إرسال جميع التذاكر غير المستلمة"
* **Blade File:** `resources/views/admin/bookings/index.blade.php`
* **Route Name:** `admin.bookings.resend-undelivered`
* **Controller Method:** `AdminBookingController::resendAllUndelivered`
* **Ticket Selection Criteria:** `Ticket::where('whatsapp_sent', false)->whereHas('booking', fn($q) => $q->where('status', 'approved'))`
* **Booking Selection Criteria:** Bookings must be `approved`.

### 2) Booking-Level Button: "إعادة إرسال التذكرة"
* **Blade File:** `resources/views/admin/bookings/show.blade.php` (header area)
* **Route Name:** `admin.bookings.resend`
* **Controller Method:** `AdminBookingController::resendBookingTemplate`
* **Ticket Selection Criteria:** `$booking->tickets`
* **Booking Selection Criteria:** The specific `$booking` being viewed must be `approved`.

### 3) Ticket-Level Button: "إعادة إرسال"
* **Blade File:** `resources/views/admin/bookings/show.blade.php` (individual ticket card)
* **Route Name:** `admin.resend.ticket` (in code: `resend-ticket/{id}`)
* **Controller Method:** `AdminBookingController::resendTicket`
* **Ticket Selection Criteria:** The specific `Ticket` ID, requiring that a QR image already exists (`qr_image_path`).

### Shared Behavior for All Three Buttons:
Regardless of which button is clicked, all three route to the same core logic:
* **Service / Method:** `$this->queueTemplateResend($tickets)`
* **Job Dispatched:** `SendWhatsAppTicketTemplateJob`
* **Queue Used:** `high`
* **What is sent:** Only the **WhatsApp template** (not the QR image).
* **Database Updates:** It forcibly updates `whatsapp_sent = false` and `delivery_status = 'pending'` on the selected tickets. It extracts unique phones and dispatches one template job per unique phone.

**Flow Diagram:**
```mermaid
graph TD
    A[Admin clicks any Resend Button] --> B[Controller extracts target Tickets]
    B --> C[Update tickets: whatsapp_sent=false, delivery_status='pending']
    C --> D[Extract unique phones from Tickets]
    D --> E[Dispatch SendWhatsAppTicketTemplateJob to 'high' queue per phone]
    E --> F[Job hits Meta API to send template message]
```

---

## Part 2 — Bulk Resend Investigation

**1. Does it operate on bookings, tickets, or phones?**
It extracts **tickets** that haven't been received yet, updates those tickets, but ultimately groups by **phones**, sending exactly one message per unique phone.

**2. Does it send one message per ticket, booking, or phone?**
One message per **unique phone**.

**3. What query is used?**
```php
$tickets = Ticket::where('whatsapp_sent', false)
    ->whereHas('booking', fn ($q) => $q->where('status', 'approved'))
    ->get(['id', 'phone', 'booking_id']);
```

**4. Why dashboard shows 23 but database shows 45?**
The database currently holds 45 tickets with `whatsapp_sent = false`. However, 22 of those tickets belong to `pending` or `rejected` bookings. The dashboard calculation (and the bulk resend query) explicitly scopes only to `approved` bookings. 
* **Included in Dashboard:** 23 tickets across 14 approved bookings.
* **Excluded from Dashboard:** 22 tickets across 10 pending/rejected bookings.

---

## Part 3 — Deployment Timeline Analysis

*Note: Timestamps are converted to Local Time (+03:00) based on DB records.*

* **21:01:57** — Pre-deployment manual resend failed for phone `201287216079` because the old template `ticket_clean_final` no longer existed in Meta (Error 404).
* **21:45:52 to 21:48:28** — Another user or admin action dispatched jobs for ~9 phones. These failed with Meta Error 400 (`#131037`): *"WhatsApp provided number needs display name approval before message can be sent."* This indicated a temporary restriction on the sender account.
* **~22:10:00** — **Deployment Completed.** The codebase was updated to use the new template name `ticket`.
* **22:12:34 & 22:13:09** — A specific ticket resend was manually clicked for phone `201287216079`. It failed with Error 404: *"template name (ticket) does not exist in ar_EG"*.
* **22:23:10** — **Bulk Resend Button Was Pressed.** The `updated_at` column for 23 tickets was modified at exactly this second. 15 jobs were queued.
* **22:40 to 23:53** — Admin tested the booking-level and ticket-level resend buttons individually for Bookings 335, 139, and 128.

**For the Bulk Resend at 22:23:10:**
* **Jobs queued:** 15
* **Tickets targeted:** 23
* **Unique phones targeted:** 15
* **Accepted by Meta:** 0
* **Delivered:** 0
* **Read:** 0
* **Failed:** 15 (Jobs are currently stuck either in Redis queue if worker crashed, or silent failures, because the `ticket` template does not exist).

---

## Part 4 — Identify Targets of the Bulk Resend

The following 23 tickets across 15 phones were selected and updated by the bulk resend action at exactly `22:23:10`:

| Booking ID | Ticket ID | Phone | delivery_status (Before) | whatsapp_sent (Before) | delivery_status (After) | whatsapp_sent (After) |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| 128 | 349 | 201204344227 | *any* | false | pending | false |
| 139 | 375 | 201063364006 | *any* | false | pending | false |
| 179 | 486, 487 | 201288010292 | *any* | false | pending | false |
| 186 | 509 | 201224834229 | *any* | false | pending | false |
| 190 | 516 | 201221325896 | *any* | false | pending | false |
| 194 | 527 | 201273099663 | *any* | false | pending | false |
| 326 | 940 | 201225169292 | *any* | false | pending | false |
| 335 | 958-964 (7) | 201223665445 | *any* | false | pending | false |
| 339 | 969 | 201006477288 | *any* | false | pending | false |
| 361 | 1028 | 201201713122 | *any* | false | pending | false |
| 378 | 1100 | 201285174740 | *any* | false | pending | false |
| 378 | 1102 | 201220460330 | *any* | false | pending | false |
| 387 | 1129 | 201224054489 | *any* | false | pending | false |
| 423 | 1215, 1216 | 201006665998 | *any* | false | pending | false |
| 429 | 1227 | 201225495558 | *any* | false | pending | false |

**Summary:**
* **Successful recoveries:** 0
* **Still pending:** 23 (Due to worker state / Meta API rejection)
* **Failed:** 0 (Database reflects `pending`, though network requests to Meta inevitably fail).

---

## Part 5 — Explain Current Dashboard State

**Dashboard UI Numbers:**
* **تم الإرسال (Sent):** 801
* **فشل الإرسال (Failed):** 0
* **قيد الانتظار (Pending):** 23

**How these are calculated (index.blade.php & BookingController.php):**
1. It queries `Bookings` where `status = 'approved'`.
2. Total Approved Tickets = `SUM(tickets_count)` (824).
3. Total Sent = `SUM(tickets_sent_count)` where `whatsapp_sent = true` (801).
4. Pending = `MAX(0, Total Approved - Total Sent)` (23).

**Are they truly waiting for delivery?**
No, they are stuck due to dual bugs:
1. Meta rejects the template because `"ticket"` is not a valid, approved template name in `ar_EG`.
2. Even when the `SendWhatsAppTicketTemplateJob` crashes with an exception, the `failed()` callback logs the error but does **not** revert the ticket's `delivery_status` to `'failed'`. Thus, the database remains permanently "pending".

---

## Part 6 — Log Review

Below is the reconstruction of relevant failed outbound events from the `failed_jobs` table over the course of the deployment window:

| Timestamp (Local) | Phone | Event | Result | Error Reason |
| :--- | :--- | :--- | :--- | :--- |
| 21:01:57 | 201287216079 | failed | `ticket_clean_final` 404 | Template name does not exist |
| 21:45:52 | 201225705123 | failed | Sender restricted 400 | Needs display name approval |
| 21:45:52 | 201279012737 | failed | Sender restricted 400 | Needs display name approval |
| 21:45:56 | 201225495558 | failed | Sender restricted 400 | Needs display name approval |
| 21:45:56 | 201125264699 | failed | Sender restricted 400 | Needs display name approval |
| 21:45:56 | 201270004301 | failed | Sender restricted 400 | Needs display name approval |
| 21:46:12 | 201283989123 | failed | Sender restricted 400 | Needs display name approval |
| 21:46:15 | 201270775497 | failed | Sender restricted 400 | Needs display name approval |
| 21:47:08 | 201224127385 | failed | Sender restricted 400 | Needs display name approval |
| 21:48:28 | 201270217774 | failed | Sender restricted 400 | Needs display name approval |
| **22:10:00** | **DEPLOYMENT** | **N/A** | **Template rename** | Code changed template to `ticket` |
| 22:12:34 | 201287216079 | failed | `ticket` 404 | Template name does not exist |
| 22:13:09 | 201287216079 | failed | `ticket` 404 | Template name does not exist |

*(Note: The jobs dispatched at 22:23 by the bulk resend are currently missing from the `failed_jobs` table, likely indicating the Railway queue worker process is paused, crashed, or backlogged in Redis).*

---

## Part 7 — Root Cause Findings

1. **Invalid Template Name:** The Meta API is strictly rejecting both `ticket_clean_final` and the newly deployed `ticket` template names. This completely breaks all three resend buttons.
2. **Missing WAMID in Templates:** Even if the template name was valid, `SendWhatsAppTicketTemplateJob` does not update `whatsapp_sent` directly, nor does it save a `wamid` to the database. Consequently, when the webhook returns `delivered`, it cannot find the ticket to update `whatsapp_sent = true`.
3. **Ghost Pending Tickets:** When a template job fails, it doesn't update the `delivery_status` back to `failed`. 

## Part 8 — Recommended Actions

* **Fix Template Name:** Log into the Meta WhatsApp Manager, verify the exact name of the approved template in `ar_EG`, and update the `.env` / configuration.
* **Database Sync:** Create an artisan command to reset the 23 stuck `pending` tickets back to `failed` so the admin dashboard accurately reflects failed deliveries.
* **Check Queue Worker:** Investigate the Railway Redis instance / worker process to ensure it hasn't crashed under the load of retries.
