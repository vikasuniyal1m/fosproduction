#!/bin/bash
# Run app in RELEASE mode on connected device/emulator (production Google Pay).
# Usage:
#   chmod +x run_release.sh
#   ./run_release.sh
#   ./run_release.sh --clean

set -euo pipefail
cd "$(dirname "$0")"

if [ "${1:-}" = "--clean" ] || [ "${1:-}" = "-c" ]; then
  echo "==> flutter clean"
  flutter clean
  flutter pub get
fi

echo "==> Devices"
flutter devices

echo "==> flutter run --release (signed + production Stripe/Google Pay)"
flutter run --release
