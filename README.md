# Work

A Vue 3 personal workspace with multiple named boards for to-dos, notes, and links, served by MAMP at http://work.localhost with a PHP JSON API and the MySQL database `personal_local_work`.

## Use

On desktop (1100px and wider), columns scroll independently and keep their headings and add buttons visible. The first module column and timer/alarm column also have their own scroll areas. Smaller screens use normal page scrolling.

Use **New board** in the header to create a named board, then use the header board dropdown to switch. The board dropdown shows each board’s to-do count, omitting zero counts. Each board has separate cards. Notes and links share a global tag library and recent-tag history across all boards. Your selected board is remembered; open drafts are kept while switching within the page. Existing cards remain on **My board**.

The theme button in the top bar switches between light mode and a Spotify-inspired dark palette. It follows your system preference initially and remembers your choice. Icons are from the official `@phosphor-icons/vue` package.

Notes and links support tags. Links have tags instead of a details field. Type a tag and press Enter or click a recent suggestion; autocomplete uses the same global tags for notes and links. Recent suggestions show the most recently saved tags first and persist across visits. Click a tag on a card or use the Notes or Links column tag dropdown to filter. Tag names are reused without case-sensitive duplicates.

Click **+** in a column (or **Add a…** below its cards). An inline form opens with the title focused. Add a title, text, and a URL for links, then save. Escape closes the form; Cmd/Ctrl+Enter saves it. Each column can hold its own draft.

Drag a card by its six-dot handle to another card in the same column. Drop on a card in the same column to move into its position, or into To-dos / Notes to change its type. You can also focus the handle and use the up/down arrow keys. Drag cards between To-dos and Notes to convert them, preserving their text and attachments. With the drag handle focused, Right moves a to-do into Notes and Left moves a note into To-dos. Links stay in their own column. Clear search and turn off the relevant completion or tag filter before reordering that column so the whole column is visible.

To-dos support completion and optional due dates. Search covers titles, text, and URLs. Cards can be edited or deleted; deletion asks for confirmation. Order and content persist in MySQL.

## Local setup

1. Point the MAMP virtual host `work.localhost` at this directory, with PHP 8.2+ and PDO MySQL enabled.
2. For a fresh installation, run `database/schema.sql` against MySQL. For an existing installation, run `php database/migrate.php` to add boards and tags without replacing existing cards.
3. Database settings are in `config/database.php`. Defaults use the MAMP MySQL socket if present and require database credentials through environment variables or the ignored local override. Override them with environment variables (`DB_HOST`, `DB_PORT`, `DB_SOCKET`, `DB_USER`, `DB_PASSWORD`) or an untracked `config/database.local.php` returning an associative array with `host`, `port`, `socket`, `username`, and `password` keys. Set `socket` to an empty string to use TCP.
4. Run `npm install` then `npm run build`.
5. Open http://work.localhost.

PHP reads the Vite manifest and serves the built assets in `dist`; no Node server is needed to use the board. After changing Vue or CSS, run `npm run build` again. Fonts use Google Fonts with local sans-serif fallbacks. This is a single-user local app without a login.

Clicking a link title or URL moves that link to the top of its column. Creating or updating a note, including changing its images, moves that note to the top. Card action buttons use icons with hover labels. These orders are saved in MySQL.

## Weather and stocks

A column immediately left of To-dos contains separate Weather and Stocks modules, with Weather first. Weather is for Flushing, NY (11358). Weather includes current conditions, the current hour and remaining hourly forecasts for today (past hours are hidden automatically), and the following seven days. Clear/sunny, cloudy, rain, snow, and storm conditions use Phosphor icons and text labels. Temperatures are Fahrenheit. Forecasts refresh every 15 minutes and use Open-Meteo, with a timestamp and a saved-data label if the feed is unavailable.

Use the eye icon beside the stock refresh icon in the Stocks module to control TSLA, SPCX, ANT, and NVDA quotes; the choice is remembered. Quotes check Yahoo Finance every 15 seconds while visible. Hiding quotes or backgrounding the page stops polling. The footer shows the latest market timestamp and quote session once. The main change uses the current quote’s session: regular trading compares with the previous close, while pre-market, after-hours, and overnight compare with the latest regular-session price. An outside-hours quote also shows the regular-session change on a secondary line. The feed can be delayed; checking every 15 seconds does not guarantee a new price. A shared 15-second server cache reduces duplicate requests across tabs. Failed requests retain available quotes with a saved-quote label. Prices and timestamps are never fabricated.

