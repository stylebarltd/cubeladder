#!/bin/bash
set -euo pipefail

BASE_DIR="$(cd "$(dirname "$0")" && pwd)"

# server logins / credentials live in .env.local (not in git) - see .env.local.example
if [ -f "$BASE_DIR/.env.local" ]; then . "$BASE_DIR/.env.local"; else echo "missing $BASE_DIR/.env.local" >&2; exit 1; fi

PROCESSOR_LOG_DIR="$BASE_DIR/logs"
TMP_DIR="$BASE_DIR/tmp"
LOGFILE="$PROCESSOR_LOG_DIR/logfile_server_processor.log"

mkdir -p "$TMP_DIR"

# One import at a time: a run started by hand must not overlap the cron run
# (two parsers on the same log race on log_offsets and players). The fetch_*
# scripts take the same lock when run on their own; PROCESS_LOGS_LOCKED tells
# them it is held already.
if [[ -z "${PROCESS_LOGS_LOCKED:-}" ]]; then
    export PROCESS_LOGS_LOCKED=1
    exec flock -w 900 "$TMP_DIR/process_logs.lock" "$0" "$@"
fi

declare -A SERVERS
SERVERS["chobbz"]="${CHOBBZ_SSH}|${CHOBBZ_SSH_KEY}|/serverlogs"
SERVERS["acka"]="${ACKA_SSH}|${ACKA_SSH_KEY}|/home/AssaultCube_v1.3/logs"
# FROZEN CUBE (Kayque): one host per server, one key for both; skipped while not in .env.local
if [[ -n "${FROZEN_SSH_KEY:-}" ]]; then
    SERVERS["frozen-ny"]="${FROZEN_NY_SSH}|${FROZEN_SSH_KEY}|/logs/public"
    SERVERS["frozen-sp"]="${FROZEN_SP_SSH}|${FROZEN_SSH_KEY}|/logs/public"
fi


declare -A LOG_PATTERNS=(
    ["acka-europa"]="Europa"
    ["acka-custom"]="Custom"
    ["acka-nostalgic"]="Nostalgic"
    ["acka-assault"]="Assault"
# Chobbz instances
    ["chobbz-banana"]="local#1111"
    ["chobbz-potato"]="local#2222"
# FROZEN CUBE
    ["frozen-ny"]="local#28763"
    ["frozen-sp"]="local#28763"
)

for server_key in "${!SERVERS[@]}"; do

    unset NEWEST_FILES
    declare -A NEWEST_FILES=()

    IFS="|" read -r SSH_TARGET SSH_KEY REMOTE_LOG_DIR <<< "${SERVERS[$server_key]}"

    echo "==============================="
    echo "Processing server: $server_key"
    echo "==============================="

