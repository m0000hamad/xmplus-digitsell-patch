#!/usr/bin/env python3
"""Portable Digitsell node backup. Only restore archives from trusted root operators."""
import argparse
import getpass
import hashlib
import hmac
import io
import ipaddress
import json
import os
from pathlib import Path
import platform
import re
import shutil
import subprocess
import sys
import tempfile
import time
import zipfile

ROOT = Path("/")
SYSTEM = "etc/systemd/system/"
OV = "etc/openvpn/server/"
PENDING = "var/lib/digitsell-migration/ready.dsb"
LIMIT = 192 * 1024 * 1024
MAGIC = b"DSB1"
KINDS = {"xray": "xray", "openvpn": "ovpn", "wireguard": "wg"}


class Invalid(Exception):
    pass


def check(ok, message):
    if not ok:
        raise Invalid(message)


def config(kind):
    return "etc/digitsell-" + KINDS[kind] + "/agent.json"


def inspect_nodes():
    nodes = {}
    for kind in KINDS:
        path = ROOT / config(kind)
        if not path.is_file():
            check(not path.parent.exists() and not (ROOT / SYSTEM / ("digitsell-" + KINDS[kind] + "-agent.service")).exists(),
                  "incomplete " + kind)
            continue
        data = json.loads(path.read_bytes())
        entries = data.get("nodes", []) if kind == "xray" else [data["node"]]
        ids = [int(e["id"] if isinstance(e, dict) else e) for e in entries]
        check(ids and min(ids) > 0 and len(set(ids)) == len(ids), "invalid node IDs")
        nodes[kind] = ids
    check(nodes, "no Digitsell agents found")
    return nodes


def layout(nodes, read):
    units, required = [], []
    for kind in nodes:
        base = "digitsell-" + KINDS[kind]
        agent = json.loads(read(config(kind)))
        required.append(config(kind))
        if kind == "xray":
            units.append(base + ".service")
            required += ["etc/digitsell-xray/xray.json", "usr/local/lib/digitsell-xray/xray",
                         "usr/local/lib/digitsell-xray/xray-agent.py"]
        elif kind == "openvpn":
            units += [base + "-nat.service", base + "-nat-refresh.timer"]
            required += ["etc/digitsell-ovpn/nat.conf", "usr/local/sbin/digitsell-ovpn-nat",
                         "usr/local/lib/digitsell-ovpn/ovpn-agent.py", OV + "mgmt.pw", OV + "tc.key",
                         OV + "easy-rsa/pki/ca.crt", OV + "easy-rsa/pki/private/ca.key",
                         SYSTEM + base + "-nat-refresh.service"]
            instances = agent.get("instances") or [agent]
            for inst in instances:
                check(inst["proto"] in ("tcp", "udp"), "invalid OpenVPN protocol")
                name = "digitsell-tcp" if inst["proto"] == "tcp" else "digitsell"
                units.append("openvpn-server@" + name + ".service")
                file = OV + name + ".conf"
                required.append(file)
                for path in re.findall(r"^(?:cert|key|ca|tls-crypt)\s+(\S+)", read(file).decode(), re.M):
                    required.append(path.lstrip("/"))
        else:
            iface = agent["interface"]
            check(re.fullmatch(r"[a-zA-Z0-9_-][a-zA-Z0-9_.-]{0,14}", iface), "invalid interface")
            units += [base + "-bypass.service", "wg-quick@" + iface + ".service"]
            required += ["etc/digitsell-wg/server.key", "etc/digitsell-wg/server.pub",
                         "etc/wireguard/" + iface + ".conf", "usr/local/lib/digitsell-wg/wg-agent.py"]
        units.append(base + "-agent.service")
    required += [SYSTEM + u for u in units if u.startswith("digitsell-")]
    # Hold all panel writers until the local services have started.
    # Bind WireGuard before the OpenVPN all-port redirect discovers occupied sockets.
    return sorted(units, key=lambda u: (u.endswith("-agent.service"), "ovpn" in u or "openvpn" in u)), required


