#!/usr/bin/env python3
"""
Digitsell Xray node - runs the official Xray-core for the XMPlus panel, in
place of the XMPlus node binary (XMPlusDev/XMPlus).

It speaks the panel's own node API, the one the XMPlus binary uses, so the
panel needs no change and servers are still edited in the panel:

  GET  /api/server/<node>          inbound settings (ETag, 304 when unchanged)
  GET  /api/subscriptions/<node>   the accounts that may use the node
  POST /api/traffic/<node>         usage per account since the last report
  POST /api/onlineip/<node>        the addresses each account is online from

Xray itself is the unmodified release from XTLS/Xray-core and runs as its own
service (digitsell-xray), so updating Xray is replacing one file, and this
agent restarting or being updated never drops a customer's connection:

  * the Xray config (/etc/digitsell-xray/xray.json) is generated from the
    panel; Xray is restarted only when a node's settings change;
  * accounts added or removed in the panel are added to / removed from the
    running Xray through its API (xray api adu / rmu) - no restart;
  * usage is read and reset from Xray's counters every minute and sent to
    the panel; what the panel did not accept is kept on disk and sent with
    the next report, so a panel outage loses no traffic;
  * the device limit (the panel's IP limit) is enforced here: addresses past
    an account's limit get a routing rule to the blackhole outbound;
  * TLS certificates come from Let's Encrypt through lego (http, tls or dns
    challenge, as the node's cert mode in the panel says) and are renewed
    here; Xray re-reads them by itself, again without a restart.

If the panel cannot be reached the last answers kept on disk are used, so a
reboot during a panel outage still brings every node up with its accounts.

Python 3.6+, standard library only. Configuration: /etc/digitsell-xray/agent.json
(written by install.sh; see README.md for every option).

Usage:
  xray-agent.py [run] [--config PATH]   the service
  xray-agent.py check                   ask the panel about every node, print what would run
  xray-agent.py render                  print the Xray config that would be generated
  xray-agent.py status                  what the running agent last saw
  xray-agent.py doctor                  check this server end to end
"""

import base64
import copy
import hashlib
import json
import os
import re
import shutil
import signal
import socket
import ssl
import struct
import subprocess
import sys
import tempfile
import threading
import time
import urllib.error
import urllib.parse
import urllib.request
import uuid as uuidlib

VERSION = "1.5.18"
GEMINI_OUTBOUND = "google-ai-ipv4"
GEMINI_RULE_PREFIX = "gemini-ipv4-n"
GEMINI_RELAY_USER = "gemini-egress-"
GEMINI_RELAY_TAG = "gemini-relay-n"
GEMINI_DOMAINS = (
    "gemini.google.com", "antigravity.google", "generativelanguage.googleapis.com",
    "aicode.googleapis.com", "cloudcode-pa.googleapis.com", "daily-cloudcode-pa.googleapis.com",
    "businessaicode.googleapis.com", "aiplatform.googleapis.com", "oauth2.googleapis.com",
)
GEMINI_DOMAIN_RULE = ["full:" + domain for domain in GEMINI_DOMAINS]


def gemini_relay_tag(source, target):
    return "%s%d-to-%d" % (GEMINI_RELAY_TAG, source, target)


def gemini_listener(spec):
    """Use a native TLS listener, preserving the node's existing client ports."""
    if spec["type"] != "vless" or spec["security"] != "tls" or spec["certmode"] == "none":
        return None
    if spec["proxy_protocol"] or spec["network"] not in ("ws", "raw"):
        return None
    if spec["network"] == "raw" and as_obj(spec["net"].get("header")).get("type") == "http":
        return None
    return next((variant for variant in profile_specs(spec) if variant["port"].isdigit()), None)


def vless_settings(peer, user, flat):
    endpoint = {"address": peer["address"], "port": peer["port"]}
    if flat:
        return dict(endpoint, **user)
    return {"vnext": [dict(endpoint, users=[user])]}


def gemini_peer_outbound(source, target, peer, flat=False):
    user = {"id": peer["key"], "encryption": "none"}
    if peer.get("flow"):
        user["flow"] = peer["flow"]
    stream = {"network": peer["network"], "security": "tls",
              "tlsSettings": {"serverName": peer["serverName"]}}
    if peer["network"] == "ws":
        stream["wsSettings"] = {"path": peer["path"]}
        if peer.get("host"):
            stream["wsSettings"]["host"] = peer["host"]
    return {"tag": gemini_relay_tag(source, target), "protocol": "vless",
            "settings": vless_settings(peer, user, flat),
            "streamSettings": stream}

# The installer ships this module beside the agent.
import importlib.util
_v6_path = os.path.join(os.path.dirname(__file__), "ipv6_control.py")
if not os.path.isfile(_v6_path):
    _v6_path = os.path.join(os.path.dirname(__file__), "..", "ipv6_control.py")
_v6_spec = importlib.util.spec_from_file_location("ipv6_control", _v6_path)
ipv6_control = importlib.util.module_from_spec(_v6_spec)
_v6_spec.loader.exec_module(ipv6_control)
_warp_spec = importlib.util.spec_from_file_location("warp_worker", os.path.join(os.path.dirname(__file__), "warp-worker.py"))
_warp_module = importlib.util.module_from_spec(_warp_spec)
_warp_spec.loader.exec_module(_warp_module)
WarpWorker = _warp_module.WarpWorker
_ag_spec = importlib.util.spec_from_file_location("adguard_worker", os.path.join(os.path.dirname(__file__), "adguard-worker.py"))
_ag_module = importlib.util.module_from_spec(_ag_spec)
_ag_spec.loader.exec_module(_ag_module)
AdguardWorker = _ag_module.AdguardWorker
WARP_PROXY = _warp_module.PROXY

def adguard_outbound():
    """Local AdGuard DNS. Freedom blocks private targets by default, so allow
    the loopback redirect target explicitly or every DNS query is blackholed."""
    return {"tag": "adguard-dns", "protocol": "freedom",
            "settings": {"redirect": "127.0.0.1:55353",
                         "finalRules": [{"action": "allow", "ip": ["geoip:private"]}]}}


ETC = "/etc/digitsell-xray"
LIB = "/usr/local/lib/digitsell-xray"
DEFAULT_CONFIG = ETC + "/agent.json"

DEFAULTS = {
    "panel": "",
    "key": "",
    "nodes": [],
    "timeout": 20,
    "interval": 60,
    "limit_interval": 15,
    "api": "127.0.0.1:10085",
    "xray": LIB + "/xray",
    "xray_config": ETC + "/xray.json",
    "state_dir": "/var/lib/digitsell-xray",
    "service": "digitsell-xray",
    "xray_manager": "systemd",
    "log_level": "warning",
    "access_log": "",
    "domain_strategy": "AsIs",
    "block_private": True,
    "block_bittorrent": False,
    "block_regex_file": "",
    "ip_limit": True,
    "sniffing_route_only": False,
    # behind a CDN the customer's address comes in X-Forwarded-For; Xray
    # believes it only when one of these headers (set by the CDN) is there too
    "trusted_xff": ["CF-Connecting-IP", "X-Real-IP", "True-Client-IP"],
    "policy": {},
    "dns": None,
    "cert": {},
}

CERT_DEFAULTS = {
    "email": "",
    "provider": "",
    "env": {},
    "dir": ETC + "/lego",
    "lego": LIB + "/lego",
    "self_dir": ETC + "/self-signed",
    "file": "",
    "key": "",
    "renew_days": 30,
}

# an address keeps its place under an account's device limit this long after
# its last connection closed, so a phone between two requests is not bumped
IP_GRACE = 120
# how often certificates are checked for renewal, and a failed issue retried
CERT_CHECK = 12 * 3600
CERT_RETRY = 600
# Xray restarts caused by API failures, at most one per this many seconds
RESTART_BACKOFF = 60
# how often the exit and Gemini handshake is polled, even inside a long sync interval
EXIT_POLL = 10

TRANSPORTS = {
    "ws": "ws", "websocket": "ws",
    "xhttp": "xhttp", "splithttp": "xhttp",
    "grpc": "grpc",
    "httpupgrade": "httpupgrade",
    "raw": "raw", "tcp": "raw",
    "kcp": "kcp", "mkcp": "kcp",
}
REMOVED_TRANSPORTS = {
    "h2": "HTTP/2 was removed from Xray - use xhttp",
    "h3": "HTTP/3 was removed from Xray - use xhttp",
    "http": "HTTP transport was removed from Xray - use xhttp",
    "quic": "QUIC was removed from Xray - use xhttp",
}
# xhttp settings the panel's network settings JSON may carry, passed to Xray as they are
XHTTP_KEYS = (
    "headers", "xPaddingBytes", "xPaddingObfsMode", "xPaddingKey", "xPaddingHeader",
    "xPaddingPlacement", "xPaddingMethod", "uplinkHTTPMethod", "sessionIDPlacement",
    "sessionIDKey", "sessionIDTable", "sessionIDLength", "seqPlacement", "seqKey",
    "uplinkDataPlacement", "uplinkDataKey", "uplinkChunkSize", "noSSEHeader",
    "scMaxEachPostBytes", "scMaxBufferedPosts", "scStreamUpServerSecs",
    "serverMaxHeaderBytes", "extra",
)
SS2022 = ("2022-blake3-aes-128-gcm", "2022-blake3-aes-256-gcm", "2022-blake3-chacha20-poly1305")
SS_AEAD = {
    "aes-128-gcm": "aes-128-gcm", "aead_aes_128_gcm": "aes-128-gcm",
    "aes-256-gcm": "aes-256-gcm", "aead_aes_256_gcm": "aes-256-gcm",
    "chacha20-poly1305": "chacha20-poly1305", "chacha20-ietf-poly1305": "chacha20-poly1305",
    "aead_chacha20_poly1305": "chacha20-poly1305",
    "xchacha20-poly1305": "xchacha20-poly1305", "xchacha20-ietf-poly1305": "xchacha20-poly1305",
    "none": "none", "plain": "none",
}
VISION = ("xtls-rprx-vision", "xtls-rprx-vision-udp443")


def log(*parts):
    print(time.strftime("%Y-%m-%d %H:%M:%S"), *parts, flush=True)


def as_obj(value):
    if isinstance(value, dict):
        return value
    if isinstance(value, str) and value.strip().startswith("{"):
        try:
            parsed = json.loads(value)
            return parsed if isinstance(parsed, dict) else {}
        except ValueError:
            return {}
    return {}


def as_bool(value):
    if isinstance(value, bool):
        return value
    if isinstance(value, (int, float)):
        return value != 0
    if isinstance(value, str):
        return value.strip().lower() in ("1", "true", "yes", "on")
    return False


def as_int(value, default=0):
    try:
        return int(value)
    except (TypeError, ValueError):
        try:
            return int(float(value))
        except (TypeError, ValueError):
            return default


def as_str(value):
    return "" if value is None else str(value).strip()


def as_list(value):
    if isinstance(value, list):
        return [as_str(v) for v in value if as_str(v)]
    if isinstance(value, str) and value.strip():
        return [v.strip() for v in value.split(",") if v.strip()]
    return []


def write_atomic(path, text, mode=0o600):
    folder = os.path.dirname(path) or "."
    os.makedirs(folder, exist_ok=True)
    handle, tmp = tempfile.mkstemp(dir=folder, prefix=".tmp-")
    try:
        with os.fdopen(handle, "w") as out:
            out.write(text)
        os.chmod(tmp, mode)
        os.replace(tmp, path)
    except BaseException:
        try:
            os.unlink(tmp)
        except OSError:
            pass
        raise


def dumps(data):
    return json.dumps(data, indent=2, ensure_ascii=False, sort_keys=False) + "\n"


def fingerprint(data):
    return hashlib.sha256(json.dumps(data, sort_keys=True, ensure_ascii=False).encode()).hexdigest()


# -------------------------------------------------------------------- config

def load_config(path):
    with open(path, "r") as handle:
        raw = json.load(handle)
    conf = dict(DEFAULTS)
    conf.update(raw)
    cert = dict(CERT_DEFAULTS)
    cert.update(raw.get("cert") or {})
    conf["cert"] = cert

    nodes = []
    for entry in conf.get("nodes") or []:
        node = {"id": entry} if not isinstance(entry, dict) else dict(entry)
        node["id"] = as_int(node.get("id"), 0)
        node.setdefault("panel", conf["panel"])
        node.setdefault("key", conf["key"])
        if node["id"] <= 0 or not node["panel"] or not node["key"]:
            raise SystemExit("agent.json: every node needs an id, and a panel and key (its own or the top-level one)")
        nodes.append(node)
    if not nodes:
        raise SystemExit("agent.json: no nodes - add the node ids from the panel to \"nodes\"")
    if len({n["id"] for n in nodes}) != len(nodes):
        raise SystemExit("agent.json: a node id is listed twice")
    conf["nodes"] = nodes
    conf["interval"] = max(15, as_int(conf["interval"], 60))
    conf["limit_interval"] = max(5, as_int(conf["limit_interval"], 15))
    return conf


# --------------------------------------------------------------------- panel

class PanelError(Exception):
    pass


class Panel:
    """The panel's node API, as the XMPlus binary calls it."""

    def __init__(self, base, key, timeout):
        self.base = base.rstrip("/")
        self.key = key
        self.timeout = timeout
        self.context = ssl.create_default_context()

    def call(self, method, path, body=None, etag=None):
        url = "%s%s?key=%s" % (self.base, path, urllib.parse.quote(self.key, safe=""))
        headers = {"User-Agent": "digitsell-xray/" + VERSION, "Accept": "application/json"}
        data = None
        if body is not None:
            data = json.dumps(body).encode("utf-8")
            headers["Content-Type"] = "application/json"
        if etag:
            headers["If-None-Match"] = etag
        request = urllib.request.Request(url, data=data, headers=headers, method=method)
        try:
            with urllib.request.urlopen(request, timeout=self.timeout, context=self.context) as response:
                return response.status, response.headers.get("ETag") or "", response.read()
        except urllib.error.HTTPError as error:
            if error.code == 304:
                return 304, etag or "", b""
            text = error.read().decode("utf-8", "replace")
            raise PanelError("%s %s: HTTP %d %s" % (method, path, error.code, text[:200].strip()))
        except (urllib.error.URLError, socket.timeout, OSError) as error:
            reason = getattr(error, "reason", error)
            raise PanelError("%s %s: %s" % (method, path, reason))

    def get_json(self, path, etag=None):
        status, new_etag, body = self.call("GET", path, etag=etag)
        if status == 304:
            return None, new_etag
        try:
            return json.loads(body.decode("utf-8", "replace")), new_etag
        except ValueError:
            snippet = body.decode("utf-8", "replace")[:200].strip()
            raise PanelError("GET %s: the panel did not answer JSON (wrong key or node id?): %s" % (path, snippet))

    def post(self, path, rows):
        self.call("POST", path, body={"data": rows})

    def patch_call(self, action, body):
        """An action of the Digitsell patch's endpoint (public/xmplus-patch.php).
        The key goes in a header, not in the URL, so it stays out of access logs.
        The endpoint answers 200 with {"ok": false} for most failures."""
        url = "%s/xmplus-patch.php?do=%s" % (self.base, urllib.parse.quote(action, safe="."))
        headers = {"User-Agent": "digitsell-xray/" + VERSION, "Accept": "application/json",
                   "Content-Type": "application/json", "X-Panel-Key": self.key}
        request = urllib.request.Request(url, data=json.dumps(body).encode("utf-8"), headers=headers, method="POST")
        try:
            with urllib.request.urlopen(request, timeout=self.timeout, context=self.context) as response:
                raw = response.read()
        except urllib.error.HTTPError as error:
            text = error.read().decode("utf-8", "replace")
            raise PanelError("%s: HTTP %d %s" % (action, error.code, text[:200].strip()))
        except (urllib.error.URLError, socket.timeout, OSError) as error:
            raise PanelError("%s: %s" % (action, getattr(error, "reason", error)))
        try:
            answer = json.loads(raw.decode("utf-8", "replace"))
        except ValueError:
            answer = None
        if not isinstance(answer, dict):
            raise PanelError("%s: the panel did not answer JSON - is the Digitsell patch 1.18.0 or later installed?" % action)
        if not answer.get("ok"):
            raise PanelError("%s: %s" % (action, as_str(answer.get("error")) or "refused"))
        return answer


# --------------------------------------------------------------- node parsing

class NodeError(Exception):
    pass


