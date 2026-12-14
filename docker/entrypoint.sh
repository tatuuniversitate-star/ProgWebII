#!/bin/sh
# Rulează migrările (cu reîncercări, până pornește baza de date) și pornește Apache.
set -e
cd /var/www/html
tries=0
until php bin/migrate.php; do
    tries=$((tries + 1))
    if [ "$tries" -ge 30 ]; then
        echo "Baza de date nu a devenit disponibilă; migrările nu au putut fi rulate." >&2
        exit 1
    fi
    echo "Aștept baza de date… ($tries/30)"
    sleep 2
done
exec apache2-foreground
