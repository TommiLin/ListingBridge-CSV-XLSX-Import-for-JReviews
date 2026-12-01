# ListingBridge 1.0.6

- Made the version badge a keyboard-accessible link to the native Joomla extension updater.
- Scoped the updater list to the installed ListingBridge importer extension ID, excluding the test component and unrelated extensions.
- Reset conflicting list filters and pagination when opening the updater. A missing extension record gives an empty list instead of showing all updates.
- Removed the separate GitHub notice when a new version is available. The manual GitHub Releases link is shown only when automatic version checking fails.
- Added translated updater tooltips while keeping the main importer multilingual and the test component English.
- Retained the light progress shine clipped to the filled segment, the green halo and real upload progress.
- Included the updated Node.js 24 GitHub Actions references in both workflows.

Validation: 28 importer checks, repository API/update/progress checks, the native-link unit test, query execution using the official Joomla 5.4.1 and 6.0.0 UpdateModel code against fixture records, and browser checks for the real template, exact updater URL, error-only GitHub notice, keyboard navigation and narrow viewport.

A live Joomla/JReviews site and installation from a published GitHub release were not exercised locally. The native update list uses Joomla's update cache; use Check for Updates if it has not been refreshed.