def parse_node(node_id, raw):
    """The panel's /api/server answer -> the settings this agent builds from."""
    srv = as_obj(raw.get("server")) if isinstance(raw, dict) else {}
    if not srv:
        raise NodeError("the panel's answer has no \"server\" (node %d)" % node_id)

    ntype = as_str(srv.get("type")).lower()
    if ntype not in ("vless", "vmess", "trojan", "shadowsocks"):
        raise NodeError("node type %r is not supported" % srv.get("type"))

    port = as_str(srv.get("listeningport"))
    if not re.match(r"^\d{1,5}(-\d{1,5})?$", port):
        raise NodeError("bad listening port %r (a port or a range like 20000-20100)" % port)

    net = as_obj(srv.get("networkSettings"))
    sec = as_obj(srv.get("securitySettings"))
    sock = as_obj(srv.get("socketSettings"))

    transport = as_str(net.get("transport")).lower() or "tcp"
    if transport in REMOVED_TRANSPORTS:
        raise NodeError(REMOVED_TRANSPORTS[transport])
    network = TRANSPORTS.get(transport)
    if not network:
        raise NodeError("unknown transport %r" % transport)

    security = as_str(srv.get("security")).lower() or "none"
    if security not in ("none", "tls", "reality"):
        raise NodeError("unknown security %r" % security)

    flow = as_str(net.get("flow")) or as_str(sec.get("flow"))
    if flow not in VISION:
        flow = ""

    spec = {
        "id": node_id,
        "tag": "n%d" % node_id,
        "type": ntype,
        "port": port,
        "listen": as_str(srv.get("listenip")),
        "network": network,
        "transport": transport,
        "net": net,
        "security": security,
        "sec": sec,
        "certmode": as_str(srv.get("certmode")).lower() or "none",
        "cert_domain": as_str(sec.get("serverName")),
        "cipher": as_str(srv.get("cipher")).lower(),
        "server_key": as_str(srv.get("server_key")),
        "sniffing": as_bool(srv.get("sniffing")),
        "send_through": as_str(srv.get("sendthrough")),
        "speedlimit": as_int(srv.get("speedlimit")),
        "flow": flow if ntype == "vless" else "",
        "proxy_protocol": as_bool(net.get("acceptProxyProtocol")),
        "sock": sock if as_bool(sock.get("useSocket")) else {},
        "rules": [],
        "bad_rules": [],
        "relay": None,
    }

    if security == "tls" and spec["certmode"] != "none" and not spec["cert_domain"]:
        raise NodeError("TLS is on but the certificate domain (serverName) is empty")
    if security == "reality":
        if not as_str(sec.get("privatekey")):
            raise NodeError("REALITY needs a private key (privatekey)")
        if not as_list(sec.get("serverNames")):
            raise NodeError("REALITY needs serverNames")
    if ntype == "shadowsocks":
        if network != "raw":
            raise NodeError("Shadowsocks with a plugin / non-tcp transport is not supported")
        if spec["cipher"] in SS2022:
            if not spec["server_key"]:
                raise NodeError("Shadowsocks 2022 needs the server key")
        elif spec["cipher"] not in SS_AEAD:
            raise NodeError("Shadowsocks cipher %r is not supported by Xray" % spec["cipher"])

    for rule in raw.get("rules") or []:
        pattern = as_str(as_obj(rule).get("regex")) if isinstance(rule, dict) else ""
        if not pattern:
            continue
        try:
            re.compile(pattern)
        except re.error:
            spec["bad_rules"].append(pattern)
            continue
        spec["rules"].append(pattern)

    if as_bool(raw.get("relay")):
        spec["relay"] = parse_relay(node_id, as_obj(raw.get("relay_server")))
    billing = as_obj(raw.get('profile_billing'))
    if billing.get('enabled'):
        revision = as_str(billing.get('revision'))
        ports = as_obj(billing.get('ports'))
        values = [as_int(ports.get(str(slot))) for slot in (1, 2)]
        if not re.fullmatch(r'[a-f0-9]{64}', revision) or any(p < 1 or p > 65535 for p in values) or values[0] == values[1]:
            raise NodeError('invalid subscription-profile ports or billing revision')
        spec['profile_billing'] = billing
    return spec


def parse_relay(node_id, rs):
    rtype = as_str(rs.get("type")).lower()
    if rtype not in ("vless", "vmess", "trojan", "shadowsocks"):
        raise NodeError("relay type %r is not supported" % rs.get("type"))
    net = as_obj(rs.get("networkSettings"))
    sec = as_obj(rs.get("securitySettings"))
    transport = as_str(net.get("transport")).lower() or "tcp"
    if transport in REMOVED_TRANSPORTS:
        raise NodeError("relay: " + REMOVED_TRANSPORTS[transport])
    network = TRANSPORTS.get(transport)
    if not network:
        raise NodeError("relay: unknown transport %r" % transport)
    address = as_str(rs.get("address")) or as_str(rs.get("ip"))
    port = as_int(rs.get("listeningport"))
    if not address or not 0 < port < 65536:
        raise NodeError("relay server needs an address and a port")
    flow = as_str(net.get("flow"))
    return {
        "id": as_int(rs.get("serverid")) or as_int(rs.get("id")),
        "type": rtype,
        "address": address,
        "port": port,
        "network": network,
        "net": net,
        "security": as_str(rs.get("security")).lower() or "none",
        "sec": sec,
        "cipher": as_str(rs.get("cipher")).lower(),
        "server_key": as_str(rs.get("server_key")),
        "flow": flow if (flow in VISION and network == "raw" and rtype == "vless") else "",
        "send_through": as_str(rs.get("sendthrough")),
    }


def node_warnings(spec):
    notes = []
    if spec["network"] == "ws":
        notes.append("WebSocket works, but Xray marks it deprecated (the warning in the log) - xhttp is the replacement")
    if spec["network"] == "grpc":
        notes.append("gRPC works, but Xray marks it deprecated - xhttp is the replacement")
    if spec["network"] == "httpupgrade":
        notes.append("HTTPUpgrade works, but Xray marks it deprecated - xhttp is the replacement")
    if spec["network"] == "kcp" and (as_str(spec["net"].get("seed")) or as_obj(spec["net"].get("header")).get("type") not in (None, "", "none")):
        notes.append("mKCP seed / header are ignored by current Xray (moved to finalmask) - clients using them will not connect")
    if spec["network"] == "xhttp" and "?" in as_str(spec["net"].get("path")):
        notes.append("xhttp path has a query (%s) - '?ed=' is for WebSocket only, remove it" % as_str(spec["net"].get("path")))
    if spec["security"] == "tls" and as_bool(spec["sec"].get("allowInsecure")):
        notes.append("allowInsecure is on: current Xray clients refuse links with it (the option was removed) - turn it off, the certificate is real")
    for pattern in spec.get("bad_rules") or []:
        notes.append("block rule %r skipped - not a valid regular expression" % pattern)
    if spec["speedlimit"] and not spec.get("profile_billing") and "-" in spec["port"]:
        notes.append("aggregate speed limits require a single listening port or split profiles")
    if spec["security"] == "none" and spec["type"] in ("vless", "trojan") and spec["network"] not in ("ws", "xhttp", "grpc", "httpupgrade"):
        notes.append("%s without TLS or REALITY sends everything readable" % spec["type"])
    return notes


# ------------------------------------------------------------------- clients

def user_email(node_id, sub):
    return "n%d|%s|%d" % (node_id, as_str(sub.get("email")), as_int(sub.get("id")))


def profile_identity(email):
    parts = email.split('|')
    if len(parts) >= 4:
        match = re.fullmatch(r'p([12]):([a-f0-9]{64})', parts[1])
        if match:
            return '|'.join([parts[0]] + parts[2:]), int(match.group(1)), match.group(2)
    return email, None, None


def profile_email(email, spec):
    slot = spec.get('profile')
    if not slot:
        return email
    parts = email.split('|')
    return '|'.join([parts[0], 'p%d:%s' % (slot, spec['profile_revision'])] + parts[1:])


def port_speed_rules(specs):
    rules = []
    for _, spec in sorted(specs.items()):
        billing = spec.get("profile_billing") or {}
        if billing.get("enabled"):
            # A zero or unset split cap never inherits the native node limit.
            limits = [(int(billing["ports"][slot]), billing.get("speeds", {}).get(slot, 0))
                      for slot in ("1", "2")]
        elif spec.get("speedlimit", 0) > 0 and str(spec["port"]).isdigit():
            limits = [(int(spec["port"]), spec["speedlimit"])]
        else:
            continue
        proto = "udp" if spec.get("network") == "kcp" else "tcp"
        if spec.get("type") == "shadowsocks":
            proto = "{ tcp, udp }"
        for port, speed in limits:
            if type(speed) is not int or not 0 <= speed <= 1000000 or not 1 <= port <= 65535:
                raise ValueError("invalid port speed settings")
            if not speed:
                continue
            # One bucket per direction across both IP families. Exclude outgoing
            # connections that happen to use the same local ephemeral port.
            for hook, direction, field in (("input", "original", "dport"), ("output", "reply", "sport")):
                rules.append("add rule inet digitsell_xray_speed %s ct direction %s meta l4proto %s "
                             "th %s %d limit rate over %d bytes/second burst %d bytes counter drop"
                             % (hook, direction, proto, field, port, speed * 125000, max(65536, speed * 6250)))
    return rules


def sync_port_speeds(specs, previous):
    rules = port_speed_rules(specs)
    nft = shutil.which("nft")
    if not nft:
        if rules or previous:
            raise RuntimeError("nftables is required for port speed limits")
        return []
    def run(*args, **kwargs):
        result = subprocess.run([nft, *args], stdout=subprocess.PIPE, stderr=subprocess.PIPE,
                                universal_newlines=True, timeout=5, **kwargs)
        if result.returncode:
            raise RuntimeError(result.stderr[:300])
        return result.stdout
    table = "inet digitsell_xray_speed"
    if not rules and previous == []:
        return []
    exists = "table " + table in run("list", "tables").splitlines()
    if exists and previous == rules and rules:
        return rules
    batch = ["delete table " + table] if exists else []
    if rules:
        batch.append("add table " + table)
        for hook in ("input", "output"):
            batch.append("add chain %s %s { type filter hook %s priority 10; policy accept; }" % (table, hook, hook))
        batch.extend(rules)
    if batch:
        run("-f", "-", input="\n".join(batch) + "\n")
    return rules


def profile_specs(spec):
    billing = spec.get('profile_billing') or {}
    if not billing.get('enabled'):
        return [spec]
    result = []
    for slot in (1, 2):
        item = dict(spec, profile=slot, profile_revision=billing['revision'])
        item['tag'] = spec['tag'] + 'p%d' % slot
        item['port'] = str(billing['ports'][str(slot)])
        result.append(item)
    return result


def profile_clients(clients, spec):
    return [dict(client, email=profile_email(client['email'], spec)) for client in clients]


def profile_rules(rules, specs):
    result = copy.deepcopy(rules)
    tags = {spec['tag']: [p['tag'] for p in profile_specs(spec)] for spec in specs.values()}
    for rule in result:
        if 'inboundTag' in rule:
            rule['inboundTag'] = [tag for old in rule['inboundTag'] for tag in tags.get(old, [old])]
        if 'user' in rule:
            users = []
            for email in rule['user']:
                node, _ = email_node_uid(email)
                variants = profile_specs(specs[node]) if node in specs else [{}]
                users.extend(profile_email(email, variant) for variant in variants)
            rule['user'] = users
    return result


def email_node_uid(email):
    parts = email.split("|")
    if len(parts) < 3 or not parts[0].startswith("n"):
        return None, None
    node, uid = as_int(parts[0][1:], 0), as_int(parts[-1], 0)
    if node <= 0 or uid <= 0:
        return None, None
    return node, uid


def ss2022_user_key(passwd, method):
    raw = passwd.encode("utf-8")
    size = 16 if method == "2022-blake3-aes-128-gcm" else 32
    if len(raw) < size:
        return None
    return base64.b64encode(raw[:size]).decode()


def make_client(spec, sub, email):
    kind = spec["type"]
    uuid = as_str(sub.get("uuid"))
    if kind in ("vless", "vmess", "trojan") and not uuid:
        return None
    if kind == "vless":
        client = {"id": uuid, "email": email}
        if spec["flow"]:
            client["flow"] = spec["flow"]
        return client
    if kind == "vmess":
        return {"id": uuid, "email": email}
    if kind == "trojan":
        return {"password": uuid, "email": email}
    passwd = as_str(sub.get("passwd"))
    if spec["cipher"] in SS2022:
        key = ss2022_user_key(passwd, spec["cipher"])
        return {"password": key, "email": email} if key else None
    if not passwd:
        return None
    return {"password": passwd, "method": SS_AEAD[spec["cipher"]], "email": email}


def placeholder_client(spec):
    """Shadowsocks wants at least one account; this one nobody knows."""
    try:
        with open("/etc/machine-id") as handle:
            seed = handle.read().strip()
    except OSError:
        seed = socket.gethostname()
    secret = hashlib.sha256(("digitsell-xray|%s|%s" % (seed, spec["tag"])).encode()).digest()
    email = "%s|placeholder|0" % spec["tag"]
    if spec["cipher"] in SS2022:
        size = 16 if spec["cipher"] == "2022-blake3-aes-128-gcm" else 32
        return {"password": base64.b64encode(secret[:size]).decode(), "email": email}
    return {"password": secret.hex(), "method": SS_AEAD[spec["cipher"]], "email": email}


def select_users(spec, subs, last_online):
    """Accounts for this node, with the panel's device limit applied the way
    XMPlus applies it: `ipcount` is what the account has online on every node,
    so what is left for this node is iplimit - ipcount + what it had here at
    the last report; an account with nothing left is not let on at all."""
    clients, limits = {}, {}
    for sub in subs:
        if not isinstance(sub, dict):
            continue
        uid = as_int(sub.get("id"))
        if uid <= 0:
            continue
        limit = as_int(sub.get("iplimit"))
        count = as_int(sub.get("ipcount"))
        if limit > 0 and count > 0:
            here = last_online.get(uid, 0)
            left = limit - count + here
            if left > 0:
                limit = left
            elif here > 0:
                limit = here
            else:
                continue
        email = user_email(spec["id"], sub)
        client = make_client(spec, sub, email)
        if client is None:
            continue
        clients[email] = client
        limits[email] = max(0, limit)
    return clients, limits


# ------------------------------------------------------------- xray config

def port_value(port):
    return int(port) if "-" not in port else port


def sockopt_for(spec):
    opt = {}
    if spec.get("proxy_protocol"):
        opt["acceptProxyProtocol"] = True
    sock = spec.get("sock") or {}
    for key, name in (("tcpKeepAliveInterval", "tcpKeepAliveInterval"), ("tcpKeepAliveIdle", "tcpKeepAliveIdle"),
                      ("tcpUserTimeout", "tcpUserTimeout"), ("tcpMaxSeg", "tcpMaxSeg"),
                      ("tcpWindowClamp", "tcpWindowClamp")):
        value = as_int(sock.get(key))
        if value > 0:
            opt[name] = value
    if as_bool(sock.get("tcpMptcp")):
        opt["tcpMptcp"] = True
    return opt


def transport_settings(network, net, server):
    path = as_str(net.get("path")) or "/"
    host = as_str(net.get("host"))
    if network == "ws":
        ws = {"path": path}
        if host:
            ws["host"] = host
        heartbeat = as_int(net.get("heartbeatperiod"))
        if heartbeat > 0:
            ws["heartbeatPeriod"] = heartbeat
        return "wsSettings", ws
    if network == "httpupgrade":
        hu = {"path": path}
        if host:
            hu["host"] = host
        return "httpupgradeSettings", hu
    if network == "xhttp":
        xh = {"path": path, "mode": as_str(net.get("mode")) or "auto"}
        if host:
            xh["host"] = host
        for key in XHTTP_KEYS:
            if key in net and net[key] not in (None, ""):
                xh[key] = net[key]
        if not server and as_bool(net.get("noGRPCHeader")):
            xh["noGRPCHeader"] = True
        return "xhttpSettings", xh
    if network == "grpc":
        grpc = {"serviceName": as_str(net.get("serviceName"))}
        if not server and as_str(net.get("authority")):
            grpc["authority"] = as_str(net.get("authority"))
        return "grpcSettings", grpc
    if network == "raw":
        header = as_obj(net.get("header"))
        if as_str(header.get("type")).lower() == "http":
            request = as_obj(header.get("request"))
            paths = request.get("path") or "/"
            return "rawSettings", {"header": {"type": "http", "request": {"path": paths if isinstance(paths, list) else [as_str(paths)]}}}
        return "rawSettings", {}
    if network == "kcp":
        return "kcpSettings", {}
    return None, None


def short_ids(value):
    ids = [as_str(v) for v in value] if isinstance(value, list) else as_list(value)
    return ids or [""]


def build_inbound(spec, clients, cert, fallbacks=None, trusted_xff=None):
    kind = spec["type"]
    if spec["network"] != "raw":
        fallbacks = None  # Xray takes fallbacks on raw TCP only
    clients = list(clients)
    if kind == "vless":
        settings = {"clients": clients, "decryption": "none"}
        if fallbacks:
            settings["fallbacks"] = fallbacks
    elif kind == "vmess":
        settings = {"clients": clients}
    elif kind == "trojan":
        settings = {"clients": clients}
        if fallbacks:
            settings["fallbacks"] = fallbacks
    else:
        if not clients:
            clients = [placeholder_client(spec)]
        settings = {"clients": clients, "network": "tcp,udp"}
        if spec["cipher"] in SS2022:
            settings["method"] = spec["cipher"]
            settings["password"] = spec["server_key"]

    stream = {"network": spec["network"]}
    field, value = transport_settings(spec["network"], spec["net"], server=True)
    if field and value:
        stream[field] = value

    sec = spec["sec"]
    if spec["security"] == "tls" and spec["certmode"] != "none" and cert:
        tls = {
            "certificates": [{"certificateFile": cert[0], "keyFile": cert[1]}],
            "rejectUnknownSni": as_bool(sec.get("rejectUnknownSni")),
        }
        curves = as_list(sec.get("curvepreferences"))
        if curves:
            tls["curvePreferences"] = curves
        alpn = as_list(sec.get("alpn"))
        if alpn:
            tls["alpn"] = alpn
        stream["security"] = "tls"
        stream["tlsSettings"] = tls
    elif spec["security"] == "reality":
        target = sec.get("dest") if sec.get("dest") not in (None, "") else sec.get("target")
        reality = {
            "show": as_bool(sec.get("show")),
            "target": target if isinstance(target, int) else as_str(target),
            "xver": as_int(sec.get("proxyprotocol")),
            "serverNames": as_list(sec.get("serverNames")),
            "privateKey": as_str(sec.get("privatekey")),
            "shortIds": short_ids(sec.get("shortids")),
        }
        for key, name in (("minclientver", "minClientVer"), ("maxclientver", "maxClientVer")):
            if as_str(sec.get(key)):
                reality[name] = as_str(sec.get(key))
        if as_int(sec.get("maxtimediff")) > 0:
            reality["maxTimeDiff"] = as_int(sec.get("maxtimediff"))
        stream["security"] = "reality"
        stream["realitySettings"] = reality

    sockopt = sockopt_for(spec)
    if trusted_xff and spec["network"] in ("ws", "xhttp", "httpupgrade", "grpc"):
        sockopt["trustedXForwardedFor"] = list(trusted_xff)
    if sockopt:
        stream["sockopt"] = sockopt

    inbound = {
        "tag": spec["tag"],
        "port": port_value(spec["port"]),
        "protocol": kind,
        "settings": settings,
        "streamSettings": stream,
        "sniffing": {
            "enabled": spec["sniffing"],
            "destOverride": ["http", "tls", "quic"],
        },
    }
    if spec["listen"]:
        inbound["listen"] = spec["listen"]
    return inbound