def snapshot(nodes):
    units, required = layout(nodes, lambda n: (ROOT / n).read_bytes())
    files = set(required)
    for kind in nodes:
        name = "digitsell-" + KINDS[kind]
        for folder in ("etc/" + name, "usr/local/lib/" + name):
            for p in (ROOT / folder).rglob("*"):
                if p.is_file() and "__pycache__" not in p.parts and not p.name.endswith((".log", ".bak")):
                    files.add(p.relative_to(ROOT).as_posix())
        for path in ("etc/sysctl.d/99-" + name + ".conf", "usr/local/bin/" + name):
            if (ROOT / path).is_file():
                files.add(path)
    if "openvpn" in nodes:
        files.add("usr/local/sbin/digitsell-ovpn-cert")
        for p in (ROOT / OV / "easy-rsa").rglob("*"):
            if p.is_file():
                files.add(p.relative_to(ROOT).as_posix())
    overrides = {}
    if "xray" in nodes:
        # Relocate external TLS files into the managed tree, never write /root or /etc/ssl.
        for filename in (config("xray"), "etc/digitsell-xray/xray.json"):
            doc = json.loads((ROOT / filename).read_bytes())

            def relocate(obj):
                if isinstance(obj, list):
                    for child in obj:
                        relocate(child)
                if isinstance(obj, dict):
                    for key, value in obj.items():
                        if key == "block_regex_file" and value and not value.startswith("/etc/digitsell-xray/"):
                            check(value.startswith("/") and ".." not in Path(value).parts, "unsupported block list")
                            new = "etc/digitsell-xray/imported-block-regex.txt"
                            overrides[new] = (ROOT / value[1:]).read_bytes()
                            obj[key] = "/" + new
                            continue
                        if key in ("cert_file", "key_file", "certificateFile", "keyFile", "file", "key") and isinstance(value, str) and value.startswith("/") and not value.startswith("/etc/digitsell-xray/"):
                            check(value.endswith((".crt", ".pem", ".key", ".cer")) and ".." not in Path(value).parts, "unsupported external certificate")
                            new = "etc/digitsell-xray/certs/" + hashlib.sha256(value.encode()).hexdigest()[:20] + Path(value).suffix
                            overrides[new] = (ROOT / value[1:]).read_bytes()
                            obj[key] = "/" + new
                        else:
                            relocate(value)
            relocate(doc)
            overrides[filename] = json.dumps(doc).encode()
    buf = io.BytesIO()
    total = 0
    with zipfile.ZipFile(buf, "w", zipfile.ZIP_DEFLATED, compresslevel=2) as z:
        z.writestr("inventory", json.dumps({"nodes": nodes, "arch": platform.machine()}))
        for name in sorted(files | set(overrides)):
            safe(name)
            content = overrides[name] if name in overrides else (ROOT / name).read_bytes()
            total += len(content)
            check(total <= LIMIT, "backup too large")
            z.writestr(name, content)
    return buf.getvalue()


def safe(name):
    check(Path(name).as_posix() == name and ".." not in Path(name).parts and "\\" not in name
          and re.fullmatch(r"(?:(?:etc|usr/local/lib)/digitsell-(?:xray|ovpn|wg)/.+|etc/systemd/system/digitsell-(?:xray|ovpn|wg)[\w-]*\.(?:service|timer)|etc/sysctl.d/99-digitsell-(?:xray|ovpn|wg)\.conf|etc/openvpn/server/(?:easy-rsa/.+|digitsell(?:-tcp)?\.conf|tc\.key|mgmt\.pw)|etc/wireguard/[\w.-]+\.conf|usr/local/bin/digitsell-xray|usr/local/sbin/digitsell-ovpn-(?:nat|cert))", name), "unsafe archive path")


def crypt(data, password, decrypt=False):
    # Encrypt-then-MAC. Never pass a password in argv or an environment variable.
    check(len(password) >= 16, "use at least 16 characters")
    if decrypt:
        check(data.startswith(MAGIC) and len(data) > 68, "invalid archive")
        salt = data[4:36]
    else:
        salt = os.urandom(32)
    keys = hashlib.pbkdf2_hmac("sha256", password.encode(), salt, 310000, 64)
    if decrypt:
        check(hmac.compare_digest(data[-32:], hmac.digest(keys[32:], data[:-32], "sha256")), "wrong password or damaged backup")
        data = data[36:-32]
    with tempfile.TemporaryDirectory() as tmp:
        secret = Path(tmp) / "key"
        secret.write_bytes(keys[:32].hex().encode() + b"\n")
        result = subprocess.run(["openssl", "enc", "-aes-256-cbc", "-pbkdf2", "-md", "sha256",
                                 "-iter", "10000", "-d" if decrypt else "-e", "-pass", "file:" + str(secret)],
                                input=data, stdout=subprocess.PIPE, stderr=subprocess.DEVNULL, check=True).stdout
    if decrypt:
        return result
    body = MAGIC + salt + result
    return body + hmac.digest(keys[32:], body, "sha256")


