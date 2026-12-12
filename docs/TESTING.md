# OndeVai – Testing

## Summary

Test report of step 9 (testing round), 06/11/2026. Every suite passes.

| Suite | Command | Tests | What it covers |
|---|---|---|---|
| Unit (PHPUnit) | `vendor/bin/phpunit --testsuite Unit` | 285 | Rules without a database: validation, router, CSRF, codes, status and expiry, feed, distance, checklist, payment reports, simulated Continente, points (Lisbon weeks and months), closing order, ratings, group rules |
| Integration (PHPUnit) | `vendor/bin/phpunit --testsuite Integration` | 168 | Services and database constraints against the Neon **test** branch, incl. real races (two processes) for accepting and closing, and leaving a group as all-or-nothing |
| HTTP (PHPUnit) | `vendor/bin/phpunit --testsuite Http` | 125 | The real app on a test server (`php -S`, ports 8010–8012): log-in and CSRF checks for **every route**, other users' data, changed form values, error pages, production without database |
| End-to-end (Playwright) | `npx playwright test` | 20 tests × 2 = 40 runs (20 desktop, 20 phone), incl. the smoke test | Critical flows in a real browser, each test on **desktop** and at **360 px phone** width, incl. the full regression test (`regression.spec.ts`) |
| Smoke (Playwright, by hand) | `BASE_URL=https://ondevai.onrender.com npx playwright test --config playwright.smoke.config.ts` | 1 × 2 | Read-only check of the live site: landing, log in as Inês, Bring along, Rewards. Passed against https://ondevai.onrender.com on 18/11/2026 (desktop and phone). Also runs in the normal Playwright run, locally |
| External (PHPUnit, by hand) | `vendor/bin/phpunit --group external` | 1 | Calls the **real** Nominatim service with a known Porto address (Avenida da Boavista 2528) and checks the coordinates are within about 1 km. Not in the normal run: it needs internet, and Nominatim allows one request per second |
| Manual checks | this file, below | 109 | Flow 1: 14 · Flow 2: 19 · Flow 3: 23 · Flow 4: 16 · Flow 5: 25 · Step 10: 12. All "As expected" (18–20/11/2026) |

- `vendor/bin/phpunit` runs Unit, Integration and HTTP together (578 tests); the external test is excluded in `phpunit.xml`.
- Integration step 2 (API foundation, 10/12/2026): Unit 325 and HTTP 131 tests, all pass. New: `tests/Unit/Api/` (partner key, JSON body, every contract error code against `docs/contract-examples/error-*.json`) and `tests/Http/ApiFoundationTest.php` (its own test server on port **8013**).
- Integration step 3 (connecting accounts, 10/12/2026): Unit 345, Integration 177 and HTTP 149 tests, all pass, plus `tests/e2e/connect.spec.ts` (desktop and phone). New: `ConnectRulesTest`, `ConnectionServiceTest`, `tests/Http/ConnectFlowTest.php` (own test server on port **8014**). The Playwright test never reaches Distill: it reads OndeVai's redirect without following it.
- Integration step 4 (3.1 and 3.3, 10/12/2026): new `MoneyTest`, `tests/Unit/Api/ApiKernelTest.php` (500 without details, 503 when the database is down), `tests/Integration/RequestUpdatedAtTest.php` (every status change sets `requests.updated_at`) and `tests/Http/HelperRequestsApiTest.php` (own test server on port **8015**).
- Integration step 5 (3.2 receipt match, 10/12/2026): new `ReceiptMatchValidatorTest`, `ReceiptMatchRulesTest` (incl. every store name and the October time change), `ConcurrentReceiptMatchTest` (two processes), `ReceiptMatchPointsTest` and `tests/Http/ReceiptMatchApiTest.php` (own test server on port **8016**).
- Integration step 6 (Upload receipt, 4.1 and 4.2, 10/12/2026): new `HttpDistillClientTest`, `FakeDistillClientTest`, `ReceiptCheckStateTest`, `ReceiptRefusalTextTest`, `DistillConfigTest`, `GuestSessionServiceTest`, `ReceiptLookupTest`, `DistillCallLogTest`, `tests/Http/GuestSessionFlowTest.php` (own test servers on ports **8017** and **8018**, with the fake Distill) and `tests/e2e/receipt.spec.ts`. No automated test calls the real Distill: with `APP_ENV=test` the real client is never used.
- Integration step 7 (receipt screens, 10/12/2026): new `ReceiptOverviewTest` (each outcome, a kg line, two lines for one item, escaping), a rewritten `ReceiptRefusalTextTest` (every 3.2 code has a reason and a next step), three more tests in `GuestSessionFlowTest` (the receipt total never shown, the badge only with a match) and two more Playwright tests in `receipt.spec.ts`, which also save the screenshots in `docs/screenshots/integration/`.
- Run PHPUnit and Playwright **one after the other**: both reset the test branch. Playwright and the HTTP tests also need ports 8000 and 8010–8018 free, so stop your own `php -S` first.
- `TEST_DATABASE_URL` (Neon test branch) must be in `.env`; the tests refuse to run against `DATABASE_URL`.

### Known limitations

- Without JavaScript a new request has one item row ("+ Add item" needs JavaScript); the server still accepts several rows.
- Render's free plan sleeps after 15 minutes without visitors: the first page then takes about 50 seconds. Neon can also need a few seconds to wake up; meanwhile pages say "OndeVai can't reach its database right now".
- Addresses are looked up with Nominatim (one request per second, best effort). When an address is not found, the usual Continente is used as the user's location, so distances are rougher.
- Expiry is checked whenever requests are read (no background job): an overdue request is only marked *expired* in the database when someone opens a page.
- Continente is simulated: no real card or till data is checked, and points cannot really be redeemed.
- No password reset, no email confirmation and no limit on log-in attempts.
- Running the app locally and the Integration, HTTP and Playwright tests needs a direct connection to Neon on port 5432. Some networks block it (for example the university Wi-Fi: the connection is cut after about 20 seconds with "server closed the connection unexpectedly"); use another network or a hotspot. The deployed site on Render is not affected.
- "Copy link" uses the browser's clipboard; where that is not allowed (plain `http://` on a phone) it falls back to selecting the link.
- One Playwright run credits Inês 4 times in one week (her limit is 5), so the points checks still pass; more tests that credit her would need another helper.

