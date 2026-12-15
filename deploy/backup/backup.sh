#!/bin/sh
# Respaldo diario con retención 7 diarios / 4 semanales / 6 mensuales.
set -e
mkdir -p /backups/daily /backups/weekly /backups/monthly
while true; do
  d=$(date +%Y%m%d); f="/backups/daily/obralia_$d.dump"
  if [ ! -f "$f" ]; then
    pg_dump -Fc -f "$f.tmp" && mv "$f.tmp" "$f"
    [ "$(date +%u)" = "7" ] && cp "$f" /backups/weekly/
    [ "$(date +%d)" = "01" ] && cp "$f" /backups/monthly/
    ls -1t /backups/daily/*.dump | tail -n +8 | xargs -r rm -f
    ls -1t /backups/weekly/*.dump 2>/dev/null | tail -n +5 | xargs -r rm -f
    ls -1t /backups/monthly/*.dump 2>/dev/null | tail -n +7 | xargs -r rm -f
  fi
  sleep 3600
done
