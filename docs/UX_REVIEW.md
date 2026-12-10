# OndeVai – UX/UI review (step 10)

## Round 1 – Review of the current design

**Date:** 06/11/2026 · **Data:** the demo seed (fresh reset) · **Screens:** 24 states at 375 px and 1280 px wide, in [`docs/ux/before/`](ux/before/) (48 screenshots, full page).

### How the review was done

1. **Screenshots** with Playwright of every main screen and some important states: landing, register (empty and with errors), log in, dashboard, new request, my requests, request detail (open, accepted, delivered, closed), Bring along feed and detail, delivery page (checklist, payment form with the simulated Continente confirmation, delivered), rewards, my groups, group page (admin), group search, join page, profile, 404, and keyboard focus.
2. **Automatic measurements** in the browser, on every screenshot:
   - **Contrast** of every visible piece of text against its real background, checked against WCAG AA: 4.5:1 for normal text, 3:1 for large text.
   - **Touch targets:** every link, button and form field smaller than 44 × 44 px (the CLAUDE.md rule).
   - **Labels:** form fields without a label.
   - **Headings:** exactly one `h1`, and no skipped levels.
   - **Error messages:** linked to their field with `aria-describedby`.
   - **Sideways scrolling** at 375 px.
3. **Visual review** of each screenshot for hierarchy, spacing and alignment, consistency and phone behaviour, plus a look at the CSS and templates for focus styles, colour-only meaning and motion.

### What the measurements say

| Check | Result |
|---|---|
| Text contrast (WCAG AA) | **No failures.** Lowest: gold stars `#8F6A00` on white 4.97:1; red links `#B23A3A` on off-white 5.38:1; muted text `#5C5C5C` on off-white 6.1:1. White on red (header, buttons) 5.9:1 |
| Non-text contrast (WCAG 1.4.11) | Input borders `#767676` on white 4.5:1 (needs 3:1) – OK |
| Labels | Every field has a label (0 missing) |
| Headings | One `h1` on every page; no skipped levels |
| Errors linked to fields | All field errors are linked (`aria-describedby`) and fields get `aria-invalid` |
| Focus visible | 3 px red outline with offset, e.g. on the log-in field ([`24-keyboard-focus-1280.png`](ux/before/24-keyboard-focus-1280.png)) |
| Touch targets | Buttons, fields, radio and checkbox labels are ≥ 44 px. Smaller: the skip link (40 px high) and stand-alone text links such as "← My requests" (about 20 px high) |
| Sideways scrolling at 375 px | None |
| Motion | No transitions or animations at all |

**Conclusion:** the app is accessible and readable, but it looks plain and a bit "default": every panel, button and section has the same weight, so the eye does not know where to start. Most findings are about **hierarchy and consistency**, not about rules being broken.

### Findings

Severity: **High** = makes a task harder or breaks a rule from CLAUDE.md; **Medium** = clearly visible weakness; **Low** = polish.