def relay_outbound(spec, sub, email, flat=False):
    """The relay (chain) outbound for one account: the next node, logged in
    as that same account, the way XMPlus builds it."""
    relay = spec["relay"]
    uuid = as_str(sub.get("uuid"))
    passwd = as_str(sub.get("passwd"))
    kind = relay["type"]
    if kind == "vless":
        user = {"id": uuid, "encryption": "none"}
        if relay["flow"]:
            user["flow"] = relay["flow"]
        settings = vless_settings(relay, user, flat)
    elif kind == "vmess":
        settings = {"vnext": [{"address": relay["address"], "port": relay["port"], "users": [{"id": uuid, "security": "auto"}]}]}
    elif kind == "trojan":
        settings = {"servers": [{"address": relay["address"], "port": relay["port"], "password": uuid}]}
    else:
        if relay["cipher"] in SS2022:
            key = ss2022_user_key(passwd, relay["cipher"])
            if not key:
                return None
            password = "%s:%s" % (relay["server_key"], key)
        else:
            password = passwd
        settings = {"servers": [{"address": relay["address"], "port": relay["port"], "method": relay["cipher"],
                                 "password": password, "uot": True}]}

    stream = {"network": relay["network"]}
    field, value = transport_settings(relay["network"], relay["net"], server=False)
    if field and value:
        stream[field] = value
    sec = relay["sec"]
    host = as_str(relay["net"].get("host"))
    if relay["security"] == "tls":
        tls = {"serverName": as_str(sec.get("serverName")) or host or relay["address"]}
        if as_str(sec.get("fingerprint")):
            tls["fingerprint"] = as_str(sec.get("fingerprint"))
        stream["security"] = "tls"
        stream["tlsSettings"] = tls
    elif relay["security"] == "reality":
        stream["security"] = "reality"
        stream["realitySettings"] = {
            "serverName": as_str(sec.get("serverName")),
            "publicKey": as_str(sec.get("publickey")),
            "shortId": as_str(sec.get("shortid")),
            "spiderX": as_str(sec.get("spiderx")),
            "fingerprint": as_str(sec.get("fingerprint")) or "chrome",
        }

    tag = relay_tag(spec, email)
    outbound = {"tag": tag, "protocol": kind, "settings": settings, "streamSettings": stream}
    if relay["send_through"] or spec["send_through"]:
        outbound["sendThrough"] = relay["send_through"] or spec["send_through"]
    return outbound


def relay_tag(spec, email):
    _, uid = email_node_uid(email)
    return "relay-%s-%d" % (spec["tag"], uid or 0)


TOR_GEO_NODES = "/etc/tor-geo/nodes"


def exit_proxy(node):
    """Where a node's traffic leaves, from its agent.json entry:
    "tor": "<name>" - a tor-geo node on this server (github.com/m0000hamad/tor-multi-location),
    "proxy": "socks5://[user:pass@]host:port" - any SOCKS5 proxy.
    Returns (host, port, user, password), None for neither, ValueError if unusable."""
    tor = as_str(node.get("tor"))
    if tor:
        path = os.path.join(TOR_GEO_NODES, tor + ".torrc")
        try:
            with open(path, "r") as handle:
                for line in handle:
                    match = re.match(r"\s*SocksPort\s+(?:([0-9.]+):)?([0-9]+)", line)
                    if match:
                        host = match.group(1) or "127.0.0.1"
                        return ("127.0.0.1" if host == "0.0.0.0" else host), int(match.group(2)), "", ""
        except OSError:
            raise ValueError("tor-geo node %r not found (%s; see 'tor-geo list')" % (tor, path))
        raise ValueError("no SocksPort in %s" % path)
    proxy = as_str(node.get("proxy"))
    if proxy:
        url = urllib.parse.urlsplit(proxy)
        try:
            port = url.port
        except ValueError:
            port = None
        if url.scheme not in ("socks", "socks5", "socks5h") or not url.hostname or not port:
            raise ValueError("proxy %r is not socks5://host:port" % proxy)
        return (url.hostname, port, urllib.parse.unquote(url.username or ""),
                urllib.parse.unquote(url.password or ""))
    return None


def exit_tags_of(outbounds):
    return {o["tag"] for o in outbounds if o.get("tag", "").startswith("exit-")}


# ----------------------------------------------- exit location from the panel

TORGEO_BIN = "/usr/local/bin/tor-geo"
TORGEO_URL = "https://raw.githubusercontent.com/m0000hamad/tor-multi-location/main/tor-geo.sh"
ONIONOO_EXITS = "https://onionoo.torproject.org/details?type=relay&running=true&flag=Exit&fields=country"
TOREXIT_TICK = 30           # seconds between rounds of the background worker
TOREXIT_PROBE_EVERY = 60    # how often each Tor exit in use or wanted is tried
TOREXIT_INFO_EVERY = 1800   # country list and the server's own IP
TOREXIT_RETRY = 600         # wait after a failed install or a country that would not start
TOREXIT_ROTATE_WAIT = 300   # how long a restarted Tor node gets to bootstrap before the new IP is given up on


def country_code(value):
    value = as_str(value).strip().lower()
    return value if re.match(r"^[a-z]{2}$", value) else ""


def torgeo_nodes():
    """tor-geo node name -> its country, read from the torrc files tor-geo writes."""
    found = {}
    try:
        names = sorted(os.listdir(TOR_GEO_NODES))
    except OSError:
        return found
    for file_name in names:
        if not file_name.endswith(".torrc"):
            continue
        country = ""
        try:
            with open(os.path.join(TOR_GEO_NODES, file_name), "r") as handle:
                for line in handle:
                    match = re.match(r"#\s*country:\s*([a-z]{2})\s*$", line)
                    if match:
                        country = match.group(1)
                        break
        except OSError:
            continue
        found[file_name[:-len(".torrc")]] = country
    return found


def recv_exact(sock, size):
    data = b""
    while len(data) < size:
        chunk = sock.recv(size - len(data))
        if not chunk:
            raise OSError("connection closed")
        data += chunk
    return data


def socks_exit_ip(host, port, timeout=25):
    """The public address a SOCKS5 proxy's traffic comes from, asked of
    https://api.ipify.org through it. Raises OSError when it does not work."""
    target = b"api.ipify.org"
    sock = socket.create_connection((host, port), timeout=timeout)
    try:
        sock.settimeout(timeout)
        sock.sendall(b"\x05\x01\x00")
        if recv_exact(sock, 2) != b"\x05\x00":
            raise OSError("the SOCKS5 proxy refused the greeting")
        sock.sendall(b"\x05\x01\x00\x03" + bytes([len(target)]) + target + struct.pack(">H", 443))
        head = recv_exact(sock, 4)
        if head[1] != 0:
            raise OSError("no route through the exit (SOCKS5 reply %d)" % head[1])
        if head[3] == 1:
            recv_exact(sock, 4 + 2)
        elif head[3] == 4:
            recv_exact(sock, 16 + 2)
        else:
            recv_exact(sock, recv_exact(sock, 1)[0] + 2)
        tls = ssl.create_default_context().wrap_socket(sock, server_hostname="api.ipify.org")
        tls.sendall(b"GET / HTTP/1.1\r\nHost: api.ipify.org\r\nUser-Agent: digitsell-xray\r\nConnection: close\r\n\r\n")
        data = b""
        while len(data) < 8192:
            chunk = tls.recv(4096)
            if not chunk:
                break
            data += chunk
        body = data.split(b"\r\n\r\n", 1)[-1].decode("ascii", "replace").strip()
        if not re.match(r"^[0-9a-fA-F:.]{3,45}$", body):
            raise OSError("unexpected answer from api.ipify.org")
        return body
    finally:
        sock.close()


def short_error(text, limit=300):
    lines = [l.strip() for l in as_str(text).splitlines() if l.strip()]
    return (lines[-1] if lines else "")[:limit]


