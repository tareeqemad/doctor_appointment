#!/usr/bin/env bash
# Runs ON the staging server (docs/staging/deploy.sh fills it in and sends it): main's code + `migrate --force`.
# Never rebuilds or seeds the database: it holds the pilot clinic's real setup.
# Leaves the server clean: the live release only, one database backup (taken just before), no script.
set -euo pipefail
export HOME=/root
export COMPOSER_HOME=/root/.config/composer

RELEASE="__RELEASE__"
ARTIFACT_URL="__ARTIFACT_URL__"

BASE=/var/www/vistora
DIR="$BASE/releases/$RELEASE-$(date +%Y%m%d%H%M%S)"
SHARED="$BASE/shared"
ENV="$SHARED/.env"

echo "== download $RELEASE"
mkdir -p "$DIR"
curl -fsSL "$ARTIFACT_URL" -o /tmp/release.tar.gz
tar -xzf /tmp/release.tar.gz -C "$DIR"
rm -f /tmp/release.tar.gz

echo "== new .env keys (only ones with a value)"
while IFS= read -r line; do
  [[ "$line" =~ ^([A-Z0-9_]+)=(.+)$ ]] || continue
  key="${BASH_REMATCH[1]}"
  [[ "$key" == DB_MIGRATOR_* ]] && continue   # here the app's login owns the schema: a migrator without its password breaks migrate
  grep -q "^${key}=" "$ENV" || { echo "$line" >> "$ENV"; echo "  added $key"; }
done < "$DIR/.env.example"
grep -E '^(MAIL_MAILER|SMS_DRIVER)=' "$ENV"
# texts must not reach real phones from this server yet (no SMS provider/BAA); mail may use SMTP for invites/resets
grep -qE '^SMS_DRIVER=log$' "$ENV" || { echo "REFUSING: SMS must stay on log"; exit 1; }

echo "== link shared state"
rm -rf "$DIR/storage"
ln -s "$SHARED/storage" "$DIR/storage"
ln -s "$ENV" "$DIR/.env"

echo "== composer"
cd "$DIR"
composer install --no-interaction --prefer-dist --optimize-autoloader --no-progress -q
chown -R www-data:www-data "$DIR/bootstrap/cache" "$SHARED/storage"

echo "== database backup before migrating (only this one kept, root-only)"
mkdir -p /root/db-backups && chmod 700 /root/db-backups
DUMP=/root/db-backups/clinic_desk-$(date +%Y%m%d%H%M%S)-before-$RELEASE.sql.gz
(cd /tmp && sudo -u postgres pg_dump --no-owner clinic_desk) | gzip > "$DUMP"
chmod 600 "$DUMP"
echo "  $DUMP ($(du -h "$DUMP" | cut -f1))"
find /root/db-backups -maxdepth 1 -name "*.sql.gz" ! -path "$DUMP" -delete

echo "== server SQL for migrations edited in place (they already ran here)"
OWNER=$(cd /tmp && sudo -u postgres psql -d clinic_desk -tAc "select tableowner from pg_tables where schemaname = 'public' and tablename = 'appointments'")
(cd /tmp && sudo -u postgres psql -d clinic_desk -v ON_ERROR_STOP=1 -v owner="$OWNER" -qAt <<'SQL'
BEGIN;
SET LOCAL ROLE :"owner";   -- what this creates is owned like the tables
SELECT 'nothing to apply' WHERE false;
__SERVER_SQL__
COMMIT;
SQL
)

echo "== migrate (additive only)"
sudo -u www-data php artisan migrate --force --no-interaction 2>&1 | tail -5 | iconv -f utf-8 -t ascii//TRANSLIT -c

echo "== server SQL after migrate (moving data into a table migrate just created)"
(cd /tmp && sudo -u postgres psql -d clinic_desk -v ON_ERROR_STOP=1 -v owner="$OWNER" -qAt <<'SQL'
BEGIN;
SET LOCAL ROLE :"owner";
SELECT 'nothing to apply' WHERE false;
__SERVER_SQL_AFTER__
COMMIT;
SQL
)

echo "== every clinic gets new default list values (firstOrCreate: a clinic's own edits are kept)"
sudo -u www-data HOME=/tmp php artisan tinker --execute 'App\Models\Organization::all()->each(fn ($clinic) => (new App\Actions\Settings\InstallDefaultConstants)->handle($clinic)); echo "  done", PHP_EOL;' 2>&1 | tail -1

echo "== cache + storage link"
php artisan storage:link --force >/dev/null
sudo -u www-data php artisan optimize >/dev/null

echo "== switch release"
ln -sfn "$DIR" "$BASE/current.tmp"
mv -T "$BASE/current.tmp" "$BASE/current"
systemctl reload php8.4-fpm
systemctl restart vistora-queue

echo "== only the release now live is kept"
find "$BASE/releases" -mindepth 1 -maxdepth 1 -type d ! -path "$DIR" -exec rm -rf {} +
rm -f "$0"

echo "== data untouched"
echo "  users: $(cd /tmp && sudo -u postgres psql -d clinic_desk -tAc "select count(*) from users")"
echo "  clinics: $(cd /tmp && sudo -u postgres psql -d clinic_desk -tAc "select count(*) from organizations")"

echo "== smoke test"
curl -s -o /dev/null -w "https /up -> %{http_code}\n" https://app.vistorahealth.com/up
systemctl is-active vistora-queue
echo "DEPLOY OK: $DIR"

