#!/bin/sh
# Tests install.sh on scratch projects. Run: sh test-install.sh
# Needs git and python 3. Prints one line per check and exits 1 if any failed.

here="$(cd "$(dirname "$0")" && pwd)"
work="$(mktemp -d)"
trap '[ -n "$work" ] && rm -rf "$work"' EXIT
failed=0

ok() { printf 'ok    %s\n' "$1"; }
bad() { printf 'FAIL  %s\n' "$1"; failed=$((failed + 1)); }
expect() { # description, command...
    desc="$1"; shift
    if "$@" > /dev/null 2>&1; then ok "$desc"; else bad "$desc"; fi
}
refuse() { # description, command...
    desc="$1"; shift
    if "$@" > /dev/null 2>&1; then bad "$desc"; else ok "$desc"; fi
}
commit() { git -C "$1" add -A && git -C "$1" -c user.name=t -c user.email=t@t commit -q -m "$2"; }
tree() { (cd "$1" && find . -type f -not -path './.git/*' | sort | xargs -n1 cksum); }
install() { sh "$here/install.sh" "$@"; }

py=python
python3 --version > /dev/null 2>&1 && py=python3

# ---- 1. a new Laravel-like project --------------------------------------------------------------
p1="$work/new"
mkdir -p "$p1" && git -C "$p1" init -q
echo '{}' > "$p1/composer.json" && : > "$p1/artisan"

before="$(tree "$p1")"
install --target "$p1" --ci github > "$work/dry.txt"
[ "$before" = "$(tree "$p1")" ] && ok "dry run writes nothing" || bad "dry run writes nothing"
grep -q 'DRY RUN' "$work/dry.txt" && ok "dry run says so" || bad "dry run says so"

install --target "$p1" --ci github --apply > "$work/apply1.txt"
for f in docs/delivery-guardrails.md scripts/spine-checks.sh scripts/spine-coverage-check.py scripts/hooks/pre-commit scripts/install-hooks.sh scripts/ci/github-actions.yml docs/requirements-gaps.md .github/pull_request_template.md .spine-checks .spine-guardrails; do
    expect "installed $f" test -f "$p1/$f"
done
grep -q 'artisan test' "$p1/.spine-checks" && ok "laravel preset chosen" || bad "laravel preset chosen"
grep -q '^# fast: .*spine-coverage-check' "$p1/.spine-checks" && ok "coverage line is commented while no features exist" || bad "coverage line is commented while no features exist"
grep -qx 'version=1.1.0' "$p1/.spine-guardrails" && ok "record carries the version" || bad "record carries the version"
expect "fast checks pass on the fresh install" sh -c "cd '$p1' && git add -A && sh scripts/spine-checks.sh fast"

after="$(tree "$p1")"
install --target "$p1" --ci github --apply > "$work/apply2.txt"
[ "$after" = "$(tree "$p1")" ] && ok "second run changes nothing" || bad "second run changes nothing"
grep -q 'SKIP' "$work/apply2.txt" && bad "second run skips nothing" || ok "second run skips nothing"

# ---- 2. updating: untouched files follow the plugin, edited files are left alone -----------------
copy="$work/plugin"
cp -R "$here" "$copy"
printf '\n# newer\n' >> "$copy/files/scripts/spine-checks.sh"
printf '\n# newer\n' >> "$copy/files/scripts/install-hooks.sh"
printf '\n# mine\n' >> "$p1/scripts/install-hooks.sh"
sh "$copy/install.sh" --target "$p1" --ci github --apply > "$work/update.txt"
grep -q '# newer' "$p1/scripts/spine-checks.sh" && ok "untouched file is updated" || bad "untouched file is updated"
grep -q '# mine' "$p1/scripts/install-hooks.sh" && ok "edited file is kept" || bad "edited file is kept"
grep -q 'SKIP.*install-hooks.sh' "$work/update.txt" && ok "edited file is reported" || bad "edited file is reported"
grep -q '# newer' "$p1/scripts/install-hooks.sh" && bad "edited file not overwritten" || ok "edited file not overwritten"

# ---- 3. a project that is already under way, with feature files and gaps ---------------------------
p3="$work/old"
mkdir -p "$p3/features" "$p3/tests" && git -C "$p3" init -q
echo '{}' > "$p3/package.json"
printf 'Feature: Quotes\n\n  @SC-1 @status:agreed @rev:aaaaaaaaaaaa\n  Scenario: Covered\n    Given a dealer\n\n  @SC-2 @status:agreed @rev:bbbbbbbbbbbb\n  Scenario: Never tested\n    Given a vehicle\n' > "$p3/features/quotes.feature"
echo '// SC-1' > "$p3/tests/quotes.test.js"
commit "$p3" "existing work"

install --target "$p3" > "$work/old-dry.txt"
grep -q 'already has 1 commit' "$work/old-dry.txt" && ok "recognises a project under way" || bad "recognises a project under way"
install --target "$p3" --apply > "$work/old-apply.txt"
grep -q 'features/quotes.feature\|--features features' "$p3/.spine-checks" && ok "coverage check is switched on" || bad "coverage check is switched on"
expect "known gap is frozen in the baseline" grep -q 'SC-2' "$p3/.spine-coverage-baseline"
expect "the old gap does not block the first commit" sh -c "cd '$p3' && git add -A && sh scripts/spine-checks.sh fast"

printf '\n  @SC-3 @status:agreed @rev:cccccccccccc\n  Scenario: New and untested\n    Given a buyer\n' >> "$p3/features/quotes.feature"
refuse "a new untested scenario blocks" sh -c "cd '$p3' && git add -A && sh scripts/spine-checks.sh fast"

echo '// SC-2 SC-3' > "$p3/tests/more.test.js"
expect "covering them passes again" sh -c "cd '$p3' && git add -A && sh scripts/spine-checks.sh fast"

# ---- 4. an unknown stack and an existing hook path -----------------------------------------------
p4="$work/other"
mkdir -p "$p4" && git -C "$p4" init -q
git -C "$p4" config core.hooksPath .husky
install --target "$p4" --apply > "$work/other.txt"
grep -q 'fast: git diff --cached --check' "$p4/.spine-checks" && ok "generic preset still has a working check" || bad "generic preset still has a working check"
grep -q 'already takes hooks from ".husky"' "$work/other.txt" && ok "existing hook path is reported" || bad "existing hook path is reported"
refuse "hook installer will not override another hook path" sh -c "cd '$p4' && sh scripts/install-hooks.sh"

# ---- 5. a CRLF checkout is not mistaken for an edit ------------------------------------------------
sed 's/$/\r/' "$p1/scripts/spine-checks.sh" > "$work/crlf" && cp "$work/crlf" "$p1/scripts/spine-checks.sh"
install --target "$p1" --ci github --apply > "$work/crlf.txt"
grep -q 'SKIP.*spine-checks.sh' "$work/crlf.txt" && bad "CRLF copy is not an edit" || ok "CRLF copy is not an edit"

echo
if [ "$failed" -eq 0 ]; then echo "all checks passed"; else echo "$failed check(s) failed"; exit 1; fi
