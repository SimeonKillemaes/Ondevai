# OndeVai – Testing

## Automated tests

| Kind | Command | What it covers |
|---|---|---|
| Unit (PHPUnit) | `vendor/bin/phpunit --testsuite Unit` | Validation rules, router, CSRF, request codes, status and expiry, feed, distance, checklist and payment-report rules, simulated Continente, points (incl. Lisbon weeks and months), confirmation order and rating rules, group rules (name, next admin, which requests are cancelled, invite codes, search words) (no database) |
| Integration (PHPUnit) | `vendor/bin/phpunit --testsuite Integration` | Database constraints, seed data, account, request and bring-along services (incl. payment reports), closing with points and ratings, groups (create, join, search, leave) and leaving as all-or-nothing, and real races for accepting and for closing, against the Neon **test** branch |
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
| 1.7 | Log in as Fernanda | Dashboard; navigation shows Requests, Bring along, Deliveries, Profile and Log out | As expected | 27/10/2026 |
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
| 2.9 | Open the closed seed request (FRN2M8WD) | Timeline fully done up to Closed; "€23.47 ✓ confirmed by Continente (simulation)" | As expected | 27/10/2026 |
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

### Flow 3 – Bring along (US-07/08, US-09, US-10, US-12, US-13, US-16 delivered)

Start with fresh demo data: `php bin/db.php reset`. Use two browsers (or one normal and one private window) to be Fernanda and Inês at the same time.

| # | Check | Expected result | Actual result | Date |
|---|---|---|---|---|
| 3.1 | As Inês, open Bring along | "I am going to" shows Continente Matosinhos; tab My groups shows Fernanda and Rui (nearest first) with "x.x km from Continente Matosinhos", item count, estimate, deadline, stores; Fernanda's card shows "★ 5.0 · 1 rating" | As expected | 27/10/2026 |
| 3.2 | Tab "All open requests" | Marta's and Rui's public requests; a request without estimate says "no estimate" | As expected | 27/10/2026 |
| 3.3 | Choose another store (Cufra) → Show requests | Only requests that allow Cufra; distances from Cufra | As expected | 27/10/2026 |
| 3.4 | Look for any street address in the list and on the request detail | No address anywhere before accepting | As expected | 27/10/2026 |
| 3.5 | As Marta, open Bring along, and type `/bring-along/requests/1` in the address bar | Fernanda's and Rui's group-only requests are not in her list; the URL gives "This request does not exist or is no longer open." (404) | As expected | 27/10/2026 |
| 3.6 | As Marta, look for her own request in Bring along | Her own requests never appear in her list | As expected | 27/10/2026 |
| 3.7 | As Inês, open a request → "Accept request" | Delivery page with Fernanda's address, postcode and the request code; the delivery is in Deliveries | As expected | 27/10/2026 |
| 3.8 | As Fernanda, open that request | Status "Accepted by a helper"; "Your helper: Inês Almeida ★ 5.0 · 1 rating"; no Edit or Cancel button | As expected | 27/10/2026 |
| 3.9 | Two browsers as Inês and Rui on the same open request; both press "Accept request" | One gets the delivery; the other sees "Someone else just accepted this request." | As expected | 27/10/2026 |
| 3.10 | As Fernanda, try `/requests/<id>/edit` of the accepted request | Back on the detail page with "This request can no longer be changed." | As expected | 27/10/2026 |
| 3.11 | Delivery page: save the checklist with one item not chosen | The counter shows how many items are handled (e.g. "2 of 4 items handled"); no "Report payment" yet | As expected | 27/10/2026 |
| 3.12 | Item with "Only this brand" or without brand | No "Other brand taken" option for it | As expected | 27/10/2026 |
| 3.13 | Complete the checklist (Inês, with card) | "Next step" shows the label "Continente confirmation – simulation", the card ending in 5162, and a form with store, amount and "Did you scan your Cartão Continente at the till?"; no card number to type | As expected | 27/10/2026 |
| 3.14 | Report payment without answering the scan question; with amount `0`; with no store chosen | Each refused with its own message next to the field; nothing saved | As expected | 27/10/2026 |
| 3.15 | Report payment: allowed store, `12,34`, "Yes" | "Continente confirmed your payment (simulation)."; status Bought; Fernanda sees "€12.34 ✓ confirmed by Continente (simulation)" | As expected | 27/10/2026 |
| 3.16 | Reload the delivery page after reporting | No payment form any more; "Paid €12.34 ✓ confirmed by Continente (simulation)" and "Mark as delivered" | As expected | 27/10/2026 |
| 3.17 | As Marta (no card): accept Rui's public request, complete the checklist | Payment form without the scan question, with "You have no Cartão Continente linked: not verified – no points for this delivery." | As expected | 27/10/2026 |
| 3.18 | Marta reports `9,99` | "Payment saved as not verified – no points for this delivery."; Rui sees "€9.99 – not verified, no points" | As expected | 27/10/2026 |
| 3.19 | "Mark as delivered" | "Marked as delivered."; the requester sees status Delivered | As expected | 27/10/2026 |
| 3.20 | Phone width (360 px): Bring along, delivery page | Header on two rows (logo + Log out, then Requests · Bring along · Deliveries · Profile); tabs side by side; no sideways scrolling; radio buttons easy to tap | As expected | 27/10/2026 |
| 3.21 | As Inês (with card), report a payment with "No, I forgot" | "Payment saved as not verified – no points for this delivery."; status Bought; the request continues to "Mark as delivered" | As expected | 27/10/2026 |
| 3.22 | Open a request in Bring along | Button "Accept request"; the text says you buy what the store has and mark missing items as skipped | As expected | 27/10/2026 |
| 3.23 | Type `/till` in the address bar | "This page does not exist." (the simulated till page is gone) | As expected | 27/10/2026 |

