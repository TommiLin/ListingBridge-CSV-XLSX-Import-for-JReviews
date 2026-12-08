ListingBridge 1.0.7
CSV & XLSX Import for JReviews

INSTALLATION
1. Install listingbridge-1.0.7.zip through the Joomla extension installer.
   Install it over an existing com_rateworkimport installation; do not uninstall first.
   The extension identity, namespace, database tables, jobs and profiles are retained.
2. Optionally install listingbridgetests-1.0.7.zip as a separate administrator component.
   It can be installed over an older ListingBridge Tests version.
3. Open Components > ListingBridge Tests and click Run all.
   Super User access is required. Test requests use POST and CSRF protection.
   Tests create isolated temporary files and do not write to the database.

LANGUAGES
ListingBridge remains multilingual, with English, Russian and Ukrainian language files.
The importer retains its existing interface language selection and fallback behavior.
The sidebar label is ListingBridge. The component heading uses the full product name.
ListingBridge Tests uses English for controls, groups, environment details and reports,
independently of the Joomla or importer interface language.
README files, release notes, repository tooling and code comments use English.
UTF-8 fixtures retain non-Latin data coverage through Unicode escape sequences.

GITHUB RELEASES AND JOOMLA UPDATES
Repository:
https://github.com/TommiLin/ListingBridge-CSV-XLSX-Import-for-JReviews

Copy the source bundle contents into the repository root, including .github/workflows.
For publishing through the GitHub website, open Actions > Validate and release
ListingBridge > Run workflow. Select the default branch and enable "Publish a GitHub
release and create its version tag". Click Run workflow to validate, build and publish.
The workflow reads version 1.0.7 from the manifest and creates tag v1.0.7 automatically.
Leave the checkbox disabled to validate and build without publishing a release.

Alternatively, create and push tag v1.0.7 with Git. The tag workflow runs the same checks
and publishes both installer ZIPs, both update XML feeds and both SHA-256 files.
A repeated run uploads the six assets to an existing release of the same version.

For a manual release, extract ListingBridge-1.0.7-Release-assets.zip and upload each
of its six files separately to the GitHub release tagged v1.0.7. Uploading only the
outer bundle does not make the individual update-feed URLs available.

Importer update feed:
https://github.com/TommiLin/ListingBridge-CSV-XLSX-Import-for-JReviews/releases/latest/download/listingbridge.xml
Test component update feed:
https://github.com/TommiLin/ListingBridge-CSV-XLSX-Import-for-JReviews/releases/latest/download/listingbridgetests.xml

Update XML files are in dist/ inside the source bundle, alongside the installer ZIPs.
They are release assets, not files installed inside the components.
Both component manifests register their respective update-feed URLs with Joomla.
Use Joomla System > Update > Extensions to check for and install available updates.
Installation is initiated by an administrator. The header indicator only checks status.
The update feeds must be publicly accessible on a published GitHub release.

HEADER UPDATE INDICATOR
Neutral: a background check is in progress.
Green: the installed version is at least as new as the published stable release.
Yellow: a newer stable release has an uploaded ListingBridge installer ZIP.
Red: the check failed, with a message linking to GitHub Releases for manual checking.
Drafts, prereleases, missing installer assets, unavailable releases, HTTP errors and
network timeouts do not produce a green status.
Successful results are cached per administrator session for 5 minutes; errors for
1 minute. The upstream HTTP timeout is 8 seconds; the browser timeout is 15 seconds.
Manual check:
https://github.com/TommiLin/ListingBridge-CSV-XLSX-Import-for-JReviews/releases/latest

BUILDING AND VALIDATION
Requirements: Joomla 5/6, PHP 8.1+ (64-bit), MySQL/MariaDB and mbstring.
XLSX support also requires PHP zip and SimpleXML.
Local source checks require PHP, Node.js and Python 3.

python tools/build.py
php tests-component/cli.php component/admin
php tests/registry.test.php
php tests/controller.test.php
php tests/update-status.test.php
php tests/update-api.test.php
php tests/update-link.test.php
node tests/dashboard.test.cjs component/media/js/dashboard.js
node tests/update-badge.test.cjs component/media/js/dashboard.js
node tests/progress.test.cjs component/media/js/dashboard.js

