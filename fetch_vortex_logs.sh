#!/bin/bash
# Imports the newest logs of the Vortex game servers, which upload their logs to
# a Cloudflare gateway (HTTPS + bearer token). Same shape as fetch_ftp_logs.sh:
# called by process_logs*.sh; runs on its own too (locally: ddev exec ./fetch_vortex_logs.sh).
#
# Gateway (see the handover from the Vortex admin):
#   GET /servers                 -> {"servers": [id, ...], "cursor": next page or null}
#   GET /files?server=ID[&cursor=C] -> {"logs": [{"filename", "path"}, ...], "cursor": next page or null}
#                                   (oldest first, 100 per page: follow the cursor to the newest)
#   GET /logfile/ID/FILENAME     -> the complete log; the newest one keeps growing
# Auth: "Authorization: Bearer $VORTEX_TOKEN" (.env.local). The offset in
# log_offsets skips what is imported already, so re-downloading a growing file is fine.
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

GATEWAY="${VORTEX_GATEWAY:-https://vortex-ladder-gateway.vortexassaultcube.workers.dev}"

# ladder server key (games.server_name, Ladder.servers in config/app.php) => gateway server id
declare -A VORTEX_SERVERS=(
    ["vortex-usa-west"]="vortex-usa-ctf-96a2cf41e6"              # Vortex CTF USA West, logs are local#5625
    ["vortex-usa-east"]="vortex-us-east-coast-ctf-7519db72ad"    # Vortex CTF USA East
    ["vortex-brazil"]="vortex-brazil-ctf-533df59e2a"             # Vortex CTF Brazil
    ["vortex-germany"]="vortex-germany-ctf-45593f565f"           # Vortex CTF Germany
    ["vortex-singapore"]="vortex-singapore-ctf-c824d24e74"       # Vortex CTF Singapore
    ["vortex-uk"]="vortex-united-kingdom-ctf-2a2ed4ffcf"         # Vortex CTF UK
)

# VORTEX_TOKEN in .env.local (skipped when unset). The token goes to curl via a
# config file on stdin, so it never shows up in the process list.
if [[ -z "${VORTEX_TOKEN:-}" ]]; then
    exit 0
fi
v_curl() { printf 'header = "Authorization: Bearer %s"\n' "$VORTEX_TOKEN" | curl -K - -s -S --connect-timeout 10 "$@"; }

# The gateway refuses a log above ~1 MB in one request (413 "Log too large for a
# single request; use HTTP Range") and sends only ~10 KB/s. So a log comes in
# Range pieces of 1 MB, and the local copy in tmp/ is kept: each run asks only
# for the bytes after it. Downloads stop after VORTEX_BUDGET seconds per run
# (the cron runs every 10 minutes) and go on in the next run.
CHUNK=$((1024 * 1024))
BUDGET="${VORTEX_BUDGET:-300}"
STARTED=$SECONDS

# v_download PATH OUT -> 0: OUT is the complete log and has new bytes,
# 3: complete, nothing new, 4: budget used up (OUT incomplete), 1: error ($v_err)
v_download() {
    local path="$1" out="$2" part="$2.part" hdr="$2.hdr" start code range total got=0
    v_err=""
    # a copy that is not a log (an old error text) starts over
    if [[ -s "$out" ]] && ! head -c 300 "$out" | grep -q 'AssaultCube'; then rm -f "$out"; fi
    start=0
    [[ -s "$out" ]] && start=$(stat -c %s "$out")
    while :; do
        if (( SECONDS - STARTED >= BUDGET )); then rm -f "$part" "$hdr"; return 4; fi
        # the gateway fails now and then (500 "error code: 1101"): up to 4 tries
        local try
        for try in 1 2 3 4; do
            if ! code=$(v_curl --max-time 300 -H "Range: bytes=$start-$((start + CHUNK - 1))" \
                    -D "$hdr" -o "$part" -w '%{http_code}' "$GATEWAY$path" 2>&1); then
                v_err="$(echo "$code" | tail -n 1)"; code=0
            fi
            [[ "$code" =~ ^(0|5[0-9][0-9])$ ]] || { v_err=""; break; }
            sleep $((try * 2))
        done
        if [[ "$code" == 0 ]]; then rm -f "$part" "$hdr"; return 1; fi
        range=$(grep -i '^content-range:' "$hdr" | tr -d '\r' | sed 's/^[^:]*: *//' || true)
        total="${range##*/}"
        case "$code" in
            206)  # bytes a-b/total
                if (( start == 0 )); then mv "$part" "$out"; else cat "$part" >> "$out"; fi
                got=1
                start=$(stat -c %s "$out")
                [[ "$total" =~ ^[0-9]+$ ]] && (( start < total )) || break
                ;;
            200)  # the whole log in one piece
                mv "$part" "$out"; got=1; break ;;
            416)  # nothing after our copy; a shorter log on the gateway means a new file
                if [[ "$total" =~ ^[0-9]+$ ]] && (( total < start )); then
                    rm -f "$out"; start=0; continue
                fi
                break ;;
            *)
                v_err="HTTP $code: $(head -c 200 "$part" 2>/dev/null)"; rm -f "$part" "$hdr"; return 1 ;;
        esac
    done
    rm -f "$part" "$hdr"
    (( got )) && return 0 || return 3
}

