#!/usr/bin/env bash
set -euo pipefail
version="v$(cat VERSION)"
[[ "$version" =~ ^v[0-9]+\.[0-9]+\.[0-9]+$ && "$version" == "$GITHUB_REF_NAME" ]]
repo="$GITHUB_SERVER_URL/$GITHUB_REPOSITORY"
previous=$(git describe --tags --match 'v[0-9]*' --abbrev=0 "$GITHUB_SHA^" 2>/dev/null || true)
range="$GITHUB_SHA"
if [[ -f "docs/releases/$version.md" ]]; then
  cat "docs/releases/$version.md"
fi
printf '\n### Container image\n\n[Open the GHCR package](https://github.com/users/pokertour/packages/container/package/logivelle)\n\n'
printf '~~~sh\ndocker pull %s:%s\n~~~\n\n' "$IMAGE" "$version"
printf 'Use the Compose file from this release for your database engine. Keep your existing .env and volumes.\n\n'
if [[ -n "$previous" ]]; then
  range="$previous..$GITHUB_SHA"
  printf '### Commits since [%s](%s/compare/%s...%s)\n\n' "$previous" "$repo" "$previous" "$version"
else
  printf '### Commits in this first release\n\n'
fi
git log --format="- [%h]($repo/commit/%H) %s" "$range"
