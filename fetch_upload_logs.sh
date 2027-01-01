#!/bin/bash
# Imports the newest logs of the game servers that push their logs to the
# ladder (PUT /upload/..., see src/Service/LogUpload.php): the pieces are
# joined in tmp/uploads/<server>/, nothing is fetched here. Same shape as
# fetch_ftp_logs.sh: called by process_logs*.sh; runs on its own too
# (locally: ddev exec ./fetch_upload_logs.sh).
set -euo pipefail

BASE_DIR="$(cd "$(dirname "$0")" && pwd)"
if [ -f "$BASE_DIR/.env.local" ]; then . "$BASE_DIR/.env.local"; fi
TMP_DIR="$BASE_DIR/tmp"
LOGFILE="$BASE_DIR/logs/logfile_server_processor.log"
mkdir -p "$TMP_DIR" "$BASE_DIR/logs"

# same lock as process_logs.sh, so a run by hand never overlaps the cron run
if [[ -z "${PROCESS_LOGS_LOCKED:-}" ]]; then
    export PROCESS_LOGS_LOCKED=1
    exec flock -w 900 "$TMP_DIR/process_logs.lock" "$0" "$@"
fi

shopt -s nullglob
for dir in "$TMP_DIR"/uploads/*/; do
    server_key="$(basename "$dir")"
    echo "==============================="
    echo "Processing server: $server_key (pushed logs)"
    echo "==============================="
    # the newest log, and the one before it when the server just started a new one
    # (its last lines; the offset in log_offsets skips what is imported already).
    # Nothing older than UPLOAD_SINCE: a collector that restarts sends old logs again.
    files=$(cd "$dir" && ls -1 | grep '^serverlog_.*\.txt$' | sort | tail -n 2 \
        | awk -v since="serverlog_${UPLOAD_SINCE:-20270101}" '$0 >= since' || true)
    for file in $files; do
        echo "✔ $server_key: $file"
        echo "➡ Parsing $server_key → $file" >> "$LOGFILE"
        "$BASE_DIR/bin/cake" ProcessLogs "$server_key" "$file" "$dir$file" >> "$LOGFILE" 2>&1 \
            || echo "ProcessLogs $server_key failed!" >> "$LOGFILE"
    done
done
