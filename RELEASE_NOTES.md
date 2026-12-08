# ListingBridge 1.0.7

- Match category-parent preflight to Joomla: accept an existing shared/inherited
  parent asset regardless of its name, and leave tree maintenance to native saving.
  Only a genuinely missing parent blocks preflight. Debug logs now distinguish
  missing rows from existing parent names/bounds without modifying permissions.

- Simplify file upload: one file/format label, then a compact filename/worksheet/
  Continue row. Hide the empty picker and Upload action after acceptance, offer
  Change file separately, and show the worksheet instruction only once.

- Keep categories with ACL warnings selectable for fallback and file-value mapping.
  Read category/field metadata independently of ACL preflight and expose permission
  warnings separately from unsupported listing-type errors. Write preflight stays enforced.

- Added a component-owned Settings dialog with interface language, a persistent
  Normal, Maximum and Progressive logging, direct download and reset. Normal is
  enabled by default; Normal/Maximum clear on import completion. Progressive retains
  detailed source/plan diagnostics without automatic limits, with a visible warning.
- Added an explicit Danger zone for all Joomla/JReviews listings and dependencies,
  including incomplete imports and orphan JReviews roots. Preview counts, a typed
  confirmation and backup acknowledgment are required before deletion starts.
- Delete in resumable batches through JReviews dependency hooks and Joomla article
  handling. Reviews, helpful votes, discussions, media, claims, ratings and scoped
  Joomla dependencies are included. Users, categories, field definitions and profiles
  remain. Import jobs, source files, keys and rollback data are invalidated/removed.
- Block import writes while the destructive cleanup is active, expose pause/resume
  and stop/unlock controls, and preserve partial progress when a native operation fails.

- Require a worksheet choice before parsing ordinary multi-sheet XLSX uploads.
  Single-sheet uploads remain automatic; transfer packages retain their saved sheet.
- Stage new articles unpublished without the artificial 9999 publication date.
  Recover owned legacy staged articles in place and restore missing workflow links
  through the native Joomla hook after the category asset issue has been repaired.
- Check category parent existence before creating articles and stop a batch on native
  Invalid parent ID errors instead of repeating the failure across subsequent rows.
  Asset checks are read-only; the component does not rebuild site permissions.

- Compare approved mapped fields before updates instead of hashing entire article
  and JReviews records. Unrelated counters and service fields no longer cause false
  conflicts; actual mapped-field conflicts, locks, category identity and trash guards remain.
- Preserve durable partial-write state during error revalidation. Resume completes
  remaining steps without repeating saved content or successful rows, and recovers
  partial rows staged by earlier builds. Untouched errors are still replanned.

- Show final cleanup only after an import run. Validation without a run does not
  show or authorize cleanup; partial completed runs still support explicit finish.

- Use the shared green button palette for wizard navigation in both themes.
- Make unpublished-media deletion opt-in in the UI, API and cleanup service defaults.

- Compact import tools into a single wrapping toolbar. Remove the oversized transfer
  notice and move explanatory text into keyboard-accessible disclosure sections.
- Compact final cleanup options into a row, retain the visible partial-import warning
  and keep the finish action visible. Short controls retain full contextual labels.

- Refresh JavaScript and CSS by content hash, so installing a newer build of the
  same release cannot reuse a script that still expects the removed progress bar.

- Removed the duplicate progress bar below the filename. The main animated progress
  bar remains; the filename area keeps the numeric counter and job status.

- Fixed hidden final cleanup after partial imports whose status remained validated
  because some rows still required field-value decisions. Cleanup now shows an
  explicit warning and requires confirmation to stop processing remaining rows.
- Fixed legacy true fallbacks for the history checkbox in restored settings and
  server configuration. Missing choices now default to false; explicit choices remain.
- Added partial-import consent, terminal-state, skipped-row and history-default tests.


- Added Cancel upload, with browser abort, server-side source cleanup, retryable errors
  and durable tickets preventing cancelled uploads from completing late.
- Added explicit, resumable final cleanup. Job/source retention and rollback snapshots
  are opt-in. Unpublished import media cleanup is opt-in.
- Protected published content, active media roles, shared storage, article references
  and retained rollback dependencies. JReviews uses its native media deletion lifecycle.
- Added isolated cleanup, retention, cancellation-race and media-protection regressions
  to both GitHub validation and release workflows.

Cleanup is scoped to the selected import. Positive duplicate-prevention keys and
minimal job tombstones remain intentionally. Shared source files remain while needed
by repeat jobs. No production site database or live JReviews storage was used for local
validation; fixture results do not replace a staging-site integration check.

# ListingBridge 1.0.6

- Made the version badge a keyboard-accessible link to the native Joomla extension updater.
- Scoped the updater list to the installed ListingBridge importer extension ID, excluding the test component and unrelated extensions.
- Reset conflicting list filters and pagination when opening the updater. A missing extension record gives an empty list instead of showing all updates.
- Removed the separate GitHub notice when a new version is available. The manual GitHub Releases link is shown only when automatic version checking fails.
- Added translated updater tooltips while keeping the main importer multilingual and the test component English.
- Retained the light progress shine clipped to the filled segment, the green halo and real upload progress.
- Included the updated Node.js 24 GitHub Actions references in both workflows.

