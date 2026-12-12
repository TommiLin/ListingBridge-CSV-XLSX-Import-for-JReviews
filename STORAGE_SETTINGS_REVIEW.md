# Storage settings review - local 1.0.8 build

Version remains 1.0.8. Tests use isolated fixtures; no live site data was changed.

## Current behavior

- Compact Settings spacing, with the required badge on the label row.
- The external-path field is shown only for external storage; retention days use
  an inline control. Help remains readable and touch buttons retain their minimum size.
- There is no confirmation counter. Pending fields retain the amber badge and halo;
  confirmed fields lose their decorations. Configured unchanged storage opens plain.
- Check protection is separate from applying the staged configuration. Apply stays
  natively clickable, uses aria-disabled, shakes pending blocks and focuses the first
  pending control without sending a request. Pulse is finite; reduced motion is honored.
- Source references and verified attached legacy media are reused across transfer jobs;
  changed packaged bytes or missing attachments still plan updates.
- The migration file list and created-copy journal live in a protected, optionally
  encrypted checkpoint. Joomla params holds only a small reference, avoiding TEXT
  overflow with large collections. Each save writes a new checkpoint before the
  params reference is committed; failed commits preserve the previous checkpoint.
- Confirm and Stop commit settings before deleting their probe or partial copies.

## New language keys

COM_LISTINGBRIDGE_REQ_REQUIRED and COM_LISTINGBRIDGE_REQ_CHECK are present in
EN/RU/UK and passed through Joomla script options. The initial-setup instruction
also describes the separate check/apply steps. Counter and Done keys were removed.

## Validation

Local PHP/Node regressions and PHP syntax checks passed. Storage fixtures include
1200 files, a strict 65535-byte params cap, encrypted index resume, injected save
failures and cancellation preserving every original. Required-state tests verify
that confirmation/configured storage removes decorations and Apply gating remains.

Actual-template Chrome checks passed after access was restored, including finite pulse,
reduced motion, blocked close/apply paths, separate check/apply, removed highlighting,
and compact dark mobile layout without horizontal overflow.

## Manual checklist

1. Fresh setup: pending location has a badge/halo and pulses three times; no counter.
2. Click Apply before checking: no submission; all pending blocks shake and focus
   goes to the first pending control. Escape/backdrop must not bypass initial setup.
3. Successful protection check: no border, badge or animation remains on that block.
4. Changing a checked location makes it pending again. Configured unchanged storage
   opens with no highlighting.
5. Internal mode hides External folder; external mode reveals it. At 390px and desktop
   widths, labels/badges must not collide and buttons must remain usable.
6. Check light/dark theme, reduced motion and EN/RU/UK labels.
7. Apply/Stop with a large collection: no params overflow; stop preserves originals.
8. Repeat a transfer with identical media: no update solely because the upload job
   folder changed. Changed bytes/missing media still update. Genuine unfinished-job
   conflicts require recovery or an explicit stop; that safety guard remains.
