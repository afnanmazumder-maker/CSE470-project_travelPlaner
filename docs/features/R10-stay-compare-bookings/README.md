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

## Setup

```
cd backend
php artisan migrate
php artisan db:seed --class=StayPolicySeeder   # after AccommodationSeeder
```

Without the seeder every stay uses its type's typical policy, so the pages still work.

## MVC files in this package

| Layer | Files |
|---|---|
| Model | `backend/app/Models/StayPolicy.php`, `StayShortlistItem.php` |
| | `backend/database/migrations/2026_11_30_100000_create_stay_policies_table.php`, `…100100_create_stay_shortlist_items_table.php` |
| | `backend/app/Services/StayQuoteService.php` (price breakdown, deadlines, comparison), `backend/config/stays.php`, `backend/database/seeders/StayPolicySeeder.php` |
| Controller | `backend/app/Http/Controllers/Api/StayComparisonController.php` (quote, compare, book), `StayShortlistController.php` |
| | Form Requests: `StayQuoteRequest`, `CompareStaysRequest`, `BookStayRequest`, `StoreShortlistItemRequest`, `UpdateShortlistItemRequest`; `backend/app/Policies/StayShortlistItemPolicy.php` |
| View | `frontend/src/pages/StayShortlist.jsx` (shortlist, comparison table, booking), `frontend/src/stayFormat.js` |
| Tests | `backend/tests/Feature/StayQuoteApiTest.php` (12), `StayShortlistApiTest.php` (8) |

Shared files touched (appended edits only): `backend/routes/api.php` (one R10 block), `frontend/src/App.jsx`
(1 import, 1 route), `frontend/src/components/TravelTabs.jsx` ("Shortlist & compare" tab),
`frontend/src/pages/StaySearch.jsx` (a ☆ Shortlist button).

## API (all need a login)

| Method | URL | Purpose |
|---|---|---|
| GET | `/api/stays/{id}/quote?check_in=2026-12-10&check_out=2026-12-13&guests=2&rooms=1` | Price breakdown, cancellation and payment |
| GET | `/api/stay-compare?ids[]=1&ids[]=2&check_in=…&check_out=…&guests=2` | Compare 2 to 4 stays |
| POST | `/api/stays/{id}/book` | `{check_in, check_out, guests, rooms?, status, confirmation_number?, budget_id?}` |
| GET | `/api/stay-shortlist?budget_id=` | My shortlist, or a trip's shortlist |
| POST / PUT / DELETE | `/api/stay-shortlist`, `/api/stay-shortlist/{id}` | Add (or update the same stay), change dates and guests, remove |

Stay listings and their policies are demo data, not live hotel prices.
