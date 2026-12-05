#!/usr/bin/env bash
# Deploys origin/main to the staging server, from a developer's machine (Git Bash on Windows works).
#
#   bash docs/staging/deploy.sh                         # main, nothing edited in place
#   bash docs/staging/deploy.sh before.sql              # main, plus SQL for migrations edited in place
#   bash docs/staging/deploy.sh before.sql after.sql    # and SQL that runs after migrate (data moved into a new table)
#   bash docs/staging/deploy.sh - after.sql             # only after migrate
#
# Needs: the AWS CLI signed in (`aws login`), node (npm run build), git. Read docs/HANDOFF.md first.
# The server is never rebuilt or seeded; only main is deployed; the server keeps one release and one backup.
set -euo pipefail

REGION=eu-north-1
INSTANCE=i-0540e8cc8abc008cb
BUCKET=vistora-staging-deploy-362928919816
SQL_FILE="${1:-}"
AFTER_FILE="${2:-}"
[ "$SQL_FILE" = "-" ] && SQL_FILE=""
cd "$(git rev-parse --show-toplevel)"
WORK=$(mktemp -d)
# the AWS CLI is a Windows program under Git Bash: it reads C:/... paths, not /tmp/... (cygpath exists only there)
FILES=$(command -v cygpath >/dev/null && cygpath -m "$WORK" || echo "$WORK")
trap 'rm -rf "$WORK"' EXIT

on_server() { # runs a short command on the server and prints its output
  local id json
  json=$(printf '%s' "$1" | sed -e 's/\\/\\\\/g' -e 's/"/\\"/g') # one line, JSON-escaped
  printf '{"commands":["%s"]}' "$json" > "$WORK/p.json"
  id=$(aws ssm send-command --region $REGION --instance-ids $INSTANCE --document-name AWS-RunShellScript \
       --parameters "file://$FILES/p.json" --query Command.CommandId --output text) || return 1
  [ "$(wait_for "$id" 60)" = "Success" ] || return 1
  aws ssm get-command-invocation --region $REGION --command-id "$id" --instance-id $INSTANCE --query StandardOutputContent --output text
}
wait_for() { # waits for an SSM command; prints its status
  local status
  for _ in $(seq 1 "$2"); do
    status=$(aws ssm get-command-invocation --region $REGION --command-id "$1" --instance-id $INSTANCE --query Status --output text 2>/dev/null || true)
    case "$status" in Success|Failed|Cancelled|TimedOut) break ;; esac
    sleep 5
  done
  echo "$status"
}

aws sts get-caller-identity >/dev/null 2>&1 || { echo "Not signed in to AWS: run 'aws login' first."; exit 1; }
git fetch -q origin main
RELEASE=$(git rev-parse --short origin/main)

echo "== is a deploy already running?"
RUNNING=$(on_server "pgrep -f 'deploy-code|artisan migrate' || true") || { echo "Could not ask the server: nothing done."; exit 1; }
[ -n "$RUNNING" ] && { echo "Another deploy is running on the server: try later."; exit 1; }

LIVE=$(on_server 'basename "$(readlink -f /var/www/vistora/current)" | cut -d- -f1') || { echo "Could not ask the server: nothing done."; exit 1; }
LIVE=$(printf '%s' "$LIVE" | tr -d '[:space:]')
[ -n "$LIVE" ] || { echo "The server has no live release: nothing done."; exit 1; }
echo "== live: $LIVE, deploying main: $RELEASE"
[ "$LIVE" = "$RELEASE" ] && { echo "main is already live."; exit 0; }

echo "== migrations edited in place since $LIVE (they already ran on the server)"
EDITED=$(git diff --name-status "$LIVE" origin/main -- database/migrations | awk '$1 != "A"' || true)
if [ -n "$EDITED" ]; then
  echo "$EDITED"
  if [ -z "$SQL_FILE$AFTER_FILE" ]; then
    echo "REFUSING: write guarded SQL (IF NOT EXISTS / DO blocks) that applies these edits, and pass its path."
    exit 1
  fi
fi
for file in "$SQL_FILE" "$AFTER_FILE"; do
  [ -n "$file" ] && [ ! -f "$file" ] && { echo "No such file: $file"; exit 1; }
done

echo "== build main"
git worktree add -q --detach "$WORK/main" origin/main
(cd "$WORK/main" && npm ci --silent && npm run build --silent >/dev/null)
git -C "$WORK/main" archive --format=tar -o "$WORK/$RELEASE.tar" HEAD
tar --force-local -C "$WORK/main" -rf "$WORK/$RELEASE.tar" public/build
gzip "$WORK/$RELEASE.tar"
git worktree remove --force "$WORK/main"

echo "== upload"
aws s3 cp --only-show-errors "$WORK/$RELEASE.tar.gz" "s3://$BUCKET/releases/$RELEASE.tar.gz" --region $REGION
ARTIFACT=$(aws s3 presign "s3://$BUCKET/releases/$RELEASE.tar.gz" --expires-in 3600 --region $REGION)
awk -v release="$RELEASE" -v url="$ARTIFACT" -v sql="$SQL_FILE" -v after="$AFTER_FILE" '
  /__SERVER_SQL__/ { if (sql != "") { while ((getline line < sql) > 0) print line }; next }
  /__SERVER_SQL_AFTER__/ { if (after != "") { while ((getline line < after) > 0) print line }; next }
  { gsub(/__RELEASE__/, release) }
  # not gsub: the presigned URL has "&" in it, which gsub would read as "the match"
  (at = index($0, "__ARTIFACT_URL__")) { $0 = substr($0, 1, at - 1) url substr($0, at + 16) }
  { print }
' docs/staging/server-deploy.sh > "$WORK/deploy-code-$RELEASE.sh"
aws s3 cp --only-show-errors "$WORK/deploy-code-$RELEASE.sh" "s3://$BUCKET/releases/deploy-code-$RELEASE.sh" --region $REGION
SCRIPT=$(aws s3 presign "s3://$BUCKET/releases/deploy-code-$RELEASE.sh" --expires-in 3600 --region $REGION)

echo "== deploy (a few minutes)"
printf '{"commands":["curl -fsSL \\"%s\\" -o /root/deploy-code-%s.sh && bash /root/deploy-code-%s.sh"],"executionTimeout":["1800"]}' \
  "$SCRIPT" "$RELEASE" "$RELEASE" > "$WORK/deploy.json"
ID=$(aws ssm send-command --region $REGION --instance-ids $INSTANCE --document-name AWS-RunShellScript \
     --comment "deploy $RELEASE" --parameters "file://$FILES/deploy.json" --timeout-seconds 1800 --query Command.CommandId --output text)
STATUS=$(wait_for "$ID" 360)
aws ssm get-command-invocation --region $REGION --command-id "$ID" --instance-id $INSTANCE \
  --query '[StandardOutputContent,StandardErrorContent]' --output text | grep -v 'X-Amz-'
aws s3 rm --only-show-errors "s3://$BUCKET/releases/deploy-code-$RELEASE.sh" --region $REGION

if [ "$STATUS" != "Success" ]; then
  echo "DEPLOY FAILED ($STATUS): the site still runs $LIVE unless the output says 'switch release'. The backup is in /root/db-backups."
  exit 1
fi

echo "== S3: only the live release is kept"
for key in $(aws s3 ls "s3://$BUCKET/releases/" --region $REGION | awk '{print $4}'); do
  [ "$key" = "$RELEASE.tar.gz" ] || aws s3 rm --only-show-errors "s3://$BUCKET/releases/$key" --region $REGION
done
echo "DONE: staging runs main $RELEASE"
