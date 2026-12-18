# ListingBridge 1.0.10

Faster Danger zone cleanup.

- Cleanup removes as many listings per request as fit a 4 second budget (up to 40) instead of a fixed five,
  so large cleanups need a fraction of the requests.
- Progress is saved once per batch instead of after every listing. The saved state lists every listing,
  so per-listing saves made big cleanups slower and slower. A failure still keeps the finished part and
  names the failing article; a retry resumes without repeating anything.
- The Joomla article model, the JReviews dependency check and the table list are prepared once per request
  instead of once per listing.
- The deletion itself still goes through Joomla and JReviews for every listing, so its time is unchanged.

Back up the database, storage and Joomla site secret before running a cleanup.

## 1.0.9
Fixes the slow storage settings save and calms the Settings dialog.

- Saving retention or other options without changing the storage folder, mode or encryption
  moves no files. Previously every save restarted a full migration (about 6,000 files,
  20-30 minutes). Internal storage reuses the working vault; a new vault is created only
  for first setup, a mode switch or an encryption change.
- Migration copies up to 250 files and cleans up to 1,000 files per request instead of one.
  The file list is written once; progress is a small cursor, and created copies are logged
  in one small segment per request so Stop still rolls back exactly what was created. A batch
  whose progress could not be saved is repeated without losing its rollback journal.
  Migrations started on 1.0.8 can be resumed or stopped. The Joomla cache is flushed on
  phase changes only.
- Cleanup shows "Cleaning up: N of M".
- Saving without moving files no longer reloads the page. After a real migration the dialog
  reopens directly on Storage setup, hidden until its data is loaded.
- "Settings saved" is plain green text next to Save changes. Logging moved into the General
  tab. All tabs share one layout cell so the dialog keeps one height; spacing is tighter.

Back up the database, storage and Joomla site secret before upgrading.

## 1.0.8

Replacement build with the ListingBridge extension identity and a migration bridge
for older installations. Install manually over an existing 1.0.8; do not uninstall.

- File and folder pickers, logging levels and status labels follow the component language independently of the browser locale.
- Occupied external stores use a separate vault. Pending migration diagnostics remain downloadable.
- Full cleanup removes orphaned private media collections and log files and clears the active job view.
- One-click storage setup with automatic checks, migration progress and saved folder confirmation.
  Confirmation counters were removed and verified settings lose their decorations.
- Store large migration indexes in protected checkpoint files instead of Joomla
  params. Save failures preserve the previous checkpoint and original files.
- Reuse identical packaged media across transfer jobs, including verified legacy
  attachments; changed or missing media still produces an update.
- Added storage setup, resumable verified migration, browser access checks,
  configurable retention and optional authenticated private-file encryption.
- Fixed MariaDB transfer report export by quoting the reserved row_number identifier.
- Added transfer contents choices. Cached media are reused by default; optional
  missing downloads and 404 warnings do not block transfer archives.
- Created-card rollback permanently removes owned cards and dependencies with
  retry checkpoints and conflict checks. Update rollback restores mapped fields.
- Counter tiles and result filters work during active imports.
- Moved multilingual catalogs outside English implementation code and expanded
  regression and actual-template browser coverage.

Back up the database, storage and Joomla site secret before upgrading. Encryption
requires PHP sodium; exported ZIPs and database records are not encrypted. Internal
storage must be backed up before component uninstall. Native production upgrade
and JReviews storage integration still require staging-site verification.