def load(data, password):
    z = zipfile.ZipFile(io.BytesIO(crypt(data, password, True)))
    names = z.namelist()
    check(len(names) == len(set(names)) and sum(f.file_size for f in z.infolist()) <= LIMIT, "invalid size")
    for name in names:
        if name != "inventory":
            safe(name)
    meta = json.loads(z.read("inventory"))
    check(meta["arch"] == platform.machine(), "CPU architecture mismatch")
    nodes = meta["nodes"]
    check(nodes and set(nodes) <= set(KINDS), "unknown protocol")
    units, required = layout(nodes, z.read)
    check(set(required) <= set(names) and not z.testzip(), "incomplete archive")
    return z, nodes, units


def run(*args, **kw):
    return subprocess.run(args, stdout=subprocess.PIPE, stderr=subprocess.DEVNULL, check=True, **kw).stdout


def empty_target(z):
    for pattern in ("etc/digitsell-*", "etc/XMPlus", "usr/local/XMPlus", "usr/local/lib/digitsell-*",
                    "etc/systemd/system/digitsell-*", "etc/wireguard/*.conf", "etc/openvpn/server/*.conf",
                    "etc/openvpn/server/easy-rsa", "usr/local/etc/xray", "etc/xray", "var/lib/digitsell-xray",
                    "usr/local/sbin/digitsell-wg-agent", "usr/local/bin/dxray"):
        check(not any(ROOT.glob(pattern)), "destination is not empty")
    for name in z.namelist():
        if name == "inventory":
            continue
        path = ROOT / name
        check(not path.exists() and not path.is_symlink() and not any(p.is_symlink() for p in path.parents), "destination path occupied")
    live = run("systemctl", "list-units", "--state=active", "--plain", "--no-legend").decode()
    check(not re.search(r"(?im)^\s*(digitsell-|openvpn(?:-server|-client)?@|wg-quick@|xray|xmplus)", live), "VPN already active")
    if shutil.which("wg"):
        check(not run("wg", "show", "interfaces").strip(), "WireGuard already active")
    check(not any((ROOT / "etc/openvpn").glob("*.conf")), "OpenVPN already configured")
    check(not any((ROOT / "etc/openvpn/client").glob("*.conf")), "OpenVPN already configured")
    if shutil.which("ss"):
        listeners = run("ss", "-H", "-lntu").decode().splitlines()
        occupied = {(line.split()[0], line.split()[4].rsplit(":", 1)[-1]) for line in listeners if len(line.split()) >= 5}
        if config("wireguard") in z.namelist():
            wg = json.loads(z.read(config("wireguard")))
            check(("udp", str(wg["listen_port"])) not in occupied, "WireGuard port busy")
        if config("openvpn") in z.namelist():
            ov = json.loads(z.read(config("openvpn")))
            for entry in ov.get("instances") or [ov]:
                check((entry["proto"], str(entry["port"])) not in occupied and
                      ("tcp", str(entry.get("mgmt_port"))) not in occupied, "OpenVPN port busy")
        if config("xray") in z.namelist():
            for entry in json.loads(z.read("etc/digitsell-xray/xray.json")).get("inbounds", []):
                check(("tcp", str(entry.get("port"))) not in occupied, "Xray port busy")


