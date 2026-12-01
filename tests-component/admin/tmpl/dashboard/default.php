<?php defined('_JEXEC') or die; ?>
<div id="gat-app" class="gat">
<p class="gat-lead">Regression tests for the installed ListingBridge component. Select individual tests or run the full suite. Articles and database records are not modified.</p>
<details class="gat-panel" id="gat-env" open><summary>Environment</summary><div class="gat-env-grid" id="gat-env-grid"></div></details>
<div class="gat-panel gat-controls">
<div class="gat-buttons">
<button type="button" class="btn btn-primary" id="gat-run-all">Run all</button>
<button type="button" class="btn btn-success" id="gat-run-selected">Run selected</button>
<button type="button" class="btn btn-secondary" id="gat-stop" disabled>Stop</button><span class="gat-sep"></span>
<button type="button" class="btn btn-outline-secondary btn-sm" id="gat-select-all">Select all</button>
<button type="button" class="btn btn-outline-secondary btn-sm" id="gat-select-none">Select none</button>
<button type="button" class="btn btn-outline-secondary btn-sm" id="gat-select-failed">Select failed</button>
</div>
<div class="gat-options"><label><input type="checkbox" id="gat-opt-stop"> Stop on failure</label><span class="gat-hint">Stopping takes effect after the current test finishes.</span></div>
<div class="gat-progress" role="progressbar" aria-label="Test progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><div class="gat-progress-bar" id="gat-progress-bar"></div></div>
<div class="gat-summary" id="gat-summary" role="status" aria-live="polite"></div>
</div>
<div id="gat-tests"></div>
<div class="gat-panel gat-footer"><button type="button" class="btn btn-outline-secondary btn-sm" id="gat-copy">Copy report</button><button type="button" class="btn btn-outline-secondary btn-sm" id="gat-download">Download JSON</button><span class="gat-hint">Temporary files are removed after each test.</span></div>
<noscript>Enable JavaScript to use the test runner.</noscript>
</div>