For a future combined release, update both manifest versions, PHP version constants,
asset cache versions, displayed versions and RELEASE_NOTES.md. The tag must match the
manifest versions. Keep prereleases out of the latest stable release channel.

TEST COVERAGE
The administrator test component contains 28 regression checks covering CSV parsing,
UTF-8, export escaping, field mapping, list options, XML restrictions, XLSX parsing,
shared strings, temporary paths, media naming, result filters and release manifests.
Repository checks also cover individual test execution, AJAX access controls,
GitHub update status, cache behavior, version badges, pending states and timeouts.
See TEST_RESULTS.json for the validation recorded for this release.

LIMITATIONS
The source checks and browser fixtures are not a full JReviews database integration
suite. Live Joomla installation, production imports, rollback and installation from
a published GitHub release require validation on a separate Joomla/JReviews test site.
Browser UI checks use fixture API responses; Joomla template styles may affect appearance.

OPERATION AND UPLOAD PROGRESS
The main green status strip now doubles as a progress bar. While an operation is
active it becomes lighter, with a soft green halo, a gentle pulse and a moving shine.
Validation, import and job actions use server counters when a total is known.
File uploads use native XMLHttpRequest upload events, including multipart transfer.
After transfer finishes, the bar switches to an indeterminate server-processing
phase. Unknown totals use animation without invented percentages. Paused operations
retain their known percentage without animation. Completed phases stop animating.
Previous job counters are not reused for a new upload or an invalidated mapping.
The browser reduced-motion preference disables animation while preserving status.

1.0.7: The moving highlight is lighter than the green fill in both themes and is
clipped to the current filled segment. It cannot extend beyond the progress boundary.

UPLOADING AN UPDATE THROUGH A PULL REQUEST
1. Extract the source bundle, open the repository Code tab and choose Add file > Upload files.
2. Upload the extracted contents, including .github/workflows. Do not upload only the ZIP.
3. Choose Create a new branch for this commit and start a pull request.
   For this update, use branch update-1.0.7 and pull request title ListingBridge 1.0.7.
4. Create the pull request targeting the default branch (usually main).
5. ListingBridge checks runs PHP/JavaScript checks, regression tests and the build on GitHub.
   Wait for Validate and build to pass, then merge the pull request.
6. After merging, publish version 1.0.7 using the release workflow or tag v1.0.7.
   Pull request validation builds artifacts but does not publish a release.

To block merges when checks fail, configure a branch protection rule or ruleset for
the default branch and require the Validate and build status check. The check becomes
selectable after its first run. To merge automatically after required checks pass,
enable Allow auto-merge in repository settings, then Enable auto-merge on the pull request.
These repository settings are not changed by uploading this source bundle.
The automated suite does not replace live Joomla/JReviews database integration testing.

NATIVE JOOMLA UPDATE LINK
The version badge is a keyboard-accessible link to Joomla System > Update > Extensions,
filtered by the installed com_rateworkimport extension ID. The test component and
unrelated extensions are excluded. The link resets pagination and conflicting list
filters. If the extension record is missing, the filter produces an empty list.
There is no separate GitHub notice when an update is available. A manual GitHub
Releases link is displayed only when automatic version checking fails.
The native updater displays updates known to Joomla. If the list has not been refreshed
yet, use its Check for Updates button. Installation remains a native Joomla action.

FINISHING AN IMPORT AND CANCELLING UPLOADS (1.0.7)
Use Cancel upload to stop the browser transfer and discard the received source and
processing files. A server ticket blocks late upload requests after cancellation.
If cleanup fails, the button remains available for another attempt; failure is shown.

After an import finishes, choose Finish import and clean up. Keep job and Keep
rollback snapshots are unchecked by default; unpublished-media cleanup is unchecked.
The explicit finish action removes private source/derivative files, staged rows and
rollback snapshots unless retention was selected. Keeping rollback also keeps the job.
A source needed by a dependent repeat job is retained and reported.