# the newest log, and the one before it when the server just started a new one
# (its last lines). Nothing older than VORTEX_SINCE (yyyymmdd): the ladder
# starts there for these servers.
SINCE="serverlog_${VORTEX_SINCE:-20261024}"
# how many of the newest logs per server (2 per run; more to catch up once:
# VORTEX_LAST=50 VORTEX_SINCE=20261104 ./fetch_vortex_logs.sh; games already
# imported are skipped)
LAST="${VORTEX_LAST:-2}"

for key in "${!VORTEX_SERVERS[@]}"; do
    id="${VORTEX_SERVERS[$key]}"
    echo "==============================="
    echo "Processing server: $key (Vortex gateway, $id)"
    echo "==============================="

    # every page of the listing (the gateway pages it, oldest first)
    all="" cursor="" page=0 failed=""
    while :; do
        url="$GATEWAY/files?server=$id"
        [[ -n "$cursor" ]] && url="$url&cursor=$(php -r 'echo rawurlencode($argv[1]);' "$cursor")"
        if ! listing=$(v_curl --max-time 30 "$url" 2>&1); then
            failed="$(echo "$listing" | tail -n 1)"
            break
        fi
        # "filename<TAB>path" per log, then the next cursor on a line of its own ("-" at the end)
        page_out=$(printf '%s' "$listing" | php -r '
            $d = json_decode(stream_get_contents(STDIN), true);
            foreach ($d["logs"] ?? [] as $l) echo $l["filename"], "\t", $l["path"], "\n";
            echo "#cursor ", ($d["cursor"] ?? null) ?: "-", "\n";')
        all+=$(printf '%s\n' "$page_out" | grep -v '^#cursor ' || true)$'\n'
        cursor=$(printf '%s\n' "$page_out" | sed -n 's/^#cursor //p')
        page=$((page + 1))
        [[ "$cursor" == "-" || -z "$cursor" || $page -ge 50 ]] && break
    done
    if [[ -n "$failed" && -z "$all" ]]; then
        echo "Vortex listing failed for $key: $failed" >> "$LOGFILE"
        continue
    fi
    [[ -n "$failed" ]] && echo "Vortex listing for $key stopped at page $((page + 1)): $failed" >> "$LOGFILE"
    # the newest LAST logs that are not older than SINCE
    files=$(printf '%s' "$all" | grep -v '^$' | sort -u | awk -F'\t' -v since="$SINCE" '$1 >= since' | tail -n "$LAST" || true)

    if [[ -z "$files" ]]; then
        echo "No log file found on the Vortex gateway for $key" >> "$LOGFILE"
        continue
    fi
    while IFS=$'\t' read -r file path; do
        [[ -z "$file" ]] && continue
        echo "✔ $key: $file"
        rc=0; v_download "$path" "$TMP_DIR/$file" || rc=$?
        case "$rc" in
            0)
                echo "➡ Parsing $key → $file" >> "$LOGFILE"
                "$BASE_DIR/bin/cake" ProcessLogs "$key" "$file" "$TMP_DIR/$file" >> "$LOGFILE" 2>&1 \
                    || echo "ProcessLogs $key failed!" >> "$LOGFILE" ;;
            3)  echo "  nothing new" ;;
            4)  echo "Vortex download for $key: $file goes on next run ($(stat -c %s "$TMP_DIR/$file" 2>/dev/null || echo 0) bytes so far)" >> "$LOGFILE" ;;
            *)  echo "Vortex download failed for $key: $file ($v_err)" >> "$LOGFILE" ;;
        esac
    done <<< "$files"
done
