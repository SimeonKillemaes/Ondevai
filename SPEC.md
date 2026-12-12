# OndeVai – MVP specification

Based on the user stories of Assignment 1 (Product Specification Report). Story IDs are kept from Assignment 1 so every feature can be traced back. Only the stories marked **MVP** are built in Assignment 2. Stories marked *(new in Assignment 2)* did not exist in Assignment 1; *(changed in Assignment 2)* says what changed during the build. Section 7 adds the stories of Assignment 3 (integration with Distill); *(changed in Assignment 3)* marks an earlier story that the integration touches.

## 1. Goal of the MVP

Prove the core value end to end with real data: **a requester posts a Continente shopping list, a neighbour who is going anyway accepts it, shops, pays at the (simulated) till, delivers, is repaid and earns verified points.** Trusted groups limit who sees a request.

## 2. Roles

- **Requester:** posts shopping requests.
- **Helper:** accepts and delivers requests.
- **Group admin:** creates a group.
Every account can act in every role.

## 3. User stories in the MVP

### Accounts
**US-01 Register and log in**
As a user, I want to register and log in so that my requests and help are linked to my profile.
- Registration needs name, email (unique), password (minimum 5 characters), street address + postcode, and "my usual Continente" (chosen from the store list).
- The address is converted to coordinates when saved; if it cannot be found, the user is told and the usual Continente is used as their location.
- The street address is shown only to the helper who accepted that user's request.
- Address and usual Continente can be changed on the profile page.
- Wrong email or password shows one generic error message.
- All pages except landing, register and log in require login.
- Log out ends the session.

**US-11 Link Cartão Continente** (optional)
As a helper, I want to link my Cartão Continente so that I can earn points.
- 13-digit card number and a phone number; one card per account, one account per card.
- The card can be removed again.

### Requests
**US-02 / US-03 Shopping list with a brand rule per item** *(changed in Assignment 2: product plus an optional brand; the rule is only asked when a brand is given)*
As a requester, I want to post a list with a rule per item so that nobody has to wait for my answer in the store.
- At least 1 item; each item has a product (required), a brand (optional) and a quantity (≥ 1).
- When a brand is given, the requester chooses a rule: *Other brand is fine* (default) or *Only this brand*.
- Without a brand, any brand is fine and the rule is not asked.

**US-04 Stores and deadline** *(changed in Assignment 2: the estimated total is optional)*
As a requester, I want to choose one or more Continente stores and a deadline.
- At least one store; stores apply to the whole list.
- Deadline must be in the future and at most 7 days ahead.
- The requester may enter an estimated total (€), "roughly, so your helper knows how much to advance"; when given it must be more than €0.

**US-05 Visibility**
As a requester, I want to choose who can see my request.
- *Everyone nearby* and/or one or more of my groups; at least one choice.
- A group-only request is never shown to non-members (also not via a direct URL).

**US-06 Expiry**
As a requester, I want my request to disappear at the deadline.
- An open request whose deadline has passed gets status *expired* and disappears from all feeds.

**US-14 Status of my request**
As a requester, I want to see the status of my request and the verified amount.
- Timeline: open → accepted → bought → delivered → closed (or expired / cancelled).
- The amount shows "verified by Continente" when it comes from the till.
- *(changed in Assignment 3)* The amount shows "Receipt checked" when it comes from a receipt check by Distill (US-32, US-36).

**US-22 Cancel** (Should, in MVP)
- The requester can cancel only while the request is *open*.

**US-28 Change an open request** *(new in Assignment 2)*
As a requester, I want to change my request until someone accepts it, so that I can fix mistakes or add something.
- While the request is *open*, the requester can change the items, stores, deadline, estimated total and visibility; the same rules as for a new request apply (deadline at most 7 days from the moment of saving).
- The request code stays the same.
- Once a helper has accepted it, or it has expired or been cancelled, it can no longer be changed.
- If a helper accepts it while the requester is editing, the changes are not saved and the requester sees a message.

### Helping
**US-07 / US-08 Feed and detail**
As a helper, I want to browse requests and see the full list before accepting.
- The helper chooses the Continente store they are going to (default: their usual Continente).
- Two tabs: *My groups* and *All open requests*; both show only requests that allow the chosen store, sorted by distance from that store to the requester's home.
- Only open, unexpired requests of other users.
- Card shows stores, deadline, item count, estimated total, distance from the store (e.g. "1.2 km from Continente Matosinhos") and requester rating; never the exact address.
- Detail shows all items with their rules.

