import AppKit
import WebKit
import UniformTypeIdentifiers

@main
final class WorkApp: NSObject, NSApplicationDelegate, WKNavigationDelegate, WKUIDelegate {
    static let home = URL(string: "http://work.localhost/")!
    private var window: NSWindow!
    private var webView: WKWebView!
    private var errorPanel: NSStackView!
    private var errorDetail: NSTextField!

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
            for item in menu.items where [#selector(about), #selector(showWindow(_:)), #selector(openInBrowser), #selector(refresh), #selector(loadHome(_:))].contains(item.action) {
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
        let mamp = NSButton(title: "Open MAMP", target: self, action: #selector(openMAMP))
        mamp.bezelStyle = .rounded
        let buttons = NSStackView(views: [retry, mamp]); buttons.spacing = 12
        errorPanel = NSStackView(views: [title, errorDetail, buttons])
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
    @objc private func openMAMP() {
        let url = URL(fileURLWithPath: "/Applications/MAMP/MAMP.app")
        guard FileManager.default.fileExists(atPath: url.path) else {
            showError("MAMP wasn’t found in /Applications/MAMP. Start your local server, then click Retry.")
            return
        }
        NSWorkspace.shared.openApplication(at: url, configuration: .init(), completionHandler: nil)
    }
    @objc private func about() {
        NSApp.orderFrontStandardAboutPanel(options: [
            .applicationName: "Work", .applicationVersion: "1.0",
            .credits: NSAttributedString(string: "Your personal dashboard at work.localhost.\nClose the window to keep Work running. Use Quit Work to stop it.")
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
        showError("Start MAMP’s web server and MySQL, then click Retry.\n\n\(error.localizedDescription)")
    }
    func webView(_ webView: WKWebView, didFail navigation: WKNavigation!, withError error: Error) {
        if (error as NSError).code != NSURLErrorCancelled { showError(error.localizedDescription) }
    }
    func webViewWebContentProcessDidTerminate(_ webView: WKWebView) {
        showError("The web view stopped. Click Retry to reload your dashboard.")
    }
    private func isDashboard(_ url: URL) -> Bool {
        url.scheme == "http" && url.host == "work.localhost" && (url.port == nil || url.port == 80)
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
