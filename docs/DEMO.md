# OndeVai – 5-minute demo script

**Story:** Fernanda needs groceries. Her neighbour Inês is going to Continente anyway, takes the list along, pays, delivers, gets paid back and earns points.
One new request goes through the whole flow, live on https://ondevai.onrender.com. Password for every demo user: `ondevai`.

---

## Before the demo (15 minutes ahead)

1. **Fresh data:** from your laptop, run `php bin/db.php reset --production` and type `main` when asked. Do this at most a few hours before: deadlines in the demo data are relative to the moment of the reset.
   (University Wi-Fi blocks the database port: do the reset on the hotspot or VPN. The website itself works fine on any Wi-Fi.)
2. **Wake up Render:** open https://ondevai.onrender.com/health. The first visit takes about a minute; wait for `"status":"ok"`.
3. **Two browser windows side by side**, both zoomed to 110 %:
   - **Normal window:** logged in as **Fernanda** (`fernanda@example.com`), on the dashboard.
   - **Private window:** logged in as **Inês** (`ines@example.com`), on the dashboard.
   - A third tab in the normal window: the landing page, logged out (open it in a private tab, or use the screenshot in the PDF).
4. **Backup:** the submission PDF (`docs/submission/OndeVai_Assignment2.pdf`) open, in case the site or the network fails: every screen is in it, in demo order.

---

## The script

| Time | Where | Do | Say |
|---|---|---|---|
| **0:00** | Landing (logged out) | Show the page, scroll to "How it works". | "OndeVai lets neighbours bring each other's groceries from Continente. You post your list; someone who is going anyway takes it along, pays at the till, delivers, and you pay them back. Helpers earn Continente points. Everything Continente does is simulated and labelled as such." |
| **0:30** | Fernanda | Dashboard → **New request**. Add 2 items: *Leite meio-gordo 1 L*, brand *Mimosa*, rule *only this brand*; *Bananas*. Tick store **Matosinhos**. Deadline: tomorrow, 18:00. Estimate *15*. Share with **My building, Rua Brito Capelo**. **Post request**. | "An item can have a brand and a rule: other brand is fine, or only this brand. I choose the stores where it may be bought, a deadline of at most 7 days, and who can see it: everyone, or only groups I trust." |
| **1:00** | Fernanda | You land on the request: status **Waiting for a helper**, the timeline, the request code. | "Every request gets a code both people use, for example in the MB Way description." |
| **1:15** | Inês | **Bring along** → "I am going to: Continente Matosinhos" → tab **My groups** → Fernanda's new request. Point at the distance. Open it. | "Inês picks the store she's going to. She sees requests from her groups and public ones, with the distance from that store to the requester. No address yet: that's only shown after accepting." |
| **1:40** | Inês | **Accept request** → the delivery page now shows Fernanda's address. Checklist: milk **Bought**, bananas **Skipped** → **Save checklist**. | "A request can be accepted by only one helper; the database guarantees that, even if two people click at the same time. In the store she ticks every item: bought, other brand taken, or skipped." |
| **2:10** | Inês | Payment form: store **Continente Matosinhos**, amount **12,40**, card scanned **Yes** → **Report payment**. Point at the label "Continente confirmation – simulation". Then **Mark as delivered**. | "She scans her Cartão Continente at the till and reports the amount. Continente confirms the purchase. That's simulated, and the app says so. Then she marks it delivered." |
| **2:40** | Fernanda | Reload the request: **Delivered**, "€12.40 ✓ confirmed by Continente (simulation)", what Inês bought per item. **I have paid and received my groceries**. | "Fernanda sees exactly what was bought and the confirmed amount, pays Inês back by MB Way or cash, and confirms." |
| **3:00** | Inês | Reload the delivery → **Payment received** → the request is closed, *+100 points*. Open **Rewards**: 300 points = €3.00. | "When the helper confirms the money arrived, the request closes. Points only for a purchase Continente verified, of at least €10, with a limit per week and per neighbour, so you can't farm points with a friend." |
| **3:20** | Fernanda | On the closed request: rate Inês **5 stars** → save. | "Afterwards both rate each other; the rating is visible to the next person." |
| **3:40** | Fernanda | **Groups** → **My building, Rua Brito Capelo**: the invite link with **Copy link**, the open requests, the members. Back to **My groups** → **Find public groups**. | "Groups are private with an invite link, or public and searchable. A request shared only with a group is invisible to everyone else: someone outside who types its URL gets 'not found'." |
| **4:10** | Fernanda | **Profile**, then resize the window to phone width (or open the phone view in the browser's developer tools). | "The profile holds the address, which only the accepted helper sees, and the Cartão Continente for points. Every screen works from 360 pixels wide up to desktop." |
| **4:30** | Landing or dashboard | — | "Behind it: plain PHP 8.3, PostgreSQL on Neon, deployed on Render, with the rules tested in 578 PHPUnit tests and 40 Playwright runs. I built it with Claude Code, one flow at a time, approving every plan and checking every change myself. That's OndeVai: neighbours shopping for neighbours. Thank you." |

**Running late?** Skip the profile and phone view (4:10), then the groups (3:40); mention them in one sentence.
**Something breaks mid-flow?** Fernanda's seeded request **FRN8D3LV** is already *Delivered*: continue from 2:40 with that request (Fernanda → My requests).

---

## After the demo

Reset production again (`php bin/db.php reset --production`), so the site is clean for graders.

---

## Likely questions

| Question | Short answer |
|---|---|
| Why no framework? | The course asks for a clear architecture you can explain; a small router and three layers show every step from request to SQL. |
| How do you stop two helpers accepting the same request? | One atomic `UPDATE … WHERE status = 'open'`, and a unique `request_id` on `assignments` as the last guard. Tested with two real processes (`ConcurrentAcceptTest`). |
| How is Continente simulated? | `SimulatedContinenteGateway` confirms any well-formed purchase on a linked card and writes it to `till_transactions`. It sits behind an interface, so a real API could replace it. |
| Can points be credited twice? | No: `points_ledger.request_id` is unique, and the balance is the sum of the rows. |
| What if nothing on the list is available? | The helper skips every item and closes the request without payment ("nothing was available"). |
| Security? | Prepared statements; every output escaped with `e()`; a CSRF token on every form; passwords hashed with bcrypt; someone else's request, delivery or group answers 404, tested for every route. |
| Where are the business rules? | In `src/Services/` (e.g. `ChecklistRules`, `ClosingRules`, `PointsService`), tested without a database; the database adds constraints as a safety net. |
| Limitations? | Continente is simulated; Render's free plan sleeps after 15 minutes; no password reset or email confirmation; expiry is checked when pages load, not by a background job. |