**US-09 Accept the whole list**
- A helper accepts the whole request; a list is never split between helpers (one helper per request). Items the store does not have are marked *skipped* in the checklist.
- If two helpers accept at the same time, only the first succeeds; the second sees a message.
- After accepting: the helper sees the requester's address and the request code.

**US-10 In-store checklist**
- Each item can be marked *bought*, *other brand taken* (only if the rule is *Other brand is fine* and a brand was given) or *skipped*.
- Every item must be handled before checkout.
- *(changed in Assignment 3)* A receipt check (US-32) sets each item's outcome from the receipt and replaces what was ticked here; the checklist is then not needed.
- If every item is skipped, the helper closes the request as "nothing available": no payment, no delivery, no points; the requester sees a message.

**US-12 Purchase confirmed by Continente (simulated)** *(changed in Assignment 2: the helper reports the payment and Continente confirms it, simulated, instead of a till where the request code is typed in)* *(changed in Assignment 3: kept as a fallback next to "Upload receipt" (US-34), for when Distill is unavailable or the helper prefers it; still labelled "Continente confirmation – simulation")*
As a helper with a linked card, I want my purchase verified by Continente.
- The helper pays at the Continente till as usual, scanning their linked Cartão Continente.
- Afterwards, on the delivery page, the helper reports the store and the amount paid; the card number is taken from their profile.
- Only possible when every checklist item is handled and the store is one of the request's stores.
- Continente confirms the purchase (simulated in OndeVai and clearly labelled as a simulation); the request becomes *bought* with a verified amount.
- If the purchase cannot be confirmed (e.g. the card was not scanned), the amount is saved as not verified and earns no points; the request continues.

**US-13 Without a card**
- A helper without a linked card reports the store and amount in the same way; the request becomes *bought*, marked "not verified, no points".

### Closing
**US-16 Delivered and repaid**
- Helper marks *delivered*; requester confirms "paid and received"; helper confirms "payment received"; then status *closed*.

**US-17 Points**
As a helper, I want points after a verified delivery.
- 100 points per closed request, only if: the amount is till-verified *(changed in Assignment 3: or comes from a passed receipt check, US-32)*, the amount is ≥ €10, the same requester–helper pair has fewer than 5 rewarded deliveries this calendar month, and the helper has fewer than 5 rewarded deliveries this week (Monday–Sunday).
- Points are stored in the points ledger; 100 points = €1 discount.

**US-20 Rewards page** (Should, in MVP) *(changed in Assignment 2: the history also shows discounts used, as demo data)*
- Shows balance in points and in euros, and the points history: credited deliveries and discounts used at Continente (simulated; demo data, no redeem button in the MVP).

**US-25 Mutual rating** (Should, in MVP)
- After *closed*, each side can rate the other once (1–5 stars, optional comment).
- Average rating and count are shown on request cards and profiles.

### Groups
**US-18 Create a group**
- Name and type (*private* or *public*) required; the creator becomes admin and member.
- A private group gets a random invite code / link.

**US-19 Join with an invite link**
- A valid link adds the logged-in user as member; an invalid link shows an error; joining twice has no effect.

**US-23 Join a public group** (Should, in MVP if time allows) *(changed in Assignment 2: part of the name is enough; capitals and accents are ignored)*
- Search public groups by name and join them.

**US-27 Leave a group** *(new in Assignment 2)*
As a member, I want to leave a group so that I no longer see or share its requests.
- A member can leave a group from the group page, after a confirmation.
- If the admin leaves, the longest-standing remaining member becomes admin; if no members remain, the group is deleted.
- Open requests of the leaver that were shared with that group are no longer shown to it; if such a request has no visibility left, it is cancelled and the requester sees a message.
- Requests already accepted are not affected.
- After leaving, the user no longer sees the group's requests (also not via a direct URL).

## 4. Not in the MVP

Chat (US-15), helper cancelling an accepted request (US-21), report button (US-26), urgent / first-help / streak bonuses, levels and badges, group leaderboard, notifications, reuse of lists, admin approval, catalogue prices, receipt photo upload (in Assignment 3 Distill reads the receipt; the photo never reaches OndeVai), real payments, real Continente integration, native apps.

## 5. Demo data (seed)

