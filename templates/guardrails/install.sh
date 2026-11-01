#!/bin/sh
# Installs or updates the delivery guardrails in a project (docs/delivery-guardrails.md).
# Safe at any stage: a new project, or one that is already half built and committed.
#
#   sh install.sh [--target DIR] [--ci github|azure|none] [--stack auto|laravel|dotnet|node|python|generic] [--apply]
#
# Without --apply nothing is written; it only prints what it would do. Run it again after a plugin
# update to bring the files up to date. Rules it keeps:
#   - a file you changed is never overwritten (it is listed as SKIP);
#   - .spine-checks, the gap log and the pull request template are created once and then left alone;
#   - when the project already has feature files, today's coverage gaps are frozen in
#     .spine-coverage-baseline, so the check blocks only new gaps and the list can only shrink;
#   - the git hook is not turned on here; the last lines say how.
# POSIX sh and the Python 3 standard library only.

here="$(cd "$(dirname "$0")" && pwd)"
target="$(pwd)"
ci=""
stack="auto"
apply=0

while [ $# -gt 0 ]; do
    case "$1" in
        --target) target="$2"; shift 2 ;;
        --ci) ci="$2"; shift 2 ;;
        --stack) stack="$2"; shift 2 ;;
        --apply) apply=1; shift ;;
        -h | --help) sed -n '2,15p' "$0"; exit 0 ;;
        *) echo "unknown option: $1" >&2; exit 2 ;;
    esac
done

case "$ci" in '' | github | azure | none) ;; *) echo "--ci must be github, azure or none" >&2; exit 2 ;; esac
case "$stack" in auto | laravel | dotnet | node | python | generic) ;; *) echo "--stack must be auto, laravel, dotnet, node, python or generic" >&2; exit 2 ;; esac
[ -d "$target" ] || { echo "error: $target is not a folder" >&2; exit 2; }
target="$(cd "$target" && pwd)"

version="$(tr -d '\r\n' < "$here/VERSION")"
record="$target/.spine-guardrails"
newrecord=""

# Checksum of a file with line endings normalised, so a CRLF checkout does not look like an edit.
sha() {
    if command -v sha256sum > /dev/null 2>&1; then
        tr -d '\r' < "$1" | sha256sum | cut -d' ' -f1
    else
        tr -d '\r' < "$1" | shasum -a 256 | cut -d' ' -f1
    fi
}

recorded() {
    [ -f "$record" ] && awk -v p="$1" '$2 == p { print $1 }' "$record"
}

keep_record() {
    newrecord="$newrecord$1 $2
"
}

say() {
    printf '  %-8s %s\n' "$1" "$2"
}

copy_in() {
    [ "$apply" -eq 1 ] || return 0
    mkdir -p "$(dirname "$2")"
    tr -d '\r' < "$1" > "$2"
    case "$2" in *.sh | */hooks/*) chmod +x "$2" 2> /dev/null ;; esac
}

# managed SOURCE-UNDER-files DEST: copied, and updated later only while the project copy is untouched.
managed() {
    src="$here/files/$1"
    dst="$target/$2"
    srcsha="$(sha "$src")"

    if [ ! -e "$dst" ]; then
        say create "$2"
        copy_in "$src" "$dst"
        keep_record "$srcsha" "$2"
    elif [ "$(sha "$dst")" = "$srcsha" ]; then
        say same "$2"
        keep_record "$srcsha" "$2"
    else
        old="$(recorded "$2")"
        if [ -n "$old" ] && [ "$old" = "$(sha "$dst")" ]; then
            say update "$2"
            copy_in "$src" "$dst"
            keep_record "$srcsha" "$2"
        else
            say SKIP "$2 (changed in this project; compare with $src)"
            [ -n "$old" ] && keep_record "$old" "$2"
        fi
    fi
}

# seed SOURCE-UNDER-files DEST: created once, never touched again.
seed() {
    if [ -e "$target/$2" ]; then
        say keep "$2"
    else
        say create "$2"
        copy_in "$here/files/$1" "$target/$2"
    fi
}

# ---- what the project looks like -------------------------------------------------------------

commits=0
if git -C "$target" rev-parse --git-dir > /dev/null 2>&1; then
    commits="$(git -C "$target" rev-list --count HEAD 2> /dev/null || echo 0)"
fi

if [ "$stack" = auto ]; then
    if [ -f "$target/composer.json" ] && [ -f "$target/artisan" ]; then
        stack=laravel
    elif ls "$target"/*.sln "$target"/*.csproj > /dev/null 2>&1 || [ -n "$(find "$target" -maxdepth 3 -name '*.csproj' -print -quit 2> /dev/null)" ]; then
        stack=dotnet
    elif [ -f "$target/package.json" ]; then
        stack=node
    elif [ -f "$target/pyproject.toml" ] || [ -f "$target/requirements.txt" ]; then
        stack=python
    else
        stack=generic
    fi
fi

configured_features="$(sed -n 's/.*"features_dir"[^"]*"\([^"]*\)".*/\1/p' "$target/.need-spine.json" 2> /dev/null | head -n 1)"
features=""
for candidate in "$configured_features" features tests/Features tests/features; do
    [ -n "$candidate" ] || continue
    if [ -d "$target/$candidate" ] && [ -n "$(find "$target/$candidate" -name '*.feature' -print -quit 2> /dev/null)" ]; then
        features="$candidate"
        break
    fi
done

tests_dir="."
for candidate in tests test Tests spec __tests__; do
    if [ -d "$target/$candidate" ]; then
        tests_dir="$candidate"
        break
    fi
done

py=python
python3 --version > /dev/null 2>&1 && py=python3

if [ "$commits" -gt 0 ]; then
    mode="a project that already has $commits commit(s): existing gaps are frozen, only new ones will block"
else
    mode="a new project"
fi

echo "Delivery guardrails $version in $target"
echo "  project: $mode"
echo "  stack:   $stack"
if [ -n "$features" ]; then
    echo "  features: $features"
else
    echo "  features: none pulled yet (run /spine-pull, then run this again to switch the coverage check on)"
fi
[ "$apply" -eq 1 ] || echo "  DRY RUN: nothing is written; add --apply to install"
echo

# ---- files -----------------------------------------------------------------------------------

managed docs/delivery-guardrails.md docs/delivery-guardrails.md
managed scripts/spine-checks.sh scripts/spine-checks.sh
managed scripts/spine-coverage-check.py scripts/spine-coverage-check.py
managed scripts/install-hooks.sh scripts/install-hooks.sh
managed scripts/hooks/pre-commit scripts/hooks/pre-commit

case "$ci" in
    github) managed ci/github-actions.yml scripts/ci/github-actions.yml ;;
    azure) managed ci/azure-pipelines.yml scripts/ci/azure-pipelines.yml ;;
