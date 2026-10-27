# OndeVai – Testing

## Automated tests

| Kind | Command | What it covers |
|---|---|---|
| Unit (PHPUnit) | `vendor/bin/phpunit --testsuite Unit` | Validation rules, router, CSRF, request codes, status and expiry, feed, distance, checklist and till rules (no database) |
| Integration (PHPUnit) | `vendor/bin/phpunit --testsuite Integration` | Database constraints, seed data, account, request, help and till services, and a real two-helper race, against the Neon **test** branch |
| End-to-end (Playwright) | `npx playwright test` | Critical flows in a real browser, at desktop size and 360 px phone width |

Run PHPUnit and Playwright one after the other: both reset the test branch.

## Manual checks

How to use: start the app with `php -S localhost:8000 -t public` (dev branch, after `php bin/db.php reset`),
do each check on desktop **and** at 360 px width (F12 → Ctrl+Shift+M), and fill in the actual result and the date.
Demo logins: `fernanda@example.com`, `ines@example.com`, `rui@example.com`, `marta@example.com`, password `ondevai`.

### Flow 1 – Accounts (US-01, US-11)

| # | Check | Expected result | Actual result | Date |
|---|---|---|---|---|
| 1.1 | Open `/` while logged out | Landing page with heading, "How it works" in 3 steps, buttons "Create an account" and "Log in" | As expected | 27/10/2026 |
| 1.2 | Register with valid data (postcode typed as 4450068) | Dash appears after 4 digits; account created; dashboard "Hello, …" with a welcome message | As expected | 27/10/2026 |
| 1.3 | Register with an email that already exists (other letter case) | Error under Email; other values kept; password field empty | As expected | 27/10/2026 |
| 1.4 | Register with a 4-character password | Error "Use at least 5 characters." under Password | As expected | 27/10/2026 |
| 1.5 | Register with an address Nominatim cannot find | Account still created; notice says the usual Continente is used as location | As expected | 27/10/2026 |
| 1.6 | Log in with a wrong password, then with an unknown email | Both show the same message "Wrong email or password." | As expected | 27/10/2026 |
| 1.7 | Log in as Fernanda | Dashboard; navigation shows My requests, Profile, Log out | As expected | 27/10/2026 |
| 1.8 | While logged in, open `/login` and `/register` | Redirected to the dashboard | As expected | 27/10/2026 |
| 1.9 | Log out, then open `/dashboard`, `/profile`, `/requests` | Each redirects to the log-in page with "Please log in to continue." | As expected | 27/10/2026 |
| 1.10 | Profile: change name and usual Continente | "Your profile has been saved."; new name in the dashboard greeting | As expected | 27/10/2026 |
| 1.11 | Profile: link card `2720004815162` (Inês's card) | Error "This card is already linked to another account." | As expected | 27/10/2026 |
| 1.12 | Profile: link a 12-digit card, and a valid card with phone `912345678` | Error about 13 digits; error "Start with + and the country code…" | As expected | 27/10/2026 |
| 1.13 | Profile: link `2720 1111 22223` with `+351 912 345 678`, then remove it | "Linked: card ending in 2223"; after removing, the link form is back | As expected | 27/10/2026 |
| 1.14 | Keyboard only: Tab through register and log in | Visible focus outline on every field and button; "Skip to content" appears first | As expected | 27/10/2026 |

### Flow 2 – Requests, requester side (US-02/03, US-04, US-05, US-06, US-14, US-22, US-28)

| # | Check | Expected result | Actual result | Date |
|---|---|---|---|---|
| 2.1 | As Fernanda, open New request | One item row; usual Continente checked; "Everyone" checked; her two groups listed | As expected | 27/10/2026 |
| 2.2 | Type a brand in item 1 | "If this brand is not available" appears; it disappears again when the brand is cleared | As expected | 27/10/2026 |
| 2.3 | "+ Add item" twice, then "Remove" on item 2 | Rows are renumbered Item 1, Item 2; Remove is hidden when one row is left | As expected | 27/10/2026 |
| 2.4 | Post without items, stores, deadline and visibility | Errors next to each part; entered values kept | As expected | 27/10/2026 |
| 2.5 | Deadline date in the past, and more than 7 days ahead | "must be in the future" / "at most 7 days from now" | As expected | 27/10/2026 |
| 2.6 | Estimated total `0`, then `12,50` | Error "more than €0"; with 12,50 the detail shows €12.50 | As expected | 27/10/2026 |
| 2.7 | Post a valid request with 2 items, one with "Only this brand" | Detail page: "Waiting for a helper", items with brand rules, stores, deadline, 8-character code without 0/O/1/I | As expected | 27/10/2026 |
| 2.8 | Open My requests | New request under Active with status in words, item count, deadline, stores; closed request under Past | As expected | 27/10/2026 |
| 2.9 | Open the closed seed request (FRN2M8WD) | Timeline fully done up to Closed; "€23.47 ✓ verified by Continente" | As expected | 27/10/2026 |
| 2.10 | Cancel request → "No, keep it" | Back on the detail page, still "Waiting for a helper" | As expected | 27/10/2026 |
| 2.11 | Cancel request → "Yes, cancel request" | "Your request has been cancelled."; status Cancelled; Cancel button gone; request under Past | As expected | 27/10/2026 |
| 2.12 | As Inês, open `/requests/1` (Fernanda's) | "This request does not exist." (404) | As expected | 27/10/2026 |
| 2.13 | Expiry: in the Neon SQL editor (dev) set an open request's deadline to the past, then open My requests | The request shows "Expired" under Past | As expected | 27/10/2026 |
| 2.14 | Keyboard only: create a request with two items | Every field, Add/Remove and checkbox reachable with Tab; focus visible | As expected | 27/10/2026 |
| 2.15 | New request: look at the store list | Continente Bom Dia Cufra (Av. da Boavista), Continente Bom Dia Porto Mota Pinto, Continente Bom Dia Via Rápida, Continente Matosinhos | As expected | 27/10/2026 |
| 2.16 | Type the date as digits `02112026` and the time as `1800` | Fields show `02/11/2026` and `18:00`; after posting, the detail shows Monday 2 November 2026, 18:00 | As expected | 27/10/2026 |
| 2.17 | Type the date `2/11/2026` (one-digit day with your own slash); then `31/02/2026`; then time `25:00` | `02/11/2026`; error "This date does not exist…"; error "Enter the time as hh:mm (24-hour clock)…" | As expected | 27/10/2026 |
| 2.18 | Open request → "Edit request": change a quantity, add an item, change the time, "Save changes" | "Your changes have been saved."; detail shows the changes; request code unchanged | As expected | 27/10/2026 |
| 2.19 | Open the closed request (FRN2M8WD), and type `/requests/4/edit` in the address bar | No "Edit request" button; the edit URL returns to the detail with "This request can no longer be changed." | As expected | 27/10/2026 |

### Flow 3 – Helping (US-07/08, US-09, US-10, US-12, US-13, US-16 delivered)

Start with fresh demo data: `php bin/db.php reset`. Use two browsers (or one normal and one private window) to be Fernanda and Inês at the same time.

| # | Check | Expected result | Actual result | Date |
|---|---|---|---|---|
| 3.1 | As Inês, open Help | "I am going to" shows Continente Matosinhos; tab My groups shows Fernanda and Rui (nearest first) with "x.x km from Continente Matosinhos", item count, estimate, deadline, stores; Fernanda's card shows "★ 5.0 · 1 rating" | | |
| 3.2 | Tab "All open requests" | Marta's and Rui's public requests; a request without estimate says "no estimate" | | |
| 3.3 | Choose another store (Cufra) → Show requests | Only requests that allow Cufra; distances from Cufra | | |
| 3.4 | Look for any street address in the feed and on the request detail | No address anywhere before accepting | | |
| 3.5 | As Marta, open Help, and type `/help/requests/1` in the address bar | Fernanda's and Rui's group-only requests are not in her feed; the URL gives "This request does not exist or is no longer open." (404) | | |
| 3.6 | As Marta, look for her own request in Help | Her own requests never appear in her feed | | |
| 3.7 | As Inês, open a request → "Accept whole list" | Task page with Fernanda's address, postcode and the request code; the task is in Tasks | | |
| 3.8 | As Fernanda, open that request | Status "Accepted by a helper"; "Your helper: Inês Almeida ★ 5.0 · 1 rating"; no Edit or Cancel button | | |
| 3.9 | Two browsers as Inês and Rui on the same open request; both press "Accept whole list" | One gets the task; the other sees "Someone else just accepted this request." | | |
| 3.10 | As Fernanda, try `/requests/<id>/edit` of the accepted request | Back on the detail page with "This request can no longer be changed." | | |
| 3.11 | Task page: save the checklist with one item not chosen | The counter shows how many items are handled (e.g. "2 of 4 items handled"); no "Go to the till" yet | | |
| 3.12 | Item with "Only this brand" or without brand | No "Other brand taken" option for it | | |
| 3.13 | Complete the checklist → "Go to the till" | Till page labelled "Continente till – simulation", request code already filled in, card empty | | |
| 3.14 | Till: Rui's card `2720002342108`; a store the request does not allow; amount `0` | Each refused with its own message next to the field; nothing paid | | |
| 3.15 | Till: Inês's card `2720004815162`, allowed store, amount `12,34` | Receipt "Payment registered" €12.34, card ending in 5162; task shows "verified by Continente"; Fernanda sees "Bought" and "€12.34 ✓ verified by Continente" | | |
| 3.16 | Pay the same code again at the till | "This request has already been paid." | | |
| 3.17 | As Marta (no card): accept Rui's public request, complete the checklist | Task page asks for the amount, with "Not verified – no points for this delivery." | | |
| 3.18 | Marta enters `9,99` | Status Bought; "not verified, no points" for Marta and for Rui | | |
| 3.19 | "Mark as delivered" | "Marked as delivered."; the requester sees status Delivered | | |
| 3.20 | Phone width (360 px): Help, task page, till | Header on two rows (logo + Log out, then the links); tabs side by side; no sideways scrolling; radio buttons easy to tap | | |