| # | Screen | Issue | Criterion | Severity | Proposed fix |
|---|---|---|---|---|---|
| 1 | All (header) | The menu does not show which page you are on: no active state and no `aria-current="page"` | Accessibility (orientation, WCAG 2.4.8), consistency | High | Mark the current section with `aria-current="page"`, shown as a white underline bar or a light pill (not only colour: also bold) |
| 2 | All (header) | All menu links are underlined, and "Log out" is a large outlined button that competes with the menu; on a phone it is the biggest thing in the header | Hierarchy | Medium | Menu links without underline (underline or pill only for hover, focus and current page); "Log out" as a quiet text-style link; logo slightly larger |
| 3 | All (header, phone) | The header takes two rows (104 px, 13 % of a 375 × 800 screen) | Phone behaviour | Medium | Tighter header: logo + Log out on one 52 px row, menu as a compact row of tabs below it (still all links visible, no hamburger) |
| 4 | All (footer) | The footer is one small sentence, with no structure; on short pages it floats in the middle of empty space | Consistency, polish | Low | A calm footer with a thin top border: the name, a short line and "Continente is simulated in this MVP", pinned to the bottom of the window on short pages |
| 5 | All | Skip link is 40 px high | Touch targets (CLAUDE.md ≥ 44 px) | Medium | `min-height: 44px` on the skip link |
| 6 | All | Back links ("← My requests", "← Back to the lists") are small text links of about 20 px high | Touch targets, hierarchy | Medium | Back link as a small "ghost" button with a 44 px tap area |
| 7 | All | Primary and secondary buttons look different on each page: full-width in log-in, profile and payment, auto width elsewhere; "+ Add item" is a full-width outlined button that looks as important as "Post request" | Consistency, hierarchy | Medium | One button system: primary (filled red), secondary (outlined), tertiary/ghost (text). Full width only on phones and only for the main action of a form |
| 8 | All | Cards have the same white surface, the same 8 px radius and almost the same weak shadow, also for the most important card (the next action) | Hierarchy | Medium | Design system with a slightly larger radius, a softer layered shadow, and one "highlight" card style for the next step only |
| 9 | All | No transitions: hover and focus changes jump | Polish | Low | Subtle 150 ms colour/shadow transitions, switched off with `prefers-reduced-motion: reduce` |
| 10 | All (alerts) | Success and notice messages differ only in the colour of the left border (green / amber); the text has the same colour | No colour-only meaning (WCAG 1.4.1, borderline) | Medium | Add a small icon and a hidden word ("Done", "Note", "Error") per type; tinted background per role |
| 11 | All (forms) | Placeholders ("e.g. Leite meio-gordo 1 L") use the browser default colour; on some browsers this is lighter than 4.5:1 | Contrast | Low | Set the placeholder colour explicitly to the muted colour (`#5C5C5C`, 6.4:1 on white) |
| 12 | Landing (1280) | The hero uses only the left 60 %; the right side is empty and there is no visual anchor | Hierarchy, desktop layout (CLAUDE.md "no large empty half") | Medium | Two-column hero: text left, a simple illustration-like card on the right (e.g. a sample shopping list card built with HTML/CSS, no image needed) |
| 13 | Landing | "How it works" cards: the numbered red circles are the strongest element, stronger than the titles | Hierarchy | Low | Smaller, lighter number markers (outlined), stronger card titles |
| 14 | Register (errors) | The summary at the top only says "Please correct the fields marked below"; on a phone the first error can be off screen | Accessibility (WCAG 3.3.1 is met; 3.3.3 helpfulness) | Low | Summary with the number of errors and links that jump to each field |
| 15 | Log in / Register | The form card sits at the top with a large empty area below it on desktop | Desktop layout | Low | Centre the card vertically a bit more and add a one-line intro ("Neighbours shopping for neighbours") |
| 16 | Dashboard | "Welcome to OndeVai." says nothing; three panels with seven buttons all have the same weight ("button soup") | Hierarchy | High | One clear row of primary actions ("New request", "Bring along a list") and the rest as quieter links; replace the filler line with something useful already on the page (e.g. points as text) |
| 17 | Dashboard (phone) | The page is very long (≈1 350 px) because every panel stacks with full-size buttons | Phone behaviour | Medium | Compact action tiles (two per row on phones) instead of panels with button pairs |
| 18 | Dashboard | Stat cards: the label ("Your points") is small and grey, the note under it wraps; points and rating cards differ in height | Hierarchy, alignment | Low | Fixed stat-card layout: label, big number, one-line note; equal heights |
| 19 | New request | The item row is a grey box with a legend "Item 1" sitting on its border (a dated form look); the box colour is the page background, inside a white card | Consistency, polish | Medium | Item rows as light bordered rows with a small "Item 1" label inside; same field style everywhere |
| 20 | New request (1280) | Date and time fields are very wide for 10 and 5 characters | Spacing | Low | Limit their width (like the estimate field) |
| 21 | My requests / feed / groups | Cards are clean, but the request code and the status badge compete at the top; the title line uses the heading font at body size, which looks heavy | Hierarchy | Low | Code smaller and lighter; title in DM Sans semibold; badge first |
| 22 | Request detail | The status badge sits directly under the `h1` with almost no space; "Cancel request" (destructive) looks the same as other secondary buttons | Spacing, hierarchy | Medium | Badge and meta line with breathing room; "Cancel request" as a quiet danger-style text button, separated from "Edit request" |
| 23 | Request detail (delivered, phone) | The main button "I have paid and received my groceries" wraps onto two lines inside a tight highlight card | Phone behaviour | Low | Slightly smaller button text on phones or a shorter label line above it |
| 24 | Feed | The store choice, the "Show requests" button and the tabs are three separate blocks; the tabs look like plain text | Hierarchy, consistency | Medium | One toolbar card: store select + button, with segmented tabs (pill style) directly under it; counts as small badges |
| 25 | Feed detail | The explanation "You take on this whole request…" is small grey text right above "Accept request" | Hierarchy | Low | Show it as a short note box above the button with normal text size |
| 26 | Delivery (checklist) | "Save checklist" is an outlined (secondary) button although it is the main action of that card; item titles mix bold and grey in one long line | Hierarchy | Medium | "Save checklist" as primary until the checklist is complete; product on its own line, brand + rule below in muted text (as on the request page) |
| 27 | Delivery (payment) | The simulated Continente label is a dark chip; good and required. The payment form below it looks like the rest of the page | Hierarchy | Low | Keep the label exactly ("Continente confirmation – simulation"); put the form in the highlight card style so it is clearly "the next step" |
| 28 | Delivery (phone) | "Deliver to" (the address the helper needs) is at the very bottom, below the checklist and the payment form | Phone behaviour | Low | Compact address line ("Deliver to Rui · Rua do Passeio Alegre 520") near the top on phones; full card stays below |
| 29 | Rewards (phone) | The history table squeezes four columns into 343 px: dates wrap onto 3 lines ("24 / Sep / 2026") | Phone behaviour | Medium | On phones show each history row as a two-line list item (what + store left, points right, date below) |
| 30 | Rewards | The balance card is a plain white card; it is the main thing on the page | Hierarchy | Low | Highlight balance card (accent tint), points in the heading font |
| 31 | My groups / group page | Good structure; the "Admin" label and the badges have a different style from the request status badges | Consistency | Low | One badge component with colour roles (neutral, accent, success, warning) |
| 32 | Profile | The rating, points and "My groups" links are squeezed into one small 14 px line under the email | Hierarchy | Low | Small stat chips (rating, points, groups) in the page header |
| 33 | Profile | "Save details" is full width, while the other card's "Remove card" is auto width | Consistency | Low | Follow the button rule of finding 7 |
| 34 | 404 / error page | The title says "Something went wrong" for a page that simply does not exist; the page is mostly empty and only offers the home page | Hierarchy, helpfulness | Medium | Friendly title per case ("We can't find this page" for 404, "Something went wrong" for 500/503), a short explanation, and links to the dashboard (logged in) or home page, in a centred card |
| 35 | Empty states | Empty states are dashed boxes with one grey sentence (e.g. "No open requests from your groups…") | Polish | Low | Empty-state component: small line icon, one-line title, helpful sentence and one action button |