SFTP_LIST=$(
sftp -i "$SSH_KEY" \
    -oBatchMode=yes \
    -oStrictHostKeyChecking=no \
    -oUserKnownHostsFile=/dev/null \
    "$SSH_TARGET" <<EOF 2>/dev/null | awk '{print $NF}'
ls $REMOTE_LOG_DIR/serverlog_*.txt
bye
EOF
)

    for pattern_key in "${!LOG_PATTERNS[@]}"; do

        if [[ "$pattern_key" == "$server_key"* ]]; then

            suffix="${LOG_PATTERNS[$pattern_key]}"

            matches=$(echo "$SFTP_LIST" | grep "_${suffix}\.txt$" || true)
            #newest=$(echo "$matches" | sort -r | head -n 1)
            newest=$(echo "$matches" | sort -r | head -n 1 | xargs basename)

            if [[ -n "$newest" ]]; then
                echo "✔ Newest for $pattern_key: $newest"
                NEWEST_FILES["$pattern_key"]="$newest"
            fi
        fi
    done

    if [[ ${#NEWEST_FILES[@]} -eq 0 ]]; then
        echo "No matching log files found."
        continue
    fi

    DOWNLOAD_BATCH="$(mktemp)"

    {
        echo "cd $REMOTE_LOG_DIR"
        echo "lcd $TMP_DIR"

        for key in "${!NEWEST_FILES[@]}"; do
            #echo "get ${NEWEST_FILES[$key]}"
            #echo "get \"${NEWEST_FILES[$key]}\""
            escaped_file="${NEWEST_FILES[$key]//#/\\#}"
            echo "get $escaped_file"
        done

        echo "bye"
    } > "$DOWNLOAD_BATCH"

    sftp \
        -i "$SSH_KEY" \
        -oBatchMode=yes \
        -oStrictHostKeyChecking=no \
        -b "$DOWNLOAD_BATCH" \
        "$SSH_TARGET"
    rm -f "$DOWNLOAD_BATCH"

    for key in "${!NEWEST_FILES[@]}"; do

        file="${NEWEST_FILES[$key]}"
        local_file="$TMP_DIR/$file"

        echo "➡ Parsing $key → $file" >> "$LOGFILE"

        "$BASE_DIR/bin/cake" ProcessLogs \
            "$key" \
            "$file" \
            "$local_file" \
            >> "$LOGFILE" 2>&1

        echo "ProcessLogs exit code: $?"
    done

done

# FTP servers (Barry's B server): fetch_ftp_logs.sh
"$BASE_DIR/fetch_ftp_logs.sh" || echo "fetch_ftp_logs.sh failed!" >> "$LOGFILE"

# Servers that push their logs to /upload (FTB Brasil): fetch_upload_logs.sh
"$BASE_DIR/fetch_upload_logs.sh" || echo "fetch_upload_logs.sh failed!" >> "$LOGFILE"

# Vortex servers (logs via their Cloudflare gateway): fetch_vortex_logs.sh
"$BASE_DIR/fetch_vortex_logs.sh" || echo "fetch_vortex_logs.sh failed!" >> "$LOGFILE"

# Inter Games: the clan match servers' logs (Ladder.competitive.logs), into the comp_* tables only
"$BASE_DIR/bin/cake" competitive_logs >> "$LOGFILE" 2>&1 || echo "competitive_logs failed!" >> "$LOGFILE"

echo "➡ Blacklist"
if ! "$BASE_DIR/bin/cake" blacklist >> "$LOGFILE" 2>&1; then
    echo "Blacklist failed!" >> "$LOGFILE"
fi

echo "➡ CleanUp"
if ! "$BASE_DIR/bin/cake" CleanUp >> "$LOGFILE" 2>&1; then
    echo "CleanUp failed!" >> "$LOGFILE"
fi

echo "➡ update_countries"
# the flag follows a move: country of most games in the last 30 days (before GeoPlayers)
if ! "$BASE_DIR/bin/cake" update_countries >> "$LOGFILE" 2>&1; then
    echo "update_countries failed!" >> "$LOGFILE"
fi

echo "➡ GeoPlayers"
if ! "$BASE_DIR/bin/cake" GeoPlayers >> "$LOGFILE" 2>&1; then
    echo "GeoPlayers failed!" >> "$LOGFILE"
fi

echo "➡ PlacementBonus"
# 1st / 2nd / 3rd of free-for-all games: 20 / 15 / 10 extra points
if ! "$BASE_DIR/bin/cake" PlacementBonus >> "$LOGFILE" 2>&1; then
    echo "PlacementBonus failed!" >> "$LOGFILE"
fi

echo "➡ link_live_stats"
# damage / accuracy the live loop saw (live_player_runs) onto the finished games
if ! "$BASE_DIR/bin/cake" link_live_stats >> "$LOGFILE" 2>&1; then
    echo "link_live_stats failed!" >> "$LOGFILE"
fi

echo "➡ CalculateRatings"
# CTF ratings and player types (a few seconds)
if ! "$BASE_DIR/bin/cake" CalculateRatings >> "$LOGFILE" 2>&1; then
    echo "CalculateRatings failed!" >> "$LOGFILE"
fi

echo "➡ CalculateMilestones"
# player milestones; new Gold+ ones are announced in the Discord results channel
if ! "$BASE_DIR/bin/cake" CalculateMilestones >> "$LOGFILE" 2>&1; then
    echo "CalculateMilestones failed!" >> "$LOGFILE"
fi

echo "➡ DiscordHof"
# Hall of Fame changes (top 10 per category) -> Discord achievements channel
if ! "$BASE_DIR/bin/cake" discord_hof >> "$LOGFILE" 2>&1; then
    echo "DiscordHof failed!" >> "$LOGFILE"
fi

echo "➡ DiscordResults"
# results of the games finished by this import -> Discord results channel
if ! "$BASE_DIR/bin/cake" discord_results >> "$LOGFILE" 2>&1; then
    echo "DiscordResults failed!" >> "$LOGFILE"
fi

echo "➡ DiscordWelcome"
# start-here message: the QR hunters line, edited only when it changed
if ! "$BASE_DIR/bin/cake" discord_welcome --if-changed >> "$LOGFILE" 2>&1; then
    echo "DiscordWelcome failed!" >> "$LOGFILE"
fi
