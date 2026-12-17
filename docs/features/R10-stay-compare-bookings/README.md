# R10 — Accommodation Finder and Booking Management

**Owner:** Ramisa Faria (24101084) · **Branch:** `feature/Ramisa`

> SRS R10: Filters stays by price, rating, distance, amenities, and property type, with map search and price
> pins. Saves booking records with confirmation number, dates, status (planned, confirmed, cancelled), and
> cancellation-deadline reminders.

## How R10 builds on the existing stay code

Stay search, its filters, the map with price pins and the My bookings page were built first, in the R9 package
(`StaySearchService`, `AccommodationController`, `StaySearch.jsx`, `Bookings.jsx`). R10 adds the parts that turn
that search into choosing and booking a stay:

- **Stay policies** (`stay_policies`): room capacity, cleaning fee, tax, check-in and check-out times, the
  free-cancellation window and whether you pay at the property. A stay without its own row uses the typical
  policy for its property type (`config/stays.php`). `StayPolicySeeder` gives each demo stay its own policy;
  about one in five is non-refundable.
- **Full price breakdown** for dates, guests and rooms: nights, rooms needed for the group (e.g. 6 guests in an
  apartment for 4 → 2 units), room cost, cleaning fee, taxes, total, per night and per person.
- **Cancellation and payment**: free cancellation until N days before check-in (or "non-refundable", or "free
  cancellation has ended" for close dates). Payment is due at check-in (pay at the property), when free
  cancellation ends, or within a day for non-refundable stays.
- **Shortlist** (`stay_shortlist_items`): ☆ Shortlist on the stay search keeps a stay with its dates and party.
  Shortlists can belong to a trip (an R7 budget); group-trip members (R16) see the trip's shortlist, and owners
  and editors can add or remove stays.
- **Side-by-side comparison** of 2 to 4 stays for the same dates and party: every price line, rating, distance
  from the centre, cancellation, payment, check-in times and an amenity matrix, with highlights for cheapest,
  best rated, closest to the centre and most amenities.
- **Booking a stay** saves a booking record with the total price, guests, check-in/out times, status (planned or
  confirmed), confirmation number, **cancellation deadline and payment date**. R18 then sends the
  cancellation-deadline and payment reminders for it.
- **Room availability**: each stay sells a number of rooms (or hostel beds) per night. A booking takes its rooms
  on every night it covers; the busiest night decides how many are left, and the check-out day is free again.
  Quotes show "N of M rooms left" or "Fully booked", and booking more rooms than are left is refused. Bookings of
  one stay are made one at a time (a row lock), so two travelers cannot take the last room.
- **Cancel or change a booked stay** under the rules it was booked with (a snapshot in `stay_booking_details`):
  free until the deadline; after it, the first night (rooms × price, with tax); non-refundable = the full price;
  no cancelling once the stay has started. Dates, guests or rooms can change only while free cancellation is open:
  the stay is re-priced, rooms are re-checked (its own rooms are not counted against it), and the new deadlines
  move R18's reminders.
- **Travel Agent (SRS actor for R10)**: a traveler registers as an agent (agency name and licence number;
  `users.role = travel_agent`; an administrator cannot). An agent lists stays with their own price, rooms,
  capacity, tax, cleaning fee, check-in times, cancellation window and payment rule; a listing must be within
  50 km of its destination. Listings appear in the stay search at once. Agents edit or remove only their own
  stays, cannot drop the room count below what is already booked, cannot remove a stay with upcoming bookings,
  and see the bookings of their stays.

## Setup

```
cd backend
php artisan migrate
php artisan db:seed --class=StayPolicySeeder   # after AccommodationSeeder
```

Without the seeder every stay uses its type's typical policy, so the pages still work.
To try the Travel Agent pages, open Travel → Compare & manage → "List your stays" and register as an agent.

## MVC files in this package

| Layer | Files |
|---|---|
| Model | `backend/app/Models/StayPolicy.php`, `StayShortlistItem.php`, `StayBookingDetail.php`, `TravelAgent.php` |
| | Migrations `2026_11_30_100000_create_stay_policies_table.php`, `…100100_create_stay_shortlist_items_table.php`, `…100200_create_travel_agents_table.php` (also `accommodations.agent_id`, `stay_policies.total_rooms`), `…100300_create_stay_booking_details_table.php` |
| | `backend/app/Services/StayQuoteService.php` (price breakdown, deadlines, comparison), `StayAvailabilityService.php` (rooms left), `StayBookingService.php` (book, cancel, change dates), `backend/config/stays.php`, `backend/database/seeders/StayPolicySeeder.php` |
| Controller | `backend/app/Http/Controllers/Api/StayComparisonController.php` (quote, compare, book), `StayShortlistController.php`, `StayBookingController.php` (cancel, change), `AgentController.php` |
| | Form Requests: `StayQuoteRequest`, `CompareStaysRequest`, `BookStayRequest`, `StoreShortlistItemRequest`, `UpdateShortlistItemRequest`, `ChangeStayDatesRequest`, `BecomeAgentRequest`, `AgentStayRequest`; `backend/app/Policies/StayShortlistItemPolicy.php`; `backend/app/Http/Middleware/EnsureUserIsTravelAgent.php` |
| View | `frontend/src/pages/StayShortlist.jsx` (shortlist, comparison table, booking, booked stays), `AgentListings.jsx` (Travel Agent), `frontend/src/stayFormat.js` |
| Tests | `backend/tests/Feature/StayQuoteApiTest.php` (12), `StayShortlistApiTest.php` (8), `StayBookingManagementTest.php` (9), `TravelAgentApiTest.php` (7) |

Shared files touched (appended edits only): `backend/routes/api.php` (one R10 block), `frontend/src/App.jsx`
(2 imports, 2 routes), `frontend/src/components/TravelTabs.jsx` ("Compare & manage" tab, and "My listings" for
agents), `frontend/src/pages/StaySearch.jsx` (a ☆ Shortlist button). Bookings made with the generic "Save booking"
button (R9 code) are records the traveler typed in, so they are not counted for availability and are managed on
My bookings, not here.

## API (all need a login)

| Method | URL | Purpose |
|---|---|---|
| GET | `/api/stays/{id}/quote?check_in=2026-12-10&check_out=2026-12-13&guests=2&rooms=1` | Price breakdown, cancellation and payment |
| GET | `/api/stay-compare?ids[]=1&ids[]=2&check_in=…&check_out=…&guests=2` | Compare 2 to 4 stays |
| POST | `/api/stays/{id}/book` | `{check_in, check_out, guests, rooms?, status, confirmation_number?, budget_id?}` |
| GET | `/api/stay-shortlist?budget_id=` | My shortlist, or a trip's shortlist |
| POST / PUT / DELETE | `/api/stay-shortlist`, `/api/stay-shortlist/{id}` | Add (or update the same stay), change dates and guests, remove |
| GET | `/api/stay-bookings` | My booked stays with their cancellation terms |
| GET | `/api/stay-bookings/{booking}/cancellation` | What cancelling costs now (`free`, `first_night`, `non_refundable`) |
| POST | `/api/stay-bookings/{booking}/cancel` | Cancel under those terms |
| PUT | `/api/stay-bookings/{booking}/dates` | New dates, guests or rooms (while free cancellation is open) |
| GET / POST | `/api/agent/profile` | Agent status; register as a travel agent |
| GET / POST / PUT / DELETE | `/api/agent/stays`, `/api/agent/stays/{id}` | An agent's own listings and their policies (agents only) |
| GET | `/api/agent/bookings` | Bookings of the agent's stays (agents only) |

Stay listings and their policies are demo data, not live hotel prices.
