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

CONF = Path("/etc/sysctl.d/99-zz-digitsell-ipv6.conf")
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
                    managed=original(dev) is not None, ack=_last, error=_error)
    except Exception:
        data = dict(error="unsupported", ack=_last)
    _cache = time.monotonic() + 15, data
    return data


def apply(command):
    global _last, _error, _cache
    if not isinstance(command, dict) or command.get("op") not in ("enable", "restore"):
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
            change(dev, command["op"] == "enable")
        _error = ""
    except Exception:
        _error = "failed"
    _cache = (0, {})