esac

seed docs/requirements-gaps.md docs/requirements-gaps.md
seed .github/pull_request_template.md .github/pull_request_template.md

# .spine-checks: the stack preset plus the coverage check.
if [ -e "$target/.spine-checks" ]; then
    say keep ".spine-checks"
    if [ -n "$features" ] && ! grep -q 'spine-coverage-check' "$target/.spine-checks"; then
        echo "           add to .spine-checks: fast: $py scripts/spine-coverage-check.py --features $features --tests $tests_dir --baseline .spine-coverage-baseline"
    fi
else
    say create ".spine-checks ($stack preset)"
    if [ "$apply" -eq 1 ]; then
        {
            tr -d '\r' < "$here/presets/$stack.checks"
            echo
            echo "# Every scenario has a test and every test names a real scenario (guardrail A4)."
            if [ -n "$features" ]; then
                echo "fast: $py scripts/spine-coverage-check.py --features $features --tests $tests_dir --baseline .spine-coverage-baseline"
            else
                echo "# fast: $py scripts/spine-coverage-check.py --features features --tests $tests_dir --baseline .spine-coverage-baseline"
            fi
        } > "$target/.spine-checks"
    fi
fi

# Line endings: shell scripts break with CRLF.
for line in '*.sh text eol=lf' 'scripts/hooks/* text eol=lf'; do
    if [ -f "$target/.gitattributes" ] && grep -qxF "$line" "$target/.gitattributes"; then
        say same ".gitattributes: $line"
    else
        say append ".gitattributes: $line"
        [ "$apply" -eq 1 ] && printf '%s\n' "$line" >> "$target/.gitattributes"
    fi
done

# Freeze today's coverage gaps so adopting the check does not block the first commit.
if [ -n "$features" ] && [ ! -e "$target/.spine-coverage-baseline" ]; then
    if [ "$apply" -eq 1 ]; then
        (cd "$target" && "$py" scripts/spine-coverage-check.py --features "$features" --tests "$tests_dir" --baseline .spine-coverage-baseline --write-baseline) | sed 's/^/  baseline /'
    else
        say baseline ".spine-coverage-baseline (would freeze the gaps that exist today)"
    fi
fi

if [ "$apply" -eq 1 ]; then
    {
        echo "version=$version"
        printf '%s' "$newrecord"
    } > "$record"
    say write ".spine-guardrails (version and checksums; commit it)"
fi

# ---- what to do next -------------------------------------------------------------------------

echo
if [ "$apply" -eq 0 ]; then
    echo "Nothing was written. Re-run with --apply to install."
    exit 0
fi

hooks_path="$(git -C "$target" config --get core.hooksPath 2> /dev/null)"
if [ -n "$hooks_path" ] && [ "$hooks_path" != "scripts/hooks" ]; then
    echo "The commit hook is not turned on: git already takes hooks from \"$hooks_path\"."
    echo "Add this line to the pre-commit hook there:  sh scripts/spine-checks.sh fast"
else
    echo "To check every commit, turn the hook on once per clone:  sh scripts/install-hooks.sh"
fi
echo "Try it now:  sh scripts/spine-checks.sh fast"
[ -z "$ci" ] && echo "No CI template was copied; re-run with --ci github or --ci azure to add one."
exit 0
