# Storage settings review - local 1.0.8 build

Version remains 1.0.8. Tests use isolated fixtures; no live site data was changed.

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
- The migration file list and created-copy journal live in a protected, optionally
  encrypted checkpoint. Joomla params holds only a small reference, avoiding TEXT
  overflow with large collections. Each save writes a new checkpoint before the
  params reference is committed; failed commits preserve the previous checkpoint.
- Confirm and Stop commit settings before deleting their probe or partial copies.

## Acceptance checks

1. Complete setup checks access and protection automatically. A failed check never starts copying.
2. Editing the location sends no request. Save changes verifies the destination before migrating files.
3. Confirm the saved folder after reload, then test the reverse switch.
4. Pause and resume a migration. Only allow Stop before committing the new location.
5. Internal mode hides External folder; external mode reveals it. At 390px and desktop
   widths, labels/badges must not collide and buttons must remain usable.
6. Check light/dark theme, reduced motion and EN/RU/UK labels.
7. Apply/Stop with a large collection: no params overflow; stop preserves originals.
8. Repeat a transfer with identical media: no update solely because the upload job
   folder changed. Changed bytes/missing media still update. Genuine unfinished-job
   conflicts require recovery or an explicit stop; that safety guard remains.
