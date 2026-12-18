ListingBridge 1.0.11
CSV & XLSX Import for JReviews

INSTALLATION AND IDENTITY MIGRATION
Install listingbridge-1.0.11.zip in Joomla 5/6 through Extensions > Install.
Do not uninstall the existing importer first. The active extension identity is
com_listingbridge; database tables, namespace and media use ListingBridge names.
The installer migrates the former component's job tables and parameters, hides its
menu and disables its extension. Conflicting nonempty target tables stop migration
without overwriting either copy. Legacy markers are read only for compatibility.
The separate listingbridge-legacy-update-1.0.11.zip bridges the old Joomla update
channel to the renamed component. Use the ordinary installer for manual upgrades.
An installed com_listingbridge 1.0.10, 1.0.9 or 1.0.8 receives 1.0.11 as an ordinary Joomla update; manual
installation also works. Back up the database and files first.
ListingBridge Tests is an optional separate English-only administrator component.

STORAGE SETUP
A new installation opens Storage setup before accepting uploads. Existing working
storage remains configured. Choose a protected random vault inside the component
or a dedicated directory outside the public site; an external custom path is
supported subject to hosting restrictions and write permissions.
The default internal location is administrator/components/com_listingbridge/
_storage/vault-<random>. Apache and IIS guards are generated. The browser fetches
a real nonsecret probe and requires HTTP 403/404. Nginx needs a matching deny rule.
If hosting cannot block public reads, encryption and explicit exposure consent
are required. The probe contains no job data. Do not disable protection casually.
Migration copies and verifies known files in bounded batches (plaintext SHA-256), switches
configuration only after copying, then removes old copies in batches with visible progress.
Saving options that do not change the folder, mode or encryption (retention, defaults)
moves no files. Resume interrupted
migration. Stop is available before the committed cleanup phase. Unknown files
are not deleted. Back up an internal vault separately: uninstalling the component
can remove its directory. Back up configured storage before server maintenance.

OPTIONAL ENCRYPTION
PHP sodium provides authenticated XChaCha20-Poly1305 secretstream encryption for
private source files, media collections, logs and recovery files. Preserve both
the vault and Joomla configuration.php site secret in secure backups. Changing or
losing the secret prevents decryption. Database rows and downloaded transfer ZIPs
are not encrypted by this option. Processing uses owner-readable temporary
plaintext files outside the web root, removed on normal request completion;
site-specific abandoned temporary files older than 24 hours are swept in batches.
Encryption does not replace server access controls or secure backups.

RETENTION AND CLEANUP
Settings has five tabs: General, Storage, Retention & cleanup, Diagnostics and
Danger zone. General, Storage and Retention save explicitly with one Save
changes button; immediate cleanup, log download/reset and Danger zone stay
visually separate. Retention uses three radio cards: Minimal (24 hours),
Immediate (cleanup right after a successful import) and Extended (1-30 days).
Extended preferences (days, keep jobs, keep rollback) are stored in every mode
and apply only in Extended. Legacy zero_retention, custom retention_days and
keep defaults migrate automatically on first read.
Minimal keeps successful completed jobs for 24 hours and discards source files
after parsing; Immediate removes them at once and disables saving history;
Extended applies the configured day limit. Failed jobs remain available for
inspection until cleanup or the next startup. Transfer/repeat require retained
source files.
Logging supports Off, Normal, Maximum and Progressive. Normal and Maximum clear
current-job logs at final cleanup; Progressive explicitly retains detailed logs
and warns about growth. Immediate retention permits Off or Normal only.
Settings shows logical storage bytes and record counts and offers garbage, jobs
and all importer-data cleanup. These do not mean imported articles are deleted.
The separately confirmed Danger zone deletes JReviews cards and dependencies;
users, categories and field definitions remain. Review its preview and backups.
A bundled daily Joomla task performs bounded housekeeping when the scheduler is
actually invoked by Joomla/cron. Startup maintenance also runs in bounded batches.

TRANSFER PACKAGES
Download transfer package opens a contents dialog. The default includes available
cached/local media without network requests. Choose no image files, or explicitly
request downloading missing images. Existing downloaded originals are reused.
Missing/404 media produce warnings in the manifest and do not prevent export.
The original source, mappings and settings are included; the row report is optional.
The destination can use included images offline. Upload limits still apply.

IMPORT AND ROLLBACK
Counter tiles, error filters and result pagination stay usable during an import.
Read-only result requests do not pause or restart its write loop.
Rollback permanently deletes cards created by this job and their owned dependencies
when ownership/conflict checks pass. New reviews or ownership conflicts block
unsafe deletion. Updates restore mapped values while unrelated counters remain.
Deletion checkpoints support retries. Rollback errors are recorded when logging
is enabled; Off intentionally disables logging. Review results before rollback.

LANGUAGES AND UPDATES
The main UI supports English, Russian and Ukrainian. Tests, implementation code,
comments and documentation are English. Locale data is stored separately.
Joomla update feed:
https://github.com/TommiLin/ListingBridge-CSV-XLSX-Import-for-JReviews/releases/latest/download/listingbridge.xml
It includes new and legacy component entries with SHA-256 checksums. Update
notifications link to Joomla's update view; failed checks can be dismissed or
persistently ignored. Restore automatic checks in Settings.

VALIDATION
See TEST_RESULTS.json for checks and limitations. Local tests use isolated SQLite,
Joomla/JReviews fixtures and real PHP-template browser scenarios. No production
site, live native Joomla upgrade or live destructive cleanup was exercised.
Run repository tests before publishing. tools/build.py creates the installers,
bridge, update feeds and checksums in dist. Existing releases are not overwritten
by the normal publishing workflow; replacing this release is an explicit action.