`api/weather.php` and `api/stocks.php` proxy the feeds, with short-lived caches in PHP's temporary directory. No API key is required for these public feeds. Internet access is needed to refresh weather and quotes.

## Note editing

To-do details and note text editors start at 360px tall. Saved note descriptions are capped at 250px with an ellipsis for overflow. The expand/collapse icon overrides that cap to show the full description without editing. The note copy icon copies only the complete description as plain text. Link cards have a matching copy-URL icon. Saving a note edit preserves the Notes column’s scroll position. The eye icon beside the To-dos + button toggles completed cards; its setting survives refreshes.

## Pins and URL capture

The pushpin beside a card’s drag handle pins it above unpinned cards. To-dos, notes, and links can all be pinned. Automatic note/link ordering respects pins, and you can reorder cards inside their pinned or unpinned group. Moving a card between To-dos and Notes preserves its pin.

Paste a complete HTTP(S) URL or a `www.` address while the board is idle to open a new-link form with the URL filled and the title focused. This does not intercept pasting into input fields, open forms, or dialogs.

## Keyboard shortcuts

- `/` or Cmd/Ctrl+K focuses and selects the board search field.
- Alt+T opens a new to-do, Alt+N a note, and Alt+L a link (Option is Alt on Mac).
- Creation shortcuts leave existing drafts intact and focus their title field if already open. They do not run inside text fields or open dialogs. Cmd/Ctrl+K can refocus search while typing.
- Existing form shortcuts remain: Escape closes a card form and Cmd/Ctrl+Enter saves it.

## Image attachments

Drag one or more image files from your computer onto a to-do or note card to attach them. Use **Add images** beside Edit on a card or in its form to choose files instead. New-card images stay in the draft until the card is saved. Attachments are stored in MySQL and stay with their card across refreshes.

Click a thumbnail to open the full image in a modal. Use the zoom icon or click the image to toggle actual size; use Escape or the close button to close it. The thumbnail’s remove button appears on hover or keyboard focus (and remains visible on touch screens) and asks before permanently deleting an image. Deleting a card removes its attachments too.

Supported formats are PNG, JPEG, GIF, WebP, and AVIF, with up to 20 images per card and 10 MB per image (40 megapixels maximum). `.user.ini` sets PHP’s upload limits; PHP may take a few minutes to pick up changes. Existing installations should run `php database/migrate.php`. `python3 scripts/check-images.py` verifies uploads and cleanup using temporary cards.

## Timers and alarms

The right column is 220px wide on desktop, with compact controls. Timers are above alarms. These are shared across boards, so switching boards keeps every active countdown and alarm visible. The toolbar shows the current date and a live 12-hour clock.

- Timers accept hours and minutes (minimum one minute), count down from the saved end time, show when they will sound while running, and sort by original duration, shortest first, including stopped timers. Click a stopped timer’s time to start it; click a running timer’s time to stop and reset it. Every timer also has Stop, Restart, Edit, and Delete controls. The pencil beside the trash icon opens its existing settings. Changing a running timer’s duration restarts it; changing only its label keeps the current countdown. Stopped timers stay stopped after editing. Stop silences the timer and resets its display to the original duration without starting it; Restart begins its original saved duration again. Timers can also be permanently trashed.
- Alarms accept hour, minutes, AM/PM, and either a one-time next occurrence or recurring weekdays. Recurring alarms display the next occurrence, using “Today” when applicable. The pencil beside the trash icon edits the label, time, and repeat days; off alarms stay off after editing. Click an enabled alarm’s large time display to switch it off and silence it. The on/off switch also disables scheduling and silences a ringing alarm. Alarms sort by time of day and stay in place when switched on or off.
- Timer alerts use a repeating double-beep. Alarms use a repeating three-note chime. Both repeat until stopped, switched off, or deleted. Sound previews are available for both.
- Audio enables automatically on your first click or keypress after opening or refreshing the site. There is no sound-enable button; the speaker icons in the section headers preview each sound. Keep the tab open and the computer awake for timely sound. A closed or suspended browser cannot sound an alarm; overdue entries alert when the page resumes. Times and schedules persist in MySQL, with alarms scheduled in the timezone used when created.
- Stopping a recurring alarm silences the current occurrence and schedules the next selected day. Stopping a one-time alarm acknowledges that occurrence without switching the alarm off. Its switch remains on and it stays silent; toggling it off and on schedules the next available occurrence. A one-time alarm set to a time that has already passed today runs at that time tomorrow. The trash button permanently deletes the timer or alarm.

