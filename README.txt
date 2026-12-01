ListingBridge 1.0.4
CSV & XLSX Import for JReviews

INSTALLATION
1. Install listingbridge-1.0.4.zip through the Joomla extension installer.
   Install it over an existing com_rateworkimport installation; do not uninstall first.
   The extension identity, namespace, database tables, jobs and profiles are retained.
2. Optionally install listingbridgetests-1.0.4.zip as a separate administrator component.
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
Create and push tag v1.0.4. The workflow runs checks, builds the packages and publishes
both installer ZIPs, both update XML feeds and both SHA-256 files as release assets.
A manual workflow run validates and builds artifacts without publishing a release.

For a manual release, extract ListingBridge-1.0.4-Release-assets.zip and upload each
of its six files separately to the GitHub release tagged v1.0.4. Uploading only the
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
node tests/dashboard.test.cjs component/media/js/dashboard.js
node tests/update-badge.test.cjs component/media/js/dashboard.js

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
