# Production Investigation Report

## 1. Exact Source of the Dashboard Number (23)

The dashboard count "إعادة إرسال جميع التذاكر غير المستلمة (23)" is calculated directly in the Blade view, specifically in `resources/views/admin/bookings/index.blade.php` (around line 40). 

**Exact Code Path:**
```php
$bkApprovedCol = $bookings->where('status', 'approved');
$ticketsSent   = (int) $bkApprovedCol->sum('tickets_sent_count');
$bkTickets     = (int) $bookings->where('status', 'approved')->sum('tickets_count');
$undeliveredTicketsCount = max(0, $bkTickets - $ticketsSent);
```
The view calculates the sum of all tickets across **only approved bookings**, then subtracts the sum of all tickets that have `whatsapp_sent = true` across those same approved bookings.

## 2 & 3. Reproducing the Calculation & Database Reality

When running direct database queries without joining the `bookings` table, there are **45 pending tickets** across **24 bookings**. 

However, the dashboard logic deliberately ignores tickets attached to `pending` or `rejected` bookings because those bookings should not receive WhatsApp tickets. 

If we apply the same exclusion rule (`bookings.status = 'approved'`) to the direct database queries, the numbers match exactly:
* **Approved** bookings with unsent tickets: 14 bookings
* Total tickets inside those 14 bookings: 23 tickets

**The 14 Excluded Bookings (Pending / Rejected):**
The database contains 22 unsent tickets across 10 non-approved bookings which are hidden from the dashboard count:
* **Pending:** Booking 442 (1 ticket), Booking 441 (4 tickets)
* **Rejected:** Bookings 137, 171, 209, 240, 304, 370, 402, 403 (17 tickets combined)

**The 14 Included Bookings (Approved):**
The 23 tickets shown on the dashboard belong to these exact Booking IDs:
* **128, 139, 179, 186, 190, 194, 326, 335, 339, 361, 378, 387, 423, 429.**

## 4 & 7. Bulk Resend-All Behavior and Query Analysis

**Code executed upon clicking the button:**
* **Controller Method:** `AdminBookingController::resendAllUndelivered()`
* **Query Executed:**
  ```php
  Ticket::where('whatsapp_sent', false)
      ->whereHas('booking', fn ($q) => $q->where('status', 'approved'))
  ```
* **Queue Job:** `SendWhatsAppTicketTemplateJob` (Dispatched per unique phone number)
* **Template Name Used:** `config('whatsapp.ticket_template')` (Currently evaluated as `"ticket"`)

**What Happened in Production:**
When the bulk button was pressed, the controller found the 23 targeted tickets, updated their local `delivery_status` to `'pending'`, and dispatched 14 jobs (one for each unique phone number) to the `high` queue. 

**All 14 jobs failed.**

| Booking ID | Phone | Template Accepted | Delivered | Read | Failed |
| :--- | :--- | :--- | :--- | :--- | :--- |
| 128 | 201204344227 | No (404) | No | No | Yes |
| 139 | 201063364006 | No (404) | No | No | Yes |
| 179 | 201288010292 | No (404) | No | No | Yes |
| 186 | 201224834229 | No (400)* | No | No | Yes |
| ... | ... | ... | ... | ... | ... |
*(Note: some failed due to 400 "needs display name approval")*

## 5. Current Production Health

By Tickets:
* **delivered:** 181
* **read:** 246
* **sent:** 374
* **pending:** 45 (23 approved, 22 pending/rejected)
* **failed:** 0

By Distinct Bookings:
* **delivered:** 79 bookings
* **read:** 96 bookings
* **sent:** 134 bookings
* **pending:** 24 bookings

## 6. Hidden Filters

The dashboard has exactly one core exclusion rule: **`status = 'approved'`**.
It strictly ignores tickets associated with `pending` or `rejected` bookings.

## Conclusion: Bug Discovered

**Root Cause of Resend Failure:**
The recent request to change the template name from `ticket_clean_final` to `ticket` caused a hard failure. The Meta API rejected the jobs with:
`(#132001) Template name does not exist in the translation ... details: template name (ticket) does not exist in ar_EG`

Additionally, because `SendWhatsAppTicketTemplateJob::failed()` does not revert the database rows, the 23 tickets remain visibly stuck as `pending` rather than `failed` in the database, though they still show up under the dashboard's "23 unsent" count because their `whatsapp_sent` flag is still `false`.

**Recommended Fixes:**
1. Revert `config('whatsapp.ticket_template')` back to `"ticket_clean_final"` (or whatever the active, approved template name is in the Meta dashboard).
2. Manually run an artisan script to change the 23 stuck tickets from `delivery_status = 'pending'` back to `failed` so the system state is accurate.
