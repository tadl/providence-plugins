#!/usr/bin/env bash
set -euo pipefail

if [[ $# -gt 1 || ( $# -eq 1 && "$1" != "--browser" ) ]]; then
    printf 'Usage: bash scripts/check.sh [--browser]\n' >&2
    exit 2
fi

repo_root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$repo_root"

while IFS= read -r -d '' source_file; do
    case "$source_file" in
        *.php) php -l "$source_file" ;;
        *.js) node --check "$source_file" ;;
    esac
done < <(git ls-files -z -- '*.php' '*.js')

php plugins/collectionSibling/tests/plugin_test.php
php plugins/groupCollectionRootMap/tests/acl_test.php
php plugins/MDPNLOCKSSPreservation/tests/core_test.php
php plugins/MDPNLOCKSSPreservation/tests/eligibility_test.php
php plugins/MDPNLOCKSSPreservation/tests/profile_test.php
TEST_PYTHON_BINARY="$(command -v python3)" php plugins/MDPNLOCKSSPreservation/tests/service_test.php
TEST_PYTHON_BINARY="$(command -v python3)" php plugins/MDPNLOCKSSPreservation/tests/report_test.php
TEST_PYTHON_BINARY="$(command -v python3)" php plugins/MDPNLOCKSSPreservation/tests/change_scan_test.php
php plugins/MDPNLOCKSSPreservation/tests/sftp_test.php
php plugins/MDPNLOCKSSPreservation/tests/sftp_test.php --phpseclib4
python3 -B -m unittest discover -s plugins/MDPNLOCKSSPreservation/tests -p 'test_*.py'
php plugins/publicOai/tests/plugin_test.php
php plugins/publicOai/tests/configuration_test.php
php plugins/publicOai/tests/catalogue_test.php
php plugins/publicOai/tests/metadata_test.php
php plugins/publicOai/tests/provider_test.php
php plugins/publicOai/tests/provider_configuration_test.php
php plugins/publicOai/tests/controller_test.php
php plugins/fileHealth/tests/native_test.php
php plugins/fileHealth/tests/store_test.php
php plugins/fileHealth/tests/ui_test.php
if [[ "${1:-}" == "--browser" ]]; then
    node plugins/collectionSibling/tests/browser_test.js
fi
git diff --check
git diff --cached --check
