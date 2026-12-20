import AppKit
import WebKit
import Carbon.HIToolbox
import UniformTypeIdentifiers

@main
final class WorkApp: NSObject, NSApplicationDelegate, WKNavigationDelegate, WKUIDelegate, WKScriptMessageHandler {
    static let home = URL(string: "https://work.floatbit.com/")!
    private var window: NSWindow!
    private var webView: WKWebView!
    private var errorPanel: NSStackView!
    private var errorDetail: NSTextField!

    private var toolsHotKey: EventHotKeyRef?
    private var toolsHotKeyHandler: EventHandlerRef?
    private var pendingToolsOpen = false

    static func main() {
        let app = NSApplication.shared
        let delegate = WorkApp()
        app.delegate = delegate
        app.setActivationPolicy(.regular)
        withExtendedLifetime(delegate) { app.run() }
    }

    func applicationDidFinishLaunching(_ notification: Notification) {
        buildMenus()
        let configuration = WKWebViewConfiguration()
        configuration.websiteDataStore = .default()
        configuration.userContentController.add(self, name: "workToolsReady")
        configuration.userContentController.addUserScript(WKUserScript(source: """
            window.addEventListener('work-tools-ready', () => {
                window.webkit.messageHandlers.workToolsReady.postMessage(true);
            });
            """, injectionTime: .atDocumentStart, forMainFrameOnly: true))
        // Disable WebKit text correction on current and dynamically created editors.
        configuration.userContentController.addUserScript(WKUserScript(source: """
            (() => {
                const selector = 'input,textarea,[contenteditable]';
                const disable = field => {
                    field.setAttribute('spellcheck', 'false');
                    field.setAttribute('autocorrect', 'off');
                    field.setAttribute('autocapitalize', 'off');
                };
                const update = root => {
                    if (root.matches?.(selector)) disable(root);
                    root.querySelectorAll?.(selector).forEach(disable);
                };
                new MutationObserver(changes => {
                    for (const change of changes) for (const node of change.addedNodes) {
                        if (node.nodeType === 1) update(node);
                    }
                }).observe(document, {childList: true, subtree: true});
                document.addEventListener('focusin', event => {
                    if (event.target.matches?.(selector)) disable(event.target);
                }, true);
                document.addEventListener('DOMContentLoaded', () => {
                    document.documentElement.setAttribute('spellcheck', 'false');
                    update(document);
                }, {once: true});
            })();
            """, injectionTime: .atDocumentStart, forMainFrameOnly: true))
        configuration.mediaTypesRequiringUserActionForPlayback = []
        webView = WKWebView(frame: .zero, configuration: configuration)
        webView.navigationDelegate = self
        webView.uiDelegate = self
        webView.allowsBackForwardNavigationGestures = false
        webView.underPageBackgroundColor = NSColor(calibratedWhite: 0.07, alpha: 1)
        if #available(macOS 13.3, *) { webView.isInspectable = true }

        window = NSWindow(contentRect: NSRect(x: 0, y: 0, width: 1440, height: 900),
                          styleMask: [.titled, .closable, .miniaturizable, .resizable],
                          backing: .buffered, defer: false)
        window.title = "Work"
        window.minSize = NSSize(width: 800, height: 550)
        window.isReleasedWhenClosed = false
        window.backgroundColor = NSColor(calibratedWhite: 0.07, alpha: 1)
        window.center()
        window.setFrameAutosaveName("WorkMainWindow")
        let container = NSView()
        window.contentView = container
        webView.translatesAutoresizingMaskIntoConstraints = false
        container.addSubview(webView)
        NSLayoutConstraint.activate([
            webView.leadingAnchor.constraint(equalTo: container.leadingAnchor),
            webView.trailingAnchor.constraint(equalTo: container.trailingAnchor),
            webView.topAnchor.constraint(equalTo: container.topAnchor),
            webView.bottomAnchor.constraint(equalTo: container.bottomAnchor)
        ])
        buildErrorPanel(in: container)
        showWindow(nil)
        loadHome(nil)
        registerToolsHotKey()
    }

