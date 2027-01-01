"""Admin-only SSH bridge. Private credentials are used in a temporary directory only."""
import base64
import hashlib
import ipaddress
import json
import os
from pathlib import Path
import re
import shlex
import socket
import subprocess
import sys
import tempfile

from digitsell import check, Invalid, LIMIT, MAGIC, KINDS

PANEL_KEY = Path("/var/lib/digitsell-migration/ssh/id_ed25519")


def private_key(path, text):
    check(isinstance(text, str) and len(text) <= 16384 and "\0" not in text, "invalid private key")
    text = text.replace("\r\n", "\n").strip() + "\n"
    check(re.fullmatch(r"-----BEGIN ((?:OPENSSH |RSA |EC )?PRIVATE KEY)-----\n"
                       r"[a-zA-Z0-9+/=\n]+-----END \1-----\n", text), "invalid private key")
    path.write_text(text)
    try:
        key = subprocess.check_output(["ssh-keygen", "-y", "-P", "", "-f", str(path)],
                                      stdin=subprocess.DEVNULL, stderr=subprocess.DEVNULL, timeout=5).split()
    except (subprocess.CalledProcessError, subprocess.TimeoutExpired):
        raise Invalid("invalid private key")
    check(len(key) >= 2 and key[0] in (b"ssh-ed25519", b"ssh-rsa", b"ecdsa-sha2-nistp256",
                                      b"ecdsa-sha2-nistp384", b"ecdsa-sha2-nistp521"), "invalid private key")
    return b" ".join(key[:2]).decode("ascii")


def panel_public_key():
    check(PANEL_KEY.is_file() and not PANEL_KEY.is_symlink() and
          PANEL_KEY.stat().st_uid == os.geteuid() and not (PANEL_KEY.stat().st_mode & 0o077),
          "panel SSH key unavailable")
    key = subprocess.check_output(["ssh-keygen", "-y", "-P", "", "-f", str(PANEL_KEY)],
                                  stderr=subprocess.DEVNULL, timeout=5).decode().split()
    check(key[0] == "ssh-ed25519", "invalid panel SSH key")
    return " ".join(key[:2]) + " digitsell-panel"


def host(info):
    ip = ipaddress.IPv4Address(info["ip"])
    port = int(info["port"])
    check(ip.is_global and not ip.is_multicast and 0 < port <= 65535, "public SSH address required")
    return str(ip), str(port)


def lookup(info):
    ip, port = host(info)
    try:
        result = subprocess.run(["ssh-keyscan", "-T", "9", "-p", port, "-t", "ed25519", ip],
                                stdout=subprocess.PIPE, stderr=subprocess.DEVNULL, timeout=13)
    except subprocess.TimeoutExpired:
        raise Invalid("SSH handshake timeout")
    except OSError:
        raise Invalid("SSH tools unavailable")
    # OpenSSH can emit banner comments on stdout. Never put them into known_hosts.
    rows = [r.split() for r in result.stdout.splitlines() if r.strip() and not r.lstrip().startswith(b"#")]
    if result.returncode or not rows:
        try:
            with socket.create_connection((ip, int(port)), timeout=4):
                pass
        except (socket.timeout, TimeoutError):
            raise Invalid("SSH port timeout")
        except ConnectionRefusedError:
            raise Invalid("SSH port refused")
        except OSError:
            raise Invalid("SSH network unreachable")
        raise Invalid("SSH host key unavailable")
    check(len(rows) == 1 and len(rows[0]) == 3, "invalid host key")
    name = ip if port == "22" else "[" + ip + "]:" + port
    addr, kind, encoded = rows[0]
    check(addr == name.encode() and kind == b"ssh-ed25519", "invalid host key")
    try:
        blob = base64.b64decode(encoded, validate=True)
    except ValueError:
        raise Invalid("invalid host key")
    check(len(blob) == 51 and blob.startswith(b"\x00\x00\x00\x0bssh-ed25519\x00\x00\x00\x20"), "invalid host key")
    line = name + " ssh-ed25519 " + encoded.decode("ascii")
    digest = hashlib.sha256(blob).digest()
    return line, "SHA256:" + base64.b64encode(digest).decode().rstrip("=")