### Not a problem (checked, keep as is)

- Palette and fonts follow CLAUDE.md; contrast is good everywhere.
- Every status has a text label; the timeline marks the current step with text weight and a filled/ring symbol, not only colour.
- Discounts in the points history have a minus sign and the text "Discount used (simulation)", not only grey colour.
- The simulated Continente parts are always labelled "Continente confirmation – simulation".
- Keyboard: every action is a real link, button or form field; focus is visible.

## Round 2 – Design direction (dashboard and Bring along only)

The design system is written as CSS variables in `public/css/app.css` (section "Design system (step 10)").
In this round it only applies to pages whose `<body>` has the class `ds`: the **dashboard** and **Bring along**.
Every other screen still looks exactly as before. Screenshots: [`docs/ux/round2/`](ux/round2/) (A and B, 375 and 1280 px).

### The design system

| Part | Choice |
|---|---|
| Colour roles | background `#F7F4EF`, surface `#FFFFFF`, sunken `#EFE9E1` (toolbars, tabs), text `#2B2B2B`, muted `#5C5C5C`, hairline `#E5DED4` (decoration only), field border `#767676`, accent `#B23A3A` (+ dark `#8F2E2E`, tint `#F9ECEA`), success `#2E6B3A`, warning `#7A4B0B`, error `#A12F2F`, each with a light tint. Colour roles are always combined with a text label |
| Type scale | 13 · 14 · 16 · 18 · 22 · 28 · 36 px (about ×1.2); headings Libre Baskerville, everything else DM Sans; small uppercase "eyebrow" labels for sections |
| Spacing scale | 4 · 8 · 16 · 24 · 32 · 48 · 64 px (`--space-0` … `--space-6`) |
| Shape and depth | radius 8 px (buttons, fields, chips) and 14 px (cards); three shadows: small, normal, lifted (hover) |
| Buttons | primary (filled red), secondary (white with hairline border, red on hover), ghost (text only); 44 px high; semibold text |
| Fields | 44 px high, 8 px radius, darker border on hover, 3 px red focus ring (unchanged) |
| Cards | white, hairline border, 14 px radius; clickable cards lift 1 px with a soft shadow on hover |
| Badges and chips | one pill component (13 px semibold) with colour roles |
| Header | menu without underlines; the current page is marked with `aria-current="page"`, a red bar and bold text (not only colour); "Log out" as a quiet text button; logo larger; header sticks to the top |
| Empty states | icon in a circle, a short title in the heading font, the explaining sentence |
| Icons | small inline SVG line icons (`icon()` helper), always next to text and hidden from screen readers |
| Motion | 160 ms colour/shadow transitions; all switched off with `prefers-reduced-motion: reduce` |

