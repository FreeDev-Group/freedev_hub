#!/usr/bin/env bash
# FreeDev Hub — HTTP health check: /up plus the Livewire assets a browser actually loads.
#
#   bash deploy/healthcheck.sh https://hub.freedev.dev            # through DNS/Cloudflare (CI)
#   HEALTH_RESOLVE=127.0.0.1 bash deploy/healthcheck.sh https://hub.freedev.dev   # local Nginx (deploy.sh)
#
# /up alone stays green when Livewire is broken: after an APP_KEY change with a stale route cache the
# page advertises /livewire-<hash>/… paths that 404, and every Livewire action silently does nothing.
# Checks: /up = 200; /login = 200 and references the Livewire script; that script = 200 JavaScript;
# its update endpoint is routed (an anonymous POST is rejected by CSRF with 419, never 404/405/5xx).
# Read-only, no credentials, no secrets printed. Exit 0 when healthy.
set -Eeuo pipefail

BASE_URL="${1:?usage: healthcheck.sh <base-url>}"
BASE_URL="${BASE_URL%/}"
HOST="$(sed -E 's#^https?://([^/:]+).*#\1#' <<<"$BASE_URL")"
PORT="$([[ "$BASE_URL" == https://* ]] && echo 443 || echo 80)"
CURL=(curl -sS --max-time 15 --proto =https,http)
[[ -n "${HEALTH_RESOLVE:-}" ]] && CURL+=(--resolve "$HOST:$PORT:$HEALTH_RESOLVE")

problems=0
ok() { printf '  [ok]   %s\n' "$*"; }
ko() { printf '  [FAIL] %s\n' "$*"; problems=$((problems + 1)); }
absolute() { [[ "$1" == http* ]] && echo "$1" || echo "$BASE_URL/${1#/}"; }

status="$("${CURL[@]}" -o /dev/null -w '%{http_code}' "$BASE_URL/up" || true)"
[[ "$status" == 200 ]] && ok "/up 200" || ko "/up returned ${status:-no answer}"

page="$("${CURL[@]}" -w '\n%{http_code}' "$BASE_URL/login" || true)"
status="${page##*$'\n'}"
[[ "$status" == 200 ]] && ok "/login 200" || ko "/login returned ${status:-no answer}"

script_tag="$(grep -oE '<script src="[^"]*livewire[^"]*"[^>]*>' <<<"$page" | head -1 || true)"
script_url="$(sed -nE 's/.*src="([^"]+)".*/\1/p' <<<"$script_tag" | sed 's/&amp;/\&/g')"
update_url="$(sed -nE 's/.*data-update-uri="([^"]+)".*/\1/p' <<<"$script_tag")"

if [[ -z "$script_url" || -z "$update_url" ]]; then
    ko "/login does not reference the Livewire script and update endpoint"
else
    read -r status type < <("${CURL[@]}" -o /dev/null -w '%{http_code} %{content_type}\n' "$(absolute "$script_url")" || echo "000 -")
    if [[ "$status" == 200 && "$type" == *javascript* ]]; then
        ok "Livewire script ${script_url%%\?*} 200 ($type)"
    else
        ko "Livewire script ${script_url%%\?*} returned $status ($type): stale route cache? run 'php artisan config:cache && php artisan route:cache' or redeploy"
    fi

    status="$("${CURL[@]}" -o /dev/null -w '%{http_code}' -X POST -H 'X-Livewire: 1' -H 'Content-Type: application/json' \
        --data '{"components":[]}' "$(absolute "$update_url")" || true)"
    case "$status" in
        419|200) ok "Livewire update endpoint ${update_url#"$BASE_URL"} routed ($status)" ;;
        *) ko "Livewire update endpoint ${update_url#"$BASE_URL"} returned ${status:-no answer} (expected 419 without a session)" ;;
    esac
fi

((problems == 0)) || { echo "health check: $problems problem(s)"; exit 1; }
echo "health check passed"
