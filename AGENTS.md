# Standing Project Rules & QA Checklist

Every future task or change in this repository MUST follow these rules automatically without the user needing to repeat them:

1. **4-UI Parity & Alignment (Mandatory)**:
   - This app supports **4 UI styles** (plus Dark/Light/color themes):
     1. **Classic**: `body[data-ngw-ui="classic"]` (`mikhmon/css/mikhmon-ui.*.min.css`)
     2. **Modern Studio**: `body[data-ngw-ui="modern"][data-ngw-variant="modern"]` (`mikhmon/css/nextgan-modern-ui.css`)
     3. **Nova Command**: `body[data-ngw-ui="modern"][data-ngw-variant="compact"]` (`mikhmon/css/nextgan-modern-ui.css`)
     4. **Crystal Glass (Aurora)**: `body[data-ngw-ui="aurora"][data-ngw-variant="aurora"]` (`mikhmon/css/nextgan-aurora-ui.css`)
   - Whenever adding, editing, or restyling any page, section, table, menu, or modal, ensure its **visual design, active states, spacing/compactness, and contrast match all 4 UIs** (both **Dark** and **Light** themes).
   - Check CSS selectors carefully (e.g. `.active` vs `.is-active`, `.card-header` vs custom modal heads) so styles never silently miss an element.

2. **Desktop & Mobile Responsiveness (Mandatory)**:
   - Verify every change on both **Desktop (`1280x800`)** and **Mobile (`375x812`)** viewports.
   - Ensure **zero horizontal page overflow**, clean wrapping/scrolling inside tables and filter bars, comfortable touch targets, and working floating dropdowns/modals.

3. **Zero Errors / Bug Verification (Mandatory)**:
   - Check for **PHP syntax errors** (`php -l`) on every modified PHP file.
   - Check for **JS runtime errors, console errors, broken clicks/forms, and layout/contrast bugs** across all 4 UIs using automated browser tests (Playwright) whenever UI/JS/CSS changes.
   - Bump the `?v=...` cache-bust query string in `include/headhtml.php` whenever modifying shared CSS or JS files.

4. **Multi-Tree Sync (Mandatory)**:
   - Keep all 3 repository trees strictly identical for every modified or created file:
     - `/mikhmon/`
     - workspace root `/`
     - `/mikhmonv3-upstream/`
   - Verify parity with `diff -q` before completing the task.

5. **Communication**:
   - Do not push to GitHub unless the user explicitly requests it.
   - Ask clarifying questions when any requirement is ambiguous.