### Applied to the two screens

- **Dashboard** (findings 16–18):
  - The greeting now has the date as an eyebrow and a question as its subtitle.
  - **Two large action tiles** replace three panels with seven buttons: "Need something from Continente? → New request" and "Going to Continente? → Bring along a list".
  - Points and rating are stat cards.
  - The other five links are a quiet **shortcut list** with icons and a one-line hint.
- **Bring along** (findings 24, 35):
  - The store choice sits in one toolbar card.
  - The tabs are a **segmented control**, with the count as a small badge (screen readers hear "2 requests").
  - Request cards have a clearer title, icons for distance, deadline and stores, and group chips.
  - The empty state now has an icon and a title.
- **Header** (findings 1–3, 5) and **footer** (finding 4) on these two pages.

### Two variants

| | Variant A – calm (default) | Variant B – warm |
|---|---|---|
| Header | white, sticky, red logo, charcoal menu, red bar under the current page | red band as before, white menu, white bar under the current page |
| Cards | hairline border, almost no shadow | no border, soft shadow |
| Main action | white tile with a red icon | filled red tile ("New request") |
| Feel | quiet and modern; red only for actions and the current page | closer to the current look and the Assignment 1 mock-ups; stronger brand colour |
| Screenshots | `A-dashboard-*.png`, `A-feed-*.png` | `B-dashboard-*.png`, `B-feed-*.png` |

Variant B is the same CSS plus the class `ds--bold` on `<body>`; the screenshots switch it on in the browser, so the app has no preview switch.

### Checks

- Contrast measured on all 16 round-2 screenshots: **no WCAG AA failures** in either variant. The lowest are muted text on the sunken tabs, 5.54:1, and white on red, 5.9:1.
- No targets under 44 px (the skip link is now 44 px), no sideways scrolling, one `h1` per page.
- Tests: Unit 258 and HTTP 121 passed; Playwright 36 runs (desktop + phone) passed, with no selector changes needed.