    private func registerToolsHotKey() {
        var type = EventTypeSpec(eventClass: OSType(kEventClassKeyboard), eventKind: UInt32(kEventHotKeyPressed))
        let context = Unmanaged.passUnretained(self).toOpaque()
        let installed = InstallEventHandler(GetApplicationEventTarget(), { _, event, context in
            guard let event, let context else { return OSStatus(eventNotHandledErr) }
            var hotKey = EventHotKeyID()
            let result = GetEventParameter(event, EventParamName(kEventParamDirectObject), EventParamType(typeEventHotKeyID), nil,
                                          MemoryLayout<EventHotKeyID>.size, nil, &hotKey)
            guard result == noErr, hotKey.signature == OSType(0x574f524b), hotKey.id == 1 else { return OSStatus(eventNotHandledErr) }
            Unmanaged<WorkApp>.fromOpaque(context).takeUnretainedValue().openTools(nil)
            return noErr
        }, 1, &type, context, &toolsHotKeyHandler)
        guard installed == noErr else { reportHotKeyFailure(installed); return }
        let hotKeyID = EventHotKeyID(signature: OSType(0x574f524b), id: 1)
        let registered = RegisterEventHotKey(UInt32(kVK_ANSI_K), UInt32(cmdKey | shiftKey), hotKeyID,
                                            GetApplicationEventTarget(), 0, &toolsHotKey)
        if registered != noErr { reportHotKeyFailure(registered) }
    }

    private func reportHotKeyFailure(_ status: OSStatus) {
        let alert = NSAlert()
        alert.messageText = "Work couldn’t register ⌘⇧K"
        alert.informativeText = "Another app may already use this global shortcut (error \(status)). You can still open Tools from Work’s View menu."
        alert.addButton(withTitle: "OK")
        alert.beginSheetModal(for: window, completionHandler: nil)
    }

    @objc private func openTools(_ sender: Any?) {
        pendingToolsOpen = true
        showWindow(nil)
        if !errorPanel.isHidden { loadHome(nil) } else { deliverToolsRequest() }
    }

    private func deliverToolsRequest() {
        guard pendingToolsOpen, isDashboard(webView.url ?? Self.home) else { return }
        webView.evaluateJavaScript("""
            (() => {
                if (document.documentElement.dataset.workToolsReady !== 'true') return false;
                window.dispatchEvent(new Event('work-open-tools'));
                return true;
            })()
            """) { [weak self] value, error in
                if error == nil, value as? Bool == true { self?.pendingToolsOpen = false }
            }
    }

    func userContentController(_ userContentController: WKUserContentController, didReceive message: WKScriptMessage) {
        guard message.name == "workToolsReady", message.frameInfo.isMainFrame,
              let url = message.frameInfo.request.url, isDashboard(url) else { return }
        deliverToolsRequest()
    }

    func webView(_ webView: WKWebView, didFinish navigation: WKNavigation!) { deliverToolsRequest() }

    func applicationWillTerminate(_ notification: Notification) {
        if let toolsHotKey { UnregisterEventHotKey(toolsHotKey) }
        if let toolsHotKeyHandler { RemoveEventHandler(toolsHotKeyHandler) }
        webView.configuration.userContentController.removeScriptMessageHandler(forName: "workToolsReady")
    }

