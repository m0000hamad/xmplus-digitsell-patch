#!/usr/bin/env bash
# Exercise only the shared package block with shell functions, never a real package manager.
set -eu
cd "$(dirname "$0")"
block=$(sed -n '/^say "installing packages"/,/^command -v systemctl/p' install.sh)
[[ "$block" == *nftables* ]]
for pm in apt-get dnf yum; do
    for mode in present absent broken failed; do
        (
            FROM=
            calls=0
            available=0
            if [[ $mode == present ]]; then available=1; fi
            say() { :; }
            die() { exit 42; }
            command() {
                case "$2" in
                    apt-get|dnf|yum) [[ $2 == "$pm" ]] && echo mock_package ;;
                    nft) [[ $available == 1 ]] ;;
                    python3|systemctl) return 0 ;;
                    *) return 99 ;;
                esac
            }
            apt-get() { mock_package "$@"; }
            mock_package() {
                if [[ $* == *nftables* ]]; then
                    calls=$((calls+1))
                    if [[ $mode == failed ]]; then return 1; fi
                    if [[ $mode == absent ]]; then available=1; fi
                fi
                return 0
            }
            eval "$block"
            case $mode in
                present) [[ $calls == 0 ]] ;;
                absent) [[ $calls == 1 ]] ;;
                *) exit 2 ;;
            esac
        ) && rc=0 || rc=$?
        case $mode in
            present|absent) [[ $rc == 0 ]] ;;
            *) [[ $rc == 42 ]] ;;
        esac
    done
    echo "PASS $pm"
done
