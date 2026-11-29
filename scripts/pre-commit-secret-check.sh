#!/bin/sh
set -eu

# Pre-commit secret scanner for ai-website-builder.
# Install locally with:
#   cp scripts/pre-commit-secret-check.sh .git/hooks/pre-commit && chmod +x .git/hooks/pre-commit

staged_files=$(git diff --cached --name-only --diff-filter=ACM)
if [ -z "$staged_files" ]; then
    exit 0
fi

failed=0
old_ifs=$IFS
IFS='
'

for file in $staged_files; do
    [ -z "$file" ] && continue

    # Block staging .env or .env.* files except .env.example
    case "$file" in
        .env|*/.env)
            printf 'ERROR: Secret protection blocked staged file '\''%s'\'' (.env must never be committed).\n' "$file" >&2
            failed=1
            continue
            ;;
        .env.example|*/.env.example)
            ;;
        .env.*|*/.env.*)
            printf 'ERROR: Secret protection blocked staged file '\''%s'\'' (environment files must never be committed).\n' "$file" >&2
            failed=1
            continue
            ;;
    esac

    added_lines=$(git diff --cached -U0 -- "$file" | grep -E '^\+' | grep -vE '^\+\+\+' | sed 's/^+//' || true)
    [ -z "$added_lines" ] && continue

    # Check known provider/key formats across all staged files (including .env.example)
    if printf '%s\n' "$added_lines" | grep -qE 'AIza[0-9A-Za-z_-]{20,}|tvly-[A-Za-z0-9]+|sk-[A-Za-z0-9]{20,}|ghp_[A-Za-z0-9]{20,}'; then
        printf 'ERROR: Potential API key or token detected in staged changes for '\''%s'\''. Commit blocked.\n' "$file" >&2
        failed=1
        continue
    fi

    # Skip env assignment checks inside .env.example (placeholders are allowed there)
    case "$file" in
        .env.example|*/.env.example)
            continue
            ;;
    esac

    if printf '%s\n' "$added_lines" | grep -qE 'APP_KEY[=]base64:[A-Za-z0-9+/=]{8,}'; then
        printf 'ERROR: Real APP_KEY=base64:... value detected in staged changes for '\''%s'\''. Commit blocked.\n' "$file" >&2
        failed=1
        continue
    fi

    non_placeholder_env=$(printf '%s\n' "$added_lines" \
        | grep -E '^[[:space:]]*(export[[:space:]]+)?([A-Z0-9_]*_API_KEY|DB_PASSWORD)[=]["'\'']?[^[:space:]"'\'']+' \
        | grep -viE '[=]["'\'']?(your_[a-z0-9_]*here|replace_with_[a-z0-9_]*|null|false|true|\.\.\.)["'\'']?[[:space:]]*$' || true)

    if [ -n "$non_placeholder_env" ]; then
        printf 'ERROR: Non-empty API key or DB_PASSWORD assignment detected in staged changes for '\''%s'\''. Commit blocked.\n' "$file" >&2
        failed=1
        continue
    fi
done

IFS=$old_ifs

if [ "$failed" -ne 0 ]; then
    printf 'Commit aborted. Remove the secret or move it to your untracked .env file.\n' >&2
    exit 1
fi

exit 0