Validation: 28 importer checks, repository API/update/progress checks, the native-link unit test, query execution using the official Joomla 5.4.1 and 6.0.0 UpdateModel code against fixture records, and browser checks for the real template, exact updater URL, error-only GitHub notice, keyboard navigation and narrow viewport.

A live Joomla/JReviews site and installation from a published GitHub release were not exercised locally. The native update list uses Joomla's update cache; use Check for Updates if it has not been refreshed.

- Group secondary import operations under More actions; retain primary import controls
  and history choice in the toolbar, with rollback separated visually.

- Add Off diagnostics; isolate completion retention by job; propagate sensitive
  source values to plans and omit SQL literal values from logs.
- Persist destructive cleanup checkpoints atomically with validated backup recovery;
  keep Settings usable when the barrier is damaged and expose explicit Stop.
- Add bounded startup housekeeping and actual history removal: reclaim disposable
  processing data, expired upload tickets and old orphan files; preserve active,
  failed, explicitly retained and repeat-dependent work and article identity keys.
- Add Storage and cleanup settings with byte/count inventory, refresh, safe cleanup,
  pause and log reset. Show approximate DB allocation separately from logical values.
- Consolidate upload CSS, add PHP runtime CI matrix and portable browser checks;
  refuse overwriting existing published releases. Version remains 1.0.7.

- Accept HTTP/HTTPS website links with underscore subdomains such as
  dnz_149.dnepredu.com, including configured website FILTER_VALIDATE_URL checks.
  Keep original stored values; reject unsafe schemes, credentials, controls and
  malformed addresses. Image-download SSRF and URL validation are unchanged.

- Validate Unicode website path/query/fragment components through their encoded
  representation while retaining the original link. Regression cases include the
  reported Ukrainian Wikipedia article and dnz_72.klasna.com.

- Add image source selection: remote URLs, a folder inside the Joomla site, or a
  computer folder uploaded privately per job. Local cells contain filenames.
- Reject ambiguous duplicate basenames; support Unicode names and up to 10 gallery
  filenames. Add per-file uploads, progress counter, pause/resume and existing limits.
- Share bounded image decoding/re-encoding; validate local paths and immutable source
  hashes. Preserve server originals and scope uploaded-original cleanup/retention.
- Include uploaded originals in storage inventory; preserve active repeat dependencies
  and purge private image collections in bounded batches. Version remains 1.0.7.

- Move long-lived private files out of OS temporary storage; persist one web/CLI
  location, validate non-public boundaries and migrate verified legacy files.
- Bundle a Joomla Task plugin and register daily bounded cleanup; preserve existing
  scheduler choices and fresh successful jobs. Hosting still needs a scheduler trigger.
- Wait up to five seconds for the shared import lock; retain cross-job write protection.
- Add localized infrastructure error references and a database table-size breakdown.
- Include prepared image snapshots in offline transfer ZIPs with resumable preparation,
  checksums and strict archive limits. Preserve version-1 import compatibility.
- Add close/permanent ignore controls for failed update checks and a neutral gray
  badge. Settings can restore checking; Joomla native updates remain enabled.

Installer correction: explicitly inject Joomla DatabaseInterface into the bundled task plugin installer during installation and removal. Regression fixtures now reject installers without database injection. Version remains 1.0.7.

Storage cleanup now offers Garbage / All jobs / All ListingBridge data. Explicit confirmation is required for recovery-data deletion across administrators. Jobs preserves matching keys and profiles; All also removes them and logs. Imported content, media and component settings remain.

Settings are grouped into General, Logging, Storage and cleanup, and Danger zone tabs. The header and close control remain above an independently scrolling content area. Keyboard tab navigation and mobile layout are covered by browser fixtures.

Full storage cleanup uses the production fingerprint primary key for matching records, including bounded multi-batch deletion. Explicit cleanup immediately removes inactive preview/completed/stopped recovery checkpoints; active purge state stays protected. Regression reproduces 1711 matching records with no id column.

Settings close on a click starting and ending on the modal backdrop. Interior clicks and drag-out gestures keep the dialog open. Browser fixture verifies backdrop close and interior clicks.

Update-check preference now submits numeric 0/1 instead of string false/true, parses form booleans explicitly, and normalizes persisted Joomla numeric/string values. UI follows the saved server response. Browser regression covers both Ignore permanently and checkbox disable across reloads.

Local update-check compatibility fix: use PSR-7 status/body accessors instead of removed legacy response properties. Diagnostic logs retain HTTP status or transport exception on failure. The v1.0.7 release is reissued with this HTTP compatibility correction after explicit maintainer approval.

Local UI update: replace the platform-dependent settings emoji with an inline Material-style SVG icon. Add Ukrainian selection and Joomla-language auto-detection, complete the Ukrainian template catalog and 710 dynamic messages, including errors and storage diagnostics. English and Russian remain available; the independent tests component stays English.

Local storage update: default to a protected site tmp/listingbridge-private-<hash> folder. Installation verifies HTTP denial before migrating old configured storage; verified copying precedes the saved-path switch. Apache/IIS guards are generated; Nginx requires a deny rule. Unknown files and explicit external overrides remain intact. Protection files are excluded from data-size inventory.