Media cleanup is limited to the current import: unused Joomla import images and
JReviews photos imported or unpublished by its replacement operations. Published
photos, active logos/covers, shared originals, article references and rollback
dependencies are protected. Native JReviews deletion handles originals and derivatives.
Failures leave resumable cleanup state and are never reported as successful cleanup.
Imported articles remain. Minimal job tombstones and positive duplicate-prevention
keys intentionally remain; these do not create filesystem inodes.

This is explicit per-job cleanup, not a global sweep of unidentified old files.
The older history archive action only archives jobs and is distinct from final cleanup.
Already-created rollback/transfer ZIP downloads on your computer are not removed.
The installed Tests component remains database-free. Additional repository-only tests
use isolated SQLite fixtures; they never connect to a production Joomla database.

PARTIAL IMPORTS AND HISTORY DEFAULTS (1.0.7)
Finish import and clean up is also available after a partial import run returns to
validated status with unresolved field values. Validation alone does not show cleanup. A separate warning and explicit confirmation
stop the remaining rows. Ongoing import, validation and rollback batches cannot be
cleaned through this action. Retained partial jobs become finished and unresolved
rows become skipped. Already imported articles are preserved.

Save the current job in history defaults to off when a preference is missing, both
in the browser and on the server. Selecting a new file resets the checkbox to off.
Explicitly saved choices for an existing job remain respected. The checkbox does not
use browser autocomplete. Final job and rollback retention remain opt-in separately.

The main animated operation bar is the only progress bar. The filename area keeps
its numeric processed/total counter and job status without a duplicate bar.

Browser scripts and styles use content-based cache keys. Installing another build
of the same component version refreshes changed assets without changing the release.

UPDATE CONFLICTS AND RESUMING
Updates protect the mapped patch, article category/note, editing locks and active
article state. Unrelated Joomla/JReviews counters and service fields do not invalidate
the approved patch. An actual changed mapped field is still protected and reported
by name; it is never silently overwritten. Values already equal to the approved
result are accepted for idempotent recovery.
Rechecking errors preserves started rows, content completion flags and rollback
snapshots. Only untouched errors are replanned. Successful rows are never reset.
Rows started by older builds but left staged are recovered when their saved plan
is intact. A missing saved plan is reported for review rather than guessed.

XLSX WORKSHEETS
Ordinary multi-sheet XLSX files wait for an explicit worksheet selection and Prepare
file. Single-sheet CSV/XLSX uploads retain automatic preparation. Transfer packages
use the worksheet recorded in the manifest to preserve their mappings.

NATIVE SAVE ERRORS AND TEMPORARY ARTICLES
New articles are staged unpublished with no artificial publication date. Existing
owned cards left at 9999-12-31 by older builds can resume without duplication after
Joomla category assets have been repaired. Recovery restores the missing workflow
association using Joomla native behavior, and finish applies the approved dates.
Category parent preflight is read-only. A genuinely absent parent record stops saves
before new cards are created. Shared/inherited names are accepted; Joomla handles
tree validation during its native save. A native Invalid parent ID failure also stops a batch
immediately. This extension does not rebuild global Joomla permission structures.

COMPONENT SETTINGS
Use Settings next to the version badge to open ListingBridge's own dialog.
The language selector lives here and retains the existing automatic/Russian/English
preferences. This dialog is separate from Joomla's extension configuration screen.

DEBUG LOG
Normal is the default. Off disables diagnostics and clears prior log content.
Maximum includes sanitized source values and plans, SQL operation types (never SQL
literal values) and argument-free traces. Source sensitivity is propagated to plans
within the request. Detailed logs may still contain personal imported data.
Normal/Maximum logs are scoped per job and cleared only for that completed job.
Progressive accumulates across jobs without automatic rotation or removal; its
warning remains visible. Download combines private JSONL files; Reset clears them.
Global Joomla debug and PHP display_errors are unchanged. Legacy debug=true maps
to Maximum and debug=false to Normal.

