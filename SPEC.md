# OndeVai – MVP specification

Based on the user stories of Assignment 1 (Product Specification Report). Story IDs are kept from Assignment 1 so every feature can be traced back. Only the stories marked **MVP** are built in Assignment 2. Stories marked *(new in Assignment 2)* did not exist in Assignment 1; *(changed in Assignment 2)* says what changed during the build.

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
- If every item is skipped, the helper closes the request as "nothing available": no payment, no delivery, no points; the requester sees a message.

**US-12 Purchase confirmed by Continente (simulated)** *(changed in Assignment 2: the helper reports the payment and Continente confirms it, simulated, instead of a till where the request code is typed in)*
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
- 100 points per closed request, only if: the amount is till-verified, the amount is ≥ €10, the same requester–helper pair has fewer than 5 rewarded deliveries this calendar month, and the helper has fewer than 5 rewarded deliveries this week (Monday–Sunday).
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

Chat (US-15), helper cancelling an accepted request (US-21), report button (US-26), urgent / first-help / streak bonuses, levels and badges, group leaderboard, notifications, reuse of lists, admin approval, catalogue prices, receipt photo upload, real payments, real Continente integration, native apps.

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