Run `php database/migrate.php` after upgrading to install the time entries table. `php scripts/check-schedules.php` checks schedule edge cases, and `python3 scripts/check-times.py` verifies the local API using temporary timers and alarms that it removes afterward.

## Files

- `src/App.vue`: board, inline forms, search, completion, and reordering
- `src/style.css`: responsive layout and styles
- `api/index.php`: JSON CRUD and transactional ordering
- `database/schema.sql`: MySQL schema
- `config/database.php`: local database connection settings

## Verify

Run `npm run build` and `php -l api/index.php`. With MAMP running, `python3 scripts/check-api.py` exercises CRUD, date and URL validation, completion, ordering, and column restrictions. It removes its own temporary cards and restores the original to-do order. Run this check when the board is not being edited elsewhere. `python3 scripts/check-boards.py` verifies board isolation, tags, and recency using temporary boards, then removes those test records through the local database connection.


### Focused notes, scratchpad, checklists and recovery

- New/editing notes have an expand icon. It opens an opaque full-viewport editor with the dashboard hidden and inaccessible behind a native modal. Collapse preserves the draft; Save or Cancel closes the editor.
- The Scratchpad module above Weather in the left column provides a shared brain dump across all boards, with an expand button for a larger editor. Text autosaves to MySQL after typing pauses; conflicting saves from another tab are rejected with a visible message.
- To-dos support up to 100 checklist steps, editable in their form and individually checkable on the card, with a completion count. Checking steps does not complete the parent to-do automatically.
- Deleting a card shows Undo delete. Recovery retains card IDs, tags, checklists, pins and images for 30 days; the undo stack survives refresh in this browser. Expired deleted cards are purged on a later card deletion. Timers/alarms and individual attachment removal retain their existing permanent-delete behavior.
- Existing installations: run `php database/migrate.php` for the additive checklist, deletion-recovery and scratchpad tables/columns before building.

Desktop column widths: drag a divider to transfer width between neighboring columns (220px minimum). The Timers/Alarms outer edge stays anchored to the right. Preferred widths are shared through the database. Arrow keys adjust by 10px, Shift+Arrow by 50px, Home selects the minimum, and double-click restores the default width. Widths fit the available viewport; horizontal scrolling is used only when the five minimum widths cannot fit.

Ambient sounds module above Scratchpad: Rain with thunder, a ten-minute Rain loop, and Wild lake with birds use bundled real field recordings. White noise uses a sourced audio track; Brown noise uses the original local generator. All five options loop continuously until paused. Recording attribution/license links appear in the player, with full credits in `public/audio/CREDITS.md`. OGG recordings and MP3 fallbacks are served locally, without a third-party stream. Sound, volume, collapsed state and intended playing/paused state persist across refresh. Previously playing audio resumes automatically when browser autoplay permissions allow it; otherwise the player keeps the saved intent, shows a resume message and retries on the next page interaction. Explicitly pausing remains paused after refresh. Ambient audio is independent of timer/alarm sound.

Tools opens from the wrench beside Search or Cmd+Shift+K (Ctrl+Shift+K elsewhere). The wide modal shows Calculator, Random strings, Lorem ipsum, String Case & Slugifier, Ratio Calculator and Image Eyedropper as five cards per row on desktop, with fewer columns on smaller screens. It remembers the last-used card and focuses that tool when reopened. Escape closes it and returns focus. Calculator supports arithmetic, parentheses, powers and percentages without eval, with the last five calculations saved locally. Random strings generates five cryptographically random alphanumeric strings, with remembered lengths of 8, 10, 12 or 16 characters with individual/copy-all actions. Lorem ipsum offers one-click buttons that immediately copy one/two sentences or one/two paragraphs, and remembers the last-used length. Everything runs locally in the browser.