STORAGE AND STARTUP CLEANUP
Settings > Storage and cleanup shows source, temporary, log, recovery-state, managed
image and logical DB payload sizes and counts. Approximate table/index allocation is
shown separately when available; deleting rows does not promise physical DB shrink.
Managed image sizes include images/rateworkimport only, not external/JReviews storage.
Large image scans are bounded and explicitly marked partial.

Opening ListingBridge starts bounded housekeeping requests. They reclaim unsaved
successful jobs, archived processing rows/snapshots, expired upload reservations
(after one day) and old exact orphan temp filenames (after one day). Recovery for
unfinished/failed jobs, explicit history/rollback retention and the full active repeat
source chain are preserved. Deduplication keys for surviving articles are retained.
History removal now schedules actual data/file cleanup, rather than only hiding jobs.
No listings or media files are deleted by startup housekeeping. Progressive logs and
active destructive-cleanup state are protected. Completed recovery-state backups
and abandoned atomic-write temporary files are reclaimed after one day.
Use Clean leftovers to run housekeeping now, Pause to stop after the current batch,
Refresh sizes for a new inventory, and Reset log to clear diagnostics explicitly.
Manual cleanup applies to the current administrator's jobs; size totals are site-wide.
Known old orphan files are swept site-wide after the grace period.

RECOVERY AND RELEASE INTEGRITY
Danger-zone checkpoints use flush + atomic replacement and a previous valid backup.
Corrupted state keeps imports blocked but Settings stays readable; Stop releases the
barrier explicitly without restoring anything already deleted. Recalculate preview
before starting another destructive operation.
Published releases are immutable: publication refuses an existing version tag's
release. Keep development builds at 1.0.7; use a new version for later published code.
GitHub checks now include PHP 8.1 through 8.5 and actual-template Playwright browser tests.
The local run validates fixtures, not a real Joomla/JReviews install or upgrade.

DANGER ZONE: REMOVE ALL JREVIEWS LISTINGS
This is distinct from per-job final cleanup. It targets all Joomla/JReviews listing
IDs, including records in JReviews categories, linked JReviews field data, incomplete
ListingBridge cards, and orphan review/media roots. Ordinary articles outside this
scope remain. Categories, users, custom field definitions/options and saved mapping
profiles are preserved. The reviewed snapshot is limited to 100000 listing roots;
larger snapshots are refused before deletion.

1. Make a database and media backup.
2. Open Settings > Danger zone > Calculate data to delete. This only previews.
3. Review listing/review/media/import-job counts, type DELETE ALL JREVIEWS exactly,
   and check the permanent-deletion/backup acknowledgment. The preview expires after
   ten minutes; changed counts require another preview and confirmation.
4. Click Permanently delete listed data. Only then does irreversible deletion begin.

Deletion runs in small batches. Native JReviews hooks remove listing and review
media, review field data, ratings and reports. Helpful votes and individual discussion
posts are explicitly removed so their reports do not remain. Native Joomla article
handling and scoped core cleanup remove workflow, ACL, associations, tags, custom
field values, history and UCM rows for the selected article IDs. Exact importer-owned
images are removed when no surviving article references them; arbitrary image paths
and symlinks are not swept. Add-on behavior relies on its native deletion hooks.

All ListingBridge jobs are invalidated when cleanup begins. On completion, job rows,
keys, source files and rollback data are removed. Profiles and component settings
remain, and the debug log remains available for diagnosis. The operation does not
rebuild Joomla's category/permission tree or delete user/category definitions.

Pause cleanup stops after the current batch. Resume continues the same snapshot.
Stop and unlock imports leaves already-deleted data deleted and old import jobs
unavailable. Another Super User can stop an abandoned cleanup. Native permission,
checkout, storage or plugin failures stop the loop and show partial progress; resolve
the reported issue and resume, or stop explicitly. Import writes stay blocked while
cleanup is active. A refused media-original deletion retains its record for retry.

All destructive endpoints require Super User access, POST and a valid CSRF token.
Repository tests use isolated SQLite and model/storage fixtures; no live site was
purged during development. Test on a staging copy before using destructive cleanup.