def connect(info, action, request, src=None, output=None):
    line, fingerprint = lookup(info)
    check(info["fingerprint"] == fingerprint, "SSH fingerprint changed")
    ip, port = host(info)
    user = info["user"]
    check(re.fullmatch(r"[a-z_][a-z0-9_-]{0,30}", user), "invalid SSH user")
    with tempfile.TemporaryDirectory() as d:
        folder = Path(d)
        known = folder / "known"
        known.write_text(line + "\n")
        secret = folder / "credential"
        if info["method"] == "panel":
            panel_public_key()
            secret = PANEL_KEY
        elif info["method"] == "key":
            private_key(secret, info["secret"])
        else:
            check(info["method"] == "password" and info["secret"] and "\0" not in info["secret"], "SSH credential required")
            secret.write_text(info["secret"].rstrip("\r\n") + "\n")
        env = {"PATH": "/usr/bin:/bin", "LC_ALL": "C"}
        cmd = ["ssh", "-F", "/dev/null", "-T", "-p", port, "-o", "ConnectTimeout=12",
               "-o", "IdentityAgent=none", "-o", "IdentitiesOnly=yes", "-o", "StrictHostKeyChecking=yes",
               "-o", "GlobalKnownHostsFile=/dev/null", "-o", "UserKnownHostsFile=" + str(known),
               "-o", "HostKeyAlgorithms=ssh-ed25519", "-o", "NumberOfPasswordPrompts=1"]
        if info["method"] in ("key", "panel"):
            cmd += ["-o", "BatchMode=yes", "-i", str(secret)]
        else:
            ask = folder / "ask"
            ask.write_text("#!/bin/sh\nexec /bin/cat " + shlex.quote(str(secret)) + "\n")
            ask.chmod(0o700)
            env.update(DISPLAY=":0", SSH_ASKPASS_REQUIRE="force", SSH_ASKPASS=str(ask))
            cmd += ["-o", "PreferredAuthentications=password"]
        program = Path(__file__).with_name("digitsell.py").read_text()
        remote = ("sudo -n " if user != "root" else "") + "python3 -I -c " + shlex.quote(program)
        if action == "test":
            remote = ("sudo -n " if user != "root" else "") + "python3 -I -c " + shlex.quote(
                "import os,sys; sys.exit(77) if os.geteuid() else print('true')")
        else:
            remote += " " + action + " --remote"
        cmd += [user + "@" + ip, remote]
        with tempfile.TemporaryFile() as stream:
            stream.write(json.dumps(request).encode() + b"\n")
            if src:
                src.seek(0)
                data = src.read(LIMIT + 1)
                check(data.startswith(MAGIC) and len(data) <= LIMIT, "invalid backup")
                stream.write(data)
                del data
            stream.seek(0)
            result = subprocess.run(cmd, env=env, stdin=stream, stdout=output or subprocess.PIPE,
                                    stderr=subprocess.PIPE, timeout=900)
            if result.returncode:
                # The SSH peer cannot inject keys, log output or HTML into the panel.
                reason = result.stderr.decode(errors="replace").strip().splitlines()
                last = reason[-1] if reason else ""
                if result.returncode == 255 and "Permission denied" in last:
                    raise Invalid("SSH authentication failed")
                if result.returncode == 77 or last.startswith("sudo:"):
                    raise Invalid("SSH privileges required")
                if result.returncode == 127 and "python3" in last:
                    raise Invalid("Python required")
                messages = ("selected node not on source", "wrong destination archive", "destination is not empty",
                            "destination path occupied", "CPU architecture mismatch", "VPN already active",
                            "a migration is already staged", "wrong password or damaged backup", "no Digitsell agents found",
                            "activation failed, check destination journal before retry", "TUN missing",
                            "requires clean Debian/Ubuntu with systemd", "WireGuard already active",
                            "OpenVPN port busy", "WireGuard port busy", "Xray port busy", "OpenVPN already configured",
                            "operation failed: CalledProcessError", "operation failed: FileNotFoundError")
                raise Invalid(last if last in messages else "SSH or remote operation failed")
            if output is None:
                return json.loads(result.stdout)


def main():
    os.umask(0o077)
    payload = json.loads(sys.stdin.buffer.readline(65537))
    action = payload["action"]
    if action == "keySave":
        with tempfile.TemporaryDirectory() as d:
            return private_key(Path(d) / "key", payload.get("secret"))
    if action == "publickey":
        return panel_public_key()
    if action == "fingerprint":
        return lookup(payload["host"])[1]
    if action == "test":
        check(connect(payload["host"], action, {}) is True, "SSH or remote operation failed")
        return True
    check(action in ("inspect", "backup", "transfer", "stage", "activate"), "invalid operation")
    request = {key: payload.get(key) for key in ("password", "kind", "id", "offline", "overlap")}
    check(request["kind"] in KINDS and int(request["id"]) > 0, "invalid node")
    if action == "inspect":
        return connect(payload["source"], action, request)
    check(len(request["password"]) >= 16, "use at least 16 characters")
    if action == "activate":
        request["address"] = host(payload["target"])[0]
        return connect(payload["target"], action, request)
    with tempfile.TemporaryFile() as archive:
        if action == "stage":
            archive.write(sys.stdin.buffer.read(LIMIT+1))
        else:
            if action == "transfer":
                check(host(payload["source"])[0] != host(payload["target"])[0], "same source and destination")
            connect(payload["source"], "backup", request, output=archive)
        check(68 < archive.tell() <= LIMIT, "invalid backup size")
        archive.seek(0)
        check(archive.read(4) == MAGIC, "backup failed")
        if action == "backup":
            archive.seek(0)
            import shutil
            shutil.copyfileobj(archive, sys.stdout.buffer)
            return
        return connect(payload["target"], "stage", request, src=archive)


if __name__ == "__main__":
    try:
        result = main()
        if result is not None:
            print(json.dumps({"ok": True, "result": result}))
    except Exception as error:
        print(json.dumps({"ok": False, "error": str(error) if isinstance(error, Invalid) else "check SSH details and prerequisites"}))