Tool cards stretch to equal heights within each row; rows size independently. Drag their grip handles to reorder, or use arrow keys on a focused grip; order is shared through the database. The last-used card, random-string length, Lorem copy length, case input, ratio settings/history and color-history limit persist locally.

- String Case & Slugifier copies kebab-case, camelCase, snake_case or CONSTANT_CASE with one click.
- Ratio Calculator offers 16:9, 4:3, 1:1 and 21:9 presets, custom ratios and swap. Editing either pixel dimension calculates the other; the calculated value has a copy icon. Up to five recent calculations are saved.
- Image Eyedropper accepts an image file, a dropped image, or an image pasted while the card is selected. Hover displays the pixel's hex and an 11× magnified pixel preview with a selection marker; click saves/copies it. Color history is remembered automatically, retaining the previously configured limit (10 by default); the history controls are hidden. Transparent pixels include alpha in the hex. Images are processed only in-browser and are not uploaded. The latest valid uploaded, dropped or pasted image is stored in MySQL and restored across browsers and the Mac app after refresh. IndexedDB is retained as a migration source and local backup. Supported limits: 20 MB and 40 megapixels.

Tools copy confirmations and reorder status appear in the center of the sticky modal header, between Tools and Close.


DNS Tools:
- DNS Propagation uses Globalping DNS measurements from probes requested in the US, Germany, Brazil, Singapore, Australia and South Africa. Actual city, country, resolver, IP addresses, TTLs and query times are shown. A/AAAA selection, copying and saved inputs are supported. Measurements are asynchronous, polled every 1.5 seconds for up to 30 seconds, with a Resume option for unfinished probes. Provider rate limits and unavailable probes are reported rather than inventing results.
- DNS Records uses Google Public DNS over HTTPS, querying A, AAAA, CNAME, MX, TXT, NS, SOA, CAA, SRV, HTTPS, DS and DNSKEY, plus TXT at _dmarc and A/AAAA at www. Results include TTL, response status, returned aliases/signatures and resolver-authenticated DNSSEC flags. Empty types are optional. DNS cannot enumerate every name or unknown DKIM selector; enter a specific hostname to check those records.
- Both use fixed upstream HTTPS endpoints through `api/dns.php`; user domains are DNS query parameters, never arbitrary HTTP fetch targets. No API keys or database migration required.
- Service documentation: https://blog.globalping.io/run-dns-lookup-dig-with-http-using-globalping-api/ and https://developers.google.com/speed/public-dns/docs/doh/json


macOS wrapper: see [work-app-wrapper/README.md](work-app-wrapper/README.md) for the local Swift/WebKit app, build instructions, shortcuts and background-timer limitations. Build it with `./work-app-wrapper/build.sh`; the output is `work-app-wrapper/build/Work.app`.


## Shared settings

All previously remembered preferences now use `app_settings` in MySQL: theme, selected board, preferred column widths, Hide completed, module visibility, ambient sound/volume/play intent, Tools order and last-used card, generator options and text, calculator/ratio/color histories, DNS inputs, and the undo-delete list. Search text, unsaved card edits, running playback itself and native Mac window geometry are not synchronized. Existing browser preferences import only when the corresponding database setting is missing. Refresh the browser/app with your preferred current settings first, then refresh other clients; saved database values take precedence over their older local copies. Already-open pages apply shared settings on refresh, rather than changing controls under an active edit.

Settings writes are debounced and update individual keys. Independent preference changes do not overwrite the whole collection; concurrent changes to the same setting use the last successful write. Browser storage remains a local cache and pending-write queue. Failed saves retry automatically and show an explicit warning; a new load waits for the database so stale cache defaults cannot overwrite shared settings. A column layout automatically fitting a smaller viewport does not save over the preferred widths.

The last eyedropper image is stored in `app_settings_images`, with its original bytes/name, shared on refresh. An existing IndexedDB image imports only if the shared image is absent. Supported image uploads: PNG, JPEG, GIF, WebP, AVIF and BMP, up to 20 MB/40 megapixels. PHP upload limits must allow the file (`.user.ini` requests 20 MB uploads / 24 MB posts; MAMP configuration can override these). Browser audio/autoplay restrictions still apply even with shared playback intent. Using multiple open clients can play the same ambient sound or alarms more than once.

