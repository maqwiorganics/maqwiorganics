#!/usr/bin/env bash
set -euo pipefail

sources=$(cd -- "$(dirname -- "$0")" && pwd)
ops=$(dirname -- "$sources")
[[ $EUID == 0 && $# == 1 && ( $1 == --verify || $1 == --install ) ]] || {
  echo "Usage as root: $0 --verify|--install" >&2
  exit 2
}

replace() {
  local source=$1 destination=$2 mode=$3 group=$4 stage
  if [[ -f "$destination" && ! -L "$destination" ]] &&
     cmp -s "$source" "$destination" &&
     [[ $(stat -c '%U:%G %a' "$destination") == "root:$group ${mode#0}" ]]; then
    return
  fi
  stage=$(mktemp -- "${destination%/*}/.maqwi-guard.XXXXXX")
  install -o root -g "$group" -m "$mode" "$source" "$stage" &&
    mv -Tf -- "$stage" "$destination" || { rm -f -- "$stage"; return 1; }
}

verify_file() {
  local source=$1 destination=$2 expected=$3
  [[ ! -L "$destination" ]]
  cmp "$source" "$destination"
  [[ $(stat -c '%U:%G %a' "$destination") == "$expected" ]]
}

candidate() {
  curl --silent --show-error --insecure --max-time 15 \
    --connect-to maqwiorganics.com:443:127.0.0.1:8443 "$@"
}

if [[ $1 == --install ]]; then
  status=$(curl --silent --show-error --insecure --max-time 15 \
    --resolve maqwiorganics.com:443:127.0.0.1 -o /dev/null -w '%{http_code}' \
    'https://maqwiorganics.com/')
  [[ $status == 503 ]] || { echo 'Expected public origin maintenance before installing safeguards' >&2; exit 1; }
  for file in "$sources"/000-*.php "$ops"/010-cod-idempotency.php "$ops"/mail/020-resend-relay.php; do
    php -l "$file"
  done
  replace "$sources/maqwi-isolation" /usr/local/sbin/maqwi-isolation 0755 root
  replace "$sources/maqwi-isolation.service" /etc/systemd/system/maqwi-isolation.service 0600 root
  systemd-analyze verify /etc/systemd/system/maqwi-isolation.service
  systemctl daemon-reload
  systemctl enable maqwi-isolation.service
  systemctl restart maqwi-isolation.service
fi

for site in preview production; do
  user=maqwi_preview
  guard=000-private-preview.php
  if [[ $site == production ]]; then
    user=maqwi_prod
    guard=000-release-lock.php
  fi
  dir="/var/www/maqwi-$site/wp-content/mu-plugins"
  getent passwd "$user" >/dev/null
  getent group "$user" >/dev/null
  [[ ! -L "$dir" ]]
  if [[ $1 == --install ]]; then
    install -d -o root -g "$user" -m 0750 "$dir"
    replace "$sources/$guard" "$dir/$guard" 0640 "$user"
    replace "$ops/010-cod-idempotency.php" "$dir/010-cod-idempotency.php" 0640 "$user"
    if [[ $site == production && -S /run/maqwi-resend.sock ]]; then
      replace "$ops/mail/020-resend-relay.php" "$dir/020-resend-relay.php" 0640 "$user"
    fi
  fi
  [[ $(stat -c '%U:%G %a' "$dir") == "root:$user 750" ]]
  verify_file "$sources/$guard" "$dir/$guard" "root:$user 640"
  verify_file "$ops/010-cod-idempotency.php" "$dir/010-cod-idempotency.php" "root:$user 640"
  if [[ $site == production && -S /run/maqwi-resend.sock ]]; then
    verify_file "$ops/mail/020-resend-relay.php" "$dir/020-resend-relay.php" "root:$user 640"
  fi
  uid=$(id -u "$user")
  iptables -w -C OUTPUT -m owner --uid-owner "$uid" -j REJECT
  ip6tables -w -C OUTPUT -m owner --uid-owner "$uid" -j REJECT
done

verify_file "$sources/maqwi-isolation" /usr/local/sbin/maqwi-isolation 'root:root 755'
verify_file "$sources/maqwi-isolation.service" /etc/systemd/system/maqwi-isolation.service 'root:root 600'
systemctl is-enabled --quiet maqwi-isolation.service
systemctl is-active --quiet maqwi-isolation.service

if [[ $1 == --install ]]; then
  systemctl reload php8.3-fpm
fi
for query in '' '?doing_wp_cron=release-readiness' '?test=1&doing_wp_cron=release-readiness'; do
  status=$(candidate -o /dev/null -w '%{http_code}' "https://maqwiorganics.com/wp-cron.php$query")
  [[ $status == 403 ]]
  status=$(curl --silent --show-error --max-time 15 -o /dev/null -w '%{http_code}' \
    "http://127.0.0.1:8080/wp-cron.php$query")
  [[ $status == 403 ]]
done
candidate -X POST -H 'Content-Type: application/json' -d '{}' 'https://maqwiorganics.com/wp-json/wc/store/v1/checkout' |
  python3 -c 'import json,sys; assert json.load(sys.stdin)["code"] == "release_locked"'
echo 'Verified both MU-plugin identities, IPv4/IPv6 egress denial, HTTP cron denial, and the checkout release lock.'