def prepare(z, nodes):
    empty_target(z)
    check(shutil.which("apt-get") and Path("/run/systemd/system").is_dir(), "requires clean Debian/Ubuntu with systemd")
    packages = ["ca-certificates", "curl", "openssl", "iproute2", "iptables"]
    if "xray" in nodes:
        packages += ["python3-yaml", "unzip"]
    if "openvpn" in nodes:
        packages += ["openvpn", "easy-rsa", "conntrack"]
    if "wireguard" in nodes:
        packages += ["wireguard-tools", "ipset"]
    env = dict(os.environ, DEBIAN_FRONTEND="noninteractive", NEEDRESTART_MODE="l")
    run("apt-get", "update", env=env)
    run("apt-get", "install", "-y", "--no-install-recommends", *packages, env=env)
    if "wireguard" in nodes:
        check(run("wg", "pubkey", input=z.read("etc/digitsell-wg/server.key")).strip() ==
              z.read("etc/digitsell-wg/server.pub").strip(), "WireGuard key mismatch")
    if "openvpn" in nodes:
        check(Path("/dev/net/tun").exists(), "TUN missing")
        for path in z.namelist():
            if path in (OV+"digitsell.conf", OV+"digitsell-tcp.conf"):
                crt = re.search(rb"^cert /(\S+)", z.read(path), re.M)
                check(crt, "missing OpenVPN certificate")
                run("openssl", "x509", "-noout", "-checkend", "0", input=z.read(crt[1].decode()))
    empty_target(z)


def overlap_probe(z, nodes, address, healthy=False):
    import urllib.request
    check("wireguard" not in nodes, "WireGuard requires an isolated source")
    groups = set()
    for kind, ids in nodes.items():
        agent = json.loads(z.read(config(kind)))
        for node in ids:
            local = dict(agent)
            for entry in agent.get("nodes", []):
                if isinstance(entry, dict) and int(entry["id"]) == node:
                    local.update(entry)
            base = local["panel"].rstrip("/")
            check(base.startswith("https://"), "HTTPS required for overlap")
            headers = {"Content-Type": "application/json",
                       "X-Panel-Key" if kind == "xray" else "X-Ovpn-Key": local["key"]}
            payload = dict(kind=kind, id=node, address=address, healthy=healthy,
                           members=[k+":"+str(i) for k, entries in nodes.items() for i in entries])
            req = urllib.request.Request(base + "/xmplus-patch.php?do=migration.check",
                                         data=json.dumps(payload).encode(), headers=headers)
            with urllib.request.urlopen(req, timeout=15) as response:
                reply = json.load(response)
            check(reply.get("ok") and reply.get("group"), "register both hosts and wait for source reports")
            groups.add(reply["group"])
    check(len(groups) == 1, "all nodes must share one migration")


