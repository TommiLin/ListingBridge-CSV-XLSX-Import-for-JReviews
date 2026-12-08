# ListingBridge 1.0.8

- Add Ukrainian interface selection and automatic Joomla locale detection, translated template labels and 710 dynamic messages.
- Replace the settings emoji with a consistent inline Material-style SVG icon.
- Store private job data inside Joomla tmp/listingbridge-private-<site hash>. Migrate previous configured storage with verified copies before switching the saved path.
- Generate Apache/IIS access protection. Verify HTTP access is denied before migration; Nginx may require a server deny rule. Existing storage remains configured if verification fails.
- Exclude storage protection files from data-size inventory and hold the shared import lock across migration and path persistence.

Validation: PHP 8.1–8.5 regression matrix, browser scenarios including Ukrainian desktop/dark mobile, ZIP integrity, manifests, update feeds and SHA-256 checksums. Native web-server protection and production upgrades have not been tested on a live site.

Install over the existing component. Back up retained job storage with the site. If in-site protection cannot be verified, configure web-server access denial and retry installation.
