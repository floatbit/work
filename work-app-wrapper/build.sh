#!/bin/zsh
set -euo pipefail
cd "${0:A:h}"
mkdir -p build/Work.app/Contents/{MacOS,Resources} build/Work.iconset build/module-cache
xcrun swiftc Sources/MakeIcon.swift -module-cache-path build/module-cache -o build/make-icon
build/make-icon build/Work.iconset
iconutil -c icns build/Work.iconset -o build/Work.app/Contents/Resources/Work.icns
xcrun swiftc -parse-as-library Sources/Work.swift -O -module-cache-path build/module-cache \
  -target "$(uname -m)-apple-macosx13.0" -framework AppKit -framework WebKit -framework Carbon \
  -o build/Work.app/Contents/MacOS/Work
cp Resources/Info.plist build/Work.app/Contents/Info.plist
plutil -lint build/Work.app/Contents/Info.plist
codesign --force --sign - --identifier local.work.dashboard build/Work.app
codesign --verify --deep --strict build/Work.app
printf '\nBuilt: %s/build/Work.app\nDrag Work.app into Applications, or run: open build/Work.app\n' "$PWD"