Migration: run `php database/migrate.php` (additive; preserves cards). Integration validation: `python3 scripts/check-settings.py` uses a temporary PHP server and disposable MySQL database, checking preference migration/priority, independent clients, failed-save recovery, API validation and shared image migration/replacement. It requires Node, PHP PDO MySQL, and permission to create/drop the temporary QA database; it does not modify personal_local_work.

Compact controls: the clock omits seconds, To-dos counts only incomplete cards, and Link cards show the clickable title without a separate URL. Pin/Unpin is inside each card’s gear menu. Timer/alarm Edit and Delete also use gear menus. Exact Monday–Friday schedules display “Weekdays”; exact Saturday/Sunday schedules display “Weekends”. Cmd/Ctrl+Shift+K toggles Tools; Cmd/Ctrl+K closes Tools and focuses search. Escape in either scratchpad textarea removes focus without closing its expanded dialog.

Completed to-dos live in a collapsible Completed section below active items; the prior Hide completed preference now controls this accordion. Notes support Archive/Unarchive in their gear menu and an Archived accordion below active notes. Archived notes retain content, tags, attachments and pin state; editing does not unarchive them. Moving an archived note into To-dos clears its archive flag. Run `php database/migrate.php` for the additive `items.archived` column. Accordion states are shared settings. Sidebar collapse controls use aligned up/down carets, and collapsed Weather/Stocks hide refresh buttons. Disabled alarm labels use the same muted color as their times.

Tools layout now uses saved slots (`work-tools-layout`) rather than a packed list. Drag into dashed empty slots to leave gaps; dropping onto a tool swaps their slots. Add row appends an empty row using the current responsive column count. Arrow keys on drag handles also move/swap slots. Existing tool order migrates automatically, and empty spaces/rows persist through the shared settings database. Desktop has five columns; narrower layouts reflow the same slot sequence. DNS Propagation and DNS Records request visibility when their results/status change or record groups expand; the modal scrolls the active tool below its sticky header only when it is clipped. A result taller than the viewport aligns its heading and remains scrollable. Background updates do not pull you away after you select a different tool.


Theme selection: the Theme dropdown in the clock module offers Paper, Dark, and Ink & Periwinkle; its existing shared `work-theme` preference stores the choice. Ink & Periwinkle uses cool ink backgrounds, slate cards, restrained periwinkle actions/focus, plain heading icons, custom form controls, tabular time displays and green semantic status indicators. Its palette lives in `src/ink-theme.css`, layered on the existing dark base; Paper and Dark remain selectable. First-paint cached theme selection and database-loaded preferences both support the new theme.

Refined Dark uses charcoal surfaces with softer evergreen accents and the shared modern control styling. Dark and Ink & Periwinkle remove the old inner column panel padding and use 32px dashboard gutters; Tools keeps its compact spacing. Completed/Archived controls are small centered Show/Hide labels with a caret, without divider lines or counters.

Paper replaces Light with ivory paper surfaces, cream cards, warm ink text, sepia actions, a subtle background grain and readable muted text and the same coordinated controls as the dark palettes. All five column add icons are 21px, Timers/Alarms heading typography matches the other columns, sound-test buttons are removed, and Alarms has no top divider.


Trash is available in the board dropdown. It opens for the selected board, with All boards and search available. Deleted cards retain their original type/board, content, tags, checklist, images, pin state and archive/completion state. Restore works from Trash without a browser recovery token; Undo remains token-checked. Items expire after 30 days; expired rows and their attachment blobs are purged on Trash access or a later card deletion. Timer/alarm and individual attachment deletions remain permanent and are not included in card Trash. Card Delete moves directly to Trash without confirmation. Its Undo toast disappears after two seconds; recovery remains available in Trash. `python3 scripts/check-trash.py` exercises the lifecycle in a disposable database.

The theme picker is a compact palette/dropdown control beside the date/time. The weather location title stays 15px in either state, and the compact weather icon uses the same 27px slot as the heading icon so summary text aligns with the location name.


The full-width top header is removed. Logo/board switching (including Trash and New board), Tools and Search live at the top of the left information column. Main columns start higher, preserving aligned titles and independent scrolling. Ambient preset display names are Rain and Wild lake; their recordings and saved IDs are unchanged.