- Stores: a set of real Continente stores in Porto, Matosinhos and Gaia (name, format, address and coordinates taken from the Continente store locator and OpenStreetMap), e.g. Continente Matosinhos, Antas and Gaia Jardim, and Continente Bom Dia stores (Mota Pinto, Cufra, Via Rápida, Foz, Campo 24 de Agosto).
- Users with real-looking addresses in Matosinhos and Porto: Fernanda (requester, Matosinhos, no card), Inês (helper, Matosinhos, card linked), Rui (Foz) and Marta (Boavista), and a few more neighbours with their own open and closed requests. Seed users get fixed coordinates (no geocoding calls during seeding).
- Group: "My building, Rua Brito Capelo" (private), "Matosinhos Runners" (public), and a few more groups of the newer neighbours (private and public) with their own requests.
- A few open, accepted and closed requests so every screen has content.

## 6. Definition of done (per story)

1. Acceptance criteria above are met.
2. Automated tests for the rules (PHPUnit) and, for critical flows, an end-to-end test (Playwright) pass.
3. Checked by hand on desktop and phone width.
4. Committed with a clear message.

## 7. New in Assignment 3: integration with Distill

OndeVai and Distill (a receipt-reading app) talk to each other through the REST API in `docs/API_CONTRACT.md`. The contract is the source of truth for paths, fields and error codes; the stories below say what OndeVai must do. The simulated Continente till (US-12) stays as a labelled fallback.

Two use cases:
- **Use case 1:** the helper is a Distill member. They connect their Distill account once; Distill then fetches their accepted requests and sends the matched receipt lines.
- **Use case 2:** the helper has no Distill account. They tap "Upload receipt" in OndeVai and use Distill as a guest for one receipt.

### Connecting accounts
**US-29 Connect a Distill account** *(new in Assignment 3)*
As a helper who uses Distill, I want to connect my Distill account to my OndeVai account so that Distill can match my receipts to my requests.
- Distill opens `/connect/distill?state=<state>&returnUrl=<url>`.
- `returnUrl` must start with `https://distill-ma7f.vercel.app/`. Any other address, or a missing `state`, shows an error page and redirects nowhere.
- A user who is not logged in is asked to log in first and then comes back to the same connect page, with the same `state` and `returnUrl`.
- The page asks "Connect your Distill account?" with **Confirm** and **Cancel** (a POST form with a CSRF token).
- **Confirm** creates a one-time code, valid once and for 5 minutes, and redirects to `returnUrl?code=<code>&state=<state>`. `state` is returned unchanged.
- **Cancel** redirects to `returnUrl?error=cancelled&state=<state>`. Nothing is stored.
- Distill calls `POST /api/v1/connections/exchange` with `{"code": "…"}` and only the partner key (no `X-Acting-User`). Answer 201 with `connectionId`, `ondevaiEmail` and `firstName`.
- The code works once: a second exchange with the same code fails.
- Errors: 400 `invalid_body` (no code, or not text) · 401 `invalid_key` · 422 `code_invalid` (unknown, already used or expired).
- One OndeVai account has at most one connection. Connecting again replaces the old one; the old `connectionId` stops working.
- The profile page shows "Connected to Distill" with the date.

**US-30 Disconnect Distill** *(new in Assignment 3)*
As a helper, I want to disconnect Distill so that it can no longer act for me.
- From the OndeVai profile: a **Disconnect** button (`.button--danger`, POST with CSRF) removes the connection.
- From Distill: `DELETE /api/v1/connections/{connectionId}` with only the partner key answers 204 and removes the connection. An unknown or already removed connection also gets 204, so Distill can safely repeat the call.
- After a disconnect, 3.1, 3.2 with `source` `distill_member`, and 3.3 answer 403 `not_connected` for that user.

### Calls from Distill (use case 1)
**US-31 Distill fetches the helper's accepted requests** *(new in Assignment 3, contract 3.1)*
As a helper using Distill, I want Distill to know which requests I have accepted so that it can match my receipt to them.
- `GET /api/v1/helpers/me/requests?status=accepted` with the partner key and `X-Acting-User`.
- Returns every request in status *accepted* whose accepted helper is the acting user, each with: `code`, `status`, `requesterFirstName`, `acceptedAt`, `deadline`, `allowedStores` (`id`, `name`) and `items` (`itemId`, `position`, `product`, `brand`, `rule`, `quantity`) in list order.
- No other data about the requester: no address, email or surname.
- No accepted requests: 200 with `{"requests": []}`.
- `status` missing or not `accepted`: 400 `invalid_body`.
- The acting user has no connection: 403 `not_connected`.
- Errors: 400 `invalid_body` · 401 `invalid_key` · 403 `not_connected` · 503 `unavailable`.

