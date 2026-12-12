# ListingBridge 1.0.8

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