WEBSITE LINKS
Website fields allow HTTP/HTTPS links with common underscore subdomains (for
example dnz_149.dnepredu.com). Their configured FILTER_VALIDATE_URL validator uses
the same policy. This change does not alter image-download URL/SSRF protections.
Original values are retained; no DNS lookup or website reachability test is implied.
Unicode website paths, query values and fragments are supported without rewriting
the stored link or double-encoding existing percent escapes.

LOCAL IMAGE FOLDERS
In Import settings choose Image source: URLs, Folder on the server, or Folder from
my computer. Map the source column (for example Images) to the desired Joomla/JReviews
image role. For local folders the cells contain exact filenames, not filesystem paths.
A gallery supports newline-separated names or a JSON string array, up to 10 per row.
Single-image roles accept one filename. Filename matching is exact and case-sensitive
on case-sensitive servers. Supported image formats are JPEG, PNG and WebP.

Server: specify a site-relative folder such as images/import-source. The importer
copies originals through the same bounded decoding/re-encoding pipeline used for
HTTP images. It never deletes originals from this server source folder. Paths outside
the site root, traversal, stream wrappers and symbolic links are rejected.

Computer: choose a directory and click Upload images, or run validation to upload
selected images first. Nested directories are flattened by basename; duplicate names
are rejected before uploading. Pause finishes the current request; resume skips files
already accepted in this page session. Maximum 5000 files, 20 MiB each, 500 MiB total,
subject to PHP post_max_size/upload_max_filesize limits for each image request.
Images are uploaded one at a time, so the entire folder need not fit one PHP request.

Uploaded originals stay in the job's durable private image collection. They are
included in storage inventory and source retention, protected along live repeat-job
chains, and deleted in bounded batches with final/startup/global cleanup when no
longer retained or needed. Server originals and published output images are protected.
Planning records source hashes; changed files require revalidation. The content hash
participates in image identity, so changed content is not mistaken for an old copy.

Transfer ZIPs include the spreadsheet, mappings and prepared image snapshots.
The destination site restores private image files and resolves the original cell
references without needing the original server folder or external URLs.
Existing HTTP image imports and their SSRF restrictions are unchanged. Local copying
requires GD and fileinfo, without requiring cURL.

Developer verification: npm run test:browser also exercises native PHP multipart
upload handling through a loopback-only temporary fixture, separately from UI mocks.

DURABLE PRIVATE STORAGE AND MIGRATION
Job sources, uploaded originals, transfer snapshots, checkpoints and diagnostic logs
now use durable private storage rather than the operating system temporary directory.
Installation now chooses JPATH_ROOT/tmp/listingbridge-private-<site hash> and persists
its absolute location so web and CLI use the same directory. The path appears in
Storage and cleanup. Include it in site backups and exclude it from generic tmp cleanup.

Apache deny rules, IIS web.config and a blank PHP index are created automatically.
Before switching storage, installation requests a temporary CSV URL and requires
HTTP 403 or 404. Readable files, redirects, server errors and connection failures
block the switch; existing storage remains configured. The probe is always removed.
Nginx requires a server-level rule before installation, for example (adjust for any
site URL prefix and existing location precedence):
    location ~ /tmp/listingbridge-private-[a-f0-9]{24}(?:/|$) { deny all; }
The web account needs write access to the dedicated folder. Symbolic links and
traversal are refused. An explicit LISTINGBRIDGE_STORAGE_PATH override remains
supported for a real non-public external directory; remove that override if the
new in-site default is desired.

Known files from the previously configured external directory are migrated before
the saved path changes. Copies are SHA-256 verified before old files are removed.
Unknown external files are left untouched. Do not delete the old folder manually
until installation succeeds and Storage and cleanup shows the new path.

Legacy known job files and uploaded collections migrate from the former per-site
OS-temp directory. Copies are verified by SHA-256 before old files are removed.
Conflicting copies are preserved and reported; originals are never silently replaced.
Migration shares the import lock and is retried after an interrupted copy. Uninstall
preserves retained private data and disables the bundled scheduled cleanup integration.