Link groups: drag a link by its dots onto the center of another link to create a named group. Card edges reorder; dropping into an existing group's body adds a link. Groups are always expanded; their heading gear renames the group. Each row retains its own Edit, Copy URL, Move out of group and Delete menu. Drag rows to reorder within a group, or drop outside the group into the Links column to detach. Drag the group heading's dots to reorder its whole block. Group names and membership are stored on the links in MySQL; individual URLs, tags and Trash recovery remain intact. Grouping is disabled during search/tag filtering to avoid moving hidden results. Run `python3 scripts/check-link-groups.py` for isolated database lifecycle and boundary checks.

Links & Snippets replaces the Links heading. Use +, choose Type → Snippet, and enter a title and a single-line snippet (up to 4096 characters). Choose an existing Group or leave it standalone. Snippets use a Phosphor clipboard icon; clicking the title/text copies the exact saved line, with a brief Copied confirmation. URLs continue to open with the diagonal arrow icon. Snippets share link groups, tags, search, ordering and Trash, and remain plain text rather than executable commands. The `link_kind` field defaults existing links to `url`; snippet text uses the existing content field.

Notes and to-do descriptions accept Markdown (headings, bold/italic, lists, links, quotes, tables and code). Their editors have Write/Preview buttons; cards render the formatted description while preserving the original Markdown for editing and copying. Existing newlines and URL linking continue to work. Raw HTML is escaped and remote Markdown images render as alt text; use image attachments for pictures. Verify rendering safety with `node scripts/check-markdown.mjs`. Disabled alarms show an Off label.

Markdown task lists (`- [ ] Task` / `- [x] Done`) render as interactive checkboxes in notes and to-do descriptions. Card clicks save only that line's checkbox marker immediately, retaining other content, card order and the separate to-do checklist. Updates reject stale descriptions with a refresh message rather than overwriting another window's edit. In editor Preview, toggles update the draft and are committed with Save. Tests: `node scripts/check-markdown.mjs` and `python3 scripts/check-markdown-tasks.py` (disposable MySQL database).

Theme Path tool: enter an app folder and theme folder, then Save & Copy to generate `cd apps/APP/public/wp-content/themes/THEME`. Saved presets are titled `app / theme`, sorted A–Z and copied by clicking; the hover/focus trash icon deletes a preset. Each app/theme pair is unique (path names remain case-sensitive), and all presets are kept in `theme_path_presets`, shared across browsers and the Mac wrapper. The last-entered fields use the shared settings service. Folder names containing shell-special characters are quoted; directory separators/traversal names and line breaks are rejected. Commands are only copied, never executed. Run `node scripts/check-theme-paths.mjs` and `python3 scripts/check-theme-paths.py` for command and isolated database checks.

SSH Commands tool: paste a complete single-line command in one field and Save & Copy. Saved commands are sorted A–Z, click to copy the full text, and expose a delete icon on hover/focus. Commands (including options and quoting) are stored in `ssh_command_presets`; identical trimmed commands are deduplicated. The input draft syncs through shared settings. This tool saves/copies commands without executing them or opening a connection. Check with `python3 scripts/check-ssh-commands.py` using a disposable database.

Server Access replaces the separate Theme Path and SSH Commands cards and spans two grid columns (one on narrow layouts). Each saved entry has an SSH line and app/theme path; Enter saves the form, with theme defaulting to app when blank. Click either command to copy it, or Copy both for a single SSH invocation that requests a terminal, changes to the theme folder remotely and starts an interactive shell. Entries remain sorted A–Z and have Edit/Delete controls. `server_access_presets` stores pairs; a one-time migration preserves existing presets as independently editable entries, without guessing SSH/theme associations. Old preset tables remain intact. Saved tool positions convert old card IDs to the combined tool; span-aware placement prevents overlaps at responsive breakpoints. Tests: `node scripts/check-server-access.mjs` and `python3 scripts/check-server-access.py`.

Combined Server Access copying now generates `ssh -t …` with a quoted remote `cd … && exec "${SHELL:-/bin/sh}" -i` command. This replaces the unreliable two-line paste. Individual SSH and cd copy actions retain their original commands. The command tests validate local/remote shell argument parsing without connecting to a server.

DNS Propagation and DNS Records retain their latest returned result snapshots in shared database settings (`work-tools-dns-*-result`). Refreshing or opening another client restores the result, including its original checked date/time. Partial propagation snapshots offer Resume without starting another measurement; failed searches do not erase previously saved results.