## Security tests (HTTP suite)

| What | Test | How |
|---|---|---|
| Every route is covered | `RouteSecurityTest::testEveryRouteOfTheAppHasALineInThisTest` | Compares the route list of `src/routes.php` with the test's table: a new route without a security line makes the test fail |
| Log-in required | `testPagesThatNeedLoginSendVisitorsToTheLogInPage`, `testActionsThatNeedLogin…` | Every page and action except landing, register, log in, `/health` and the invite link sends a logged-out visitor to `/login`; actions change nothing |
| CSRF | `testEveryPostWithoutAToken`, `testEveryPostWithAWrongToken`, `testAValidTokenIsAccepted` | Every POST without a token or with a wrong token gets 419 "This form has expired" and the database is unchanged (a fingerprint of 11 tables) |
| Log out | `testLogOutEndsTheSession` | The same cookie no longer opens the dashboard |
| Other users' data | `CrossUserAccessTest::testSomeoneElsesDataIsNotFoundAndNothingChanges` (22 cases) | Someone else's request (view, edit, cancel, paid, rating), group-only requests (view, accept), someone else's delivery (page, checklist, payment, delivered, payment received, rating), a group you are not in (page, leave, join without link): always 404, nothing changes |
| Changed form values | `CrossUserAccessTest` (5 tests) | Planted `to_user_id`/`from_user_id` in a rating, `user_id` in the profile, a group you are not in, checklist items of another request, a store the request does not allow |
| Error pages | `ErrorHandlingTest` | Friendly 404 and 405 pages in the layout. With `APP_ENV=production` and no database: 503 "OndeVai can't reach its database right now", `Retry-After`, no PHP errors, stack traces, file names or connection details; `/health` answers 503; the session cookie is `Secure; HttpOnly; SameSite=Lax`. For comparison, `APP_ENV=local` does show the raw error, which proves the leak checks can see a leak |

## Coverage of the acceptance criteria

Each acceptance criterion of `SPEC.md` with the tests and manual checks that cover it.
U = Unit, I = Integration, H = HTTP, E = Playwright (desktop + phone), M = manual check in this file.
Gaps found in step 9 are marked **(new)**: they were covered by hand only (or only in a service) and now have a test.

