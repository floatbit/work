# Work for macOS

A small AppKit/WKWebView app that opens **https://work.floatbit.com/**. The Vue website, PHP APIs, MySQL database and browser version continue to work as before. No paid developer account, third-party runtime, or Xcode project is required for this local build.

## Build and use

Requires macOS 13 or later and Apple Command Line Tools (`xcode-select --install` if missing).

```sh
cd work-app-wrapper
./build.sh
open build/Work.app
```

Drag `build/Work.app` to Applications to install it, then launch it from Applications or add it to the Dock. The build targets this Mac’s architecture and is ad-hoc signed for personal local use; it is not Developer ID signed or notarized for public distribution.

Work loads the live dashboard over HTTPS. Sign in separately in the app. MAMP is only needed for local development.

## Behavior

- Dashboard links stay in Work. External links open in your default browser (set Firefox as your macOS default if desired).
- Command-Shift-K is a global shortcut: while Work is running, it brings the window to the front (including hidden/closed/minimized windows) and opens Tools from any app. It always opens Tools rather than toggling it closed. Work must remain running; quitting Work unregisters the shortcut. View → Open Tools provides the same action. Registration conflicts show an explanatory alert. Requests made while the page is loading are delivered once Vue is ready.
- Command-R refreshes the website. Website updates need a refresh, not a wrapper rebuild.
- Standard Copy, Paste, Cut, Select All and editing Undo/Redo work through macOS menus. The website’s search, Tools and new-card shortcuts remain available.
- Spelling underlines, automatic spelling correction and automatic capitalization are disabled in the embedded website, including newly opened editors.
- Image selection uses the native macOS file picker; WebKit handles dropped and pasted images.
- Window size and position are remembered.
- Closing the window keeps the app running. Click the Dock icon or choose File → Show Work (Command-0) to reopen it. Work → Quit Work (Command-Q) actually quits and stops its audio and timers.
- Audio playback is configured not to require a play gesture. Website playback preferences still apply.
- Dashboard settings, Tools histories and the last eyedropper image are shared with Firefox through MySQL. Refresh to pick up changes made in another client. WebKit storage remains a local cache and migration source; native window size/position remain specific to this Mac app.
- File → Open in Browser opens the same dashboard in your default browser.

## Limits

This wrapper does not bundle or start PHP/MySQL, keep your Mac awake, provide system alarm scheduling, or coordinate audio with browser tabs. macOS/WebKit may throttle background or hidden pages; do not rely on a closed/minimized window for precise alarms. Keep the app visible and your Mac awake for important timers. Opening Work in the app and browser together may play sounds twice.

Updates to the wrapper itself require rebuilding and replacing Work.app after quitting it. Keep the same bundle identifier (`local.work.dashboard`) to preserve its WebKit settings. Website changes require no app rebuild.

## Files

- `Sources/Work.swift`: window, menus, navigation policy, file picker and connection failure UI.
- `Sources/MakeIcon.swift`: generates a matching green “w.” app icon locally using AppKit.
- `Resources/Info.plist`: application metadata.
- `build.sh`: compiles, creates the app bundle and ad-hoc signs it.
- `build/Work.app`: ready-to-run application (generated).
