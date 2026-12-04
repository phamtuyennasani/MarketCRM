# Native baseline state supplement — 2026-12-04

Actual current working tree with **legacy templates selected**, captured on the private native Chromium test runner. This supplements the previous RW00 evidence. It is not an exact runtime reconstruction of immutable source revision `494efc9`, and does not replace its inventory or historic captures.

## Runs actually completed

| Run | Result | Assertions | Evidence |
| --- | --- | ---: | --- |
| `OfficeBaselineStatesTest` | 1 passed | 59 | Real stock full, HOLD empty, future `as_of` error; actual dashboard deferred loading and full response |
| Unchanged `NavigationFeedbackTest` | 1 passed | 14 | Native trusted menu pointer; pending before destination response; deferred and complete dashboard |
| Exact isolated `SettlementCorrectionsTest::test_native_lost_create_response_keeps_exact_request_and_stale_preview_preserves_factual_inputs` | 1 passed | 26 | Successful server response lost at the browser; retained exact request, real lookup, domain-caused stale preview, preserved factual input and reconciliations |

Total: **3 tests, 99 assertions, 10 native screenshots**. The new test passes PHP syntax and Pint checks. The two test runner commands, copied output, JUnit and progress logs are recorded in [manifest.json](manifest.json).

## Provenance and limits

- [native-read-states.json](native-read-states.json) records actual URL, theme, viewport, selected legacy presentation, observed state flags, fixture, current Git HEAD/dirty paths and source SHA-256 for the five new read-state images. `CRM_UI_OFFICE_STOCK=false` is asserted by the test, as is the legacy body/presentation on every capture.
- `SalesBrowserTestCase` uses real domain fixture commands: one manager-authorized site, two SELLABLE lots (8 kg and 30 kg), zero HOLD balances. Browser actions for the new test are login, read navigation and real filter URL requests. No web field commands are introduced.
- Dashboard latency is imposed through Chromium CDP (1200 ms). The loading capture asserts the actual deferred placeholder exists while the real report is absent, then waits for its actual completion. No DOM/data response is fabricated.
- The existing financial test deliberately drops one response **after** an actual successful server response and committed correction. The stale case uses real domain approval outside the browser to invalidate the source version. It verifies retained request identity, a single correction, retained `250.000` input, cleared confirmation, and four successful reconciliations.
- The copied financial screenshots retain the unchanged test's original scroll positions. The response-loss recovery banner/lookup is above its captured viewport; native DOM assertions establish it exists and that form content is inert. The stale error is visible at the bottom of its screenshot. These images alone do not visually document every recovery control.
- The unchanged tests do not record exact runtime URL or computed theme; copied-image metadata says this explicitly. Their route pattern is from inspected test source and their light appearance was directly inspected. The new test records those values from the actual browser.
- This supplement covers manager/light at desktop for reads/navigation and at tablet/desktop for the selected financial states. It does not claim all routes, roles, themes, viewport or state combinations verified. Existing baseline evidence covers other combinations separately.
- Images copied from ignored Dusk output received new names. No historic committed screenshot, immutable baseline inventory, production UI/config/CSS or source database was changed by this task. Private test fixtures do not require a source SQL backup under `Agent.md`.

`manifest.json` includes SHA-256 for every captured/copied image, result log and the metadata file, plus source checksums for the unchanged tests and financial templates. The five direct read-state screenshots and three navigation screenshots, plus the two financial screenshots, were produced by native browser execution; eight representative screenshots were inspected directly (all five read states, navigation pending, response loss and stale).