### Flow 4 – Closing (US-16 confirmations, US-17 points, US-20 rewards, US-25 rating)

Start with fresh demo data: `php bin/db.php reset`. Request FRN8D3LV is already delivered (Fernanda ← Inês, €14.20 confirmed by Continente), so you can start closing right away. Use two browsers for Fernanda and Inês.

| # | Check | Expected result | Actual result | Date |
|---|---|---|---|---|
| 4.1 | As Fernanda, open request FRN8D3LV | Panel "Your shopping is delivered": "Inês paid €14.20 ✓ confirmed by Continente (simulation)", the code as MB Way description, button "I have paid and received my groceries" | As expected | 28/10/2026 |
| 4.2 | As Inês, open that delivery before Fernanda confirms | No "Payment received" button; text says Fernanda pays back first | As expected | 28/10/2026 |
| 4.3 | Fernanda clicks "I have paid and received my groceries", then reloads | "Waiting for Inês to confirm that the payment arrived."; the button is gone | As expected | 28/10/2026 |
| 4.4 | As Inês, note the points on Rewards, then click "Payment received" on the delivery | "Request closed. +100 points."; the delivery shows "+100 points"; Rewards shows 100 more, with a new row (today, Fernanda, Continente Matosinhos, +100) | As expected | 28/10/2026 |
| 4.5 | Inês clicks "Payment received" again in a second tab that was still open | "This request is already closed."; points did not change | As expected | 28/10/2026 |
| 4.6 | As Fernanda, reload the request | Status Closed; timeline complete; rating form "How was it with Inês?" | As expected | 28/10/2026 |
| 4.7 | Fernanda sends the rating without choosing stars | Error "Choose from 1 to 5 stars." next to the stars | As expected | 28/10/2026 |
| 4.8 | Fernanda rates 5 – excellent with a comment | "You rated Inês ★★★★★" with the comment; the form is gone; "Inês has not rated you yet." | As expected | 28/10/2026 |
| 4.9 | As Inês, open the delivery | "Fernanda rated you ★★★★★" with the comment; Inês rates Fernanda 4 – good | As expected | 28/10/2026 |
| 4.10 | Keyboard only: choose the stars with the arrow keys and send | Radio buttons reachable with Tab, arrows change the choice, focus visible | As expected | 28/10/2026 |
| 4.11 | Look at the ratings next to names: Bring along cards, delivery page (requester), request page (helper), profile, dashboard | Average and count, e.g. "★ 4.5 · 2 ratings", or "no ratings yet" (e.g. Marta) | As expected | 28/10/2026 |
| 4.12 | No points without a card: as Marta, accept Rui's public request, report a payment, deliver; Rui confirms, Marta confirms | "Request closed. No points: the amount is not verified by Continente."; Marta's Rewards page says a linked card is needed to earn points | As expected | 28/10/2026 |
| 4.13 | Under €10: as Inês, accept Marta's public request, report `9,99` with "Yes", deliver; Marta confirms, Inês confirms | "No points: amount under €10" | As expected | 28/10/2026 |
| 4.14 | As Inês, open Dashboard | Points (and euros, "simulation"), rating, and links New request, My requests, Bring along a list, My deliveries, Rewards | As expected | 28/10/2026 |
| 4.15 | Phone width (360 px): request page (closed), delivery page, Rewards, Dashboard | Everything readable; the Rewards table fits without sideways scrolling; no sideways scrolling anywhere | As expected | 28/10/2026 |
| 4.16 | As Inês (fresh demo data), open Rewards | 200 points (= €2.00); "Points history" with seven "Delivery for …" rows (+100) and one grey row "Discount used (simulation) · Continente Matosinhos · −500" | As expected | 28/10/2026 |

### Flow 5 – Groups (US-18, US-19, US-23, US-27)

Start with fresh demo data: `php bin/db.php reset`. Use two or three browsers (or a private window) for different people.
Seed: "My building, Rua Brito Capelo" (private: Fernanda admin, Inês), "Matosinhos Runners" (public: Inês admin, Rui, Fernanda), "Leça da Palmeira Parents" (public: Rui admin, Inês). Marta is in no group.

