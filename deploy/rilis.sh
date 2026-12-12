#!/bin/bash
# Rilis LMS dari GitHub (cabang "rilis") ke Hostinger. Jalankan di terminal hPanel:
#   bash ~/domains/lms-ma.yasmu.org/repo/deploy/rilis.sh --staging   (uji di staging)
#   bash ~/domains/lms-ma.yasmu.org/repo/deploy/rilis.sh             (situs live)
set -euo pipefail
R=~/domains/lms-ma.yasmu.org
REPO=$R/repo
if [ "${1:-}" = "--staging" ]; then
  A=$R/staging/app; W=~/domains/yasmu.org/public_html/staging-lms-ma; NAMA=staging
else
  A=$R/app; W=~/domains/yasmu.org/public_html/lms-ma; NAMA=live
fi
export GIT_SSH_COMMAND="ssh -i ~/.ssh/lms_deploy -o IdentitiesOnly=yes -o StrictHostKeyChecking=accept-new"
git -C "$REPO" fetch -q origin rilis && git -C "$REPO" checkout -q -B rilis origin/rilis
echo "Versi: $(git -C "$REPO" log -1 --format='%h %s')"

B=$R/backups/$NAMA-$(date +%Y%m%d-%H%M%S); mkdir -p "$B"
cd "$A"
php artisan down || true
trap 'cd "$A" && php artisan up; echo "GAGAL: situs dinyalakan lagi. Backup ada di $B"' ERR
cp database/database.sqlite* "$B"/
tar czf "$B/kode.tgz" app routes resources frontend database/migrations public
tar czf "$B/web.tgz" -C "$W" student build-guru $( [ -d "$W/arab" ] && echo arab )
echo "BACKUP-OK $B"

cp -r "$REPO"/app "$REPO"/routes "$REPO"/resources "$REPO"/frontend "$A"/
cp -r "$REPO"/database/migrations/. "$A"/database/migrations/
cp -r "$REPO"/public/. "$A"/public/
cp -r "$REPO"/public/build-guru "$REPO"/public/arab "$W"/ && cp "$REPO"/public/student/portal.css "$W"/student/portal.css
php artisan migrate --force
php artisan optimize:clear && php artisan optimize
php artisan up
trap - ERR
echo "RILIS-SELESAI ($NAMA)"
