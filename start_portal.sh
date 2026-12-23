#!/usr/bin/env bash
set -euo pipefail

if ! command -v php >/dev/null 2>&1; then
  echo "ERROR: PHP is not installed."
  exit 1
fi

echo "Starting Integrated University Club Management Portal (Features 1-9) at http://127.0.0.1:8000"
echo "Ensure MySQL Server is running and database/schema.sql has been imported."
php -S 127.0.0.1:8000 -t .