**Your choice:** A, B, or a mix (for example the A header with B's filled main tile). After that, round 3 rolls the design out to every screen.

**Chosen: variant A (calm).**

## Round 3 – Roll-out: changes made

Variant A is now the design of **every** screen. `public/css/app.css` was rewritten as one stylesheet:
1. design tokens in `:root`;
2. base;
3. layout;
4. header and footer;
5. components;
6. pages;
7. helpers;
8. wider screens and reduced motion.

The round-2 scoping (`body.ds`) and variant B are gone. The design system is now part of the UI rules in `CLAUDE.md`.

After-screenshots: [`docs/ux/after/`](ux/after/), with the same 24 states and widths as [`docs/ux/before/`](ux/before/) and the same file names.

### Before / after per screen

| Screen | Before | After | What changed (finding numbers from round 1) |
|---|---|---|---|
| All: header | [375](ux/before/05-dashboard-375.png) | [375](ux/after/05-dashboard-375.png) | White header that stays at the top; red logo; menu without underlines; current page marked with `aria-current`, a red bar and bold text (1, 2); "Log out" as a quiet text button; phone header 104 → 89 px (3) |
| All: footer | [1280](ux/before/01-landing-1280.png) | [1280](ux/after/01-landing-1280.png) | Thin top line, name + one line, and "Continente's part (till, card, points) is simulated in this MVP" (4) |
| All: messages | [375](ux/before/15-delivery-payment-simulated-till-375.png) | [375](ux/after/15-delivery-payment-simulated-till-375.png) | Tinted box per type with its own icon (check, info, warning), plus a hidden word "Done / Note / Error" for screen readers (10) |
| All: buttons, fields, cards | – | – | One button system: primary, secondary, ghost, danger. A form's main button is full width only on phones (7). Cards with hairline border, 14 px radius and a soft lift on hover (8). 160 ms transitions, off with reduced motion (9). Placeholder colour 6.4:1 (11). Skip link and back links 44 px (5, 6) |
| Landing | [1280](ux/before/01-landing-1280.png) · [375](ux/before/01-landing-375.png) | [1280](ux/after/01-landing-1280.png) · [375](ux/after/01-landing-375.png) | Two-column hero with an example request card (HTML, no image, hidden from screen readers) (12); quiet outlined step numbers (13) |
| Register (errors) | [375](ux/before/03-register-errors-375.png) | [375](ux/after/03-register-errors-375.png) | Error summary with the number of fields and a link to each message, in the order of the form (14); short intro line (15) |
| Log in | [1280](ux/before/04-login-1280.png) | [1280](ux/after/04-login-1280.png) | Intro line, card footer separated by a hairline (15) |
| Dashboard | [375](ux/before/05-dashboard-375.png) · [1280](ux/before/05-dashboard-1280.png) | [375](ux/after/05-dashboard-375.png) · [1280](ux/after/05-dashboard-1280.png) | Two action tiles instead of three panels with seven buttons; stat cards; shortcut list (16, 17, 18) |
| New request | [1280](ux/before/06-new-request-1280.png) | [1280](ux/after/06-new-request-1280.png) | Item rows as light bordered blocks with the "Item 1" label inside (19); "+ Add item" as a ghost button; date and time no wider than needed (20) |
| My requests | [1280](ux/before/07-my-requests-1280.png) | [1280](ux/after/07-my-requests-1280.png) | Card title in DM Sans, smaller and lighter code, badge first (21) |
| Request detail | [open](ux/before/08-request-open-1280.png) · [delivered](ux/before/10-request-delivered-375.png) | [open](ux/after/08-request-open-1280.png) · [delivered](ux/after/10-request-delivered-375.png) | Space between title, badge and timeline; "Cancel request" as a quiet danger button, apart from "Edit request" (22); the highlighted next-step card has a red top edge; a long button label wraps with room around it (23) |
| Bring along | [375](ux/before/12-feed-375.png) · [1280](ux/before/12-feed-1280.png) | [375](ux/after/12-feed-375.png) · [1280](ux/after/12-feed-1280.png) | Toolbar card, segmented tabs with count badges, cards with icons and group chips (24) |
| Bring along detail | [1280](ux/before/13-feed-detail-1280.png) | [1280](ux/after/13-feed-detail-1280.png) | "You take on this whole request…" as a readable note box above the button (25) |
| Delivery: checklist | [375](ux/before/14-delivery-checklist-375.png) | [375](ux/after/14-delivery-checklist-375.png) | Product on its own line, brand and rule below; "Save checklist" is primary until every item is handled (26); on phones "Deliver to …" right under the title (28) |
| Delivery: payment (simulated Continente) | [375](ux/before/15-delivery-payment-simulated-till-375.png) | [375](ux/after/15-delivery-payment-simulated-till-375.png) | The next-step card is highlighted when there is something to do; the label "Continente confirmation – simulation" is unchanged (27) |
| Rewards | [375](ux/before/17-rewards-375.png) · [1280](ux/before/17-rewards-1280.png) | [375](ux/after/17-rewards-375.png) · [1280](ux/after/17-rewards-1280.png) | On phones each history row is a two-line block (no dates over three lines) (29); balance in a soft red card (30) |
| My groups / group page / search / join | [groups](ux/before/18-my-groups-1280.png) · [group](ux/before/19-group-page-admin-1280.png) | [groups](ux/after/18-my-groups-1280.png) · [group](ux/after/19-group-page-admin-1280.png) | One badge style (the "Admin" label is a badge now) (31); the invite card is highlighted; empty states (35) |
| Profile | [1280](ux/before/22-profile-1280.png) | [1280](ux/after/22-profile-1280.png) | Rating, points and "My groups" as chips under the title (32); buttons follow the button rule (33) |
| 404 / error page | [1280](ux/before/23-404-1280.png) | [1280](ux/after/23-404-1280.png) | A title per case ("We can't find this page", "This form has expired", "OndeVai is not available right now"…), centred card with an icon, and a link to the dashboard when logged in (34) |
| Empty states | – | – | One component (icon, title, sentence, maybe a button) on My requests, My deliveries, My groups, group search, group page, Rewards and Bring along (35) |

### Findings not (fully) done

- **3:** the phone header still has two rows (logo + Log out, then the menu). It is 15 px lower than before and calmer, but a one-row phone header would need a hamburger menu, which hides the menu behind a click.
- **15:** the log-in and register cards are not centred vertically; an intro line was added instead.

### Checks after the roll-out

- **Contrast**, measured on all 48 after-screenshots: no WCAG AA failures. The lowest are the gold stars (4.97:1, decoration next to text), red links on off-white (5.38:1) and muted text on the sunken tabs (5.54:1).
- No touch targets under 44 px, no form field without a label, one `h1` per page, error messages linked to their fields, no sideways scrolling at 375 px, focus visible.
- **Tests:** see the summary in `docs/TESTING.md`. Two tests were updated because the text changed on purpose:
  - `tests/e2e/requests.spec.ts`: the error summary now says "Please correct these N fields:", where it used to say "Please correct the fields marked below.";
  - `tests/Http/ErrorHandlingTest.php`: the 404 page title is "We can't find this page", where it used to be "Something went wrong".

  No other selectors needed changing: link and button texts, labels and the classes the tests use were kept.
- **One design problem caught by the tests:** on a page with no groups, "Find public groups" appeared twice, in the page header and in the new empty state; Playwright refused the ambiguous link.
  - **Fixed in the design, not in the test:** an empty state only gets a button when the page header does not already offer that action. This applies to My groups, My requests and My deliveries.
  - The rule is in `CLAUDE.md`.
- **Final run:** PHPUnit 538 (Unit 258, Integration 159, HTTP 121) and Playwright 36 runs (18 desktop, 18 phone), all passing.

### Feedback after round 3 (your remarks)

| Remark | Change |
|---|---|
| "What would you like to do today?" | Removed; the dashboard starts with the date and "Hello, Inês" |
| "Deadline" needs a colon | "Deadline: Sun 8 Nov, 17:45" on every card (My requests, Bring along, My deliveries, group page) |
| "You take on this whole request…" too long | Now "You take the whole list. Skip what the store doesn't have."; "Where to deliver" shortened too |
| Too much text, e.g. the log-in page | Intro lines removed from log in and register. Hints, empty states and explanations shortened on: dashboard, new request, request page, delivery page, profile, group form, group page, leave, search, join, footer. The required texts are unchanged: the label "Continente confirmation – simulation" and the estimate hint from SPEC.md |
| The screen does not fit at every size | All 18 main pages checked at 15 widths (320, 360, 390, 414, 480, 600, 700, 768, 820, 900, 1024, 1100, 1280, 1440, 1920 px): no sideways scrolling, nothing sticking out. The only problem was the menu at 320 px (wrapped onto a second row): now slightly smaller text below 360 px, so it stays on one row |

| Room on the left and right on a wide screen (your screenshot) | From 1440 px the content may be 76rem wide (was 60rem); form cards keep their narrow width. On very wide monitors some margin stays, so lines remain readable |
| The dashboard does not fit | Desktop layout: tiles and stats on the left, the shortcut list next to them. The whole dashboard now fits without scrolling at 1280×720, 1536×660 (a 1080p laptop at 125 % scaling) and 1920×950 |
| Still too much text in "How it works" | "Say what you need and by when." · "Someone going anyway takes it along." · "Pay back by MB Way or cash. Helpers earn points."; the hero sentence is shorter too |

A new "Copy" rule in the design system in `CLAUDE.md` keeps texts short in later changes.

**Tests:** Playwright 36 runs, Unit 258 and HTTP 121 all passing. No test changes were needed. Contrast was measured again on the 48 after-screenshots, with no failures.

### Extra improvements and more demo data (after round 3)

| Change | Why |
|---|---|
| Bring along: choosing a store updates the list right away; the "Show requests" button is only there without JavaScript | One step less; the page still works without JavaScript |
| Request page title "Your request · 4 items", with the badge and "Code: …" under it | The code is a reference, not a name; the title now says what it is |
| New request on phones: "Post request" and "Back" stay visible at the bottom of the screen | The form is long; the main action is always in reach |
| Thin progress bar on the cards in My requests and My deliveries (1/5 posted … 5/5 closed, green when closed; none for expired or cancelled) | See at a glance how far each request is; the badge says the same in words |
| Demo data: 4 more stores (Antas, Gaia Jardim (Arrábida), Bom Dia Foz, Bom Dia Campo 24 de Agosto; addresses and coordinates from OpenStreetMap), 5 more neighbours, 8 open requests and 2 closed deliveries with points and ratings | Every store and screen has realistic content in the demo |

**Checks:**
- All pages at 15 widths (320–1920 px): no problems.
- 48 after-screenshots refreshed: no contrast failures, no small targets.
- Tests: 6 integration tests got new numbers because of the extra demo data (see `docs/TESTING.md` and the commit).

### Full width at 1280 px (your remark)

- **Wider content:** the maximum width went from 60rem (960 px) to 80rem (1280 px). On a 1280 px screen the logo is now at the left edge and the menu (or "Log in / Register") at the right edge, with the normal 24 px margin; the content lines up with them. On wider monitors a margin stays, so lines remain readable.
- **Bring along:** the store choice is a compact card with a normal field width.
- **Request page:** the code is no longer shown twice. It stays next to the badge and is gone from the details list.
- **Tests:** two Playwright selectors in `tests/e2e/requests.spec.ts` now read the code from `.request-code .code`; they used to read `.details .code`.

### Header and footer full width (option B)

The header and footer now always run across the whole screen: the logo at the far left, the menu (or "Log in / Register") at the far right, on every screen width. The content stays centred and at most 80rem (1280 px) wide, so lines remain readable. The UI rule in `CLAUDE.md` was changed to match (it used to say "content aligned with the header"). Checked at 15 widths (320–1920 px) and on the 48 after-screenshots: no problems; the dashboard still fits on one screen at 1280×720, 1536×660 and 1920×950.

### Dashboard, header and card number (your remarks)

| Remark | Change |
|---|---|
| The shortcut list should line up with the two tiles | The "Shortcuts" title is now inside the card. On desktop the card starts level with the tiles and ends level with the stat cards (measured: same top and bottom at 1280, 1536 and 1920 px); the five links share the height |
| "(you advance the money)" not needed | Removed from the request detail in Bring along |
| "Card ending in …" is not needed for a loyalty card | The profile shows the full Cartão Continente number in groups of four (only to its owner); the delivery page keeps the short hint "(…5162)" for which card to scan |
| The header can be a bit bigger | Desktop: 64 px instead of 44 px, a larger logo and slightly larger menu; phones: a slightly larger logo. The dashboard still fits on one screen at 1280×720, 1536×660 and 1920×950 |

### Stores as boxes, and "Every store" (your remark)

- **New request:** the stores are boxes (two per row on desktop) instead of a long list of checkboxes. A checked store gets a red edge and tint. "Continente" is not repeated in every box; it stays in the label for screen readers, so the full name is still announced.
- **"Every store":** a choice above the boxes that checks or unchecks all of them, and follows the boxes. It only checks the stores that exist now; a store added later is not included automatically (that would need a data model change). It uses JavaScript; without JavaScript it stays hidden and the boxes still work.
- **Display:** on the cards (My requests, Bring along, My deliveries, group page) and on the request, Bring along and delivery pages, the stores are small boxes instead of a comma-separated line. A request with every store shows one box, "Every store".
- **How it works:**
  - The repositories join the store names with `|` and add `all_stores`, which is true when a request has every store.
  - `store_chips()` and `store_name()` in `helpers.php` draw the boxes.
- **Tests:** a new unit test (`StoreChipsTest`) and a new Playwright test for "Every store".

### Group page, request outcomes and smaller remarks

| Remark | Change |
|---|---|
| Landing: only "Porto" | The small label above the main heading says "Porto" |
| Show who accepted or completed a request | Cards in My requests show "Accepted by Inês" while under way and "Completed by Inês" once closed |
| After buying, show what was taken | From *bought* on, the requester's request page shows "What Inês bought": each item with a label *Bought*, *Other brand taken* or *Skipped* (skipped items are greyed out and struck through, and always labelled) |
| No hint when searching public groups | "Part of the name is enough. Private groups are not listed." removed |
| The group page was a mess | "Leave group" is a quiet button at the top right next to the title (you still confirm on the next page). "Open requests" and "Members" are two cards side by side; the requests are rows inside their card, the link to Bring along sits in the card header, and an empty group shows a small empty state inside the card |


## Round 4 – Receipt screens (Assignment 3, integration step 7)

What a passed or refused receipt check from Distill looks like. Same design system: no new colours, sizes or components, only a small "check" icon and layout rules for receipt lines. Screenshots (desktop, demo data): `docs/screenshots/integration/`.

| Screen | What was added |
|---|---|
| Request page (requester), after a receipt check | "What Inês bought" with a **Checked by receipt** badge (icon and text), the store and the purchase time. Per item in list order: *Bought* with its receipt line(s), *Other brand* with "Asked: … · Taken: …", *Not available* greyed out and labelled. Several lines for one item below each other; a weighed line as "0.452 kg × €1.99/kg". The amount to repay in a soft red box. The receipt's own total is never shown: it can include the helper's own shopping |
| Task page (helper), before sending | Next to **Upload receipt**: "Scan your receipt in Distill. You have 10 minutes; the photo is deleted afterwards. Only the items for this request are sent." |
| Task page, after a send | The same overview, with "Fernanda will repay €3.48." The checklist card makes way for it |
| Task page, after a refusal | The reason and the next step in the Receipt card, from one map for every 3.2 error code (`ReceiptRefusalText`). The message at the top only says "OndeVai did not accept the receipt. See why in the Receipt card below.", so the reason is not shown twice |
| My requests, My deliveries | A small **Receipt checked** badge next to the status on cards with a receipt match |
| Bought without a receipt | Unchanged (still "confirmed by Continente (simulation)", no badge) |

**Checks:** 360 px (no sideways scrolling, checked by Playwright) and 1280 px; prices end at the card's right edge whatever the badge width; badges use the measured success and warning text pairs (at least 4.5:1) and always have a text; every value from Distill is escaped (tested with `<script>alert(1)</script>` as a line name).