**US-32 Distill sends a receipt match** *(new in Assignment 3, contract 3.2)*
As a helper, I want the lines from my receipt to be checked by OndeVai so that the requester repays the real amount and I can earn points.
- `PUT /api/v1/requests/{code}/receipt-match` with the partner key, `X-Acting-User` and the body of contract 3.2. Used in both use cases (`source` `distill_member` or `distill_guest`).
- Checks, in this order (the order of the contract's error table); the first one that fails gives the answer and nothing is stored:
  1. Partner key: 401 `invalid_key`.
  2. Body: every field present with the right type; `outcome` is `bought`, `alternative` or `skipped`; `bought` and `alternative` have at least one line, `skipped` has none; `unit` is `each` or `kg`; `totalCents` is the sum of every `priceCents`. Otherwise 400 `invalid_body`.
  3. `source` `distill_member` and the acting user has no connection: 403 `not_connected`.
  4. Unknown code: 404 `request_not_found`.
  5. The acting user is not the accepted helper: 403 `not_the_helper`.
  6. Status and repeats (see below): 409 `request_not_accepted`, `already_matched` or `receipt_already_used`.
  7. Every item of the request appears exactly once, and no other item: 400 `items_incomplete`.
  8. Every item is skipped, or `totalCents` is 0: 422 `nothing_bought`. The helper closes the request as "nothing available" (US-10) instead.
  9. `alternative` on an `only_this_brand` item, or on an item without a brand: 422 `brand_rule_broken`. Distill decides the outcome; OndeVai only checks that it fits the item and never compares the brand on the receipt line with the brand on the list.
  10. A `lineId` already assigned to another request: 409 `line_already_used`.
  11. `purchaseDate` or `purchaseTime` is null: 422 `purchase_time_missing`.
  *(Changed in contract 0.5: the store on the receipt is no longer checked; `store_unknown` and `store_not_allowed` are gone. See US-36.)*
  12. The purchase, read as Europe/Lisbon local time, is in an earlier minute than `acceptedAt`: 422 `purchased_before_acceptance`. The same minute is allowed (a receipt has no seconds).
- **Status rules:**
  - Request *accepted* and the receipt is new: the match is stored and the request becomes *bought*.
  - Same `code`, `receiptReference` and `sendId` again: a retry. While *accepted* it is handled as the first send; while *bought* it replaces the earlier match (lines, outcomes, prices, amount). Both answer 200.
  - Request *bought* with a different `receiptReference`, or without a receipt (payment reported with the simulated till, US-12): 409 `already_matched`.
  - A corrected resend in a guest session keeps the same `sendId`, so a request already accepted from the first send is replaced with the corrected data.
  - This `receiptReference` was used before with a different `sendId` (on any request): 409 `receipt_already_used`.
  - Request *open*, *delivered*, *closed*, *expired* or *cancelled*: 409 `request_not_accepted`.
- On success: each item gets its outcome and its price (the sum of its lines); the amount to repay becomes `totalCents`; the amount counts as verified ("receipt checked"). Answer 200 with `code`, `status` `bought`, `amountCents`, `amountVerified` `true` and `receivedAt`.
- **Points:** a passed receipt check counts as a verified amount for US-17. The other rules stay: at least €10, the pair and weekly caps, credited when the request closes.
- A send that fails any check changes nothing: no lines, no status change, no points.
- `receiptTotalCents` is stored for information only and is not compared with `totalCents`.
- Errors not listed above: 503 `unavailable` when OndeVai cannot take the call (for example, the database is unreachable); 500 `internal_error` for an unexpected error.
- On every API endpoint: a missing `X-Acting-User` where it is required gives 400 `invalid_body`; an unknown path 404 `not_found`; a wrong method 405 `method_not_allowed`.

**US-33 Distill reads the request status** *(new in Assignment 3, contract 3.3)*
As a helper using Distill, I want to see in Distill what happened to a request I sent lines for.
- `GET /api/v1/requests/{code}` with the partner key and `X-Acting-User` (the connected helper).
- Answer 200 with `code`, `status` (`open`, `accepted`, `bought`, `delivered`, `closed`, `expired` or `cancelled`), `requesterFirstName`, `amountCents` (`null` until bought), `repaid` (true once the requester confirmed "paid and received") and `updatedAt` (the last status change).
- Errors: 401 `invalid_key` · 403 `not_connected` · 403 `not_the_helper` · 404 `request_not_found` · 503 `unavailable`.

### Upload receipt as a guest (use case 2)
**US-34 Upload receipt through a guest session** *(new in Assignment 3, contract 4.1)*
As a helper without a Distill account, I want to upload my receipt from OndeVai so that the amount is checked without reporting it by hand.
- On the helper's task page (`/deliveries/{id}`), while the request is *accepted*, an **Upload receipt** button (POST with CSRF) is the main action. "Report payment (Continente confirmation – simulation)" stays below it as the fallback.
- OndeVai calls `POST /api/v1/guest-sessions` on Distill with the Distill partner key, `X-Acting-User` = the helper's email, `returnUrl` = the full address of this task page, and `requests` in the shape of 3.1: the requests the helper currently has accepted, so one receipt can cover several; at most 10 (contract 4.1, draft 0.6): this task page's request first, then the most recently accepted ones.
- On 201 OndeVai stores the session and redirects the helper to `url` at once.
- If Distill refuses or does not answer, the helper stays on the task page and sees a message next to the button:
  - 429 `reading_limit_reached`: "You have used today's 20 receipt readings. Report the payment instead."
  - 429 `partner_limit_reached`: "Receipt reading is not available for the rest of today. Report the payment instead."
  - 503 `unavailable` or no answer within 30 seconds: "Distill is not available right now. Try again, or report the payment instead."
  - 400 or 401: "Something went wrong on our side. Report the payment instead." (the details go to the API call log only).
- **Return page.** Distill sends the helper back to `returnUrl?sessionId=<id>&result=<result>`. The task page shows one message per result:
  - `sent`: if the receipt check passed, its result (US-37); otherwise the waiting state (US-35).
  - `expired`: "Your 10 minutes ran out. Nothing was saved." with **Upload receipt** again.
  - `cancelled`: "You left Distill before sending. Nothing was sent." with **Upload receipt** again.
  - `not_accepted`: "OndeVai did not accept the receipt." with the reason from OndeVai's last refusal for this request (US-37), and **Upload receipt** again.
- The query parameters only choose the message. The request's status always comes from OndeVai's own database. An unknown `result`, or a `sessionId` that is not this helper's, is ignored.

**US-35 Waiting state, "Check again" and lookup by request code** *(new in Assignment 3, contract 4.2)*
As a helper or requester, I want to see that a receipt is on its way and to fetch it myself if it got lost.
- After a guest session was started and while no receipt check has passed, the helper's task page and the requester's request page show "Waiting for the receipt from Distill" with a **Check again** button (POST with CSRF).
- While a request is *accepted*, the helper also sees **Check again** without a session, for a send from Distill (use case 1) that did not arrive.
- **Check again** calls `GET /api/v1/requests/{code}/lines` on Distill with `X-Acting-User` = the request's accepted helper, also when the requester presses it.
- Only the requester and the accepted helper of the request can press it, and only for a request with an accepted helper. Anyone else gets the normal "no access" page and no call is made.
- One message per answer:
  - `none`: "Distill has nothing for this request yet."
  - `in_progress`: "The receipt is still being scanned in Distill."
  - `expired`: "The receipt session ran out. The helper can upload the receipt again."
  - `sent`: OndeVai handles `match` exactly like a PUT from US-32 (same checks, same retry rules, so nothing is counted twice), then shows the result.
  - 503 `unavailable` or no answer: "Distill is not available right now. Please try again later."

### What people see
**US-36 Requester sees real prices and "Receipt checked"** *(new in Assignment 3)*
As a requester, I want to see what each item really cost so that I know what I repay.
- After a passed receipt check, the request page lists every item with its outcome (Bought / Other brand / Skipped), the receipt line names, quantity and unit, and its price.
- The total is the amount to repay, with a **Receipt checked** badge (icon and text) instead of "verified by Continente".
- *(changed in contract 0.5)* The store as printed on the receipt (`storeNameAsPrinted`, for example "CONTINENTE V NV GAIA") is shown as it is, or "No store printed on the receipt". OndeVai does not check it against the allowed stores; the requester judges it.
- Requests confirmed with the simulated till keep "Continente confirmation – simulation".

**US-37 Helper sees the result of the receipt check** *(new in Assignment 3)*
As a helper, I want to see whether my receipt was accepted so that I know what to do next.
- Passed: the task page shows **Receipt checked**, the amount, each item's outcome and price, and the next step (mark delivered). It also says whether the request can earn points (amount at least €10).
- Refused: the task page shows the reason in plain language for each error code (for example "The receipt is from before you accepted the request") and what to do: upload again in a new session, or report the payment (simulated fallback).

### Not in Assignment 3
Any Distill feature the contract does not ask for (categories, households, Distill groups), receipt photos in OndeVai, notifications or webhooks, and changes to the contract made by one side alone.