| # | Check | Expected result | Actual result | Date |
|---|---|---|---|---|
| 5.1 | As Fernanda, open Groups (menu on desktop; on a phone via Dashboard → My groups or Profile → My groups) | "My groups" with her two groups: name, Private/Public, number of members and how many requests she can bring along ("My building": nothing, because request FRN4K2QA is her own; "Matosinhos Runners": 1); "Admin" only on "My building"; buttons "Create a group" and "Find public groups" | | |
| 5.1b | As Inês, open My groups; then let Fernanda post a request for "My building" and reload | "My building" and "Matosinhos Runners" show "1 request to bring along" in red, "Leça da Palmeira Parents" "nothing to bring along right now"; no role text except "Admin" on the Runners; after Fernanda's new request "My building" shows 2 | | |
| 5.2 | Create a group with an empty name, then with 61 characters | Error next to the name field; nothing is saved (the field itself stops at 60 characters, so paste 61 to test) | As expected | 28/10/2026 |
| 5.3 | Create a private group "Rua Nova 8" | Group page: you are the admin, 1 member, an "Invite link" panel with the full URL (`http://localhost:8000/join/…`) | As expected | 28/10/2026 |
| 5.4 | Press "Copy link" and paste it in a new browser tab | The button says "Copied"; the pasted link is the same as the one shown | As expected | 28/10/2026 |
| 5.5 | Open the link in a private window (logged out) | Log-in page with "Log in or create an account to join "Rua Nova 8"" | As expected | 28/10/2026 |
| 5.6 | Log in there as Inês | Straight back to the invite page: group name and "Join group" | As expected | 28/10/2026 |
| 5.7 | Press "Join group" | Group page, "Welcome! You are now a member…"; members Fernanda (Admin) and Inês (Member) with their ratings; Inês does not see the invite link | As expected | 28/10/2026 |
| 5.8 | Open the invite link again as Inês | "You are already a member of this group."; no Join button; the member count stays 2 | As expected | 28/10/2026 |
| 5.9 | Open `/join/zzzzzzzzzzzz` | Error page: "This invite link is not valid…" (error code 404) | As expected | 28/10/2026 |
| 5.10 | Register a new user from the invite link (logged out → "Create an account") | After registering you land on the invite page, not on the dashboard | As expected | 28/10/2026 |
| 5.11 | As Fernanda, post a request shared only with "Rua Nova 8" (untick Everyone) | Request posted; it shows on the group page under "Open requests" as "Your request" | As expected | 28/10/2026 |
| 5.12 | As Inês, open Bring along → My groups (store Continente Matosinhos), and the group page | The request is in the list and on the group page; clicking it opens the request | As expected | 28/10/2026 |
| 5.12b | As Inês (fresh demo data), Bring along → My groups, Continente Matosinhos | Each card shows the group it belongs to as a label: Fernanda's request "My building, Rua Brito Capelo", Rui's request "Matosinhos Runners"; only groups Inês is in are shown; no labels in "All open requests" | As expected | 28/10/2026 |
| 5.13 | As Rui, open Bring along (both tabs, Continente Matosinhos), then type `/bring-along/requests/<id>` and `/groups/<id>` | The request is in neither tab; both URLs give "does not exist" (404) | As expected | 28/10/2026 |
| 5.14 | As Marta, Find public groups without typing anything | "Type part of a group's name to find it."; no list | As expected | 28/10/2026 |
| 5.15 | Search `runners`, `RUNN`, `leca`, `run matosinhos` | Each finds the right group (capitals, accents and word order do not matter) | As expected | 28/10/2026 |
| 5.16 | Search `building` and `Brito` | "No public group found" (private groups never appear) | As expected | 28/10/2026 |
| 5.17 | Press "Join" next to "Leça da Palmeira Parents" | Group page with Marta as member; searching again shows "you are a member" and "Open" instead of "Join" | As expected | 28/10/2026 |
| 5.18 | As Inês, press "Leave group" on "Rua Nova 8" | Confirmation page; after "Yes, leave group": "You left the group."; the group is gone from My groups; the request and `/groups/<id>` give 404 for her | As expected | 28/10/2026 |
| 5.19 | As Fernanda (admin of "My building"), press "Leave group" | The confirmation lists FRN4K2QA as "will be cancelled" and says the longest-standing member becomes admin | As expected | 28/10/2026 |
| 5.20 | Confirm leaving | "1 request … has been cancelled"; FRN4K2QA shows "This request was cancelled because you left the only group it was shared with."; FRN8D3LV (delivered) is unchanged; as Inês, "My building" now shows Inês as Admin | As expected | 28/10/2026 |
| 5.21 | As Fernanda, leave "Rua Nova 8" now that she is the only member | The confirmation says the group will be deleted; afterwards "…the group has been deleted" | As expected | 28/10/2026 |
| 5.22 | Keyboard only: create a group (arrows switch Private/Public), copy the link, search and join, leave | Everything reachable with Tab, focus always visible | As expected | 28/10/2026 |
| 5.23 | Phone width (360 px) and desktop (1280 px): My groups, Create a group, group page, Find public groups, invite page, leave page | No sideways scrolling; on a phone the menu stays on one row (Groups is on the Dashboard and Profile); on desktop the group page shows requests next to members | As expected | 28/10/2026 |
