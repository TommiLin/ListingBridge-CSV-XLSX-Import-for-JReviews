# ListingBridge 1.0.5

This release follows the published version 1.0.4 and includes all current progress-bar improvements.

- Converted the operation status strip into an accessible progress bar with server-driven percentages.
- Added native XMLHttpRequest upload progress and a separate server-processing phase.
- Kept the green palette with a lighter fill, a soft halo, a gentle pulse and a light animated shine.
- Clipped the shine to the filled segment so it cannot extend beyond the current progress boundary.
- Lightened the secondary native progress highlight in both themes.
- Unknown totals do not show fabricated percentages; paused operations stop animating.
- Reduced-motion preferences disable animation while retaining progress information.
- Added automatic pull request and main/master branch checks: PHP/JavaScript syntax, regression tests and package builds.
- Pull request checks do not publish releases. Publish this version using tag v1.0.5 or the separate release workflow.
- The importer remains multilingual. ListingBridge Tests, documentation and comments remain English.

Validation: importer and repository regression suites, real throttled multipart upload to a local fixture server, browser light/dark/mobile/reduced-motion checks, and pixel comparisons confirming a lighter shine confined to the filled segment. Live Joomla/JReviews installation and a production GitHub update were not exercised locally.
