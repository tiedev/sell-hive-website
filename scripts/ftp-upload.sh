#!/bin/sh
# Uploads /src (= build/prod/web: frontend, backend/, cashpoint/) to the web server via FTP(S).
# Runs in the 'ftp-upload' container, called by scripts/deploy-prod.ps1.
#
# Configuration (from .env.prod, see compose.yaml):
#   FTP_HOST, FTP_PORT, FTP_USER, LFTP_PASSWORD, FTP_REMOTE_DIR, FTP_SSL, FTP_VERIFY_CERT
#
# Only new and changed files are uploaded, nothing is deleted on the server.
# Never uploaded / never touched on the server:
#   backend/config.yaml, backend/config.dev.yaml, backend/pdf/, backend/twigcache/, backend/propel/sql/,
#   backend/propel/diff/
#
# usage: sh /ftp-upload.sh [--dry-run]

set -eu

DRY_RUN=""
if [ "${1:-}" = "--dry-run" ]; then
    DRY_RUN="--dry-run"
fi

if [ "${FTP_SSL:-true}" = "true" ]; then
    SSL="set ftp:ssl-allow yes; set ftp:ssl-force yes; set ftp:ssl-protect-data yes; set ftp:ssl-protect-list yes;"
else
    SSL="set ftp:ssl-allow no;"
fi

lftp -e "
set cmd:fail-exit yes;
set net:max-retries 2;
set net:timeout 30;
set ftp:passive-mode yes;
$SSL
set ssl:verify-certificate ${FTP_VERIFY_CERT:-true};
open -u '$FTP_USER' --env-password -p ${FTP_PORT:-21} '$FTP_HOST';
echo 'checking connection ...';
cls -1 > /dev/null;
echo 'connected.';
mirror --reverse --verbose --no-perms --parallel=4 $DRY_RUN \
    --exclude '^backend/config\.yaml\$' \
    --exclude '^backend/config\.dev\.yaml\$' \
    --exclude '^backend/pdf/' \
    --exclude '^backend/twigcache/' \
    --exclude '^backend/propel/sql/' \
    --exclude '^backend/propel/diff/' \
    /src '$FTP_REMOTE_DIR';
bye
"
