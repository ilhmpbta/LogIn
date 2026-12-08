#!/usr/bin/env bash
set -euo pipefail

if [[ $EUID -ne 0 ]]; then
    echo "Run as root: sudo bash $0 [--php-user <name>] [--mock]" >&2
    exit 1
fi

PHP_USER="www-data"
MOCK=0

while [[ $# -gt 0 ]]; do
    case "$1" in
        --php-user)
            if [[ $# -lt 2 || -z "${2:-}" ]]; then
                echo "--php-user requires a user name." >&2
                exit 1
            fi
            PHP_USER="$2"
            shift 2
            ;;
        --mock)
            MOCK=1
            shift
            ;;
        --help)
            echo "Usage: sudo bash $0 [--php-user <name>] [--mock]"
            exit 0
            ;;
        *)
            echo "Unknown option: $1" >&2
            exit 1
            ;;
    esac
done

if ! id "$PHP_USER" >/dev/null 2>&1; then
    echo "User does not exist: $PHP_USER" >&2
    exit 1
fi

WRAPPER_PATH="/usr/local/bin/logIn-block-ip"
SUDOERS_FILE="/etc/sudoers.d/logIn"
ROOT_GROUP="root"

if [[ "$(uname -s)" == "Darwin" ]]; then
    ROOT_GROUP="wheel"
fi

if [[ $MOCK -eq 1 ]]; then
    echo "Installing mock firewall wrapper..."
    cat <<'EOF' > "$WRAPPER_PATH"
#!/usr/bin/env bash
set -euo pipefail

IP="$1"

if [[ "$IP" =~ ^([0-9]{1,3}\.){3}[0-9]{1,3}$ ]]; then
    IFS='.' read -r -a octets <<< "$IP"
    for octet in "${octets[@]}"; do
        if (( octet > 255 )); then
            echo "Invalid IPv4 octet: $octet" >&2
            exit 1
        fi
    done
elif [[ "$IP" =~ ^[0-9a-fA-F:]+$ ]] && [[ "$IP" == *:* ]]; then
    :
else
    echo "Invalid IP format" >&2
    exit 1
fi

MOCK_LOG="/tmp/login-block-ip.log"
echo "$(date -Iseconds) $IP" >> "$MOCK_LOG"
exit 0
EOF
else
    if ! command -v ufw >/dev/null 2>&1; then
        echo "ufw is not installed. Use --mock for local development." >&2
        exit 1
    fi

    echo "Installing ufw firewall wrapper..."
    cat <<'EOF' > "$WRAPPER_PATH"
#!/usr/bin/env bash
set -euo pipefail

IP="$1"

if [[ "$IP" =~ ^([0-9]{1,3}\.){3}[0-9]{1,3}$ ]]; then
    IFS='.' read -r -a octets <<< "$IP"
    for octet in "${octets[@]}"; do
        if (( octet > 255 )); then
            echo "Invalid IPv4 octet: $octet" >&2
            exit 1
        fi
    done
elif [[ "$IP" =~ ^[0-9a-fA-F:]+$ ]] && [[ "$IP" == *:* ]]; then
    :
else
    echo "Invalid IP format" >&2
    exit 1
fi

exec /usr/sbin/ufw deny from "$IP" to any
EOF
fi

chown root:"$ROOT_GROUP" "$WRAPPER_PATH"
chmod 0755 "$WRAPPER_PATH"

echo "Installing sudoers rule for user: $PHP_USER"
printf '%s ALL=(ALL) NOPASSWD: %s\n' "$PHP_USER" "$WRAPPER_PATH" > "$SUDOERS_FILE"
chown root:"$ROOT_GROUP" "$SUDOERS_FILE"
chmod 0440 "$SUDOERS_FILE"

if ! command -v visudo >/dev/null 2>&1; then
    echo "visudo is required to validate the sudoers file." >&2
    exit 1
fi

visudo -c -f "$SUDOERS_FILE"

echo "Firewall setup completed."
echo "Verify with: sudo -u $PHP_USER sudo $WRAPPER_PATH 203.0.113.10"
if [[ $MOCK -eq 1 ]]; then
    echo "Mock blocks are written to /tmp/login-block-ip.log"
else
    echo "Check UFW with: sudo ufw status | grep 203.0.113.10"
fi