    private func buildMenus() {
        let main = NSMenu()
        NSApp.mainMenu = main
        let appItem = NSMenuItem(); main.addItem(appItem)
        let appMenu = NSMenu(title: "Work"); appItem.submenu = appMenu
        appMenu.addItem(withTitle: "About Work", action: #selector(about), keyEquivalent: "")
        appMenu.addItem(.separator())
        appMenu.addItem(withTitle: "Hide Work", action: #selector(NSApplication.hide(_:)), keyEquivalent: "h")
        appMenu.addItem(.separator())
        appMenu.addItem(withTitle: "Quit Work", action: #selector(NSApplication.terminate(_:)), keyEquivalent: "q")

        let fileItem = NSMenuItem(); main.addItem(fileItem)
        let file = NSMenu(title: "File"); fileItem.submenu = file
        file.addItem(withTitle: "Show Work", action: #selector(showWindow(_:)), keyEquivalent: "0")
        file.addItem(withTitle: "Open in Browser", action: #selector(openInBrowser), keyEquivalent: "")
        file.addItem(.separator())
        file.addItem(withTitle: "Close Window", action: #selector(NSWindow.performClose(_:)), keyEquivalent: "w")

        let editItem = NSMenuItem(); main.addItem(editItem)
        let edit = NSMenu(title: "Edit"); editItem.submenu = edit
        for (title, action, key) in [("Undo", "undo:", "z"), ("Redo", "redo:", "Z"),
                                    ("Cut", "cut:", "x"), ("Copy", "copy:", "c"),
                                    ("Paste", "paste:", "v"), ("Select All", "selectAll:", "a")] {
            edit.addItem(withTitle: title, action: Selector(action), keyEquivalent: key)
        }
        let viewItem = NSMenuItem(); main.addItem(viewItem)
        let view = NSMenu(title: "View"); viewItem.submenu = view
        let toolsItem = view.addItem(withTitle: "Open Tools", action: #selector(openTools(_:)), keyEquivalent: "k")
        toolsItem.keyEquivalentModifierMask = [.command, .shift]
        view.addItem(withTitle: "Refresh", action: #selector(refresh), keyEquivalent: "r")
        view.addItem(withTitle: "Home", action: #selector(loadHome(_:)), keyEquivalent: "")
        let fullscreen = view.addItem(withTitle: "Enter Full Screen", action: #selector(NSWindow.toggleFullScreen(_:)), keyEquivalent: "f")
        fullscreen.keyEquivalentModifierMask = [.command, .control]
        let windowItem = NSMenuItem(); main.addItem(windowItem)
        let windowMenu = NSMenu(title: "Window"); windowItem.submenu = windowMenu
        windowMenu.addItem(withTitle: "Minimize", action: #selector(NSWindow.performMiniaturize(_:)), keyEquivalent: "m")
        windowMenu.addItem(withTitle: "Zoom", action: #selector(NSWindow.performZoom(_:)), keyEquivalent: "")
        NSApp.windowsMenu = windowMenu
        // App-owned actions use an explicit target; editing actions use the responder chain.
        for menu in [appMenu, file, view] {
            for item in menu.items where [#selector(about), #selector(openTools(_:)), #selector(showWindow(_:)), #selector(openInBrowser), #selector(refresh), #selector(loadHome(_:))].contains(item.action) {
                item.target = self
            }
        }
    }

    private func buildErrorPanel(in container: NSView) {
        let title = NSTextField(labelWithString: "Work couldn’t connect")
        title.font = .systemFont(ofSize: 24, weight: .semibold)
        errorDetail = NSTextField(wrappingLabelWithString: "")
        errorDetail.alignment = .center
        errorDetail.font = .systemFont(ofSize: 15)
        let retry = NSButton(title: "Retry", target: self, action: #selector(loadHome(_:)))
        retry.bezelStyle = .rounded
        errorPanel = NSStackView(views: [title, errorDetail, retry])
        errorPanel.orientation = .vertical; errorPanel.spacing = 20
        errorPanel.translatesAutoresizingMaskIntoConstraints = false
        container.addSubview(errorPanel)
        NSLayoutConstraint.activate([
            errorPanel.centerXAnchor.constraint(equalTo: container.centerXAnchor),
            errorPanel.centerYAnchor.constraint(equalTo: container.centerYAnchor),
            errorPanel.widthAnchor.constraint(equalToConstant: 480)
        ])
        errorPanel.isHidden = true
    }

    @objc private func showWindow(_ sender: Any?) {
        if window.isMiniaturized { window.deminiaturize(nil) }
        window.makeKeyAndOrderFront(nil)
        NSApp.activate(ignoringOtherApps: true)
    }
    @objc private func loadHome(_ sender: Any?) {
        errorPanel.isHidden = true; webView.isHidden = false
        webView.load(URLRequest(url: Self.home))
    }
    @objc private func refresh() {
        if !errorPanel.isHidden { loadHome(nil) } else { webView.reload() }
    }
    @objc private func openInBrowser() { NSWorkspace.shared.open(Self.home) }
    @objc private func about() {
        NSApp.orderFrontStandardAboutPanel(options: [
            .applicationName: "Work", .applicationVersion: "1.0",
            .credits: NSAttributedString(string: "Your personal dashboard at work.floatbit.com.\nClose the window to keep Work running. Use Quit Work to stop it.")
        ])
    }
    func applicationShouldTerminateAfterLastWindowClosed(_ sender: NSApplication) -> Bool { false }
    func applicationShouldHandleReopen(_ sender: NSApplication, hasVisibleWindows flag: Bool) -> Bool {
        showWindow(nil); return true
    }
    private func showError(_ detail: String) {
        errorDetail.stringValue = detail
        webView.isHidden = true; errorPanel.isHidden = false
    }
    func webView(_ webView: WKWebView, didFailProvisionalNavigation navigation: WKNavigation!, withError error: Error) {
        if (error as NSError).code == NSURLErrorCancelled { return }
        showError("Check your connection to work.floatbit.com and click Retry.\n\n\(error.localizedDescription)")
    }
    func webView(_ webView: WKWebView, didFail navigation: WKNavigation!, withError error: Error) {
        if (error as NSError).code != NSURLErrorCancelled { showError(error.localizedDescription) }
    }
    func webViewWebContentProcessDidTerminate(_ webView: WKWebView) {
        showError("The web view stopped. Click Retry to reload your dashboard.")
    }
    private func isDashboard(_ url: URL) -> Bool {
        url.scheme == Self.home.scheme && url.host == Self.home.host && (url.port == nil || url.port == 443)
    }
    func webView(_ webView: WKWebView, decidePolicyFor navigationAction: WKNavigationAction,
                 decisionHandler: @escaping (WKNavigationActionPolicy) -> Void) {
        guard let url = navigationAction.request.url else { decisionHandler(.cancel); return }
        if isDashboard(url) {
            if navigationAction.targetFrame == nil {
                webView.load(navigationAction.request); decisionHandler(.cancel)
            } else { decisionHandler(.allow) }
        } else if navigationAction.navigationType == .linkActivated,
                  ["https", "http", "mailto", "tel"].contains(url.scheme ?? "") {
            NSWorkspace.shared.open(url); decisionHandler(.cancel)
        } else { decisionHandler(.cancel) }
    }
    func webView(_ webView: WKWebView, runOpenPanelWith parameters: WKOpenPanelParameters,
                 initiatedByFrame frame: WKFrameInfo, completionHandler: @escaping ([URL]?) -> Void) {
        let panel = NSOpenPanel()
        panel.canChooseDirectories = false
        panel.canChooseFiles = true
        panel.allowsMultipleSelection = parameters.allowsMultipleSelection
        panel.allowedContentTypes = [.image]
        panel.beginSheetModal(for: window) { response in
            completionHandler(response == .OK ? panel.urls : nil)
        }
    }
    func webView(_ webView: WKWebView, runJavaScriptAlertPanelWithMessage message: String,
                 initiatedByFrame frame: WKFrameInfo, completionHandler: @escaping () -> Void) {
        let alert = NSAlert(); alert.messageText = message; alert.addButton(withTitle: "OK")
        alert.beginSheetModal(for: window) { _ in completionHandler() }
    }
    func webView(_ webView: WKWebView, runJavaScriptConfirmPanelWithMessage message: String,
                 initiatedByFrame frame: WKFrameInfo, completionHandler: @escaping (Bool) -> Void) {
        let alert = NSAlert(); alert.messageText = message
        alert.addButton(withTitle: "OK"); alert.addButton(withTitle: "Cancel")
        alert.beginSheetModal(for: window) { response in completionHandler(response == .alertFirstButtonReturn) }
    }
}