class TorExit(threading.Thread):
    """Carries out the exit countries the panel asks for, in the background:
    installs tor-geo the first time a country is wanted, starts one tor-geo
    node per wanted country, tries every exit in use, lists the countries this
    server can offer, and removes the tor-geo nodes it started once no server
    wants them any more. Slow work (apt, Tor bootstrapping) never holds up the
    agent's main loop, which only reads what this thread found."""

    def __init__(self, agent):
        super().__init__(name="torexit", daemon=True)
        self.agent = agent
        self.lock = threading.Lock()
        self.wake = threading.Event()
        self.wanted = set()          # countries some node wants
        self.keep = set()            # tor-geo nodes in use or named in agent.json
        self.targets_known = False   # nothing is added or removed before the first set_targets
        self.created = list(agent.state.get("torexit_created") or [])
        self.version = ""
        self.busy = ""
        self.error = ""
        self.countries = []          # [[cc, exits], ...], most exits first
        self.countries_at = 0
        self.server_ip = ""
        self.info_at = 0
        self.probes = {}             # name -> {"ip", "ok", "at", "error"}
        self.install_failed_at = 0
        self.add_failed = {}         # cc -> (error, time)
        self.rotate_req = {}         # node id -> (tor-geo node name, request time from the panel)
        self.rotations = {}          # node id -> {"at", "state", "old_ip", "new_ip", "error"}

    # ------------------------------------------------ main thread interface

    def set_targets(self, wanted, keep):
        with self.lock:
            changed = wanted != self.wanted or not self.targets_known
            self.wanted, self.keep = set(wanted), set(keep)
            self.targets_known = True
        if changed:
            self.wake.set()

    def request_rotate(self, node_id, name, at):
        with self.lock:
            if self.rotate_req.get(node_id) == (name, at):
                return
            self.rotate_req[node_id] = (name, at)
        self.wake.set()

    def rotation_report(self, node_id):
        record = self.rotations.get(node_id)
        return dict(record) if record else None

    def created_names(self):
        with self.lock:
            return list(self.created)

    def usable(self, country):
        """A tor-geo node for this country whose exit answered, or ''."""
        nodes = torgeo_nodes()
        names = [n for n in sorted(nodes) if nodes[n] == country]
        for name in names:
            probe = self.probes.get(name)
            if probe and probe.get("ok"):
                return name
        return ""

    STATES = {
        "installing": "installing tor-geo",
        "install_wait": "waiting to install tor-geo",
        "install_failed": "tor-geo install failed, retrying",
        "starting": "starting Tor",
        "start_wait": "waiting to start Tor",
        "start_failed": "Tor did not start, retrying",
        "connecting": "Tor is connecting",
    }

    def state_of(self, country):
        """Why a wanted country is not in use yet: (code, detail). The panel
        words the code in its own language; the detail is the raw reason."""
        if self.busy == "installing tor-geo":
            return "installing", ""
        if self.busy == "starting Tor for %s" % country:
            return "starting", ""
        failed = self.add_failed.get(country)
        if failed:
            return "start_failed", failed[0]
        if not os.path.isfile(TORGEO_BIN):
            if self.install_failed_at:
                return "install_failed", self.error
            return "install_wait", ""
        nodes = torgeo_nodes()
        names = [n for n in nodes if nodes[n] == country]
        if not names:
            return "start_wait", ""
        return "connecting", (self.probes.get(names[0]) or {}).get("error", "")

    def describe(self, country):
        code, detail = self.state_of(country)
        return self.STATES[code] + (" (%s)" % detail if detail else "")

    # ----------------------------------------------------- worker thread

    def run(self):
        while self.agent.running:
            try:
                self.tick()
            except Exception as error:  # the worker must outlive any one round
                self.error = short_error(str(error))
                log("exit locations: %s" % error)
            self.busy = ""
            self.wake.wait(TOREXIT_TICK)
            self.wake.clear()

    def tick(self):
        with self.lock:
            wanted, keep, known = set(self.wanted), set(self.keep), self.targets_known

        # the country list first: the admin needs it before anything is chosen
        if time.time() - self.info_at >= TOREXIT_INFO_EVERY:
            self.refresh_info()
        # until the main loop has said what is wanted and in use, an empty set
        # means "not known yet", and acting on it would remove nodes in use
        if not known:
            return

        if wanted and not os.path.isfile(TORGEO_BIN):
            if time.time() - self.install_failed_at < TOREXIT_RETRY:
                return
            if not self.install():
                return
            self.version = ""
            self.info_at = 0  # count the countries again, now from tor-geo
        if not os.path.isfile(TORGEO_BIN):
            self.version = ""
            return
        if not self.version:
            self.version = short_error(self.run_torgeo(["version"], 30)[1], 20)

        nodes = torgeo_nodes()
        for country in sorted(wanted):
            if country in nodes.values():
                continue
            failed = self.add_failed.get(country)
            if failed and time.time() - failed[1] < TOREXIT_RETRY:
                continue
            self.add(country)
        nodes = torgeo_nodes()
        self.probe_round(nodes, wanted, keep)
        self.do_rotations()
        self.remove_unused(nodes, wanted, keep)

    def run_torgeo(self, args, timeout):
        try:
            done = subprocess.run([TORGEO_BIN] + args, stdout=subprocess.PIPE, stderr=subprocess.STDOUT,
                                  universal_newlines=True, timeout=timeout, env=dict(os.environ, TERM="dumb"))
            return done.returncode, done.stdout
        except subprocess.TimeoutExpired:
            return 124, "tor-geo %s did not finish within %ds" % (" ".join(args), timeout)
        except OSError as error:
            return 127, str(error)

    def install(self):
        self.busy = "installing tor-geo"
        log("exit locations: installing tor-geo from %s" % TORGEO_URL)
        handle, path = tempfile.mkstemp(prefix="tor-geo-", suffix=".sh")
        os.close(handle)
        try:
            request = urllib.request.Request(TORGEO_URL, headers={"User-Agent": "digitsell-xray/" + VERSION})
            with urllib.request.urlopen(request, timeout=60, context=ssl.create_default_context()) as response:
                script = response.read()
            if not script.startswith(b"#!"):
                raise OSError("the downloaded tor-geo script is not a shell script")
            with open(path, "wb") as out:
                out.write(script)
            done = subprocess.run(["bash", path, "install"], stdout=subprocess.PIPE, stderr=subprocess.STDOUT,
                                  universal_newlines=True, timeout=1800, env=dict(os.environ, TERM="dumb"))
            if done.returncode != 0 or not os.path.isfile(TORGEO_BIN):
                raise OSError(short_error(done.stdout) or "tor-geo install exited with %d" % done.returncode)
        except (OSError, ValueError, urllib.error.URLError, subprocess.TimeoutExpired) as error:
            self.install_failed_at = time.time()
            self.error = short_error(getattr(error, "reason", error))
            log("exit locations: tor-geo install failed: %s" % self.error)
            return False
        finally:
            try:
                os.unlink(path)
            except OSError:
                pass
        self.install_failed_at = 0
        self.error = ""
        log("exit locations: tor-geo installed")
        return True

    def add(self, country):
        self.busy = "starting Tor for %s" % country
        log("exit locations: adding a tor-geo node for %s" % country)
        before = set(torgeo_nodes())
        code, out = self.run_torgeo(["add", country], 900)
        new = [n for n, c in torgeo_nodes().items() if c == country and n not in before]
        if not new:
            reason = short_error(out) or "tor-geo add exited with %d" % code
            self.add_failed[country] = (reason, time.time())
            log("exit locations: %s did not start: %s" % (country, reason))
            return
        self.add_failed.pop(country, None)
        with self.lock:
            for name in new:
                if name not in self.created:
                    self.created.append(name)

    def probe_round(self, nodes, wanted, keep):
        now = time.time()
        probes = dict(self.probes)
        for name, country in nodes.items():
            if country not in wanted and name not in keep:
                probes.pop(name, None)
                continue
            last = probes.get(name)
            if last and now - last["at"] < TOREXIT_PROBE_EVERY:
                continue
            try:
                host, port, _, _ = exit_proxy({"tor": name})
                ip = socks_exit_ip(host, port)
                probes[name] = {"ip": ip, "ok": True, "at": now, "error": ""}
            except (OSError, ValueError, ssl.SSLError) as error:
                probes[name] = {"ip": (last or {}).get("ip", ""), "ok": False, "at": now,
                                "error": short_error(str(error), 120)}
        for name in list(probes):
            if name not in nodes:
                probes.pop(name)
        self.probes = probes

    def do_rotations(self):
        """A new exit IP, asked for in the panel: restart the country's tor-geo
        node (new circuits), then wait for its next probe to answer and report
        the old and the new IP. A request is done once, whatever the outcome."""
        with self.lock:
            requests = dict(self.rotate_req)
        handled = self.agent.state.setdefault("torexit_rotated", {})
        for node_id, (name, at) in requests.items():
            if as_int(handled.get(str(node_id))) >= at:
                continue
            record = self.rotations.get(node_id)
            if not record or record["at"] != at:
                old_ip = (self.probes.get(name) or {}).get("ip", "")
                record = {"at": at, "state": "restarting", "name": name, "old_ip": old_ip, "new_ip": "", "error": ""}
                self.rotations[node_id] = record
                self.busy = "restarting Tor node %s for a new IP" % name
                log("exit locations: new IP for node %d, restarting tor-geo node %s" % (node_id, name))
                code, out = self.run_torgeo(["rotate", name], 120)
                if code != 0:
                    record.update(state="failed", error=short_error(out) or "tor-geo rotate exited with %d" % code)
                    handled[str(node_id)] = at
                    continue
                record.update(state="waiting", restarted=time.time())
                probes = dict(self.probes)
                probes.pop(name, None)  # the next round probes it again right away
                self.probes = probes
                continue
            if record["state"] == "waiting":
                probe = self.probes.get(name) or {}
                if probe.get("ok") and probe.get("at", 0) > record["restarted"]:
                    record.update(state="done", new_ip=probe.get("ip", ""))
                    handled[str(node_id)] = at
                elif time.time() - record["restarted"] > TOREXIT_ROTATE_WAIT:
                    record.update(state="failed",
                                  error="Tor did not come back within %d minutes" % (TOREXIT_ROTATE_WAIT // 60))
                    handled[str(node_id)] = at

    def remove_unused(self, nodes, wanted, keep):
        for name in self.created_names():
            if name not in nodes:
                with self.lock:
                    self.created.remove(name)
                continue
            if nodes[name] in wanted or name in keep:
                continue
            code, out = self.run_torgeo(["remove", name], 120)
            if code == 0:
                log("exit locations: removed tor-geo node %s, no server uses it any more" % name)
                with self.lock:
                    self.created.remove(name)
                self.probes.pop(name, None)
            else:
                log("exit locations: could not remove tor-geo node %s: %s" % (name, short_error(out)))

    def refresh_info(self):
        countries = []
        if os.path.isfile(TORGEO_BIN):
            code, out = self.run_torgeo(["countries"], 120)
            for line in out.splitlines():
                match = re.match(r"^\s*([a-z]{2})\s+\S+\s+(\d+)\s*$", line)
                if match:
                    countries.append([match.group(1), int(match.group(2))])
        if not countries:
            # tor-geo not here yet, or no node has a Tor directory to count from
            try:
                request = urllib.request.Request(ONIONOO_EXITS, headers={"User-Agent": "digitsell-xray/" + VERSION})
                with urllib.request.urlopen(request, timeout=30, context=ssl.create_default_context()) as response:
                    relays = json.loads(response.read().decode("utf-8", "replace")).get("relays") or []
                counts = {}
                for relay in relays:
                    country = country_code(relay.get("country"))
                    if country:
                        counts[country] = counts.get(country, 0) + 1
                countries = sorted(([c, n] for c, n in counts.items()), key=lambda item: (-item[1], item[0]))
            except (OSError, ValueError, urllib.error.URLError):
                countries = []
        if countries:
            self.countries = countries
            self.countries_at = int(time.time())
        if os.path.isfile(TORGEO_BIN):
            self.version = short_error(self.run_torgeo(["version"], 30)[1], 20)
        try:
            request = urllib.request.Request("https://api.ipify.org", headers={"User-Agent": "digitsell-xray/" + VERSION})
            with urllib.request.urlopen(request, timeout=15, context=ssl.create_default_context()) as response:
                ip = response.read().decode("ascii", "replace").strip()
            if re.match(r"^[0-9a-fA-F:.]{3,45}$", ip):
                self.server_ip = ip
        except (OSError, ValueError, urllib.error.URLError):
            pass
        # a failed lookup is tried again in 5 minutes rather than half an hour
        self.info_at = time.time() if countries else time.time() - TOREXIT_INFO_EVERY + 300


# ----------------------------------------------------------------- the agent

class XrayError(Exception):
    pass


class Agent:
    def __init__(self, conf):
        self.conf = conf
        self.xray = conf["xray"]
        version = re.match(r"^v?(\d+)\.(\d+)\.(\d+)", xray_version(self.xray) or "")
        self.flat_vless = bool(version and tuple(map(int, version.groups())) >= (26, 12, 31))
        self.state_path = os.path.join(conf["state_dir"], "state.json")
        self.panels = {}
        for node in conf["nodes"]:
            self.panels[node["id"]] = Panel(node["panel"], node["key"], as_int(conf["timeout"], 20))
        self.node_conf = {n["id"]: n for n in conf["nodes"]}

        self.state = self.load_state()
        self.specs = {}         # node id -> parsed settings in use
        self.errors = {}        # node id -> why it is not running
        self.warnings = {}      # node id -> notes shown by check / status
        self.clients = {}       # node id -> {email: client} in the running Xray
        self.subs = {}          # node id -> {email: subscription row} (relay needs the row)
        self.limits = {}        # email -> device limit on this node, 0 = none
        self.last_online = {}   # node id -> {uid: addresses reported last time}
        self.online_snapshot = {}  # node id -> supports authoritative per-node snapshots
        self.ipstate = {}       # email -> {ip: {"first": t, "seen": t, "ok": bool}}
        self.blocked = {}       # email -> [ip] refused for the device limit
        self.online = {}        # email -> [ip] let in, from the last look
        self.online_traffic = {}  # profile email -> unreset bytes from the online snapshot
        self.profile_counters = {}  # previous online traffic sample per profile email
        self.profile_assignment = {}  # (node, uid) -> profile slots proven by traffic
        self.pushed_rules = None
        self.certs = {}         # node id -> (certificate, key)
        self.cert_failed = {}   # domain -> time of the last failed issue
        self.self_signed_used = set()
        self.applied_fp = None  # what the panel said when the config was last built
        self.exit_tags = set()  # exit-proxy outbounds in the config Xray runs
        self.exit_errors = {}   # node id -> why its exit proxy is not used
        # node id -> country the panel wants ('' = direct); a node missing
        # here follows its agent.json. Kept across restarts, so a panel that
        # is down at boot does not move anyone.
        self.exit_wants = {}
        self.exit_rotates = {}  # node id -> when the admin last asked for a new IP
        for key, value in (self.state.get("exit_wants") or {}).items():
            if as_int(key) > 0:
                self.exit_wants[as_int(key)] = country_code(value)
        # node id -> ({"tor": name} | {"proxy": url} | {}, source). Restored from
        # the last run, so restarting or updating the agent keeps every node on
        # the exit it had instead of falling back until the exit is probed again
        self.exit_current = {}
        known = torgeo_nodes()
        for key, value in (self.state.get("exit_current") or {}).items():
            if not isinstance(value, list) or len(value) != 2 or not isinstance(value[0], dict):
                continue
            chosen = {k: as_str(v) for k, v in value[0].items() if k in ("tor", "proxy", "blocked") and as_str(v)}
            if chosen.get("tor") and chosen["tor"] not in known:
                continue
            if as_int(key) > 0:
                self.exit_current[as_int(key)] = (chosen, as_str(value[1]))
        self.torexit_error = None
        self.torexit = TorExit(self)
        self.adguard = AdguardWorker()
        self.adguard_wants = {as_int(k): bool(v) for k, v in (self.state.get("adguard_wants") or {}).items()}
        self.adguard.wanted = any(self.adguard_wants.values())
        self.adguard_applied = set()
        self.gemini_wants = {as_int(k): v for k, v in (self.state.get("gemini_wants") or {}).items() if v is True}
        self.gemini_applied = set()
        self.gemini_disk = set()
        self.gemini_routes = {as_int(k): as_obj(v) for k, v in as_obj(self.state.get("gemini_routes")).items()}
        self.gemini_accepted = {}
        self.gemini_outbounds = set()
        self.gemini_peers = {}
        self.gemini_relay_clients = {}
        self.warp = WarpWorker(self.conf.get("warp_blocked_ips"))
        self.warp_wants = {as_int(k): bool(v) for k, v in (self.state.get("warp_wants") or {}).items()}
        self.warp.wanted = any(self.warp_wants.values())
        self.last_restart = 0
        self.process = None     # xray_manager "process": the child Xray
        self.running = True
        self.xray_identity = None

    # ------------------------------------------------------------- state

    def load_state(self):
        try:
            with open(self.state_path, "r") as handle:
                state = json.load(handle)
        except (OSError, ValueError):
            state = {}
        state.setdefault("nodes", {})
        state.setdefault("pending", {})
        state.setdefault("status", {})
        return state

    def save_state(self):
        try:
            write_atomic(self.state_path, json.dumps(self.state, ensure_ascii=False))
            return True
        except OSError as error:
            log("could not save state: %s" % error)
            return False

    def node_state(self, node_id):
        return self.state["nodes"].setdefault(str(node_id), {})

    # ------------------------------------------------------------ fetching

    def fetch(self, node_id, fresh=False):
        """Ask the panel for the node's settings and accounts; the cached
        answers stand in when it cannot be reached. Returns (raw, subs, changed)."""
        panel = self.panels[node_id]
        st = self.node_state(node_id)
        changed = False

        try:
            etag = st.get("server_etag") if st.get("server") is not None and not fresh else None
            raw, new_etag = panel.get_json("/api/server/%d" % node_id, etag)
            if raw is not None:
                changed = changed or raw != st.get("server")
                st["server"] = raw
                st["server_etag"] = new_etag
        except PanelError as error:
            if st.get("server") is None:
                raise
            log("node %d: panel unreachable, using its last settings: %s" % (node_id, error))

        try:
            etag = st.get("subs_etag") if st.get("subs") is not None and not fresh else None
            answer, new_etag = panel.get_json("/api/subscriptions/%d" % node_id, etag)
            if answer is not None:
                subs = answer.get("subscriptions") if isinstance(answer, dict) else None
                if subs is None:
                    subs = []
                if not isinstance(subs, list):
                    raise PanelError("the subscriptions answer is not a list")
                changed = changed or subs != st.get("subs")
                st["subs"] = subs
                st["subs_etag"] = new_etag
        except PanelError as error:
            if st.get("subs") is None:
                raise
            log("node %d: panel unreachable, using its last account list: %s" % (node_id, error))

        try:
            reserved = {as_int(self.conf.get('api', '').rsplit(':', 1)[-1])}
            for other, spec in self.specs.items():
                if other != node_id:
                    for variant in profile_specs(spec):
                        ends = variant['port'].split('-')
                        reserved.update(range(int(ends[0]), int(ends[-1]) + 1))
            answer = panel.patch_call('node.profileconfig', {'node_id': node_id, 'capability': 'profile-billing-v1',
                                                           'port_speed': bool(shutil.which('nft')),
                                                           'speed_error': getattr(self, 'speed_error', False),
                                                           'reserved_ports': sorted(reserved - {0})})
            st['profile_billing'] = answer.get('billing') or {}
        except PanelError:
            # Old panels have no profile endpoint. An outage retains cached ports.
            pass
        raw = copy.deepcopy(st.get('server'))
        if isinstance(raw, dict) and st.get('profile_billing'):
            raw['profile_billing'] = st['profile_billing']
        return raw, st.get("subs") or [], changed

    # --------------------------------------------------------- certificates

    def cert_for(self, spec):
        """(certificate, key) for a TLS node, issuing one when needed. A node
        whose certificate cannot be had yet gets a self-signed one, so the
        others keep running and a CDN in 'Full' mode still connects; the
        real one is retried every few minutes."""
        if spec["security"] != "tls" or spec["certmode"] == "none":
            return None
        domain = spec["cert_domain"]
        node = self.node_conf.get(spec["id"], {})
        mode = node.get("cert_issue_mode") or spec["certmode"]
        cert = self.conf["cert"]

        if mode == "file":
            pairs = [
                (node.get("cert_file"), node.get("key_file")),
                (cert.get("file"), cert.get("key")),
                (os.path.join(ETC, "certs", domain + ".crt"), os.path.join(ETC, "certs", domain + ".key")),
            ]
            for crt, key in pairs:
                if crt and key and os.path.isfile(crt) and os.path.isfile(key):
                    return crt, key
            log("node %d: cert mode 'file' but no certificate for %s (put it at %s/certs/%s.crt and .key)"
                % (spec["id"], domain, ETC, domain))
            return self.self_signed(domain)

        if mode in ("http", "tls", "dns"):
            crt, key = self.lego_paths(domain)
            if os.path.isfile(crt) and os.path.isfile(key):
                self.cert_failed.pop(domain, None)
                return crt, key
            last = self.cert_failed.get(domain, 0)
            if time.time() - last >= CERT_RETRY:
                if self.lego_run(domain, mode, spec):
                    self.cert_failed.pop(domain, None)
                    return crt, key
                self.cert_failed[domain] = time.time()
            return self.self_signed(domain)

        log("node %d: unknown cert mode %r, using a self-signed certificate" % (spec["id"], mode))
        return self.self_signed(domain)

    def lego_paths(self, domain):
        name = domain.replace("*", "_").replace(":", "-")
        folder = os.path.join(self.conf["cert"]["dir"], "certificates")
        return os.path.join(folder, name + ".crt"), os.path.join(folder, name + ".key")

    def lego_run(self, domain, mode, spec=None):
        cert = self.conf["cert"]
        lego = cert["lego"]
        if not os.path.isfile(lego):
            log("certificate for %s: lego is not installed at %s (run: digitsell-xray update)" % (domain, lego))
            return False
        cmd = [lego, "run", "--accept-tos", "--path", cert["dir"], "--domains", domain,
               "--renew-days", str(as_int(cert.get("renew_days"), 30)), "--no-random-sleep"]
        if cert.get("email"):
            cmd += ["--email", cert["email"]]
        env = dict(os.environ)
        stopped = False
        if mode == "dns":
            if not cert.get("provider"):
                log("certificate for %s: cert mode 'dns' needs cert.provider (and its keys in cert.env) in agent.json" % domain)
                return False
            cmd += ["--dns", cert["provider"]]
            for name, value in (cert.get("env") or {}).items():
                env[str(name)] = str(value)
        elif mode == "http":
            cmd += ["--http"]
            if self.port_busy(80):
                log("certificate for %s: port 80 is in use, the http challenge needs it free "
                    "(use cert mode 'dns', or free port 80)" % domain)
                return False
        else:
            cmd += ["--tls"]
            if self.port_busy(443):
                if self.xray_holds(443):
                    log("certificate for %s: stopping Xray for a moment, the tls challenge needs port 443" % domain)
                    self.xray_stop()
                    stopped = True
                else:
                    log("certificate for %s: port 443 is in use by another program, the tls challenge needs it" % domain)
                    return False
        log("certificate for %s: asking Let's Encrypt (%s challenge)" % (domain, mode))
        try:
            proc = subprocess.run(cmd, stdout=subprocess.PIPE, stderr=subprocess.STDOUT, env=env,
                                  universal_newlines=True, timeout=600)
            ok = proc.returncode == 0
            output = proc.stdout
        except (OSError, subprocess.TimeoutExpired) as error:
            ok, output = False, str(error)
        finally:
            if stopped:
                self.xray_start()
        if ok:
            log("certificate for %s: ok" % domain)
        else:
            lines = [l for l in output.strip().splitlines() if l.strip()][-6:]
            log("certificate for %s failed:\n    %s" % (domain, "\n    ".join(lines)))
        return ok

    def renew_certs(self):
        for spec in self.specs.values():
            mode = self.node_conf.get(spec["id"], {}).get("cert_issue_mode") or spec["certmode"]
            if spec["security"] == "tls" and mode in ("http", "tls", "dns"):
                crt, _ = self.lego_paths(spec["cert_domain"])
                days = cert_days_left(crt)
                if days is not None and days <= as_int(self.conf["cert"].get("renew_days"), 30):
                    # Xray re-reads certificate files every hour by itself
                    self.lego_run(spec["cert_domain"], mode, spec)

    def self_signed(self, domain):
        folder = self.conf["cert"]["self_dir"]
        os.makedirs(folder, exist_ok=True)
        name = re.sub(r"[^A-Za-z0-9.-]", "_", domain or "node")
        crt, key = os.path.join(folder, name + ".crt"), os.path.join(folder, name + ".key")
        if not (os.path.isfile(crt) and os.path.isfile(key)):
            cmd = ["openssl", "req", "-x509", "-newkey", "ec", "-pkeyopt", "ec_paramgen_curve:prime256v1",
                   "-nodes", "-days", "3650", "-subj", "/CN=" + (domain or "node"), "-keyout", key, "-out", crt]
            if domain:
                cmd[-4:-4] = ["-addext", "subjectAltName=DNS:" + domain]
            proc = subprocess.run(cmd, stdout=subprocess.PIPE, stderr=subprocess.STDOUT, universal_newlines=True)
            if proc.returncode != 0:
                raise XrayError("openssl could not make a self-signed certificate: " + proc.stdout[-300:])
            os.chmod(key, 0o600)
        if domain not in self.self_signed_used:
            self.self_signed_used.add(domain)
            log("warning: %s uses a SELF-SIGNED certificate until a real one is had - fine behind a CDN "
                "in 'Full' mode, clients connecting directly refuse it" % domain)
        return crt, key

    @staticmethod
    def port_busy(port):
        for family, addr in ((socket.AF_INET, "0.0.0.0"), (socket.AF_INET6, "::")):
            try:
                probe = socket.socket(family, socket.SOCK_STREAM)
            except OSError:
                continue
            try:
                probe.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
                probe.bind((addr, port))
            except OSError:
                return True
            finally:
                probe.close()
        return False

    def xray_holds(self, port):
        for spec in self.specs.values():
            first, _, last = spec["port"].partition("-")
            if as_int(first) <= port <= as_int(last or first):
                return True
        return False

    # ------------------------------------------------------- xray process

    def xray_cmd(self, *args, timeout=30):
        try:
            proc = subprocess.run([self.xray] + list(args), stdout=subprocess.PIPE, stderr=subprocess.PIPE,
                                  universal_newlines=True, timeout=timeout)
        except (OSError, subprocess.TimeoutExpired) as error:
            raise XrayError("%s: %s" % (" ".join(args[:2]), error))
        if proc.returncode != 0:
            raise XrayError((proc.stderr or proc.stdout).strip()[-800:] or "exit %d" % proc.returncode)
        return proc.stdout

    def api(self, command, *args, timeout=30):
        return self.xray_cmd("api", command, "--server=" + self.conf["api"], "-t", str(timeout), *args,
                             timeout=timeout + 10)

    def systemctl(self, *args):
        return subprocess.run(["systemctl"] + list(args), stdout=subprocess.PIPE, stderr=subprocess.STDOUT,
                              universal_newlines=True)

    def xray_start(self):
        if self.conf["xray_manager"] == "process":
            if self.process is None or self.process.poll() is not None:
                self.process = subprocess.Popen([self.xray, "run", "-c", self.conf["xray_config"]])
            return
        self.systemctl("start", self.conf["service"])

    def xray_stop(self):
        if self.conf["xray_manager"] == "process":
            if self.process is not None and self.process.poll() is None:
                self.process.terminate()
                try:
                    self.process.wait(10)
                except subprocess.TimeoutExpired:
                    self.process.kill()
            self.process = None
            return
        self.systemctl("stop", self.conf["service"])

    def xray_restart(self):
        self.last_restart = time.time()
        self.gemini_applied = set()
        if self.conf["xray_manager"] == "process":
            self.xray_stop()
            self.xray_start()
        else:
            proc = self.systemctl("restart", self.conf["service"])
            if proc.returncode != 0:
                log("systemctl restart %s failed: %s" % (self.conf["service"], proc.stdout.strip()))
        self.pushed_rules = None
        self.wait_api()
        self.xray_identity = self.xray_ident()

    def xray_active(self):
        if self.conf["xray_manager"] == "process":
            return self.process is not None and self.process.poll() is None
        return self.systemctl("is-active", "--quiet", self.conf["service"]).returncode == 0

    def xray_ident(self):
        """Changes whenever Xray is (re)started, by us or by systemd after a crash."""
        if self.conf["xray_manager"] == "process":
            return self.process.pid if self.process else None
        proc = self.systemctl("show", "-p", "MainPID", "-p", "ExecMainStartTimestampMonotonic", self.conf["service"])
        return proc.stdout.strip() if proc.returncode == 0 else None

    def wait_api(self, seconds=15):
        deadline = time.time() + seconds
        while time.time() < deadline:
            try:
                self.api("statsquery", "-pattern", "nothing>>>", timeout=3)
                return True
            except XrayError:
                time.sleep(0.5)
        log("Xray's API does not answer at %s" % self.conf["api"])
        return False

    # ------------------------------------------------------------ building

    def static_rules(self, gemini_outbounds=None):
        relay_users = set()
        for node_id in self.specs:
            relay_users.update(client["email"] for client in self.gemini_clients(node_id))
        for node_id, accepted in getattr(self, "gemini_accepted", {}).items():
            relay_users.update("%s%d-%s" % (GEMINI_RELAY_USER, node_id, source) for source in accepted)
        rules = []
        if relay_users:
            guarded = sorted(relay_users) + ["regexp:^gemini-egress-[0-9]+-[a-z0-9]+$"]
            rules.extend([
                {"ruleTag": "gemini-egress-allow", "user": guarded, "domain": GEMINI_DOMAIN_RULE,
                 "port": "80,443", "outboundTag": GEMINI_OUTBOUND},
                {"ruleTag": "gemini-egress-deny", "user": guarded, "outboundTag": "block"},
            ])
        if self.conf.get("block_bittorrent"):
            rules.append({"ruleTag": "bittorrent", "protocol": ["bittorrent"], "outboundTag": "block"})
        local = []
        path = self.conf.get("block_regex_file")
        if path and os.path.isfile(path):
            with open(path, "r") as handle:
                for line in handle:
                    line = line.strip()
                    if line and not line.startswith("#"):
                        try:
                            re.compile(line)
                            local.append("regexp:" + line)
                        except re.error:
                            log("block_regex_file: skipping %r - not a valid regular expression" % line)
        if local:
            rules.append({"ruleTag": "local-block", "domain": local, "outboundTag": "block"})
        for node_id in sorted(self.specs):
            spec = self.specs[node_id]
            if spec["rules"]:
                rules.append({"ruleTag": "panel-block-%s" % spec["tag"], "inboundTag": [spec["tag"]],
                              "domain": ["regexp:" + r for r in spec["rules"]], "outboundTag": "block"})
        rules.extend(self.adguard_rules(self.specs))
        for node_id in sorted(self.specs):
            spec = self.specs[node_id]
            if spec["relay"]:
                for email in sorted(self.clients.get(node_id, {})):
                    if email in self.subs.get(node_id, {}):
                        tag = relay_tag(spec, email)
                        rules.append({"ruleTag": tag, "user": [email], "outboundTag": tag})
        rules.extend(self.gemini_rules(gemini_outbounds))
        return rules

    def gemini_rules(self, gemini_outbounds=None):
        wanted = getattr(self, "gemini_wants", {})
        routes = getattr(self, "gemini_routes", {})
        if gemini_outbounds is None:
            gemini_outbounds = getattr(self, "gemini_outbounds", set())
        rules = []
        for node_id, spec in sorted(self.specs.items()):
            if not wanted.get(node_id):
                continue
            route = routes.get(node_id, {})
            target = as_int(route.get("target"))
            outbound = GEMINI_OUTBOUND
            if target:
                tag = gemini_relay_tag(node_id, target)
                # Wait for the destination to acknowledge the route before
                # changing this server's traffic; the normal exit keeps working.
                if not route.get("peer") or tag not in gemini_outbounds:
                    continue
                outbound = tag
            rules.append({"ruleTag": GEMINI_RULE_PREFIX + str(node_id), "inboundTag": [spec["tag"]],
                          "domain": GEMINI_DOMAIN_RULE, "outboundTag": outbound})
        return rules

    def gemini_clients(self, node_id):
        routes = getattr(self, "gemini_routes", {})
        return [{"id": key, "level": 1, "email": "%s%d-%s" % (GEMINI_RELAY_USER, node_id, source)}
                for source, key in sorted(as_obj(routes.get(node_id, {}).get("clients")).items())
                if re.fullmatch(r"[a-z][0-9]{1,9}|[0-9]+", source) and isinstance(key, str)
                and re.fullmatch(r"[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}", key)]

    def gemini_report(self, node_id):
        route = self.gemini_routes.get(node_id, {})
        target = as_int(route.get("target"))
        online = self.xray_active()
        active = online and node_id in self.gemini_applied
        if target and gemini_relay_tag(node_id, target) not in self.gemini_outbounds:
            active = False
        report = {"active": active, "relay": True, "relay_tokens": True, "target": target}
        spec = self.specs.get(node_id)
        listener = gemini_listener(spec) if spec else None
        address = self.torexit.server_ip
        if online and listener and self.certs.get(node_id) and address:
            _, transport = transport_settings(spec["network"], spec["net"], server=False)
            transport = transport or {}
            report["endpoint"] = {"address": address, "port": int(listener["port"]),
                                  "serverName": spec["cert_domain"], "network": spec["network"],
                                  "path": transport.get("path", "/"), "host": transport.get("host", ""),
                                  "flow": spec["flow"]}
            report["accepted"] = self.gemini_accepted.get(node_id, {})
        return report

    @staticmethod
    def gemini_nodes(rules):
        return {int(rule["ruleTag"][len(GEMINI_RULE_PREFIX):])
                for rule in rules if rule.get("ruleTag", "").startswith(GEMINI_RULE_PREFIX)}

    def exit_rules(self, specs=None, exit_tags=None):
        """Catch-all rules that pick a node's way out (exit proxy or
        sendthrough). They match every connection of the node, so they go
        after the block and device-limit rules, or those would never be hit.
        Only exit outbounds that exist in Xray's config get a rule."""
        specs = self.specs if specs is None else specs
        exit_tags = self.exit_tags if exit_tags is None else exit_tags
        rules = []
        for node_id in sorted(specs):
            spec = specs[node_id]
            direct = "direct-%s" % spec["tag"] if spec["send_through"] else "direct"
            out = "exit-%s" % spec["tag"]
            if out in exit_tags:
                if self.exit_conf(node_id).get("proxy") == WARP_PROXY:
                    rules.append({"ruleTag": "warp-ipv6-%s" % spec["tag"], "inboundTag": [spec["tag"]],
                                  "ip": ["::/0"], "outboundTag": "block"})
                    rules.append({"ruleTag": "warp-udp-%s" % spec["tag"], "inboundTag": [spec["tag"]],
                                  "network": "udp", "outboundTag": "block"})
                if self.exit_conf(node_id).get("tor"):
                    # Tor carries TCP only. QUIC is refused so browsers fall
                    # back to TCP through Tor; other UDP (DNS, games) goes direct.
                    rules.append({"ruleTag": "exit-quic-%s" % spec["tag"], "inboundTag": [spec["tag"]],
                                  "network": "udp", "port": "443", "outboundTag": "block"})
                    rules.append({"ruleTag": "exit-udp-%s" % spec["tag"], "inboundTag": [spec["tag"]],
                                  "network": "udp", "outboundTag": direct})
                rules.append({"ruleTag": out, "inboundTag": [spec["tag"]], "outboundTag": out})
            elif spec["send_through"]:
                rules.append({"ruleTag": "via-%s" % spec["tag"], "inboundTag": [spec["tag"]],
                              "outboundTag": direct})
        return rules

    # ------------------------------------------------------- exit location

    def file_exit(self, node_id):
        """The exit agent.json gives a node: {"tor": ...}, {"proxy": ...} or {}."""
        node = self.node_conf.get(node_id, {})
        return {key: node[key] for key in ("tor", "proxy") if as_str(node.get(key))}

    def exit_conf(self, node_id):
        """The exit a node uses in the config being built."""
        if node_id in self.exit_current:
            return self.exit_current[node_id][0]
        return self.file_exit(node_id)

    def compute_exits(self):
        """Each node's exit for the next config. The panel's choice wins over
        agent.json; a wanted country takes over only once its Tor exit has
        answered, so customers never land on an exit that does not work yet.
        Until then the node keeps what it had."""
        result = {}
        for node in self.conf["nodes"]:
            node_id = node["id"]
            from_file = self.file_exit(node_id)
            fallback = self.exit_current.get(node_id) or (from_file, "agent.json" if from_file else "")
            if self.warp_wants.get(node_id):
                if self.warp.blocked:
                    result[node_id] = ({"proxy": WARP_PROXY, "blocked": "1"}, "warp")
                    continue
                # Retain the previous exit during first installation. Once applied,
                # keep the proxy on health failures to prevent silently leaking direct.
                result[node_id] = ({"proxy": WARP_PROXY}, "warp") if self.warp.ready else fallback
                continue
            if fallback[1] == "warp":
                fallback = (from_file, "agent.json" if from_file else "")
            if node_id not in self.exit_wants:
                result[node_id] = (from_file, "agent.json" if from_file else "")
            elif self.exit_wants[node_id] == "":
                result[node_id] = ({}, "panel")
            else:
                name = self.torexit.usable(self.exit_wants[node_id])
                result[node_id] = ({"tor": name}, "panel") if name else fallback
        return result

    def torexit_report(self, node_id):
        chosen, source = self.exit_current.get(node_id) or (self.file_exit(node_id), "")
        worker = self.torexit
        exit_info = {"source": source, "mode": "direct"}
        if chosen.get("tor"):
            name = chosen["tor"]
            probe = worker.probes.get(name) or {}
            exit_info.update({"mode": "tor", "name": name, "cc": torgeo_nodes().get(name, ""),
                              "ip": probe.get("ip", ""), "ok": probe.get("ok"), "at": int(probe.get("at", 0))})
        elif chosen.get("proxy"):
            exit_info["mode"] = "proxy"
        else:
            exit_info["ip"] = worker.server_ip
        if node_id in self.exit_errors:
            exit_info["error"] = self.exit_errors[node_id]
        if "exit-n%d" % node_id not in self.exit_tags and exit_info["mode"] != "direct" and node_id in self.specs:
            exit_info["error"] = exit_info.get("error") or "not in Xray's config yet"

        want = self.exit_wants.get(node_id)
        report = {
            "warp": self.warp_report(node_id),
            "ipv6": ipv6_control.report(),
            "adguard": self.adguard_report(node_id),
            "gemini": self.gemini_report(node_id),
            "agent": VERSION,
            "host": socket.gethostname(),
            "torgeo": worker.version,
            "busy": worker.busy,
            "error": worker.error,
            "countries": worker.countries,
            "countries_at": worker.countries_at,
            "want": want,
            "exit": exit_info,
            "rotate": worker.rotation_report(node_id),
            "rotated_at": as_int((self.state.get("torexit_rotated") or {}).get(str(node_id))),
        }
        if worker.busy == "installing tor-geo":
            report["busy_code"] = "installing"
        elif worker.busy.startswith("starting Tor for "):
            report["busy_code"] = "starting"
            report["busy_cc"] = worker.busy[len("starting Tor for "):]
        if want and exit_info.get("cc") != want:
            code, detail = worker.state_of(want)
            report["pending"] = want
            report["pending_code"] = code
            report["pending_detail"] = detail
            report["pending_state"] = worker.describe(want)
        return report

    def adguard_report(self, node_id):
        enabled = bool(self.adguard_wants.get(node_id))
        report = dict(self.adguard.report) if enabled else {"state": "off", "error": ""}
        report["enabled"] = enabled
        if report["state"] == "ready" and node_id in self.adguard_applied and self.xray_active():
            report["state"] = "active"
        return report

    def adguard_rules(self, specs):
        return [{"ruleTag": "adguard-n%d" % i, "inboundTag": [spec["tag"]],
                 "network": "tcp,udp", "port": "53", "outboundTag": "adguard-dns"}
                for i, spec in sorted(specs.items())
                if getattr(self, "adguard_wants", {}).get(i) and getattr(self, "adguard", None) and self.adguard.ready]

    def warp_report(self, node_id):
        report = dict(self.warp.report) if self.warp_wants.get(node_id) else {"state": "off"}
        report["enabled"] = bool(self.warp_wants.get(node_id))
        chosen, source = self.exit_current.get(node_id, ({}, ""))
        if report["state"] == "ready" and source == "warp" and "exit-n%d" % node_id in self.exit_tags:
            report["state"] = "active"
        return report

    def torexit_sync(self):
        """Report every node's exit to its panel and take back the countries
        the admin picked. A panel without the patch (or older than 1.18.0)
        leaves every node on its agent.json."""
        groups = {}
        for node in self.conf["nodes"]:
            groups.setdefault((node["panel"], node["key"]), []).append(node["id"])
        problems = []
        for ids in groups.values():
            body = {"nodes": {str(node_id): self.torexit_report(node_id) for node_id in ids}}
            try:
                answer = self.panels[ids[0]].patch_call("torexit.sync", body)
            except PanelError as error:
                problems.append(str(error))
                continue
            if isinstance(answer.get("ipv6"), dict):
                for node_id in ids:
                    ipv6_control.apply(answer["ipv6"].get(str(node_id)), self.panels[node_id].base)
            if isinstance(answer.get("adguard"), dict):
                for node_id in ids:
                    value = answer["adguard"].get(str(node_id))
                    if isinstance(value, bool):
                        self.adguard_wants[node_id] = value
            if isinstance(answer.get("gemini"), dict):
                for node_id in ids:
                    value = answer["gemini"].get(str(node_id))
                    if value is True:
                        self.gemini_wants[node_id] = True
                    elif value is False:
                        self.gemini_wants.pop(node_id, None)
            if isinstance(answer.get("geminiRoutes"), dict):
                for node_id in ids:
                    route = answer["geminiRoutes"].get(str(node_id))
                    if not isinstance(route, dict):
                        continue
                    if route.get("enabled") is True:
                        self.gemini_wants[node_id] = True
                    else:
                        self.gemini_wants.pop(node_id, None)
                    self.gemini_routes[node_id] = {k: route[k] for k in ("target", "peer", "clients") if route.get(k)}
            elif isinstance(answer.get("gemini"), dict):
                for node_id in ids:
                    self.gemini_routes.pop(node_id, None)
            if isinstance(answer.get("warp"), dict):
                for node_id in ids:
                    value = answer["warp"].get(str(node_id))
                    if isinstance(value, bool):
                        self.warp_wants[node_id] = value
            wanted = answer.get("nodes") if isinstance(answer.get("nodes"), dict) else {}
            for node_id in ids:
                entry = wanted.get(str(node_id))
                if isinstance(entry, dict):
                    self.exit_wants[node_id] = country_code(entry.get("want"))
                    self.exit_rotates[node_id] = as_int(entry.get("rotate_at"))
                else:
                    self.exit_wants.pop(node_id, None)
        problem = "; ".join(problems) or None
        if problem != self.torexit_error:
            log("exit locations: %s" % (problem or "the panel answers again"))
        self.torexit_error = problem

        self.state["adguard_wants"] = {str(k): v for k, v in self.adguard_wants.items()}
        self.state["gemini_wants"] = {str(k): v for k, v in self.gemini_wants.items()}
        self.state["gemini_routes"] = {str(k): v for k, v in self.gemini_routes.items() if v}
        self.adguard.wanted = any(self.adguard_wants.get(n["id"]) for n in self.conf["nodes"])
        self.state["warp_wants"] = {str(k): v for k, v in self.warp_wants.items()}
        self.warp.wanted = any(self.warp_wants.get(n["id"]) for n in self.conf["nodes"])
        keep = set()
        for node_id in [n["id"] for n in self.conf["nodes"]]:
            for chosen in (self.exit_conf(node_id), self.file_exit(node_id)):
                if chosen.get("tor"):
                    keep.add(as_str(chosen["tor"]))
        self.torexit.set_targets({c for c in self.exit_wants.values() if c}, keep)
        handled = self.state.setdefault("torexit_rotated", {})
        for node_id, at in self.exit_rotates.items():
            tor = as_str((self.exit_current.get(node_id) or ({}, ""))[0].get("tor"))
            if at > as_int(handled.get(str(node_id))) and tor and self.exit_wants.get(node_id):
                self.torexit.request_rotate(node_id, tor, at)
        self.state["exit_wants"] = {str(k): v for k, v in self.exit_wants.items()}
        self.state["torexit_created"] = self.torexit.created_names()

    def exit_summary(self, node):
        chosen, source = self.exit_current.get(node["id"]) or (self.file_exit(node["id"]), "")
        if node["id"] in self.exit_errors:
            return "DIRECT - exit proxy unusable: " + self.exit_errors[node["id"]]
        want = self.exit_wants.get(node["id"])
        waiting = ""
        if want and torgeo_nodes().get(as_str(chosen.get("tor"))) != want:
            waiting = "; panel wants %s: %s" % (want, self.torexit.describe(want))
        if "exit-n%d" % node["id"] not in self.exit_tags:
            return ("direct (%s)%s" % (source or "default", waiting)) if source == "panel" or waiting else ""
        name = as_str(chosen.get("tor"))
        try:
            host, port, _, _ = exit_proxy(chosen)
        except (ValueError, TypeError):
            return waiting.lstrip("; ")
        text = ("tor-geo %s (socks5 %s:%d)" % (name, host, port)) if name else ("socks5 %s:%d" % (host, port))
        return "%s, from %s%s" % (text, source or "agent.json", waiting)

    def exit_outbound(self, spec):
        """The socks outbound for a node with an exit proxy, or None."""
        node_id = spec["id"]
        if self.exit_conf(node_id).get("blocked"):
            return {"tag": "exit-%s" % spec["tag"], "protocol": "blackhole"}
        try:
            found = exit_proxy(self.exit_conf(node_id))
        except ValueError as error:
            if self.exit_errors.get(node_id) != str(error):
                log("node %d: %s - its traffic leaves this server directly" % (node_id, error))
            self.exit_errors[node_id] = str(error)
            return None
        self.exit_errors.pop(node_id, None)
        if not found:
            return None
        host, port, user, password = found
        server = {"address": host, "port": port}
        if user:
            server["users"] = [{"user": user, "pass": password}]
        outbound = {"tag": "exit-%s" % spec["tag"], "protocol": "socks", "settings": {"servers": [server]}}
        if self.exit_conf(node_id).get("proxy") == WARP_PROXY:
            # Resolve the proxied destination to IPv4 before handing it to WARP.
            # Sockopt.domainStrategy would only constrain the proxy's own address.
            outbound["targetStrategy"] = "ForceIPv4"
        return outbound

    def limit_rules(self):
        rules = []
        for email in sorted(self.blocked):
            ips = self.blocked[email]
            if ips:
                digest = hashlib.sha1(email.encode()).hexdigest()[:12]
                rules.append({"ruleTag": "iplimit-" + digest, "user": [email], "source": ips, "outboundTag": "block"})
        return rules

    def freedom(self, tag, send_through=""):
        settings = {"domainStrategy": self.conf.get("domain_strategy") or "AsIs"}
        # Xray's freedom already refuses private / LAN targets for proxied
        # traffic by default; turning that off takes an explicit allow
        if not as_bool(self.conf.get("block_private", True)):
            settings["finalRules"] = [{"action": "allow", "ip": ["geoip:private"]}]
        out = {"tag": tag, "protocol": "freedom", "settings": settings}
        if send_through:
            out["sendThrough"] = send_through
        return out

    flat_vless = False

    def build_config(self, specs=None, clients=None):
        specs = self.specs if specs is None else specs
        clients = self.clients if clients is None else clients
        policy = {"handshake": 4, "connIdle": 300, "uplinkOnly": 2, "downlinkOnly": 5, "bufferSize": 64}
        policy.update(self.conf.get("policy") or {})
        policy.update({"statsUserUplink": True, "statsUserDownlink": True, "statsUserOnline": True})

        inbounds, outbounds = [], [self.freedom("direct"), {"tag": "block", "protocol": "blackhole"}]
        levels = {"0": policy,
                  "1": {"statsUserUplink": False, "statsUserDownlink": False, "statsUserOnline": False}}
        outbounds.append(adguard_outbound())
        outbounds.append({"tag": GEMINI_OUTBOUND, "protocol": "freedom",
                          "streamSettings": {"sockopt": {"domainStrategy": "ForceIPv4"}}})
        routes = getattr(self, "gemini_routes", {})
        for node_id in sorted(specs):
            spec = specs[node_id]
            route = routes.get(node_id, {})
            if route.get("target") and route.get("peer"):
                outbounds.append(gemini_peer_outbound(node_id, int(route["target"]), route["peer"], self.flat_vless))
            fallbacks = self.node_conf.get(node_id, {}).get("fallbacks")
            node_clients = [clients.get(node_id, {})[e] for e in sorted(clients.get(node_id, {}))]
            gemini_profile = gemini_listener(spec) if self.certs.get(node_id) else None
            for variant in profile_specs(spec):
                inbound_clients = profile_clients(node_clients, variant)
                if gemini_profile and variant["tag"] == gemini_profile["tag"]:
                    relay_clients = self.gemini_clients(node_id)
                    if relay_clients:
                        inbound_clients.extend(dict(client, flow=spec["flow"]) if spec["flow"] else client
                                               for client in relay_clients)
                inbounds.append(build_inbound(variant, inbound_clients, self.certs.get(node_id), fallbacks,
                                              self.conf.get("trusted_xff")))
            if spec["send_through"]:
                outbounds.append(self.freedom("direct-%s" % spec["tag"], spec["send_through"]))
            exit_out = self.exit_outbound(spec)
            if exit_out:
                outbounds.append(exit_out)
            if spec["relay"]:
                for email in sorted(clients.get(node_id, {})):
                    sub = self.subs.get(node_id, {}).get(email)
                    if sub:
                        out = relay_outbound(spec, sub, email, self.flat_vless)
                        if out:
                            outbounds.append(out)

        config = {
            "log": {"loglevel": self.conf.get("log_level") or "warning",
                    "access": self.conf.get("access_log") or "none"},
            "api": {"tag": "api", "listen": self.conf["api"],
                    "services": ["HandlerService", "StatsService", "RoutingService", "LoggerService"]},
            "stats": {},
            "policy": {"levels": levels,
                       "system": {"statsInboundUplink": False, "statsInboundDownlink": False}},
            "inbounds": inbounds,
            "outbounds": outbounds,
            "routing": {"domainStrategy": "AsIs",
                        "rules": profile_rules(self.static_rules({out["tag"] for out in outbounds})
                                               + self.exit_rules(specs, exit_tags_of(outbounds)), specs)},
        }
        if self.conf.get("dns"):
            config["dns"] = self.conf["dns"]
        return config

    def test_config(self, config):
        folder = os.path.dirname(self.conf["xray_config"])
        os.makedirs(folder, exist_ok=True)
        handle, path = tempfile.mkstemp(dir=folder, prefix=".test-", suffix=".json")
        try:
            with os.fdopen(handle, "w") as out:
                out.write(dumps(config))
            self.xray_cmd("run", "-test", "-c", path, timeout=60)
            return None
        except XrayError as error:
            return str(error)
        finally:
            try:
                os.unlink(path)
            except OSError:
                pass

    def write_config(self, config):
        write_atomic(self.conf["xray_config"], dumps(config))
        self.exit_tags = exit_tags_of(config["outbounds"])
        self.adguard_applied = {int(r["ruleTag"].split("-n")[1]) for r in config["routing"]["rules"] if r.get("ruleTag", "").startswith("adguard-n")}
        self.gemini_disk = self.gemini_nodes(config["routing"]["rules"])

    def load_gemini_runtime(self, config):
        """Record the relay objects Xray actually runs, so later live diffs
        start from reality instead of from a config prepared for disk."""
        self.gemini_peers = {out["tag"]: out for out in config["outbounds"]
                             if out.get("tag", "").startswith(GEMINI_RELAY_TAG)}
        self.gemini_outbounds = set(self.gemini_peers)
        self.gemini_accepted = {}
        self.gemini_relay_clients = {}
        for inbound in config["inbounds"]:
            for client in inbound["settings"].get("clients", []):
                email = client.get("email", "")
                if email.startswith(GEMINI_RELAY_USER):
                    target, source = email[len(GEMINI_RELAY_USER):].split("-", 1)
                    self.gemini_accepted.setdefault(int(target), {})[source] = hashlib.sha256(client["id"].encode()).hexdigest()
                    self.gemini_relay_clients.setdefault(int(target), {})[source] = client["id"]

    def reload_gemini_runtime(self):
        path = (getattr(self, "conf", None) or {}).get("xray_config")
        if not path:
            return
        try:
            with open(path, "r") as handle:
                self.load_gemini_runtime(json.load(handle))
        except (OSError, ValueError):
            pass

    # --------------------------------------------------------------- sync

    def sync(self, first=False):
        new_specs, new_subs, fetched = {}, {}, {}
        for node in self.conf["nodes"]:
            node_id = node["id"]
            try:
                raw, subs, _ = self.fetch(node_id)
                spec = parse_node(node_id, raw)
                fetched[node_id] = spec
                new_subs[node_id] = subs
                self.errors.pop(node_id, None)
                notes = node_warnings(spec)
                if notes != self.warnings.get(node_id):
                    for note in notes:
                        log("node %d: %s" % (node_id, note))
                self.warnings[node_id] = notes
            except (PanelError, NodeError) as error:
                if str(error) != self.errors.get(node_id):
                    log("node %d: %s" % (node_id, error))
                self.errors[node_id] = str(error)
                if node_id in self.specs:
                    fetched[node_id] = self.specs[node_id]
                    new_subs[node_id] = [self.subs[node_id][e] for e in self.subs.get(node_id, {})]
        self.save_state()

        for node_id, spec in fetched.items():
            new_specs[node_id] = spec
            self.certs[node_id] = self.cert_for(spec)

        new_clients, new_limits, sub_rows = {}, {}, {}
        for node_id, spec in new_specs.items():
            clients, limits = select_users(spec, new_subs.get(node_id, []), self.last_online.get(node_id, {}))
            new_clients[node_id] = clients
            new_limits.update(limits)
            rows = {}
            for sub in new_subs.get(node_id, []):
                if isinstance(sub, dict):
                    rows[user_email(node_id, sub)] = sub
            sub_rows[node_id] = rows

        # the panel's settings plus the certificates in use; the specs may be
        # trimmed below (rules Xray refused), so compare what the panel said
        # each node's exit (panel choice or agent.json); a change rebuilds the config
        new_exits = self.compute_exits()
        if new_exits != self.exit_current and self.exit_current:
            for node_id, (chosen, source) in sorted(new_exits.items()):
                if self.exit_current.get(node_id, ({}, ""))[0] != chosen:
                    log("node %d: exit now %s (%s)" % (node_id, chosen.get("tor") or chosen.get("proxy") or "direct",
                                                       source or "default"))
        self.exit_current = new_exits
        self.state["exit_current"] = {str(k): [v[0], v[1]] for k, v in new_exits.items()}
        # Policing changes do not require restarting Xray.
        structural = copy.deepcopy(new_specs)
        for spec in structural.values():
            spec.pop("speedlimit", None)
            (spec.get("profile_billing") or {}).pop("speeds", None)
        panel_fp = fingerprint({"specs": structural, "certs": {str(k): list(self.certs.get(k) or []) for k in new_specs},
                                "exits": {str(k): v[0] for k, v in new_exits.items()},
                                "adguard": self.adguard_rules(new_specs)})
        restarted_elsewhere = self.xray_identity is not None and self.xray_ident() != self.xray_identity
        relays_ok, relays_changed, relays_restart = True, False, False

        if first or panel_fp != self.applied_fp or not self.xray_active():
            self.applied_fp = panel_fp
            self.apply_full(copy.deepcopy(new_specs), new_clients, sub_rows, first)
        else:
            if restarted_elsewhere:
                log("Xray was restarted outside the agent; its config file already holds every account")
                self.pushed_rules = None
                self.xray_identity = self.xray_ident()
                self.reload_gemini_runtime()
            self.apply_users(new_clients, sub_rows)
            relays_ok, relays_changed, relays_restart = self.apply_gemini_relays()
        self.limits = new_limits
        for node_id, spec in self.specs.items():
            current = spec.get("profile_billing") or {}
            incoming = new_specs.get(node_id, {})
            if not current and not incoming.get("profile_billing") and spec.get("port") == incoming.get("port"):
                spec["speedlimit"] = incoming.get("speedlimit", 0)
            desired = incoming.get("profile_billing") or {}
            if current and current.get("revision") == desired.get("revision"):
                current["speeds"] = desired.get("speeds", {})
        try:
            if len(self.specs) == len(self.conf["nodes"]):
                self.speed_rules = sync_port_speeds(self.specs, getattr(self, "speed_rules", None))
                self.speed_error = False
        except (OSError, ValueError, RuntimeError, subprocess.SubprocessError) as error:
            self.speed_error = True
            log("port speed limits failed: %s" % error)
        gemini_wanted = self.gemini_nodes(self.gemini_rules())
        if relays_restart:
            self.applied_fp = None
        if gemini_wanted != self.gemini_applied or relays_changed or (gemini_wanted and restarted_elsewhere):
            self.push_rules()
        if relays_ok and relays_changed and self.pushed_rules is not None:
            self.write_config(self.build_config())
        elif gemini_wanted == self.gemini_applied and gemini_wanted != self.gemini_disk:
            self.write_config(self.build_config())

    def apply_full(self, specs, clients, sub_rows, first):
        """Write the whole config and restart Xray, unless the config on disk
        is already exactly this and Xray runs it (the agent was restarted)."""
        if not specs and self.conf.get("nodes"):
            self.applied_fp = None
            raise XrayError("no usable nodes; preserving the last Xray configuration")
        old_specs, old_clients, old_subs = self.specs, self.clients, self.subs
        self.specs, self.clients, self.subs = specs, clients, sub_rows
        config = self.build_config()

        error = self.test_config(config) if specs else None
        if error and any(s["rules"] for s in specs.values()):
            log("Xray refused the config; trying again without the panel's block rules:\n    %s" % error)
            for spec in specs.values():
                spec["rules"] = []
            config = self.build_config()
            error = self.test_config(config)
        if error:
            # take back the nodes whose new settings broke it, keep the rest
            broken = [n for n in specs if fingerprint(specs[n]) != fingerprint(old_specs.get(n))]
            log("Xray refused the new config; keeping the previous settings of node(s) %s:\n    %s"
                % (", ".join(map(str, broken)) or "-", error))
            for node_id in broken:
                self.errors[node_id] = "Xray refused its settings: %s" % error.splitlines()[-1][:300]
                if node_id in old_specs:
                    specs[node_id] = old_specs[node_id]
                else:
                    specs.pop(node_id, None)
                    clients.pop(node_id, None)
            if not specs:
                self.specs, self.clients, self.subs = old_specs, old_clients, old_subs
                self.applied_fp = None
                raise XrayError("all node settings rejected; preserving the last Xray configuration")
            config = self.build_config()
            error = self.test_config(config)
            if error:
                log("Xray still refuses the config; leaving it as it runs now:\n    %s" % error)
                self.specs, self.clients, self.subs = old_specs, old_clients, old_subs
                self.applied_fp = None
                return

        text = dumps(config)
        try:
            with open(self.conf["xray_config"], "r") as handle:
                same = handle.read() == text
        except OSError:
            same = False
        self.write_config(config)
        self.load_gemini_runtime(config)

        if first and same and self.xray_active():
            log("Xray already runs this config; not restarting it")
            self.pushed_rules = None
            self.xray_identity = self.xray_ident()
            return
        total = sum(len(c) for c in self.clients.values())
        log("starting Xray: %d node(s), %d account(s)" % (len(self.specs), total))
        # usage counted since the last report would be lost with the restart
        if self.xray_active():
            self.collect_traffic()
        self.xray_restart()
        if not self.xray_active():
            log("Xray did not start - see: journalctl -u %s -n 50" % self.conf["service"])

    def apply_users(self, new_clients, sub_rows):
        """Hot-update accounts; restart once when a credential was revoked.

        Xray's RemoveUser API rejects future authentication but does not end
        previously authenticated TCP sessions. Keeping those alive after a UUID
        reset also keeps their old IP slots occupied indefinitely.
        """
        changed = False
        failed = False
        credentials_changed = set()
        for node_id, spec in self.specs.items():
            old = self.clients.get(node_id, {})
            new = new_clients.get(node_id, {})
            # Compare the fetched subscription too: a full IP quota can keep
            # the replacement credential out of new_clients while old sockets
            # still need to be revoked.
            previous_rows = self.subs.get(node_id, {})
            next_rows = sub_rows.get(node_id, {})
            for email in previous_rows.keys() & next_rows.keys():
                if any(as_str(previous_rows[email].get(key)) != as_str(next_rows[email].get(key))
                       for key in ('uuid', 'passwd')):
                    credentials_changed.add(email)
            removed = [e for e in old if e not in new or old[e] != new[e]]
            added = [e for e in new if e not in old or old[e] != new[e]]
            for email in old.keys() & new.keys():
                if any(old[email].get(key) != new[email].get(key) for key in ('id', 'password')):
                    credentials_changed.add(email)
            if not removed and not added:
                continue
            changed = True
            try:
                if spec["relay"]:
                    self.relay_remove(spec, removed)
                if removed:
                    self.remove_users(spec, removed)
                if added:
                    self.add_users(spec, [new[e] for e in added])
                if spec["relay"]:
                    self.relay_add(spec, [e for e in added], sub_rows.get(node_id, {}))
                log("node %d: +%d -%d account(s) (%d in all)" % (
                    node_id, len([e for e in added if e not in old]), len([e for e in removed if e not in new]), len(new)))
            except XrayError as error:
                failed = True
                log("node %d: Xray's API failed while changing accounts: %s" % (node_id, error))
        self.clients = {n: new_clients.get(n, {}) for n in self.specs}
        self.subs = sub_rows
        if changed or credentials_changed:
            self.write_config(self.build_config())
            self.push_rules()
        if credentials_changed or failed:
            # the config file holds every account; a restart puts Xray in line with it
            # Credential revocation is immediate, even during the API-error backoff.
            if credentials_changed or time.time() - self.last_restart >= RESTART_BACKOFF:
                if credentials_changed:
                    log("restarting Xray to close sessions after %d credential change(s)" % len(credentials_changed))
                else:
                    log("restarting Xray so it runs the accounts in its config file")
                self.collect_traffic()
                self.xray_restart()
                self.reload_gemini_runtime()

    def add_users(self, spec, clients):
        if spec.get('profile_billing') and not spec.get('profile'):
            for variant in profile_specs(spec):
                self.add_users(variant, profile_clients(clients, variant))
            return
        for start in range(0, len(clients), 500):
            batch = clients[start:start + 500]
            inbound = build_inbound(spec, batch, self.certs.get(spec["id"]))
            payload = {"inbounds": [inbound]}
            handle, path = tempfile.mkstemp(prefix="adu-", suffix=".json")
            try:
                with os.fdopen(handle, "w") as out:
                    json.dump(payload, out, ensure_ascii=False)
                output = self.api("adu", path, timeout=60)
            finally:
                os.unlink(path)
            match = re.search(r"Added (\d+) user", output)
            added = int(match.group(1)) if match else 0
            if added < len(batch):
                problems = [l for l in output.splitlines() if l.strip() and not l.startswith(("add user", "result: ok", "processing"))]
                log("node %d: %d of %d account(s) not added: %s" % (spec["id"], len(batch) - added, len(batch),
                                                                    " | ".join(problems[-3:])))

    def remove_users(self, spec, emails):
        if spec.get('profile_billing') and not spec.get('profile'):
            for variant in profile_specs(spec):
                self.remove_users(variant, [profile_email(email, variant) for email in emails])
            return
        for start in range(0, len(emails), 500):
            self.api("rmu", "-tag=" + spec["tag"], *emails[start:start + 500], timeout=60)

    def add_outbounds(self, outbounds):
        handle, path = tempfile.mkstemp(prefix="ado-", suffix=".json")
        try:
            with os.fdopen(handle, "w") as out:
                json.dump({"outbounds": outbounds}, out, ensure_ascii=False)
            self.api("ado", path, timeout=60)
        finally:
            os.unlink(path)

    def remove_outbounds(self, tags):
        self.api("rmo", *tags, timeout=60)

    def add_relay_client(self, spec, client):
        inbound = build_inbound(spec, [client], self.certs.get(spec["id"]))
        handle, path = tempfile.mkstemp(prefix="adu-", suffix=".json")
        try:
            with os.fdopen(handle, "w") as out:
                json.dump({"inbounds": [inbound]}, out, ensure_ascii=False)
            output = self.api("adu", path, timeout=60)
        finally:
            os.unlink(path)
        if not re.search(r"Added [1-9]\d* user", output):
            raise XrayError("adding the Gemini relay client failed: "
                            + (short_error(output) or "no user added"))

    def remove_relay_client(self, spec, email):
        self.api("rmu", "-tag=" + spec["tag"], email, timeout=30)

    def apply_gemini_relays(self):
        """Add or remove relay outbounds and egress credentials in place with
        Xray's API, then publish the guarded rules. Returns (ok, changed,
        needs_restart) so a handshake never restarts the proxy."""
        peers = {}
        for node_id in sorted(self.specs):
            route = self.gemini_routes.get(node_id, {})
            target = as_int(route.get("target"))
            peer = route.get("peer")
            if target and isinstance(peer, dict):
                outbound = gemini_peer_outbound(node_id, target, peer, self.flat_vless)
                peers[outbound["tag"]] = outbound
        clients = {}
        for node_id in sorted(self.specs):
            for client in self.gemini_clients(node_id):
                source = client["email"][len(GEMINI_RELAY_USER):].split("-", 1)[1]
                clients.setdefault(node_id, {})[source] = client
        changed = False
        for tag, outbound in peers.items():
            old = self.gemini_peers.get(tag)
            if old == outbound:
                continue
            if old is not None:
                return False, False, True
            try:
                self.add_outbounds([outbound])
            except XrayError as error:
                log("could not add the Gemini relay outbound: %s" % error)
                return False, changed, False
            self.gemini_peers[tag] = outbound
            self.gemini_outbounds.add(tag)
            log("Gemini relay outbound added: %s" % tag)
            changed = True
        for target in sorted(self.gemini_relay_clients):
            spec = self.specs.get(target)
            variant = gemini_listener(spec) if spec and self.certs.get(target) else None
            applied = self.gemini_relay_clients.get(target, {})
            wanted = clients.get(target, {})
            for source in sorted(applied):
                if source in wanted and applied[source] == wanted[source]["id"]:
                    continue
                if not variant:
                    return False, changed, False
                try:
                    self.remove_relay_client(variant, "%s%d-%s" % (GEMINI_RELAY_USER, target, source))
                except XrayError as error:
                    log("could not remove the Gemini relay client: %s" % error)
                    return False, changed, False
                log("Gemini relay client removed: %s%d-%s" % (GEMINI_RELAY_USER, target, source))
                applied.pop(source, None)
                self.gemini_accepted.get(target, {}).pop(source, None)
                changed = True
        adding = any(applied.get(source) != client["id"]
                     for target, wanted in clients.items()
                     for source, client in wanted.items()
                     for applied in [self.gemini_relay_clients.get(target, {})])
        stale = [tag for tag in self.gemini_peers if tag not in peers]
        if changed or adding or stale:
            self.push_rules()
            if self.pushed_rules is None:
                return False, changed, False
        for target, wanted in sorted(clients.items()):
            spec = self.specs.get(target)
            variant = gemini_listener(spec) if spec and self.certs.get(target) else None
            applied = self.gemini_relay_clients.setdefault(target, {})
            for source, client in sorted(wanted.items()):
                if applied.get(source) == client["id"]:
                    continue
                if not variant:
                    return False, changed, False
                try:
                    self.add_relay_client(variant, client)
                except XrayError as error:
                    log("could not add the Gemini relay client: %s" % error)
                    return False, changed, False
                log("Gemini relay client added: %s" % client["email"])
                applied[source] = client["id"]
                self.gemini_accepted.setdefault(target, {})[source] = hashlib.sha256(client["id"].encode()).hexdigest()
                changed = True
        if stale:
            try:
                self.remove_outbounds(stale)
            except XrayError as error:
                log("could not remove the Gemini relay outbound: %s" % error)
                return False, changed, False
            for tag in stale:
                self.gemini_peers.pop(tag, None)
                self.gemini_outbounds.discard(tag)
                log("Gemini relay outbound removed: %s" % tag)
            changed = True
        return True, changed, False

    def relay_add(self, spec, emails, rows):
        outbounds = []
        for email in emails:
            sub = rows.get(email)
            out = relay_outbound(spec, sub, email, self.flat_vless) if sub else None
            if out:
                outbounds.append(out)
        if not outbounds:
            return
        handle, path = tempfile.mkstemp(prefix="ado-", suffix=".json")
        try:
            with os.fdopen(handle, "w") as out:
                json.dump({"outbounds": outbounds}, out, ensure_ascii=False)
            self.api("ado", path, timeout=60)
        finally:
            os.unlink(path)

    def relay_remove(self, spec, emails):
        tags = [relay_tag(spec, e) for e in emails]
        if tags:
            # rules first, or they would point at a missing outbound
            self.pushed_rules = None
            wanted = ([r for r in self.static_rules() if r.get("ruleTag") not in tags]
                      + self.limit_rules() + self.exit_rules())
            self.set_rules(profile_rules(wanted, self.specs))
            for start in range(0, len(tags), 200):
                try:
                    self.api("rmo", *tags[start:start + 200], timeout=60)
                except XrayError as error:
                    log("node %d: removing relay outbounds: %s" % (spec["id"], error))

    def set_rules(self, rules):
        handle, path = tempfile.mkstemp(prefix="rules-", suffix=".json")
        try:
            with os.fdopen(handle, "w") as out:
                json.dump({"routing": {"rules": rules}}, out, ensure_ascii=False)
            # without -append the whole rule list is replaced, in one step
            self.api("adrules", path, timeout=60)
        finally:
            os.unlink(path)
        self.pushed_rules = fingerprint(rules)
        self.gemini_applied = self.gemini_nodes(rules)

    def push_rules(self):
        rules = profile_rules(self.limit_rules() + self.static_rules() + self.exit_rules(), self.specs)
        if not rules and self.pushed_rules is None and not self.gemini_applied:
            self.pushed_rules = fingerprint(rules)
            return
        if fingerprint(rules) == self.pushed_rules:
            return
        try:
            if rules:
                self.set_rules(rules)
            else:
                # an empty list cannot be sent; one rule that matches nothing clears the rest
                self.set_rules([{"ruleTag": "none", "user": ["nobody|none|0"], "outboundTag": "block"}])
                self.pushed_rules = fingerprint(rules)
        except XrayError as error:
            self.pushed_rules = None
            log("could not update Xray's routing rules: %s" % error)

    # --------------------------------------------------------- statistics

    def collect_traffic(self):
        """Read and reset Xray's per-account counters into the pending report."""
        try:
            output = self.api("statsquery", "-pattern", "user>>>", "-reset", timeout=30)
        except XrayError as error:
            log("could not read usage from Xray: %s" % error)
            return
        try:
            stats = json.loads(output or "{}").get("stat") or []
        except ValueError:
            log("Xray's usage answer is not JSON: %s" % output[:200])
            return
        pending = self.state["pending"]
        for stat in stats:
            name = as_str(stat.get("name"))
            value = as_int(stat.get("value"))
            parts = name.split(">>>")
            if value <= 0 or len(parts) != 4 or parts[0] != "user" or parts[2] != "traffic":
                continue
            node_id, uid = email_node_uid(parts[1])
            if not node_id or node_id not in self.panels:
                continue
            _, slot, revision = profile_identity(parts[1])
            key = '%d:%d:%s' % (uid, slot, revision) if slot else str(uid)
            row = pending.setdefault(str(node_id), {}).setdefault(key, [0, 0])
            if parts[3] == "uplink":
                row[0] += value
            elif parts[3] == "downlink":
                row[1] += value
        self.save_state()

    def report_traffic(self):
        self.collect_traffic()
        pending = self.state["pending"]
        batches = self.state.setdefault('profile_batches', {})
        for node_key, rows in list(pending.items()):
            if node_key in batches:
                continue
            keys = [key for key in rows if re.fullmatch(r'\d+:[12]:[a-f0-9]{64}', key)]
            if keys:
                data = []
                for key in keys[:10000]:
                    uid, slot, revision = key.split(':')
                    ud = rows.pop(key)
                    data.append({'subscription_id': int(uid), 'profile': int(slot), 'revision': revision, 'u': ud[0], 'd': ud[1]})
                batches[node_key] = {'node_id': int(node_key), 'batch_id': uuidlib.uuid4().hex, 'data': data}
                self.save_state()
        if batches and self.save_state() is False:
            return  # Persist the batch ID before anything can be charged.
        for node_key, batch in list(batches.items()):
            node_id = int(node_key)
            if node_id not in self.panels:
                continue  # Never discard an unacknowledged profile batch.
            try:
                result = self.panels[node_id].patch_call('node.profiletraffic', batch)
                if not result.get('accepted'):
                    raise PanelError('traffic batch was not acknowledged')
            except PanelError as error:
                log('node %d: profile usage retained for retry: %s' % (node_id, error))
                continue
            del batches[node_key]
            self.save_state()
        for node_key in list(pending):
            node_id = as_int(node_key)
            rows = pending[node_key]
            if node_id not in self.panels:
                if not any(':' in key for key in rows):
                    pending.pop(node_key, None)
                continue
            if not rows:
                continue
            legacy = {uid: ud for uid, ud in rows.items() if uid.isdigit()}
            if not legacy:
                continue
            data = [{"subscription_id": as_int(uid), "u": ud[0], "d": ud[1]} for uid, ud in legacy.items()]
            try:
                self.panels[node_id].post("/api/traffic/%d" % node_id, data)
            except PanelError as error:
                total = sum(ud[0] + ud[1] for ud in rows.values())
                log("node %d: usage not reported, kept for the next try (%d account(s), %.1f MB): %s"
                    % (node_id, len(rows), total / 1e6, error))
                continue
            for uid in legacy:
                rows.pop(uid, None)
            self.node_status(node_id)["traffic_at"] = int(time.time())
            self.node_status(node_id)["traffic_accounts"] = len(data)
        self.save_state()

    def read_online(self):
        """{email: {ip: last_seen}} of the accounts with live connections."""
        online = {}
        self.online_traffic = {}
        try:
            data = json.loads(self.api("statsonlineiplist", "-all", "-include-traffic", timeout=30) or "{}")
            for user in data.get("users") or []:
                email = as_str(user.get("email"))
                ips = {}
                for entry in user.get("ips") or []:
                    ip = as_str(entry.get("ip"))
                    if ip:
                        ips[ip] = as_int(entry.get("lastSeen", entry.get("last_seen")))
                if email and ips:
                    online[email] = ips
                    traffic = user.get("traffic") if isinstance(user.get("traffic"), dict) else {}
                    self.online_traffic[email] = as_int(traffic.get("uplink")) + as_int(traffic.get("downlink"))
            return online
        except (XrayError, ValueError, AttributeError):
            pass
        # older Xray: the list of online accounts, then each one's addresses
        data = json.loads(self.api("statsgetallonlineusers", timeout=30) or "{}")
        for name in data.get("users") or []:
            parts = as_str(name).split(">>>")
            email = parts[1] if len(parts) == 3 else as_str(name)
            try:
                answer = json.loads(self.api("statsonlineiplist", "-email", email, timeout=10) or "{}")
            except (XrayError, ValueError):
                continue
            ips = {ip: as_int(ts) for ip, ts in (answer.get("ips") or {}).items()}
            if ips:
                online[email] = ips
        return online

    def restore_online_capacity(self):
        """Credit this running core's own IPs before the first admission sync.

        Restarting only the agent must not treat its existing users as capacity
        used entirely on other nodes and remove their authentication records.
        """
        online = self.read_online()
        per_node = {node_id: {} for node_id in self.panels}
        for email, ips in online.items():
            node_id, uid = email_node_uid(email)
            if node_id in per_node and uid:
                per_node[node_id].setdefault(uid, set()).update(ips)
        self.last_online = {node_id: {uid: len(ips) for uid, ips in users.items()}
                            for node_id, users in per_node.items()}

    def enforce_limits(self):
        try:
            online = self.read_online()
        except (XrayError, ValueError) as error:
            log("could not read online addresses from Xray: %s" % error)
            return False
        observed = online
        combined = {}
        for email, ips in online.items():
            canonical, _, _ = profile_identity(email)
            combined.setdefault(canonical, {}).update(ips)
        online = combined
        now = time.time()
        use_limit = as_bool(self.conf.get("ip_limit"))
        blocked, allowed_now = {}, {}
        for email, ips in online.items():
            seen = self.ipstate.setdefault(email, {})
            for ip in ips:
                entry = seen.setdefault(ip, {"first": now, "ok": False})
                entry["seen"] = now
            limit = self.limits.get(email, 0) if use_limit else 0
            if limit <= 0:
                for ip in ips:
                    seen[ip]["ok"] = True
                allowed_now[email] = sorted(ips)
                continue
            keep = sorted((ip for ip, e in seen.items() if e.get("ok") and now - e.get("seen", 0) <= IP_GRACE),
                          key=lambda ip: seen[ip]["first"])
            others = sorted((ip for ip in ips if ip not in keep), key=lambda ip: seen[ip]["first"])
            allowed = set((keep + others)[:limit])
            for ip, entry in seen.items():
                entry["ok"] = ip in allowed
            refused = sorted(ip for ip in ips if ip not in allowed)
            if refused:
                blocked[email] = refused
            allowed_now[email] = sorted(ip for ip in ips if ip in allowed)
        # forget addresses long gone
        for email in list(self.ipstate):
            seen = self.ipstate[email]
            for ip in [ip for ip, e in seen.items() if now - e.get("seen", 0) > 3600]:
                del seen[ip]
            if not seen:
                del self.ipstate[email]
        newly = {e: ips for e, ips in blocked.items() if ips != self.blocked.get(e)}
        for email, ips in newly.items():
            log("device limit: %s is over its limit of %d, refusing %s" % (email, self.limits.get(email, 0), ", ".join(ips)))
        self.blocked = blocked
        self.online = allowed_now
        # Xray's online map is per credential/email and can mirror the same UUID
        # onto both inbounds. Attribute ambiguous membership only to profile
        # counters that actually moved; retain that choice while the account is
        # online so an idle tunnel does not jump back onto both links.
        traffic = getattr(self, 'online_traffic', {})
        counters = getattr(self, 'profile_counters', {})
        assignments = getattr(self, 'profile_assignment', {})
        candidates, active, canonicals = {}, {}, {}
        for email, ips in observed.items():
            canonical, slot, _ = profile_identity(email)
            node, uid = email_node_uid(email)
            if not slot or not node or not uid:
                continue
            key = (node, uid)
            canonicals[key] = canonical
            candidates.setdefault(key, {}).setdefault(slot, {}).update(ips)
            if email in traffic:
                current, previous = traffic[email], counters.get(email)
                if current > 0 and (previous is None or current > previous):
                    active.setdefault(key, set()).add(slot)
                counters[email] = current
        for key, slots in candidates.items():
            if len(slots) == 1:
                assignments[key] = set(slots)
            elif active.get(key):
                assignments[key] = active[key]
        assignments = {key: slots for key, slots in assignments.items() if key in candidates}
        self.profile_counters, self.profile_assignment = counters, assignments

        # Preserve traffic-proven inbound/profile membership separately from merged IP limits.
        self.profile_online = {}
        for (node, uid), slots in candidates.items():
            allowed = set(allowed_now.get(canonicals[(node, uid)], []))
            for slot in assignments.get((node, uid), set()):
                self.profile_online.setdefault(node, []).extend(
                    {'subscription_id': uid, 'ip': ip, 'profile': slot}
                    for ip in candidates[(node, uid)].get(slot, {}) if ip in allowed)
        self.push_rules()
        return True

    def report_online(self):
        # An unavailable observation is not a new heartbeat. Reposting the
        # cached list here would keep disconnected users alive indefinitely
        # during a stats API outage. Preserve enforcement state, but let the
        # panel's last successful observation expire normally.
        if not self.enforce_limits():
            return
        per_node = {}
        for email, ips in self.online.items():
            node_id, uid = email_node_uid(email)
            if node_id in self.panels:
                per_node.setdefault(node_id, []).extend({"subscription_id": uid, "ip": ip} for ip in ips)
        for node_id in self.panels:
            rows = per_node.get(node_id, [])
            counts = {}
            for row in rows:
                counts[row["subscription_id"]] = counts.get(row["subscription_id"], 0) + 1
            status = self.node_status(node_id)
            status["online_accounts"] = len(counts)
            status["online_ips"] = len(rows)
            try:
                snapshot = self.online_snapshot.get(node_id)
                if snapshot is not False:
                    try:
                        payload = {'node_id': node_id, 'data': rows}
                        spec = getattr(self, 'specs', {}).get(node_id, {})
                        if (spec.get('profile_billing') or {}).get('enabled'):
                            payload.update({'profiles_active': True, 'profiles': self.profile_online.get(node_id, [])})
                        self.panels[node_id].patch_call('node.online', payload)
                        self.online_snapshot[node_id] = True
                    except PanelError as error:
                        # Only a panel without this action uses the legacy API.
                        # An outage on a capable panel must not resurrect old rows.
                        if snapshot is None and ('unknown node action' in str(error) or 'HTTP 404' in str(error)):
                            self.online_snapshot[node_id] = False
                        else:
                            raise
                if self.online_snapshot.get(node_id) is False:
                    if rows:
                        self.panels[node_id].post("/api/onlineip/%d" % node_id, rows)
                self.last_online[node_id] = counts
            except PanelError as error:
                log("node %d: online addresses not reported: %s" % (node_id, error))

    # -------------------------------------------------------------- status

    def node_status(self, node_id):
        return self.state["status"].setdefault(str(node_id), {})

    def write_status(self):
        for node in self.conf["nodes"]:
            node_id = node["id"]
            status = self.node_status(node_id)
            spec = self.specs.get(node_id)
            status["running"] = spec is not None
            status["error"] = self.errors.get(node_id, "")
            status["warnings"] = self.warnings.get(node_id, [])
            status["accounts"] = len(self.clients.get(node_id, {}))
            status["blocked"] = sum(len(v) for e, v in self.blocked.items() if email_node_uid(e)[0] == node_id)
            if spec:
                status["summary"] = "%s %s %s port %s%s" % (
                    spec["type"], spec["network"], spec["security"], spec["port"],
                    (" (%s)" % spec["cert_domain"]) if spec["cert_domain"] else "")
                cert = self.certs.get(node_id)
                status["cert"] = cert_summary(cert[0]) if cert else ""
            status["exit"] = self.exit_summary(node)
        self.state["status"]["_agent"] = {"version": VERSION, "at": int(time.time()), "pid": os.getpid()}
        self.save_state()

    # ----------------------------------------------------------------- run

    def guard(self, name, func, *args):
        try:
            func(*args)
        except Exception as error:  # one failing step must not stop the others
            log("%s failed: %s: %s" % (name, type(error).__name__, error))

    def stop(self, *_):
        self.running = False

    def run(self):
        try:
            signal.signal(signal.SIGTERM, self.stop)
            signal.signal(signal.SIGINT, self.stop)
        except ValueError:
            pass  # not the main thread (tests)
        log("digitsell-xray agent %s, Xray %s, node(s) %s" % (
            VERSION, xray_version(self.xray) or "?", ", ".join(str(n["id"]) for n in self.conf["nodes"])))
        self.adguard.start()
        self.warp.start()
        self.torexit.start()
        self.guard("exit locations", self.torexit_sync)
        # restore what the last run reported, so the device limit starts right
        self.guard("restore online capacity", self.restore_online_capacity)
        self.guard("start", self.sync, True)
        self.write_status()
        now = time.time()
        next_sync = now + self.conf["interval"]
        next_limit = now + self.conf["limit_interval"]
        next_online = now  # presence is independent of the slower panel/user sync
        next_cert = now + CERT_CHECK
        poll = min(self.conf["interval"], EXIT_POLL)
        next_exit = now + poll
        while self.running:
            now = time.time()
            if now >= next_sync:
                next_sync = now + self.conf["interval"]
                next_exit = now + poll
                self.guard("exit locations", self.torexit_sync)
                self.guard("sync", self.sync)
                self.guard("traffic report", self.report_traffic)
                self.write_status()
                next_limit = time.time() + self.conf["limit_interval"]
            elif now >= next_exit:
                next_exit = now + poll
                before = fingerprint([self.gemini_wants, self.gemini_routes])
                self.guard("exit locations", self.torexit_sync)
                if fingerprint([self.gemini_wants, self.gemini_routes]) != before:
                    next_sync = now
            elif now >= next_limit:
                next_limit = now + self.conf["limit_interval"]
                if any(self.limits.values()):
                    self.guard("device limit", self.enforce_limits)
            if now >= next_online:
                next_online = time.time() + min(15, self.conf['limit_interval'])
                self.guard("online report", self.report_online)
                self.write_status()
            if now >= next_cert:
                # a certificate not had yet is retried by sync; this renews the ones in place
                next_cert = now + CERT_CHECK
                self.guard("certificate renewal", self.renew_certs)
            time.sleep(1)
        log("stopping; reporting the last usage")
        self.guard("traffic report", self.report_traffic)
        if self.conf["xray_manager"] == "process":
            self.xray_stop()


# ----------------------------------------------------------------- helpers

def xray_version(binary):
    try:
        out = subprocess.run([binary, "version"], stdout=subprocess.PIPE, stderr=subprocess.STDOUT,
                             universal_newlines=True, timeout=10).stdout
        match = re.search(r"Xray (\S+)", out)
        return match.group(1) if match else None
    except (OSError, subprocess.TimeoutExpired):
        return None


def cert_days_left(path):
    if not path or not os.path.isfile(path):
        return None
    try:
        out = subprocess.run(["openssl", "x509", "-enddate", "-noout", "-in", path], stdout=subprocess.PIPE,
                             stderr=subprocess.DEVNULL, universal_newlines=True, timeout=10).stdout
        end = out.strip().split("=", 1)[1]
        expires = time.mktime(time.strptime(end.replace(" GMT", ""), "%b %d %H:%M:%S %Y")) - time.timezone
        return int((expires - time.time()) // 86400)
    except (OSError, IndexError, ValueError, subprocess.TimeoutExpired):
        return None


def cert_summary(path):
    days = cert_days_left(path)
    if days is None:
        return path
    kind = "self-signed" if "self-signed" in path else "valid"
    return "%s, %d day(s) left" % (kind, days)


# ------------------------------------------------------------- commands

def cmd_check(conf, render_only=False):
    agent = Agent(conf)
    ok = True
    specs, clients = {}, {}
    for node in conf["nodes"]:
        node_id = node["id"]
        try:
            raw, subs, _ = agent.fetch(node_id, fresh=True)
            spec = parse_node(node_id, raw)
        except (PanelError, NodeError) as error:
            ok = False
            if not render_only:
                print("node %d: ERROR %s" % (node_id, error))
            continue
        chosen, limits = select_users(spec, subs, {})
        specs[node_id] = spec
        clients[node_id] = chosen
        agent.subs[node_id] = {user_email(node_id, s): s for s in subs if isinstance(s, dict)}
        if render_only:
            continue
        print("node %d: %s / %s / %s, port %s%s" % (
            node_id, spec["type"], spec["network"], spec["security"], spec["port"],
            (", listen " + spec["listen"]) if spec["listen"] else ""))
        if spec["security"] == "tls":
            print("    certificate: %s mode, domain %s" % (spec["certmode"], spec["cert_domain"] or "-"))
        if spec["network"] in ("ws", "xhttp", "httpupgrade"):
            print("    path %s, host %s%s" % (as_str(spec["net"].get("path")) or "/", as_str(spec["net"].get("host")) or "-",
                                         (", mode " + (as_str(spec["net"].get("mode")) or "auto")) if spec["network"] == "xhttp" else ""))
        print("    accounts: %d from the panel, %d let on (%d with a device limit)" % (
            len(subs), len(chosen), sum(1 for v in limits.values() if v)))
        if spec["relay"]:
            r = spec["relay"]
            print("    relay to %s:%d (%s / %s / %s)" % (r["address"], r["port"], r["type"], r["network"], r["security"]))
        if spec["rules"]:
            print("    %d block rule(s) from the panel" % len(spec["rules"]))
        for note in node_warnings(spec):
            print("    note: " + note)
    if render_only:
        agent.specs, agent.clients = specs, clients
        for node_id, spec in specs.items():
            if spec["security"] == "tls" and spec["certmode"] != "none":
                crt, key = agent.lego_paths(spec["cert_domain"]) if spec["certmode"] in ("http", "tls", "dns") else \
                    (os.path.join(ETC, "certs", spec["cert_domain"] + ".crt"), os.path.join(ETC, "certs", spec["cert_domain"] + ".key"))
                node = agent.node_conf.get(node_id, {})
                cert = agent.conf["cert"]
                if (node.get("cert_issue_mode") or spec["certmode"]) == "file":
                    for pair in [(node.get("cert_file"), node.get("key_file")), (cert.get("file"), cert.get("key"))]:
                        if all(path and os.path.isfile(path) for path in pair):
                            crt, key = pair
                            break
                agent.certs[node_id] = (crt, key)
        print(dumps(agent.build_config()), end="")
    return 0 if ok else 1


def cmd_status(conf):
    path = os.path.join(conf["state_dir"], "state.json")
    try:
        with open(path) as handle:
            state = json.load(handle)
    except (OSError, ValueError):
        print("no status yet (%s) - is digitsell-xray-agent running?" % path)
        return 1
    status = state.get("status") or {}
    agent = status.get("_agent") or {}
    age = int(time.time()) - as_int(agent.get("at"))
    print("agent %s, last update %ds ago" % (agent.get("version", "?"), age))
    for node in conf["nodes"]:
        st = status.get(str(node["id"])) or {}
        line = "node %d: " % node["id"]
        if st.get("running"):
            line += "%s, %d account(s), %d online from %d address(es)" % (
                st.get("summary", ""), st.get("accounts", 0), st.get("online_accounts", 0), st.get("online_ips", 0))
            if st.get("blocked"):
                line += ", %d address(es) refused by the device limit" % st["blocked"]
        else:
            line += "NOT RUNNING"
        print(line)
        if st.get("cert"):
            print("    certificate: " + st["cert"])
        if st.get("exit"):
            print("    exit: " + st["exit"])
        if st.get("traffic_at"):
            print("    usage last reported %ds ago (%d account(s))" % (int(time.time()) - st["traffic_at"], st.get("traffic_accounts", 0)))
        if st.get("error"):
            print("    error: " + st["error"])
        for note in st.get("warnings") or []:
            print("    note: " + note)
    pending = state.get("pending") or {}
    waiting = sum(len(v) for v in pending.values())
    if waiting:
        print("usage waiting for the panel: %d account(s)" % waiting)
    return 0


def cmd_doctor(conf):
    problems = 0

    def say(ok, text):
        nonlocal problems
        if not ok:
            problems += 1
        print(("  ok   " if ok else "  FAIL ") + text)

    print("services")
    for unit in (conf["service"], "digitsell-xray-agent"):
        active = subprocess.run(["systemctl", "is-active", unit], stdout=subprocess.PIPE,
                                universal_newlines=True).stdout.strip()
        say(active == "active", "%s: %s" % (unit, active))

    print("xray")
    version = xray_version(conf["xray"])
    say(version is not None, "binary %s: %s" % (conf["xray"], version or "missing"))
    agent = Agent(conf)
    try:
        agent.api("statsquery", "-pattern", "nothing>>>", timeout=3)
        say(True, "API answers at %s" % conf["api"])
    except XrayError as error:
        say(False, "API at %s: %s" % (conf["api"], error))
    if os.path.isfile(conf["xray_config"]):
        try:
            with open(conf["xray_config"]) as handle:
                error = agent.test_config(json.load(handle))
        except ValueError as exc:
            error = str(exc)
        say(error is None, "config %s %s" % (conf["xray_config"], "is valid" if error is None else ": " + error))
    else:
        say(False, "config %s is missing (the agent writes it)" % conf["xray_config"])

    print("panel")
    listening = subprocess.run(["ss", "-Hltnu"], stdout=subprocess.PIPE, stderr=subprocess.DEVNULL,
                               universal_newlines=True).stdout
    for node in conf["nodes"]:
        node_id = node["id"]
        try:
            raw, _ = agent.panels[node_id].get_json("/api/server/%d" % node_id)
            spec = parse_node(node_id, raw)
            answer, _ = agent.panels[node_id].get_json("/api/subscriptions/%d" % node_id)
            subs = answer.get("subscriptions") or [] if isinstance(answer, dict) else []
            say(True, "node %d: %s %s %s port %s, %d account(s)" % (
                node_id, spec["type"], spec["network"], spec["security"], spec["port"], len(subs)))
        except (PanelError, NodeError) as error:
            say(False, "node %d: %s" % (node_id, error))
            continue
        first = spec["port"].split("-")[0]
        say(re.search(r"[:\]]%s\s" % re.escape(first), listening) is not None, "node %d: something listens on port %s" % (node_id, first))
        if spec["security"] == "tls" and spec["certmode"] != "none":
            crt = agent.lego_paths(spec["cert_domain"])[0] if spec["certmode"] in ("http", "tls", "dns") else None
            if crt and os.path.isfile(crt):
                days = cert_days_left(crt)
                say(days is not None and days > 7, "node %d: certificate for %s, %s day(s) left" % (node_id, spec["cert_domain"], days))
            elif spec["certmode"] in ("http", "tls", "dns"):
                say(False, "node %d: no Let's Encrypt certificate for %s yet (see: journalctl -u digitsell-xray-agent)" % (node_id, spec["cert_domain"]))
            try:
                resolved = sorted({a[4][0] for a in socket.getaddrinfo(spec["cert_domain"], None)})
                print("       %s resolves to %s" % (spec["cert_domain"], ", ".join(resolved)))
            except OSError as error:
                say(False, "node %d: %s does not resolve: %s" % (node_id, spec["cert_domain"], error))
        for note in node_warnings(spec):
            print("       note: " + note)

    print("system")
    try:
        with open("/proc/sys/net/ipv4/tcp_congestion_control") as handle:
            cc = handle.read().strip()
        say(cc == "bbr", "TCP congestion control: %s" % cc)
    except OSError:
        pass
    ntp = subprocess.run(["timedatectl", "show", "-p", "NTPSynchronized", "--value"], stdout=subprocess.PIPE,
                         stderr=subprocess.DEVNULL, universal_newlines=True).stdout.strip()
    if ntp:
        say(ntp == "yes", "clock synchronised (VMess and REALITY need the right time): %s" % ntp)
    print()
    print("all good" if problems == 0 else "%d problem(s)" % problems)
    return 0 if problems == 0 else 1


def main():
    args = sys.argv[1:]
    path = DEFAULT_CONFIG
    if "--config" in args:
        i = args.index("--config")
        path = args[i + 1]
        del args[i:i + 2]
    command = args[0] if args else "run"
    try:
        conf = load_config(path)
    except (OSError, ValueError) as error:
        print("cannot read %s: %s" % (path, error), file=sys.stderr)
        return 2
    if command == "run":
        Agent(conf).run()
        return 0
    if command == "check":
        return cmd_check(conf)
    if command == "render":
        return cmd_check(conf, render_only=True)
    if command == "status":
        return cmd_status(conf)
    if command == "doctor":
        return cmd_doctor(conf)
    if command in ("version", "--version"):
        print(VERSION)
        return 0
    print(__doc__.strip().split("Usage:")[1], file=sys.stderr)
    return 2


if __name__ == "__main__":
    sys.exit(main())
