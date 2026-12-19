#!/usr/bin/env bash
# Run on an authorized private backup host. Do not put credentials in the web folder.
set -euo pipefail
umask 077
: "${MY_CNF:?Path to permission-600 MySQL client defaults with verified TLS}"
: "${REHMAT_DB:?Exact Rehmat database name}"
: "${OUT_DIR:?Private off-host backup destination}"
: "${AGE_RECIPIENT:?Public age recipient}"
[[ $REHMAT_DB =~ ^[A-Za-z0-9_-]{1,64}$ && $REHMAT_DB == rehmat* ]]
[[ -f $MY_CNF && $(stat -c '%a' "$MY_CNF") =~ ^(400|600)$ ]]
if command -v mariadb-dump >/dev/null; then
  cli=mariadb-dump; flags=()
else
  cli=mysqldump; flags=(--set-gtid-purged=OFF --no-tablespaces)
fi
mkdir -p -m700 -- "$OUT_DIR"
[[ $(stat -c '%a' "$OUT_DIR") == 700 ]]
out="$OUT_DIR/rehmat-$(date -u +%Y%m%dT%H%M%SZ).sql.gz.age"
tmp=$(mktemp "${out}.XXXXXX")
trap 'rm -f -- "$tmp"' EXIT
"$cli" --defaults-extra-file="$MY_CNF" "${flags[@]}" --single-transaction --hex-blob --skip-add-drop-table -- "$REHMAT_DB" | gzip -c | age -r "$AGE_RECIPIENT" >"$tmp"
ln -- "$tmp" "$out"
printf '%s\n' "$out"
