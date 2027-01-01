"""Opt-in native IPv6 on the host's default uplink. No remote command strings."""
import hashlib
import ipaddress
import json
import os
from pathlib import Path
import re
import subprocess
import tempfile
import time
import socket
from urllib.parse import urlsplit

CONF = Path("/etc/sysctl.d/99-zz-digitsell-ipv6.conf")
OFF = Path("/etc/sysctl.d/99-zzz-digitsell-ipv6-off.conf")
PROC = Path("/proc/sys/net/ipv6/conf")
VALUES = {"disable_ipv6": 0, "accept_ra": 2, "autoconf": 1, "accept_ra_defrtr": 1, "accept_ra_pinfo": 1}
_last = ""
_error = ""
_cache = (0, {})


def ip(*args):
    return json.loads(subprocess.check_output(["ip", "-j", *args], timeout=2, stderr=subprocess.DEVNULL))


def uplink():
    routes = ip("-4", "route", "show", "default")
    dev = min(routes, key=lambda x: x.get("metric", 0))["dev"]
    if not re.fullmatch(r"[a-zA-Z0-9_-]{1,15}", dev) or dev in ("lo", "all", "default"):
        raise ValueError()
    return dev


def state(dev):
    return {k: int((PROC / dev / k).read_text()) for k in VALUES}


def config(dev, before):
    header = "# digitsell-ipv6 " + json.dumps([dev, before], sort_keys=True) + "\n"
    return header + "".join("net.ipv6.conf.%s.%s = %s\n" % (dev, k, v) for k, v in VALUES.items())


def original(dev):
    if not CONF.exists():
        return None
    content = CONF.read_text()
    name, before = json.loads(content.splitlines()[0].split(" ", 2)[2])
    if name != dev or set(before) != set(VALUES) or content != config(dev, before):
        raise ValueError()
    return before


def write(dev, values):
    for k in VALUES:
        (PROC / dev / k).write_text(str(int(values[k])) + "\n")


def change(dev, enable):
    before = original(dev)
    current = state(dev)
    if not enable and before is None:
        return
    if not enable and current != VALUES:
        raise ValueError()
    if enable and before is None:
        with tempfile.TemporaryDirectory(dir=CONF.parent) as tmp:
            path = Path(tmp) / "pending"
            path.write_text(config(dev, current))
            os.link(path, CONF)
    try:
        write(dev, VALUES if enable else before)
        if not enable:
            CONF.unlink()
    except Exception:
        try:
            for k, v in current.items():
                try:
                    (PROC / dev / k).write_text(str(v) + "\n")
                except OSError:
                    pass
        finally:
            if enable and before is None:
                CONF.unlink()
        raise


def identity(dev):
    return hashlib.sha256((Path("/proc/sys/kernel/random/boot_id").read_text() + dev).encode()).hexdigest()[:24]


def require_ipv4(panel):
    url = urlsplit(panel)
    port = url.port or (443 if url.scheme == "https" else 80)
    address = socket.getaddrinfo(url.hostname, port, socket.AF_INET, socket.SOCK_STREAM)[0][4]
    with socket.socket(socket.AF_INET, socket.SOCK_STREAM) as conn:
        conn.settimeout(4)
        conn.connect(address)


def disable(dev):
    if OFF.exists():
        if json.loads(OFF.read_text().splitlines()[0][2:])["dev"] != dev:
            raise ValueError()
    else:
        addrs = ip("-6", "addr", "show", "dev", dev, "scope", "global")
        static = [str(ipaddress.IPv6Interface(a["local"] + "/" + str(a["prefixlen"])))
                  for link in addrs for a in link.get("addr_info", [])
                  if not a.get("dynamic") and not a.get("temporary") and not a.get("tentative")
                  and a.get("valid_life_time", 4294967295) == 4294967295]
        routes = [(str(ipaddress.IPv6Address(r["gateway"])), int(r.get("metric", 1024)))
                  for r in ip("-6", "route", "show", "default", "dev", dev)
                  if r.get("gateway") and r.get("protocol") != "ra"]
        record = dict(dev=dev, addresses=static, routes=routes)
        with tempfile.TemporaryDirectory(dir=OFF.parent) as tmp:
            path = Path(tmp) / "pending"
            path.write_text("# " + json.dumps(record) + "\nnet.ipv6.conf.%s.disable_ipv6 = 1\n" % dev)
            os.link(path, OFF)
    try:
        (PROC / dev / "disable_ipv6").write_text("1\n")
    except Exception:
        if not state(dev)["disable_ipv6"]:
            OFF.unlink()
        raise


def resume(dev):
    record = json.loads(OFF.read_text().splitlines()[0][2:])
    if record["dev"] != dev:
        raise ValueError()
    (PROC / dev / "disable_ipv6").write_text("0\n")
    for addr in record["addresses"]:
        subprocess.run(["ip", "-6", "addr", "replace", str(ipaddress.IPv6Interface(addr)), "dev", dev],
                       check=True, timeout=3)
    for gateway, metric in record["routes"]:
        subprocess.run(["ip", "-6", "route", "replace", "default", "via", str(ipaddress.IPv6Address(gateway)),
                        "dev", dev, "metric", str(int(metric))], check=True, timeout=3)
    OFF.unlink()


def report():
    global _cache
    if time.monotonic() < _cache[0]:
        return _cache[1]
    try:
        dev = uplink()
        enabled = state(dev)["disable_ipv6"] == 0
        addresses = ip("-6", "addr", "show", "dev", dev, "scope", "global")
        address = next((a["local"] for item in addresses for a in item.get("addr_info", [])
                        if not a.get("tentative") and not a.get("dadfailed")
                        and ipaddress.IPv6Address(a["local"]).is_global), "")
        route = bool(ip("-6", "route", "show", "default", "dev", dev))
        data = dict(host=identity(dev), dev=dev, enabled=enabled, address=address, route=route,
                    managed=original(dev) is not None, off=OFF.exists(), toggle=True, ack=_last, error=_error)
    except Exception:
        data = dict(error="unsupported", ack=_last)
    _cache = time.monotonic() + 15, data
    return data


def apply(command, panel=None):
    global _last, _error, _cache
    if not isinstance(command, dict) or command.get("op") not in ("enable", "restore", "disable", "resume"):
        return
    nonce = command.get("nonce")
    if not isinstance(nonce, str) or not re.fullmatch("[a-f0-9]{24}", nonce) or nonce == _last:
        return
    try:
        dev = uplink()
        if command.get("host") != identity(dev):
            return
        _last = nonce
        import fcntl
        with open("/run/digitsell-ipv6.lock", "a") as lock:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
            op = command["op"]
            if op == "disable":
                require_ipv4(panel)
                disable(dev)
            elif op == "resume":
                resume(dev)
            elif not OFF.exists():
                if op == "restore" and (original(dev) or {}).get("disable_ipv6"):
                    require_ipv4(panel)
                change(dev, op == "enable")
            else:
                raise ValueError()
        _error = ""
    except Exception:
        _error = "failed"
    _cache = (0, {})
