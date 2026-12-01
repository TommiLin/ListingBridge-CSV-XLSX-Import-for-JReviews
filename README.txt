ListingBridge 1.0.6
CSV & XLSX Import for JReviews

INSTALLATION
1. Install listingbridge-1.0.6.zip through the Joomla extension installer.
   Install it over an existing com_rateworkimport installation; do not uninstall first.
   The extension identity, namespace, database tables, jobs and profiles are retained.
2. Optionally install listingbridgetests-1.0.6.zip as a separate administrator component.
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
The workflow reads version 1.0.6 from the manifest and creates tag v1.0.6 automatically.
Leave the checkbox disabled to validate and build without publishing a release.

Alternatively, create and push tag v1.0.6 with Git. The tag workflow runs the same checks
and publishes both installer ZIPs, both update XML feeds and both SHA-256 files.
A repeated run uploads the six assets to an existing release of the same version.

For a manual release, extract ListingBridge-1.0.6-Release-assets.zip and upload each
of its six files separately to the GitHub release tagged v1.0.6. Uploading only the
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

1.0.6: The moving highlight is lighter than the green fill in both themes and is
clipped to the current filled segment. It cannot extend beyond the progress boundary.

UPLOADING AN UPDATE THROUGH A PULL REQUEST
1. Extract the source bundle, open the repository Code tab and choose Add file > Upload files.
2. Upload the extracted contents, including .github/workflows. Do not upload only the ZIP.
3. Choose Create a new branch for this commit and start a pull request.
   For this update, use branch update-1.0.6 and pull request title ListingBridge 1.0.6.
4. Create the pull request targeting the default branch (usually main).
5. ListingBridge checks runs PHP/JavaScript checks, regression tests and the build on GitHub.
   Wait for Validate and build to pass, then merge the pull request.
6. After merging, publish version 1.0.6 using the release workflow or tag v1.0.6.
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