| Story | Acceptance criterion | Automated | Manual |
|---|---|---|---|
| US-01 | Registration needs name, unique email, password ≥ 5, address + postcode, usual Continente | U `UserValidatorTest`; I `AccountServiceTest` (duplicate email, invalid saves nothing); I `SchemaConstraintsTest`; E `accounts` (errors next to fields) | 1.2–1.4 |
| US-01 | Address converted to coordinates; not found → user told, usual Continente used | U `NominatimGeocoderTest`; I `AccountServiceTest::testRegisterWithUnknownAddress…`; U `FeedRulesTest::testHomeFallsBack…`; External `NominatimLiveTest` **(new)** | 1.5 |
| US-01 | Street address only shown to the accepted helper | I `BringAlongServiceTest::testFeedNeverShowsTheAddress`, `testOnlyTheAcceptedHelperGetsTheDeliveryWithTheAddress`; H `PageContentTest::testRequestDetailShowsEveryItem…` **(new)**; E `helping`, `regression` | 3.4, 3.8 |
| US-01 | Address and usual Continente can be changed on the profile | I `AccountServiceTest::testChangingTheAddressLooksItUpAgain`; H `CrossUserAccessTest::testAProfileChange…` **(new)** | 1.10 |
| US-01 | Wrong email or password: one generic message | I `AccountServiceTest` (wrong password, unknown email); E `accounts::a failed log in…` | 1.6 |
| US-01 | All pages except landing, register and log in require login | H `RouteSecurityTest` (every route) **(new)**; E `accounts::pages behind log in…` | 1.9 |
| US-01 | Log out ends the session | H `RouteSecurityTest::testLogOutEndsTheSession` **(new)**; E `accounts::register…log out…` | 1.9 |
| US-11 | 13-digit card + phone; one card per account and one account per card | U `UserValidatorTest`; I `AccountServiceTest` (linking, someone else's card); I `SchemaConstraintsTest` | 1.11–1.13 |
| US-11 | The card can be removed again | I `AccountServiceTest::testRemovingACardClearsCardAndPhone` | 1.13 |
| US-02/03 | At least 1 item; product required, brand optional, quantity ≥ 1 | U `RequestValidatorTest`; I `SchemaConstraintsTest`; E `requests::form errors…` | 2.4, 2.7 |
| US-02/03 | With a brand: rule *Other brand is fine* (default) or *Only this brand* | U `RequestValidatorTest::testUnknownRuleWithBrandIsRejected`; I `SchemaConstraintsTest::testOnlyThisBrandWithoutBrandIsRejected`; E `requests` | 2.2, 2.7 |
| US-02/03 | Without a brand any brand is fine and the rule is not asked | U `RequestValidatorTest::testWithoutBrandTheRuleIsAlwaysOtherBrandOk`; I `SchemaConstraintsTest::testItemWithoutBrandGetsOtherBrandOkByDefault` | 2.2 |
| US-04 | At least one store; stores apply to the whole list | U `RequestValidatorTest` (no store, unknown store); I `RequestServiceTest::testCreateSaves…` | 2.4 |
| US-04 | Deadline in the future and at most 7 days ahead | U `RequestValidatorTest` (invalid deadline, exactly 7 days, one minute ahead) | 2.5, 2.16, 2.17 |
| US-04 | Estimated total optional; when given > €0 | U `RequestValidatorTest`; I `SchemaConstraintsTest` (0 rejected, empty accepted) | 2.6 |
| US-05 | Everyone and/or one or more of my groups; at least one | U `RequestValidatorTest` (no visibility, only a group, group you are not in); I `RequestServiceTest::testSharingWithAGroupYouAreNotInIsRefused`; H `CrossUserAccessTest::testSharingWithAGroup…` **(new)** | 2.4 |
| US-05 | Group-only request never shown to non-members, also not via a direct URL | U `FeedRulesTest`; I `BringAlongServiceTest` (hidden, direct URL); H `CrossUserAccessTest` (view, accept) **(new)**; E `helping`, `groups` | 3.5, 5.13 |
| US-06 | Open request past its deadline becomes *expired* and leaves all feeds | U `RequestStatusTest`; I `RequestServiceTest::testOverdueOpenRequestBecomesExpiredWhenRead`; I `BringAlongServiceTest::testExpiredRequestsLeaveTheFeed`; I `GroupServiceTest::testRequestsPastTheirDeadlineDoNotCount` | 2.13 |
| US-14 | Timeline open → accepted → bought → delivered → closed (or expired / cancelled) | U `RequestStatusTest` (timelines); E `helping` (status at each step) | 2.9, 4.6 |
| US-14 | Amount shows "verified by Continente" when it comes from the till | I `RequestServiceTest::testDetailShowsTheVerifiedAmount…`; E `helping`, `regression` | 4.1 |
| US-22 | Cancel only while *open* | I `RequestServiceTest` (open, other user, accepted, expired); H `CrossUserAccessTest` (cancel) **(new)**; E `requests` | 2.10, 2.11 |
| US-28 | While open: change items, stores, deadline, estimate, visibility with the same rules | I `RequestServiceTest::testUpdateReplaces…`, `testInvalidUpdateKeepsTheOldVersion`; E `requests::Fernanda changes…` | 2.18 |
| US-28 | The request code stays the same | I `RequestServiceTest::testUpdate…KeepsTheCode`; E `requests` | 2.18 |
| US-28 | Accepted, expired or cancelled: no longer changeable | I `RequestServiceTest` (accepted, expired); I `BringAlongServiceTest::testEditAfterAcceptIsRefused`; E `requests::a closed request has no Edit button…` | 2.19, 3.10 |
| US-28 | Helper accepts while editing: changes not saved, requester sees a message | I `RequestServiceTest::testRepositoryRefusesUpdateWhenNoLongerOpen`; H `PageContentTest::testChangesAreNotSavedWhenAHelperAccepted…` **(new)** | 3.10 |
| US-07/08 | Helper chooses the store (default: usual Continente) | I `BringAlongServiceTest::testWithoutAStoreTheUsualContinenteIsUsed`; E `helping` | 3.1, 3.3 |
| US-07/08 | Tabs *My groups* / *All open requests*, only requests for that store, sorted by distance | U `FeedRulesTest` (tabs, store, sorting); I `BringAlongServiceTest` (tabs, nearest first, store) | 3.1–3.3 |
| US-07/08 | Only open, unexpired requests of other users | U `FeedRulesTest` (own, open only, deadline); I `BringAlongServiceTest` | 3.6 |
| US-07/08 | Card: stores, deadline, item count, estimate, distance, requester rating; never the address | I `BringAlongServiceTest::testFeedShowsTheRequestersRating`, `testFeedNeverShowsTheAddress`; E `helping` (card text) | 3.1, 3.4 |
| US-07/08 | Detail shows all items with their rules | H `PageContentTest::testRequestDetailShowsEveryItemWithItsBrandRule` **(new)** | 3.22 |
| US-09 | The whole request, one helper per request; missing items *skipped* | I `SchemaConstraintsTest::testSecondAssignmentForSameRequestIsRejected`; U `ChecklistRulesTest` | 3.7, 3.12 |
| US-09 | Two helpers at once: only the first succeeds, the second sees a message | I `ConcurrentAcceptTest` (two processes); I `BringAlongServiceTest::testSecondHelperGetsTaken`; H `PageContentTest::testTheSecondHelperSees…` **(new)** | 3.9 |
| US-09 | After accepting: address and request code | I `BringAlongServiceTest::testOnlyTheAcceptedHelperGetsTheDelivery…`; E `helping`, `regression` | 3.7 |
| US-10 | Each item *bought*, *other brand taken* (only with a brand and *Other brand is fine*) or *skipped* | U `ChecklistRulesTest`; I `BringAlongServiceTest::testChecklistRejectsOtherBrandForOnlyThisBrand` | 3.12 |
| US-10 | Every item handled before checkout | U `ChecklistRulesTest::testCheckoutIsOnlyPossibleWhenEveryItemIsHandled`; U `PaymentReportValidatorTest::testIncompleteChecklistIsRefused`; E `helping` | 3.11 |
| US-12 | Helper reports store and amount on the delivery page; card from the profile | U `PaymentReportValidatorTest`; I `BringAlongServiceTest::testScannedCardIsConfirmedByContinente`; E `helping`, `regression` | 3.15 |
| US-12 | Only with a complete checklist and a store of the request | U `PaymentReportValidatorTest` (incomplete, store not allowed); I `SchemaConstraintsTest::testTillTransactionAtStoreNotAllowed…`; H `CrossUserAccessTest::testPaymentAtAStore…` **(new)** | 3.14 |
| US-12 | Continente confirms (simulated, labelled); request *bought* with a verified amount | U `SimulatedContinenteGatewayTest` (incl. label); I `BringAlongServiceTest`; E `helping` ("Continente confirmation – simulation") | 3.15, 3.16 |
| US-12 | Not confirmed (card not scanned): not verified, no points, request continues | U `PaymentReportValidatorTest::testForgottenCardIsValidButNotScanned`; I `BringAlongServiceTest::testForgottenCardIsNotVerified…`; E `helping::a helper who forgot to scan…` | 3.21 |
| US-13 | Without a card: same form, *bought*, "not verified, no points" | U `PaymentReportValidatorTest::testWithoutCard…`; I `BringAlongServiceTest`; I `ClosingServiceTest::testUnverifiedAmountClosesWithoutPoints` | 3.17, 3.18, 4.12 |
| US-16 | Delivered → requester confirms → helper confirms → *closed* | U `ClosingRulesTest`; I `ClosingServiceTest` (order, once); I `ConcurrentCloseTest`; E `helping`, `regression` | 3.19, 4.1–4.6 |
| US-17 | 100 points only if verified, ≥ €10, pair < 5 this month, helper < 5 this week | U `PointsServiceTest` (each rule, Lisbon weeks and months); I `ClosingServiceTest` (each limit) | 4.4, 4.12, 4.13 |
| US-17 | Points in the ledger; 100 points = €1 | U `PointsServiceTest::testPointsInEuros`; I `ClosingServiceTest`, `SchemaConstraintsTest` (one credit per request); E `helping`, `regression` (Rewards row) | 4.4 |
| US-20 | Balance in points and euros; history of deliveries and discounts used | I `ClosingServiceTest::testBalanceIsEarnedMinusUsedAndTheHistoryShowsBoth`; E `helping`, `regression` | 4.14, 4.16 |
| US-25 | After *closed*, each side rates the other once (1–5, optional comment) | U `RatingRulesTest`; I `ClosingServiceTest` (rating); H `CrossUserAccessTest::testARatingAlwaysGoesToTheOtherPerson…` **(new)**; E `helping`, `regression` | 4.7–4.10 |
| US-25 | Average and count on request cards and profiles | I `BringAlongServiceTest::testFeedShowsTheRequestersRating`; H `PageContentTest::testProfileShowsTheAverageRatingAndCount` **(new)**; E `helping` | 4.11 |
| US-18 | Name and type required; creator is admin and member | U `GroupRulesTest`; I `GroupServiceTest::testCreatorBecomesAdmin…`, `testInvalidGroupIsNotSaved`; I `SchemaConstraintsTest` (name length); E `groups` | 5.2, 5.3 |
| US-18 | Private group gets a random invite code / link | U `InviteCodeGeneratorTest`; I `GroupServiceTest`; E `groups` (full URL, Copy link) | 5.3, 5.4 |
| US-19 | Valid link adds the user; invalid link error; joining twice no effect | U `GroupRulesTest`, `RouterTest`; I `GroupServiceTest` (valid, twice, invalid); H `RouteSecurityTest` (invite link) **(new)**; E `groups` (log in and back, invalid link) | 5.5–5.10 |
| US-23 | Search public groups by name and join them | I `GroupServiceTest` (search, private never, join); E `groups::public groups…` | 5.14–5.17 |
| US-27 | Leave from the group page after a confirmation | E `groups`, `regression` | 5.18 |
| US-27 | Admin leaves → longest-standing member; nobody left → group deleted | U `GroupRulesTest`; I `GroupServiceTest`; I `LeaveGroupAtomicTest`; E `regression` | 5.19–5.21 |
| US-27 | Leaver's open requests unlinked; no visibility left → cancelled with a message | U `GroupRulesTest`; I `GroupServiceTest::testOnlyRequestsWithNoVisibilityLeftAreCancelled` | 5.19, 5.20 |
| US-27 | Accepted requests not affected | I `GroupServiceTest::testRequestsAlreadyAcceptedOrFurtherAreNotAffected`; E `regression` | 5.20 |
| US-27 | After leaving, the group's requests are hidden, also via a direct URL | I `GroupServiceTest::testMemberLeavesAndNoLongerSees…`; E `groups` | 5.18 |
| All | Mobile-first, 360 px to desktop | E every test runs at 360 px and desktop | 3.20, 4.15, 5.23 |
| All | Keyboard and visible focus | – (checked by hand) | 1.14, 2.14, 4.10, 5.22 |

**Gaps left:** keyboard use and the visual layout are only checked by hand (they need a person to judge them); step 10 (UX/UI review) looks at them again.

## Manual checks

How to use: start the app with `php -S localhost:8000 -t public` (dev branch, after `php bin/db.php reset`),
do each check on desktop **and** at 360 px width (F12 → Ctrl+Shift+M), and fill in the actual result and the date.
Demo logins: `fernanda@example.com`, `ines@example.com`, `rui@example.com`, `marta@example.com` (and since step 10 also `tiago@`, `sofia@`, `pedro@`, `ana@`, `carlos@`, `joao@`, `joana@`, `miguel@example.com`; they are in groups 4–7, for example Pedro in "Foz do Douro Neighbours"), password `ondevai`. Bring along at Continente Matosinhos now also shows Carlos's request.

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
| 3.2 | Tab "All open requests" | Carlos's, Marta's and Rui's public requests (nearest first); a request without estimate says "no estimate" | As expected | 18/11/2026 |
| 3.3 | Choose another store (Cufra) | The list updates right away (no button needed); only requests that allow Cufra; distances from Cufra | As expected | 18/11/2026 |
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
| 3.22 | Open a request in Bring along | Button "Accept request" with the note "You take the whole list. Skip what the store doesn't have." | As expected | 18/11/2026 |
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
| 5.1 | As Fernanda, open Groups (menu on desktop; on a phone via Dashboard → My groups or Profile → My groups) | "My groups" with her two groups: name, Private/Public, number of members and how many requests she can bring along ("My building": nothing, because request FRN4K2QA is her own; "Matosinhos Runners": 1); "Admin" only on "My building"; buttons "Create a group" and "Find public groups" | As expected | 18/11/2026 |
| 5.1b | As Inês, open My groups; then let Fernanda post a request for "My building" and reload | "My building" and "Matosinhos Runners" show "1 request to bring along" in red, "Leça da Palmeira Parents" "nothing to bring along right now"; no role text except "Admin" on the Runners; after Fernanda's new request "My building" shows 2 | As expected | 18/11/2026 |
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

### Step 10 – Layout additions and more demo data

Start with fresh demo data: `php bin/db.php reset`.

| # | Check | Expected result | Actual result | Date |
|---|---|---|---|---|
| 10.1 | As Fernanda, open My requests (and as Inês, My deliveries) | Every card has a thin bar under the badge: about 1/5 for "Waiting for a helper", 4/5 for "Delivered", full and green for "Closed" | As expected | 18/11/2026 |
| 10.2 | Open request FRN4K2QA | Title "Your request · 4 items"; under it the badge and "Code: FRN4K2QA" | As expected | 18/11/2026 |
| 10.3 | At 360 px, open New request and scroll down | "Post request" and "Back" stay visible at the bottom of the screen; on desktop they are at the end of the card | As expected | 18/11/2026 |
| 10.4 | As Inês, Bring along: choose "Continente Antas", then "Continente Gaia Jardim (Arrábida)" | The list changes right away; Tiago's requests at Antas, Sofia's at Gaia Jardim; no "Show requests" button | As expected | 18/11/2026 |
| 10.5 | New request: the store list | Eight stores, incl. Antas, Gaia Jardim (Arrábida), Bom Dia Foz and Bom Dia Campo 24 de Agosto | As expected | 18/11/2026 |
| 10.6 | Log in as `pedro@example.com` and open Rewards and Profile | 100 points for the delivery for Ana; rating "★ 5.0 · 1 rating" | As expected | 18/11/2026 |
| 10.7 | New request: the stores | One box per store, two per row on desktop; a checked store has a red edge and tint; "Every store" checks all of them, and unchecking one store unchecks "Every store" | As expected | 18/11/2026 |
| 10.8 | Look at the stores on the cards (My requests, Bring along, My deliveries, group page) and on the request pages | One small box per store instead of a long line; a request with every store shows one box "Every store" | As expected | 18/11/2026 |
| 10.9 | As Fernanda, open My requests | FRN8D3LV says "Accepted by Inês", FRN2M8WD (closed) "Completed by Inês"; FRN4K2QA (open) has no helper line | As expected | 18/11/2026 |
| 10.10 | As Fernanda, open the closed request FRN2M8WD (and FRN8D3LV) | Heading "What Inês bought"; every item has a label: Bought, Other brand taken (Batatas fritas) or Skipped (Laranjas, greyed out and struck through) | As expected | 18/11/2026 |
| 10.11 | Open a group page (e.g. "My building" as Fernanda, "Leça da Palmeira Parents" as Rui) | "Leave group" at the top right next to the title; "Open requests" and "Members" as two cards side by side (stacked on a phone); an empty group shows a small "No open requests" inside the card | As expected | 18/11/2026 |
| 10.12 | As Inês, open delivery RUI9P5XC, mark all three items "Skipped" and save | No payment form; instead "Every item is skipped…" and the button "Close: nothing was available". After pressing it: "Request closed: nothing was available"; as Rui, the request shows "Inês went to the store, but none of the items were available" and every item labelled Skipped under "What Inês looked for" | As expected | 20/11/2026 |

### Integration step 2 – API foundation (Assignment 3)

First `php bin/db.php reset` (the dev branch needs the new tables `api_calls` and `distill_connections`). Put a made-up local key in `.env` (`ONDEVAI_INBOUND_KEY=local-test-key`), start the app (`php -S localhost:8000 -t public`) and run these in Git Bash with `KEY=local-test-key`.

| # | Check | Expected result | Actual result | Date |
|---|---|---|---|---|
| A2.1 | `curl -i localhost:8000/api/v1/ping` (no key) | `401`, `Content-Type: application/json; charset=utf-8`, body `{"error":{"code":"invalid_key","message":"The partner key is missing or wrong."}}`, no `Set-Cookie` | | |
| A2.2 | `curl -i -H "Authorization: Bearer wrong" localhost:8000/api/v1/ping` | `401 invalid_key`; the key is not in the answer | | |
| A2.3 | `curl -i -H "Authorization: Bearer $KEY" -H "X-Acting-User: Ines@Example.com" localhost:8000/api/v1/ping` | `200`, `{"status":"ok","actingUser":"ines@example.com"}` | | |
| A2.4 | Same as A2.3 with `X-Acting-User: nobody@example.com`, and once without the header | `200`, `"actingUser":null` both times | | |
| A2.5 | `curl -i -H "Authorization: Bearer $KEY" localhost:8000/api/v1/nope` and `curl -i -X POST -H "Authorization: Bearer $KEY" localhost:8000/api/v1/ping` | `404 not_found`, then `405 method_not_allowed`, both in the contract's error shape | | |
| A2.6 | In the Neon SQL editor (dev branch): `SELECT * FROM api_calls ORDER BY id DESC LIMIT 6;` | One row per call above: `inbound`, key label `distill` or `invalid`, acting user, method, path, status, error code, duration. No key anywhere | | |
| A2.7 | Overlap: add `ONDEVAI_INBOUND_KEY_PREVIOUS=old-key` to `.env`, restart, call ping with `Bearer old-key`; then remove the line, restart, call again | First `200` with key label `distill-previous` in the log; then `401` | | |
| A2.8 | Web pages still work: log in as Inês, open Dashboard and My deliveries | As before; the session cookie is still set on web pages | | |
| A2.9 | After the deploy: set `ONDEVAI_INBOUND_KEY` on Render, then call ping on `https://ondevai.onrender.com/api/v1/ping` with the key | `200` (this also checks that Apache passes the `Authorization` header to PHP) | As expected | 10/12/2026 |

### Integration step 3 – Connecting a Distill account (US-29, US-30)

First `php bin/db.php reset` (new table `distill_connect_codes`). Start the app (`php -S localhost:8000 -t public`); in `.env` keep the local key `ONDEVAI_INBOUND_KEY=local-test-key`. The connect URL used below is
`http://localhost:8000/connect/distill?state=manual-check-123&returnUrl=https%3A%2F%2Fdistill-ma7f.vercel.app%2Fconnect%2Fondevai%2Fcallback`. Distill's page will not know the test state: that is expected; only the address bar matters.

| # | Check | Expected result | Actual result | Date |
|---|---|---|---|---|
| A3.1 | Logged out, open the connect URL | Log-in page with "Please log in to continue." | | |
| A3.2 | Log in as `pedro@example.com` | Back on "Connect your Distill account?", with pedro@example.com, what Distill can do, Confirm and Cancel | | |
| A3.3 | Press **Cancel** | The address bar shows `…/callback?error=cancelled&state=manual-check-123` | | |
| A3.4 | Open the connect URL again and press **Confirm** | The address bar shows `…/callback?code=<16 characters>&state=manual-check-123`. Copy the code | | |
| A3.5 | Within 5 minutes, in PowerShell: `curl.exe -i -X POST -H "Authorization: Bearer local-test-key" -H "Content-Type: application/json" -d '{\"code\":\"<code>\"}' http://localhost:8000/api/v1/connections/exchange` | `201` with `connectionId` (`con_…`), `ondevaiEmail` `pedro@example.com`, `firstName` `Pedro` | | |
| A3.6 | Run the same command again | `422` `code_invalid` | | |
| A3.7 | As Pedro, open Profile | Card "Distill": "Connected to Distill since <today>" and **Disconnect** | | |
| A3.8 | Press Disconnect, then "No, stay connected"; press it again and "Yes, disconnect" | First back on Profile, still connected; then "Distill is disconnected…" and "Not connected. You connect from within Distill…" | | |
| A3.9 | Connect again (A3.4 + A3.5), then `curl.exe -i -X DELETE -H "Authorization: Bearer local-test-key" http://localhost:8000/api/v1/connections/<connectionId>`; run it twice | `204` both times; Profile shows "Not connected" | | |
| A3.10 | Change `returnUrl` in the connect URL to `https%3A%2F%2Fevil.example.com%2F`, and once remove `state` | Error page "This link to connect Distill is not valid…"; no redirect | | |
| A3.11 | Wait more than 5 minutes after Confirm, then exchange that code | `422` `code_invalid` | | |
| A3.12 | Connect page and Profile at 360 px and 1280 px; Tab through Confirm / Cancel / Disconnect | Centred card, no sideways scrolling, focus always visible | | |

### Integration step 4 – Helper's accepted requests and request status (US-31, US-33; contract 3.1, 3.3)

First `php bin/db.php reset` (new column `requests.updated_at`). Start the app (`php -S localhost:8000 -t public`) with a made-up local key in `.env`. In the commands, replace `<ONDEVAI_INBOUND_KEY>` with that local key; never paste a real key into this file. PowerShell, with `curl.exe`. Connect Pedro first (A3.4 + A3.5), so `pedro@example.com` has a connection.

| # | Check | Expected result | Actual result | Date |
|---|---|---|---|---|
| A4.1 | `curl.exe -i -H "Authorization: Bearer <ONDEVAI_INBOUND_KEY>" -H "X-Acting-User: pedro@example.com" "http://localhost:8000/api/v1/helpers/me/requests?status=accepted"` | `200`, one request `JNA2P7EF`, `requesterFirstName` `Joana`, `acceptedAt` and `deadline` ending in `+00:00`, store(s) with id and name, 3 items with `itemId`, `position` 1–3, `brand`, `rule`, `quantity` | As expected | 10/12/2026 |
| A4.2 | Same as A4.1 with `?status=bought`, once without `?status=…`, once without the `X-Acting-User` header | `400` `invalid_body` all three times | | |
| A4.3 | Same as A4.1 with `X-Acting-User: ana@example.com` (not connected) and with `nobody@example.com` | `403` `not_connected` both times | | |
| A4.4 | Same as A4.1 without the `Authorization` header | `401` `invalid_key` | | |
| A4.5 | `curl.exe -i -H "Authorization: Bearer <ONDEVAI_INBOUND_KEY>" -H "X-Acting-User: pedro@example.com" http://localhost:8000/api/v1/requests/JNA2P7EF` | `200`: `status` `accepted`, `requesterFirstName` `Joana`, `amountCents` `null`, `repaid` `false`, `updatedAt` ending in `+00:00` | As expected | 10/12/2026 |
| A4.6 | In the app as Pedro: open My deliveries → JNA2P7EF, report the payment (e.g. 5,07 €); then repeat A4.5 and A4.1 | A4.5: `status` `bought`, `amountCents` `507`, a later `updatedAt`. A4.1: `{"requests":[]}` | | |
| A4.7 | A4.5 with code `ZZZZ9999`; then with `X-Acting-User: joana@example.com` after connecting Joana (she is the requester) | `404` `request_not_found`; then `403` `not_the_helper` | | |
| A4.8 | `curl.exe -i -X POST -H "Authorization: Bearer <ONDEVAI_INBOUND_KEY>" "http://localhost:8000/api/v1/helpers/me/requests?status=accepted"` | `405` `method_not_allowed` | | |
| A4.9 | After the deploy: run the migration (below) on Neon main, then A4.1 against `https://ondevai.onrender.com` with the production key, typed into the terminal only | `200` in the shape of A4.1 (for a connected helper) | As expected (403 `not_connected` for Pedro, not yet connected on the live site: key and endpoint work) | 10/12/2026 |

### Integration step 5 – Receipt match from Distill (US-32; contract 3.2)

First `php bin/db.php reset` (new tables `receipt_matches` and `receipt_match_lines`). Start the app with the local key in `.env` and connect Pedro (A3.4 + A3.5). In the commands, replace `<ONDEVAI_INBOUND_KEY>` with that local key; never paste a real key into this file. PowerShell, with `curl.exe`.

Run A4.1 and note the three `itemId`s of `JNA2P7EF` (Delta coffee, sugar, Limiano cheese). Then save this as `body.json` in the project folder, with those ids, **today's date** and a time **after** the `acceptedAt` of A4.1 (Lisbon time):

```json
{ "receiptReference": "rcp_manual_1", "sendId": "snd_manual_1", "source": "distill_member",
  "storeNameAsPrinted": "CONTINENTE BOM DIA FOZ", "purchaseDate": "<YYYY-MM-DD>", "purchaseTime": "<HH:MM>", "receiptTotalCents": 2442,
  "items": [
    { "itemId": <ITEM 1>, "outcome": "bought", "lines": [ { "lineId": "ln_m1", "name": "CAFE DELTA 250G", "brand": "Delta", "quantity": 1, "unit": "each", "unitPriceCents": 379, "priceCents": 379 } ] },
    { "itemId": <ITEM 2>, "outcome": "skipped", "lines": [] },
    { "itemId": <ITEM 3>, "outcome": "alternative", "lines": [ { "lineId": "ln_m3", "name": "QJ GOUDA FATIAS CNT 200G", "brand": "Continente", "quantity": 1, "unit": "each", "unitPriceCents": 139, "priceCents": 139 } ] }
  ],
  "totalCents": 518 }
```

The command used below (called **PUT** in the table):
`curl.exe -i -X PUT -H "Authorization: Bearer <ONDEVAI_INBOUND_KEY>" -H "X-Acting-User: pedro@example.com" -H "Content-Type: application/json" --data-binary "@body.json" http://localhost:8000/api/v1/requests/JNA2P7EF/receipt-match`

| # | Check | Expected result | Actual result | Date |
|---|---|---|---|---|
| A5.1 | In `body.json` set `"purchaseTime"` one hour **before** acceptance; run PUT | `422` `purchased_before_acceptance`; A4.5 still shows `accepted` | As expected | 10/12/2026 |
| A5.2 | Set `"storeName": "CONTINENTE ANTAS"` (with the right time again); run PUT | `422` `store_not_allowed` *(until contract 0.5; since then the store is not checked and this gives `200`)* | As expected | 10/12/2026 |
| A5.3 | Set `"totalCents": 500`; run PUT | `400` `invalid_body`, the message says the sum is 518 | As expected | 10/12/2026 |
| A5.4 | Undo the changes (body as above); run PUT | `200`: `status` `bought`, `amountCents` `518`, `amountVerified` `true`, `receivedAt` ending in `+00:00` | As expected | 10/12/2026 |
| A5.5 | Run PUT again, unchanged | `200` again (a retry), still `518` | As expected | 10/12/2026 |
| A5.6 | Change `"sendId"` to `snd_manual_2`; run PUT | `409` `receipt_already_used` | As expected | 10/12/2026 |
| A5.7 | In the app as Pedro: open My deliveries → JNA2P7EF. As Joana (`joana@example.com`): open the request | Both show €5.18 with "✓ receipt checked by Distill" (not "confirmed by Continente") | As expected | 10/12/2026 |
| A5.8 | After the deploy: run the migration `database/migrations/2026-12-10_receipt_matches.sql` on Neon main, then PUT against `https://ondevai.onrender.com` with the production key and `X-Acting-User: ana@example.com` (not connected) | `403` `not_connected`: key and endpoint work | | |

### Integration step 6 – Upload receipt as a guest (US-34, US-35, US-37; contract 4.1, 4.2)

First `php bin/db.php reset` (new tables `guest_sessions`, `guest_session_requests`, `request_receipt_checks`). These checks use the **fake** Distill: nothing goes to the real Distill, and no key is needed. Pedro (`pedro@example.com`) is the helper of `JNA2P7EF` (request 32, Joana's); password `ondevai`. Use a private window for Joana (`joana@example.com`).

| # | Check | Expected result | Actual result | Date |
|---|---|---|---|---|
| A6.1 | `.env` without `DISTILL_CLIENT`, `DISTILL_BASE_URL` and `DISTILL_PARTNER_KEY`; start the app; as Pedro open My deliveries → JNA2P7EF | No "Receipt" card; Next step and Report payment as before | As expected | 10/12/2026 |
| A6.2 | Add `DISTILL_CLIENT=fake` to `.env`, restart `php -S`, reload the page | A "Receipt" card above Next step with **Upload receipt** and **Check again**; "No receipt? Report the payment in Next step." | As expected | 10/12/2026 |
| A6.3 | Click **Upload receipt** | Page "Fake Distill – development only" with a session `gs_fake_…` and `JNA2P7EF` for Joana | As expected | 10/12/2026 |
| A6.4 | As Joana open the request (`/requests/32`) | "Waiting for the receipt from Distill" with **Check again** | As expected | 10/12/2026 |
| A6.5 | Joana clicks **Check again** at once; wait 30 seconds and click again | First "Checked a moment ago. Try again in a few seconds.", then "Distill has nothing for this request yet." | As expected | 10/12/2026 |
| A6.6 | Pedro, on the fake page: **Send with a wrong store** | Back on `/deliveries/32` (no `?sessionId` in the address): "OndeVai did not accept the receipt. OndeVai does not know the store on the receipt."; the card says the same and what to do; still *Accepted* | As expected | 10/12/2026 |
| A6.7 | **Upload receipt** → **Let time run out** | "Your 10 minutes ran out. Nothing was saved."; **Upload receipt** still there; no waiting message | As expected | 10/12/2026 |
| A6.8 | **Upload receipt** → **Leave (back button)** | "You left Distill before sending. Nothing was sent." | As expected | 10/12/2026 |
| A6.9 | **Upload receipt** → **Send** | "Receipt received. Distill checked the amount."; status *Bought*; €2,98 or similar with "✓ receipt checked by Distill"; no Upload button any more. Joana's page shows the same amount and label | As expected | 10/12/2026 |
| A6.10 | Type `/deliveries/32?sessionId=gs_made_up&result=expired` in the address bar | Goes to `/deliveries/32` without any message | As expected | 10/12/2026 |
| A6.11 | Remove `DISTILL_CLIENT=fake`, restart, open the fake page address from A6.3 again | "This page does not exist." (404) | As expected | 10/12/2026 |
| A6.12 | After the deploy: run `database/migrations/2026-12-10_guest_sessions.sql` on Neon main; set `APP_BASE_URL=https://ondevai.onrender.com` on Render; open a delivery on the live site | The page works as before; no "Receipt" card until `DISTILL_BASE_URL` and `DISTILL_PARTNER_KEY` are set on Render | As expected | 10/12/2026 |

### Integration step 7 – Receipt screens (US-36, US-37)

With `DISTILL_CLIENT=fake` in `.env` (as in step 6). The fake receipt: item 1 bought, item 2 another brand (when it has a brand and "Other brand is fine"; otherwise bought by weight), items 3 and later not available.

| # | Check | Expected result | Actual result | Date |
|---|---|---|---|---|
| A7.1 | As Fernanda (`fernanda@example.com`): new request with 3 items: "Arroz agulha", "Ovos" with brand "Continente", "Pão de forma"; group "My building". As Inês (`ines@example.com`, private window): accept it | Task page: the Receipt card says "Scan your receipt in Distill. You have 10 minutes; the photo is deleted afterwards. Only the items for this request are sent." | As expected | 10/12/2026 |
| A7.2 | Inês: **Upload receipt** → **Send** | "What you bought" with **Checked by receipt**, the store and time; "Fernanda will repay €3.48." | As expected | 10/12/2026 |
| A7.3 | Fernanda: open the request | Arroz *Bought* with its line and €1.99; "Asked: Ovos (Continente) · Taken: OVOS MARCA CONTINENTE" with *Other brand*; Pão de forma greyed out with *Not available*; "Amount to repay €3.48". **€8.48 appears nowhere** (that is the whole receipt) | As expected | 10/12/2026 |
| A7.4 | Fernanda: My requests. Inês: My deliveries | The card has a **Receipt checked** badge next to *Bought*; FRN8D3LV (paid with the simulated till) has none | As expected | 10/12/2026 |
| A7.5 | Inês: Mark as delivered. Fernanda: "I have paid and received my groceries" | The normal flow, unchanged | As expected | 10/12/2026 |
| A7.6 | New request for Inês with 1 item; Upload receipt → **Send with a wrong store** | Top: "OndeVai did not accept the receipt. See why in the Receipt card below." Card: "OndeVai does not know the store on the receipt. Upload the receipt again and correct the store, or report the payment instead." | As expected | 10/12/2026 |
| A7.7 | Make the browser 360 px wide (F12 → device toolbar) on the pages of A7.3 and A7.6 | Everything readable, no sideways scrolling, prices on the right | As expected | 10/12/2026 |
| A7.8 | Open FRN8D3LV as Fernanda | Looks as before: "confirmed by Continente (simulation)", no receipt badge | As expected | 10/12/2026 |

*A7.6 changed with contract 0.5: the button is now "Send a receipt from before acceptance"; see A8.3.*

### Contract 0.5 – The store on the receipt is shown, not checked (US-32, US-36, US-37)

With `DISTILL_CLIENT=fake` in `.env` (as in step 6), after `php bin/db.php reset`.

| # | Check | Expected result | Actual result | Date |
|---|---|---|---|---|
| A8.1 | As Fernanda: new request with 2 items, store **Continente Matosinhos** only. As Inês: accept it, **Upload receipt** → **Send** | Accepted. "What you bought" shows "Store on the receipt: CONTINENTE MATOSINHOS" (in capitals, as printed) | As expected | 11/12/2026 |
| A8.2 | Fernanda: open the request | The same line "Store on the receipt: CONTINENTE MATOSINHOS" under the date and time | As expected | 11/12/2026 |
| A8.3 | New request for Inês with 1 item; Upload receipt → **Send a receipt from before acceptance** | Top: "OndeVai did not accept the receipt. See why in the Receipt card below." Card: "The receipt is from before you accepted the request. Upload the receipt of this shopping trip, or report the payment instead." The request stays *Accepted* | As expected | 11/12/2026 |
| A8.4 | Same request: Upload receipt → **Send** | Accepted now; the refusal message is gone | As expected | 11/12/2026 |
| A8.5 | Make the browser 360 px wide on the page of A8.1 | The store line is readable and wraps; no sideways scrolling | Not checked by hand yet; the Playwright phone run (360 px, no sideways scrolling) passes | 11/12/2026 |

### Contract 0.6 – At most 10 requests per guest session (US-34; contract 4.1)

Covered by automated tests (`GuestSessionRequestsTest`, `GuestSessionServiceTest::testAtMostTenRequestsAreSentAndSavedWithTheTaskPageFirst`): with 12 accepted requests, OndeVai sends 10, the task page first, then the 9 most recently accepted. No manual check: it needs 11+ accepted requests for one helper.

