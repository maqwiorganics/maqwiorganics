#!/bin/bash
set -euo pipefail
umask 077
store=/var/backups/maqwi-launch/automatic
site=/var/www/maqwi-production
install -d -o root -g root -m 0700 "$store"
exec 9>"$store/.lock"
flock -n 9 || exit 0
db=$(runuser -u maqwi_prod -- wp --path="$site" config get DB_NAME)
[[ "$db" =~ ^maqwi_(prod|cutover_[a-z0-9_]+)$ ]]
read -r source_kib _ < <(du -sk "$site")
disk_kib=$(df -Pk "$store" | awk 'NR==2 {print $4}')
(( disk_kib > source_kib * 2 + 2097152 )) || { echo 'Insufficient capacity for a restricted Maqwi backup' >&2; exit 1; }
stage=$(mktemp -d "$store/.partial.XXXXXXXX")
trap 'rm -rf --one-file-system -- "$stage"' EXIT
mariadb-dump --lock-tables --quick --hex-blob "$db" | gzip -1 > "$stage/database.sql.gz"
tar -C /var/www -czf "$stage/site.tar.gz" maqwi-production
host_config=(etc/nginx etc/php/8.3/fpm/pool.d etc/systemd/system/maqwi-isolation.service)
for path in \
    etc/systemd/system/maqwi-backup.service \
    etc/systemd/system/maqwi-backup.timer \
    etc/systemd/system/maqwi-wordpress-cron.service \
    etc/systemd/system/maqwi-wordpress-cron.timer \
    etc/systemd/system/maqwi-resend.socket \
    etc/systemd/system/maqwi-resend@.service \
    usr/local/libexec/maqwi-resend-relay \
    etc/maqwi/resend-api-key \
    etc/maqwi/resend-sender; do
  if [[ -f "/$path" && ! -L "/$path" ]]; then
    host_config+=( "$path" )
  fi
done
tar -C / -czf "$stage/host-config.tar.gz" "${host_config[@]}"
gzip -t "$stage/database.sql.gz"
tar -tzf "$stage/site.tar.gz" >/dev/null
tar -tzf "$stage/host-config.tar.gz" >/dev/null
(
  cd "$stage"
  sha256sum ./*.gz > SHA256SUMS
  sha256sum -c SHA256SUMS
)
stamp=$(date -u +%Y%m%dT%H%M%SZ)
mv -T -- "$stage" "$store/automatic-$stamp"
trap - EXIT
mapfile -d '' rounds < <(find "$store" -mindepth 1 -maxdepth 1 -type d -name 'automatic-????????T??????Z' -print0 | sort -zr)
for old in "${rounds[@]:7}"; do
    [[ "${old##*/}" =~ ^automatic-[0-9]{8}T[0-9]{6}Z$ ]]
    [[ -f "$old/SHA256SUMS" && ! -L "$old/SHA256SUMS" ]]
    rm -rf --one-file-system -- "$old"
done
printf 'Verified Maqwi automatic backup %s\n' "$stamp"
