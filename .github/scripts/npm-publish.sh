#!/usr/bin/env bash
# Publishes the package in the current directory to npm, for the Release and Publish to npm
# workflows. Usage: npm-publish.sh VERSION
#
# Two ways to authenticate:
# - Trusted publishing (recommended): the version is staged, then a maintainer approves it.
#   On npmjs.com, @caelrik/ui > Settings > Trusted publishing, add GitHub Actions twice,
#   with the owner kivudesign and the repository caelrik: once with the workflow file
#   release.yml, once with npm-publish.yml (a package takes up to 10 trusted publishers),
#   then set the repository variable NPM_TRUSTED_PUBLISHING to true. Owner, repository and file name
#   are case-sensitive, and package.json's repository.url must name the same repository.
#   npm trades the job's OIDC token for a short-lived one: no secret, and the provenance
#   comes with it. The job runs `npm stage publish`, which every trusted publisher allows
#   (the ones created since September 2026 allow only that, unless `npm publish` is ticked):
#   the version waits on npm, unseen, until a maintainer approves it with 2FA, either on
#   npmjs.com (@caelrik/ui > Staged Packages > Approve) or from a terminal:
#     npm stage list @caelrik/ui
#     npm stage approve <stage-id>
#   Approving, listing and rejecting need a person: OIDC cannot do them.
# - NPM_TOKEN: an npm granular access token, read and write on the @caelrik scope (not
#   "only select packages": a package that is not on npm yet cannot be selected), with
#   "Bypass two-factor authentication" ticked. Without that box, npm answers EOTP. The
#   version is published at once with `npm publish`. A package whose publishing access
#   disallows tokens refuses it.
set -euo pipefail

VERSION="$1"
name=$(node -p "require('./package.json').name")

# Staged publishing needs npm 11.15.0 or later (trusted publishing alone, 11.5.1).
npm install -g npm@11 --no-audit --no-fund > /dev/null
npm_version=$(npm --version)
echo "npm $npm_version"
if [[ "$(printf '%s\n%s\n' 11.15.0 "$npm_version" | sort -V | head -1)" != 11.15.0 ]]; then
  echo "::error::npm $npm_version cannot stage a version: staged publishing needs npm 11.15.0 or later."
  exit 1
fi

if [[ "${NPM_TRUSTED_PUBLISHING:-}" == true ]]; then
  # npm trades the job's OIDC token for a publishing one. When the trade fails, npm says so
  # only in its verbose log, and falls back to the .npmrc token of actions/setup-node,
  # "${NODE_AUTH_TOKEN}": left literal when the variable is unset, it is sent as is and the
  # registry answers E401. Empty, npm has no token to fall back to; the verbose log keeps
  # the reason of a failed trade, shown below.
  export NODE_AUTH_TOKEN=''
  if [[ -z "${ACTIONS_ID_TOKEN_REQUEST_URL:-}" ]]; then
    echo "::error::This job cannot ask GitHub for an OIDC token: the workflow needs the permission id-token: write."
    exit 1
  fi
  command=(stage publish --loglevel verbose)
elif [[ -n "${NODE_AUTH_TOKEN:-}" ]]; then
  command=(publish --provenance)
else
  echo "::error::Set the repository variable NPM_TRUSTED_PUBLISHING to true (trusted publishing), or add an NPM_TOKEN secret."
  exit 1
fi

# Pre-releases go to the "next" tag, so they never become "latest"; so does a version older
# than the one npm has as "latest" (0.7.0 published after 0.7.1), under "previous".
latest=$(npm view "$name" dist-tags.latest 2> /dev/null || true)
tag=latest
if [[ "$VERSION" == *-* ]]; then
  tag=next
elif [[ -n "$latest" && "$(printf '%s\n%s\n' "$latest" "$VERSION" | sort -V | tail -1)" != "$VERSION" ]]; then
  tag=previous
fi

set +e
npm "${command[@]}" --access public --tag "$tag" 2>&1 | tee npm-publish.log
status=${PIPESTATUS[0]}
set -e

if [[ $status -ne 0 ]]; then
  if grep -q 'EOTP' npm-publish.log; then
    echo "::error::npm asked for a one-time password: NPM_TOKEN does not bypass 2FA. Create a granular access token with \"Bypass two-factor authentication\" ticked, or switch to trusted publishing (see .github/scripts/npm-publish.sh)."
  elif [[ "${NPM_TRUSTED_PUBLISHING:-}" == true ]]; then
    echo "What npm said about the OIDC exchange:"
    grep -i 'oidc' npm-publish.log || echo "(nothing: the exchange did not run)"
    workflow="${GITHUB_WORKFLOW_REF:-}"
    workflow="${workflow%@*}"
    echo "::error::npm did not accept this run as a trusted publisher of $name. On npmjs.com, $name > Settings > Trusted publishing must have GitHub Actions with exactly: owner ${GITHUB_REPOSITORY_OWNER:-?}, repository ${GITHUB_REPOSITORY#*/}, workflow file ${workflow##*/} (case-sensitive), and package.json's repository.url must be https://github.com/${GITHUB_REPOSITORY:-?}. A trusted publisher cannot be changed: delete it and add it again. The lines above give npm's reason."
  elif grep -q 'E403' npm-publish.log; then
    echo "::error::npm refused the token: the package's publishing access may disallow tokens. Use trusted publishing (see .github/scripts/npm-publish.sh)."
  fi
  exit "$status"
fi

if [[ "${command[0]}" == stage ]]; then
  message="$name@$VERSION is staged on npm (tag \"$tag\"): it is not installable until a maintainer approves it with 2FA, on https://www.npmjs.com/package/$name (Staged Packages > Approve) or with \`npm stage list $name\` then \`npm stage approve <stage-id>\`."
  echo "::notice::$message"
  if [[ -n "${GITHUB_STEP_SUMMARY:-}" ]]; then
    {
      echo "### npm: $name@$VERSION is waiting for approval"
      echo
      echo "It is staged under the tag \`$tag\`, not published yet. Approve it with 2FA:"
      echo
      echo "- on npmjs.com: https://www.npmjs.com/package/$name > **Staged Packages** > **Approve**;"
      echo "- or from a terminal: \`npm stage list $name\`, then \`npm stage approve <stage-id>\`."
      echo
      echo "Then check https://registry.npmjs.org/$name: \`dist-tags.$tag\` is $VERSION."
    } >> "$GITHUB_STEP_SUMMARY"
  fi
fi