def activate(z, nodes, units, address, overlap=False):
    empty_target(z)
    if overlap:
        overlap_probe(z, nodes, address)
    changed, started = [], []
    try:
        for name in z.namelist():
            if name == "inventory":
                continue
            path = ROOT / name
            path.parent.mkdir(parents=True, exist_ok=True)
            data = z.read(name)
            if overlap and name == "usr/local/lib/digitsell-ovpn/ovpn-agent.py":
                # Both live and final reports use this per-instance prefix. Keep it
                # after cutover so established sessions never acquire a second ID.
                marker = b'self.tag = "" if self.proto == "udp" else "t"'
                check(data.count(marker) == 1 or b"# digitsell-transition-tag" in data,
                      "unsupported OpenVPN agent")
                tag = ("m" + os.urandom(6).hex() + "-").encode()
                line = b'self.tag = "' + tag + b'" + ("" if self.proto == "udp" else "t")  # digitsell-transition-tag'
                if marker in data:
                    data = data.replace(marker, line)
                else:
                    data = re.sub(rb'self\.tag = [^\n]+# digitsell-transition-tag', line, data)
                compile(data, name, "exec")
            if name in (config("wireguard"), config("openvpn")):
                obj = json.loads(data)
                try:
                    ipaddress.ip_address(obj["host"])
                    obj["host"] = address
                except ValueError:
                    pass
                if "server_ip" in obj:
                    obj["server_ip"] = address
                data = json.dumps(obj).encode()
            with path.open("xb") as f:
                changed.append(path)
                f.write(data)
            if name.startswith("usr/local/") or name.endswith("/easyrsa"):
                path.chmod(0o700)
            elif name.startswith(SYSTEM):
                path.chmod(0o644)
            elif name.endswith(".crt"):
                path.chmod(0o644)
        if "wireguard" in nodes:
            link = ROOT / "usr/local/sbin/digitsell-wg-agent"
            link.symlink_to("/usr/local/lib/digitsell-wg/wg-agent.py")
            changed.append(link)
        if "xray" in nodes:
            (ROOT / "var/lib/digitsell-xray").mkdir(parents=True, exist_ok=True)
            if (ROOT / "usr/local/bin/digitsell-xray").is_file():
                (ROOT / "usr/local/bin/dxray").symlink_to("/usr/local/bin/digitsell-xray")
            run("/usr/local/lib/digitsell-xray/xray", "run", "-test", "-c", "/etc/digitsell-xray/xray.json",
                env=dict(os.environ, XRAY_LOCATION_ASSET="/usr/local/lib/digitsell-xray"))
        run("systemctl", "daemon-reload")
        for path in changed:
            if path.parent == ROOT / "etc/sysctl.d":
                run("sysctl", "-p", str(path))
        for unit in units:
            started.append(unit)
            run("systemctl", "enable", "--now", unit)
        time.sleep(5)
        for unit in units:
            run("systemctl", "is-active", "--quiet", unit)
        if overlap:
            if "xray" in nodes:
                listeners = run("ss", "-H", "-lntp").decode().splitlines()
                ports = [str(i["port"]) for i in json.loads(z.read("etc/digitsell-xray/xray.json"))["inbounds"]
                         if i.get("protocol") in ("vless", "vmess", "trojan")]
                check(all(any("xray" in row and row.split()[3].endswith(":" + port) for row in listeners)
                          for port in ports), "Xray listeners unavailable")
            overlap_probe(z, nodes, address, True)
    except Exception:
        for unit in reversed(started):
            subprocess.run(["systemctl", "disable", "--now", unit], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        raise Invalid("activation failed, check destination journal before retry")


def store(path, data):
    with path.open("xb") as out:
        out.write(data)


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("action", choices=["inspect", "backup", "restore", "stage", "activate"])
    parser.add_argument("archive", nargs="?")
    parser.add_argument("--remote", action="store_true", help=argparse.SUPPRESS)
    parser.add_argument("--address", help="destination public IPv4 when behind NAT")
    parser.add_argument("--overlap", action="store_true", help="registered Xray/OpenVPN transition only")
    args = parser.parse_args()
    check(os.geteuid() == 0, "root required")
    os.umask(0o077)
    request = json.loads(sys.stdin.buffer.readline(16384)) if args.remote else {}
    action = args.action
    if not args.remote and action in ("restore", "backup", "stage"):
        check(args.archive, "archive path required")
    if action in ("inspect", "backup"):
        nodes = inspect_nodes()
        if args.remote:
            check(request["id"] in nodes.get(request["kind"], []), "selected node not on source")
        if action == "inspect":
            print(json.dumps(nodes))
            return
    password = request["password"] if args.remote else getpass.getpass("Backup passphrase: ")
    pending = ROOT / PENDING
    if action == "backup":
        if not args.remote:
            check(password == getpass.getpass("Confirm passphrase: "), "password mismatch")
        data = crypt(snapshot(nodes), password)
        if args.remote:
            sys.stdout.buffer.write(data)
        else:
            store(Path(args.archive), data)
        return
    import fcntl
    with open("/run/digitsell-migrate.lock", "a") as lock:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        if action == "activate":
            data = pending.read_bytes()
        else:
            check(not pending.exists(), "a migration is already staged")
            data = sys.stdin.buffer.read(LIMIT+1) if args.remote else Path(args.archive).read_bytes()
        check(len(data) <= LIMIT, "backup too large")
        z, nodes, units = load(data, password)
        if args.remote:
            check(request["id"] in nodes.get(request["kind"], []), "wrong destination archive")
        if action != "activate":
            prepare(z, nodes)
        if action == "stage":
            pending.parent.mkdir(mode=0o700, parents=True, exist_ok=True)
            store(pending, data)
        else:
            overlap = request.get("overlap") is True if args.remote else args.overlap
            if args.remote:
                check(action == "activate" and (overlap or request.get("offline") is True), "isolate source first")
                address = request["address"]
            else:
                print(nodes)
                if not overlap:
                    check(input("Old agents isolated? Type OFFLINE to start: ") == "OFFLINE", "cancelled")
                address = args.address or run("ip", "-4", "route", "get", "1.1.1.1").decode().split(" src ")[1].split()[0]
            activate(z, nodes, units, str(ipaddress.IPv4Address(address)), overlap)
            if pending.exists():
                pending.unlink()
        print(json.dumps(nodes))


if __name__ == "__main__":
    try:
        main()
    except Exception as error:
        print(str(error) if isinstance(error, Invalid) else "operation failed: " + type(error).__name__, file=sys.stderr)
        sys.exit(1)
