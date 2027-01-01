#!/usr/bin/env bash
# Update only installed, active agents. Keep configs and VPN services untouched.
set -euo pipefail
[[ $EUID = 0 && ${1:-} =~ ^[0-9a-f]{40}$ ]] || { echo "Run as root with the release commit"; exit 1; }
base="https://raw.githubusercontent.com/m0000hamad/xmplus-digitsell-patch/$1/node"
tmp=$(mktemp -d)
trap 'rm -rf -- "$tmp"' EXIT
count=0
for kind in xray ovpn wg; do
    unit="digitsell-$kind-agent.service"
    dir="/usr/local/lib/digitsell-$kind"
    systemctl is-active --quiet "$unit" || continue
    [[ -f "$dir/$kind-agent.py" ]] || { echo "Unknown install: $dir"; exit 1; }
    case "$kind" in
      xray) files=(xray/warp-worker.py xray/adguard-worker.py xray/xray-agent.py);;
      ovpn) files=(gemini_dns.py gemini_relay.py openvpn/ovpn-agent.py);;
      wg) files=(gemini_dns.py gemini_relay.py wireguard/wg-agent.py);;
    esac
    files=(ipv6_control.py "${files[@]}")
    backup=$(mktemp -d "/var/backups/digitsell-$kind.XXXXXXXX")
    for path in "${files[@]}"; do
        f=${path##*/}
        curl --proto '=https' --proto-redir '=https' -fsSL --retry 3 "$base/$path" -o "$tmp/$f"
        python3 -m py_compile "$tmp/$f"
        if [[ -f "$dir/$f" ]]; then cp -p "$dir/$f" "$backup/$f"; fi
    done
    echo "$unit backup: $backup"
    rollback(){
        trap - ERR
        for path in "${files[@]}"; do
            f=${path##*/}
            if [[ -f "$backup/$f" ]]; then cp -p "$backup/$f" "$dir/$f"; else rm -f -- "$dir/$f"; fi
        done
        systemctl restart "$unit"
        echo "Rolled back $unit" >&2
        exit 1
    }
    trap rollback ERR
    for path in "${files[@]}"; do
        f=${path##*/}
        install -m 755 "$tmp/$f" "$dir/$f"
    done
    systemctl restart "$unit"
    sleep 7
    systemctl is-active --quiet "$unit"
    trap - ERR
    echo "$unit updated"
    count=$((count+1))
done
if [[ $count = 0 ]]; then echo "No active Digitsell agents"; exit 1; fi
