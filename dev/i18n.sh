#!/bin/bash
# Updates the translation files from the source code. Run with: npm run i18n
# New texts then have an empty msgstr in the .po file; fill them in and run it again.
set -euo pipefail
cd "$(dirname "$0")/.."

wp i18n make-pot . languages/naad-manager.pot --domain=naad-manager --include=naad-manager.php,src
wp i18n update-po languages/naad-manager.pot languages
wp i18n make-mo languages