BACKGROUND CLEANUP
The component installer installs/updates the bundled Task - ListingBridge cleanup
plugin and creates one daily Joomla Scheduled Task. Existing task schedules and a
previously disabled plugin are respected on upgrade. Settings shows the task status
and next due time in UTC, with a link to Joomla Scheduled Tasks.

For cleanup without dashboard visits, configure Joomla's scheduler trigger or a
server cron job. The plugin is a task handler, not a standalone OS daemon. A site
without traffic still needs a server/web-cron trigger. Joomla's CLI offers:
    php /absolute/path/to/site/cli/joomla.php scheduler:list
    php /absolute/path/to/site/cli/joomla.php scheduler:run --id TASK_ID
Use the ListingBridge task ID shown by scheduler:list and the hosting account's PHP
binary. Set the cron frequency in the hosting panel; no cron was created remotely
by this build. Confirm the site's exact CLI options with scheduler:run --help.

Scheduled cleanup covers all job owners in bounded batches. Fresh successful jobs
have a 24-hour grace period in scheduled runs; opening the component still performs
immediate cleanup of disposable successful work for that administrator. Paused/failed
jobs, explicit history/rollback, active repeat dependencies and Progressive logs are
preserved. An in-progress transfer preparation receives a one-hour cleanup lease.
Explicitly archiving/deleting a job can still cancel that work.

OFFLINE TRANSFER WITH IMAGES
Download transfer package now prepares media in resumable batches, then downloads the
ZIP only when all referenced files are ready. It prefers existing imported Joomla or
JReviews originals when available, otherwise copies local originals or downloads the
mapped HTTP image using the existing SSRF protections. Pause resumes without repeating
completed snapshots. Missing/invalid files block completion rather than create a
silently incomplete package. Changed job revisions invalidate old preparations.

New media packages use format version 2 with exact entry names, per-image SHA-256 and
byte limits. Legacy version-1 source-only packages remain readable. Destination media
is extracted into private job storage and the original spreadsheet references are
mapped to included filenames. Settings explicitly shows that package images are
already available. Originals outside the package are no longer required.

Limits: 50 MiB source file, 16 MiB manifest, up to 5000 unique images / 500 MiB media,
20 MiB per image. A large resulting ZIP must fit the destination PHP upload_max_filesize
and post_max_size limits. Disk space is checked before creating the final archive.
Corrupt, duplicate, traversal and unexpected archive entries are rejected. Arbitrary
ZIP extraction is never used. Transfer-cache files follow job retention/cleanup.

DATABASE SIZE BREAKDOWN
Import job data is the sum of service records, not the number/size of published site
articles: jobs, raw source rows plus plans/snapshots/messages, deduplication keys and
profiles. Expand What is stored in the database to inspect actual counts and bytes
per table. For example, approximately 1700 source rows plus key records can produce
approximately 3400 service records without creating duplicate articles. Long source
text and plans/snapshots can account for many MiB. Images are counted separately.
Logical payload bytes are distinct from approximate allocated table/index sizes;
row cleanup does not promise immediate physical database-file shrinkage.

UPDATE NOTIFICATION CONTROL
Close hides a failed-check notice for the current page only. Ignore permanently saves
an installation-wide preference, disables the optional GitHub status check and turns
the version badge neutral gray. Re-enable automatic checks in ListingBridge Settings.
Joomla's native update server and extension updater are not disabled by this option.
Unexpected infrastructure errors show a localized message/reference; full details go
to private diagnostics only when the selected logging level permits them.

REFERENCES FOR SCHEDULER INTEGRATION
Joomla core task plugin/trait and model:
https://github.com/joomla/joomla-cms/blob/5.4-dev/administrator/components/com_scheduler/src/Traits/TaskPluginTrait.php
https://github.com/joomla/joomla-cms/blob/5.4-dev/administrator/components/com_scheduler/src/Model/TaskModel.php
Joomla CLI documentation:
https://docs.joomla.org/J4.x:Using_the_CLI

Interface languages: choose Ukrainian, Russian, English, or Automatic (follow Joomla) in Settings > General. The independent ListingBridge Tests component remains English.
