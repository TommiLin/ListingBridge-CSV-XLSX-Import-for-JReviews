# Storage settings review - 1.0.9

Tests use isolated fixtures; no live site data was changed.

## Current behavior

- Compact Settings spacing, with the required badge on the label row.
- The external-path field is shown only for external storage; retention days use
  an inline control. Help remains readable and touch buttons retain their minimum size.
- There is no confirmation counter. Pending fields retain the amber badge and halo;
  confirmed fields lose their decorations. Configured unchanged storage opens plain.
- Complete setup and Save changes check the destination automatically. Edits stay
  local until submission. A successful switch displays the actual saved path.
- Source references and verified attached legacy media are reused across transfer jobs;
  changed packaged bytes or missing attachments still plan updates.
- The migration file list lives in a protected, optionally encrypted checkpoint that is
  written once. Joomla params holds only a small reference and cursor, avoiding TEXT
  overflow with large collections. Created copies are journaled in one small segment per
  batch, named from the batch number, so a batch repeated after a failed params commit
  keeps its rollback journal. Checkpoints written by 1.0.8 (journal inside the index) are
  still honoured.
- Confirm and Stop commit settings before deleting their probe or partial copies.
- Saving options that leave folder, mode and encryption unchanged applies them directly
  without a migration. Copy runs up to 250 files and cleanup up to 1,000 files per request
  within a soft time budget, and the cleanup phase reports N of M.
- Saving in place refreshes the form without a page reload; a real migration reloads once.
  The dialog opens on the requested tab, stays hidden until loaded, and keeps one height.

## Acceptance checks

1. Complete setup checks access and protection automatically. A failed check never starts copying.
2. Editing the location sends no request. Save changes verifies the destination before migrating files.
3. Confirm the saved folder after reload, then test the reverse switch.
4. Pause and resume a migration. Only allow Stop before committing the new location.
5. Internal mode hides External folder; external mode reveals it. At 390px and desktop
   widths, labels/badges must not collide and buttons must remain usable.
6. Check light/dark theme, reduced motion and EN/RU/UK labels.
7. Apply/Stop with a large collection: no params overflow; stop preserves originals.
8. Change only retention days: no Moving/Cleaning phase, no page reload, a green "Settings saved" beside Save changes.
9. Repeat a transfer with identical media: no update solely because the upload job
   folder changed. Changed bytes/missing media still update. Genuine unfinished-job
   conflicts require recovery or an explicit stop; that safety guard remains.
