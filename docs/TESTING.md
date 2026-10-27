# OndeVai – Testing

## Automated tests

| Kind | Command | What it covers |
|---|---|---|
| Unit (PHPUnit) | `vendor/bin/phpunit --testsuite Unit` | Validation rules, router, CSRF, request codes, status and expiry rules (no database) |
| Integration (PHPUnit) | `vendor/bin/phpunit --testsuite Integration` | Database constraints, seed data, account and request services against the Neon **test** branch |
| End-to-end (Playwright) | `npx playwright test` | Critical flows in a real browser, at desktop size and 360 px phone width |

Run PHPUnit and Playwright one after the other: both reset the test branch.

## Manual checks

How to use: start the app with `php -S localhost:8000 -t public` (dev branch, after `php bin/db.php reset`),
do each check on desktop **and** at 360 px width (F12 → Ctrl+Shift+M), and fill in the actual result and the date.
Demo logins: `fernanda@example.com`, `ines@example.com`, `rui@example.com`, `marta@example.com`, password `ondevai`.

### Flow 1 – Accounts (US-01, US-11)

| # | Check | Expected result | Actual result | Date |
|---|---|---|---|---|
| 1.1 | Open `/` while logged out | Landing page with heading, "How it works" in 3 steps, buttons "Create an account" and "Log in" | | |
| 1.2 | Register with valid data (postcode typed as 4450068) | Dash appears after 4 digits; account created; dashboard "Hello, …" with a welcome message | | |
| 1.3 | Register with an email that already exists (other letter case) | Error under Email; other values kept; password field empty | | |
| 1.4 | Register with a 4-character password | Error "Use at least 5 characters." under Password | | |
| 1.5 | Register with an address Nominatim cannot find | Account still created; notice says the usual Continente is used as location | | |
| 1.6 | Log in with a wrong password, then with an unknown email | Both show the same message "Wrong email or password." | | |
| 1.7 | Log in as Fernanda | Dashboard; navigation shows My requests, Profile, Log out | | |
| 1.8 | While logged in, open `/login` and `/register` | Redirected to the dashboard | | |
| 1.9 | Log out, then open `/dashboard`, `/profile`, `/requests` | Each redirects to the log-in page with "Please log in to continue." | | |
| 1.10 | Profile: change name and usual Continente | "Your profile has been saved."; new name in the dashboard greeting | | |
| 1.11 | Profile: link card `2720004815162` (Inês's card) | Error "This card is already linked to another account." | | |
| 1.12 | Profile: link a 12-digit card, and a valid card with phone `912345678` | Error about 13 digits; error "Start with + and the country code…" | | |
| 1.13 | Profile: link `2720 1111 22223` with `+351 912 345 678`, then remove it | "Linked: card ending in 2223"; after removing, the link form is back | | |
| 1.14 | Keyboard only: Tab through register and log in | Visible focus outline on every field and button; "Skip to content" appears first | | |

### Flow 2 – Requests, requester side (US-02/03, US-04, US-05, US-06, US-14, US-22, US-28)

Rows 2.15–2.19 were added after the first test round (new stores, dd/mm/yyyy deadline, changing a request).

| # | Check | Expected result | Actual result | Date |
|---|---|---|---|---|
| 2.1 | As Fernanda, open New request | One item row; usual Continente checked; "Everyone" checked; her two groups listed | | |
| 2.2 | Type a brand in item 1 | "If this brand is not available" appears; it disappears again when the brand is cleared | | |
| 2.3 | "+ Add item" twice, then "Remove" on item 2 | Rows are renumbered Item 1, Item 2; Remove is hidden when one row is left | | |
| 2.4 | Post without items, stores, deadline and visibility | Errors next to each part; entered values kept | | |
| 2.5 | Deadline date in the past, and more than 7 days ahead | "must be in the future" / "at most 7 days from now" | | |
| 2.6 | Estimated total `0`, then `12,50` | Error "more than €0"; with 12,50 the detail shows €12.50 | | |
| 2.7 | Post a valid request with 2 items, one with "Only this brand" | Detail page: "Waiting for a helper", items with brand rules, stores, deadline, 8-character code without 0/O/1/I | | |
| 2.8 | Open My requests | New request under Active with status in words, item count, deadline, stores; closed request under Past | | |
| 2.9 | Open the closed seed request (FRN2M8WD) | Timeline fully done up to Closed; "€23.47 ✓ verified by Continente" | | |
| 2.10 | Cancel request → "No, keep it" | Back on the detail page, still "Waiting for a helper" | | |
| 2.11 | Cancel request → "Yes, cancel request" | "Your request has been cancelled."; status Cancelled; Cancel button gone; request under Past | | |
| 2.12 | As Inês, open `/requests/1` (Fernanda's) | "This request does not exist." (404) | | |
| 2.13 | Expiry: in the Neon SQL editor (dev) set an open request's deadline to the past, then open My requests | The request shows "Expired" under Past | | |
| 2.14 | Keyboard only: create a request with two items | Every field, Add/Remove and checkbox reachable with Tab; focus visible | | |
| 2.15 | New request: look at the store list | Continente Bom Dia Cufra (Av. da Boavista), Continente Bom Dia Porto Mota Pinto, Continente Bom Dia Via Rápida, Continente Matosinhos | | |
| 2.16 | Type the date as digits `02112026` and the time as `1800` | Fields show `02/11/2026` and `18:00`; after posting, the detail shows Monday 2 November 2026, 18:00 | | |
| 2.17 | Type the date `2/11/2026` (one-digit day with your own slash); then `31/02/2026`; then time `25:00` | `02/11/2026`; error "This date does not exist…"; error "Enter the time as hh:mm (24-hour clock)…" | | |
| 2.18 | Open request → "Edit request": change a quantity, add an item, change the time, "Save changes" | "Your changes have been saved."; detail shows the changes; request code unchanged | | |
| 2.19 | Open the closed request (FRN2M8WD), and type `/requests/4/edit` in the address bar | No "Edit request" button; the edit URL returns to the detail with "This request can no longer be changed." | | |
