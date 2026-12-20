#!/usr/bin/env python3
"""Transparent Gemini/Antigravity relay for OpenVPN and WireGuard nodes.

A VPN ingress node takes packets by IPv4 address, not by domain. To send only
Gemini/Antigravity traffic through an Xray exit server:

  * the agent resolves the Gemini/Antigravity domains into an ipset;
  * packets from the tunnel interfaces whose destination is in that set are
    redirected with TPROXY to a small local Xray instance;
  * that Xray instance reads the TLS SNI, routes Gemini/Antigravity domains
    through a VLESS outbound to the exit server (the same relay credential the
    Xray nodes use) and lets any other SNI leave through the normal route;
  * QUIC (UDP 443) to those addresses is dropped so browsers use TCP.

The exit server's existing Xray relay rules already allow only Gemini and
Antigravity over ports 80/443 for the synthetic user, so a shared Google IP
never becomes a general proxy.

Python 3.6+, standard library only.
"""

import json
import os
import socket
import struct
import subprocess
import threading
import time

import gemini_dns

DEFAULT_DOMAINS = gemini_dns.GEMINI_DOMAINS
DNS_REFRESH = 30


def _skip_name(data, offset):
    while offset < len(data):
        length = data[offset]
        if length == 0:
            return offset + 1
        if length & 0xC0 == 0xC0:
            return offset + 2
        offset += 1 + length
    return None


def parse_a_answers(data):
    """All IPv4 addresses from the answer section of a DNS response."""
    if len(data) < 12:
        return []
    _, flags, qdcount, ancount, _, _ = struct.unpack("!HHHHHH", data[:12])
    if flags & 0x8000 == 0 or flags & 0x000F != 0:
        return []
    offset = 12
    for _ in range(qdcount):
        name_end = _skip_name(data, offset)
        if name_end is None:
            return []
        offset = name_end + 4
    found = []
    for _ in range(ancount):
        name_end = _skip_name(data, offset)
        if name_end is None or name_end + 10 > len(data):
            return found
        rtype, rclass, _, rdlength = struct.unpack("!HHIH", data[name_end:name_end + 10])
        start = name_end + 10
        end = start + rdlength
        if end > len(data):
            return found
        if rtype == 1 and rclass == 1 and rdlength == 4:
            found.append(socket.inet_ntoa(data[start:end]))
        offset = end
    return found


def query_a(domain, upstreams, timeout=1.5):
    labels = b"".join(bytes([len(part)]) + part.encode("ascii") for part in domain.strip(".").split("."))
    question = labels + b"\x00" + struct.pack("!HH", 1, 1)
    query = struct.pack("!HHHHHH", 0x4750, 0x0100, 1, 0, 0, 0) + question
    for server in upstreams:
        family = socket.AF_INET6 if ":" in server else socket.AF_INET
        sock = socket.socket(family, socket.SOCK_DGRAM)
        sock.settimeout(timeout)
        try:
            sock.sendto(query, (server, 53))
            reply, _ = sock.recvfrom(4096)
            answers = parse_a_answers(reply)
            if answers:
                return answers
        except Exception:
            continue
        finally:
            sock.close()
    return []


def resolve_domains(domains, upstreams):
    seen = set()
    for domain in domains:
        for address in query_a(domain, upstreams):
            seen.add(address)
    return sorted(seen)


def relay_outbound(peer):
    """The VLESS outbound matching the Xray agent's relay client."""
    user = {"id": peer["key"], "encryption": "none"}
    if peer.get("flow"):
        user["flow"] = peer["flow"]
    stream = {"network": peer["network"], "security": "tls",
              "tlsSettings": {"serverName": peer["serverName"]}}
    if peer["network"] == "ws":
        stream["wsSettings"] = {"path": peer["path"]}
        if peer.get("host"):
            stream["wsSettings"]["host"] = peer["host"]
    return {"tag": "relay", "protocol": "vless",
            "settings": {"vnext": [{"address": peer["address"], "port": peer["port"], "users": [user]}]},
            "streamSettings": stream}


def relay_config(peer, domains, port):
    rules = [
        {"inboundTag": ["tproxy-in"], "domain": ["full:" + domain for domain in domains],
         "port": "80,443", "outboundTag": "relay"},
        {"inboundTag": ["tproxy-in"], "outboundTag": "direct"},
    ]
    return {
        "log": {"loglevel": "warning"},
        "inbounds": [{
            "tag": "tproxy-in", "listen": "0.0.0.0", "port": int(port),
            "protocol": "dokodemo-door",
            "settings": {"network": "tcp", "followRedirect": True},
            "streamSettings": {"sockopt": {"tproxy": "tproxy"}},
            "sniffing": {"enabled": True, "destOverride": ["tls"], "routeOnly": False},
        }],
        "outbounds": [relay_outbound(peer), {"tag": "direct", "protocol": "freedom"}],
        "routing": {"domainStrategy": "AsIs", "rules": rules},
    }


class RelayError(Exception):
    pass


class GeminiRelay:
    """Local transparent relay process plus its ipset and policy routing."""

    def __init__(self, xray_bin, work_dir, ifaces, port, mark, table, ipset_name, log=None):
        self.xray_bin = xray_bin
        self.work_dir = work_dir
        self.config_path = os.path.join(work_dir, "gemini-relay.json")
        self.log_path = os.path.join(work_dir, "gemini-relay.log")
        self.port = int(port)
        self.mark = str(mark)
        self.mark_mask = str(mark)
        self.table = str(table)
        self.ifaces = [str(item) for item in ifaces if item]
        self.ipset = ipset_name
        self.chain = "DSGEM-" + ipset_name[-1].upper()
        self.log = log or (lambda *parts: None)
        self.process = None
        self.peer_fingerprint = None
        self.ips = []
        self.ips_at = 0.0
        self.domains = list(DEFAULT_DOMAINS)
        self.lock = threading.RLock()
        self.active = False
        self._configured = False
        self._rules_ready = False
        self._policy_ready = False
        self._ipset_ips = None

    # ---------------------------------------------------------- commands

    @staticmethod
    def _run(*args, timeout=10):
        return subprocess.run(args, stdout=subprocess.PIPE, stderr=subprocess.STDOUT,
                              universal_newlines=True, timeout=timeout)

    def _iptables(self, *args):
        return self._run("iptables", "-t", "mangle", *args)

    # ---------------------------------------------------------- ipset

    def ensure_ipset(self, addresses):
        temp = self.ipset + "-n"
        for name in (self.ipset, temp):
            done = self._run("ipset", "create", name, "hash:net", "family", "inet", "maxelem", "65536", "-exist")
            if done.returncode != 0:
                raise RelayError("ipset create %s: %s" % (name, (done.stdout or "").strip()[:160]))
        self._run("ipset", "flush", temp)
        if addresses:
            payload = "".join("add %s %s\n" % (temp, address) for address in addresses)
            done = subprocess.run(["ipset", "restore"], input=payload, stdout=subprocess.PIPE,
                                  stderr=subprocess.STDOUT, universal_newlines=True, timeout=10)
            if done.returncode != 0:
                raise RelayError("ipset restore: %s" % ((done.stdout or "").strip()[:160]))
        done = self._run("ipset", "swap", temp, self.ipset)
        if done.returncode != 0:
            raise RelayError("ipset swap: %s" % ((done.stdout or "").strip()[:160]))
        self._run("ipset", "destroy", temp)
        return True

    # ---------------------------------------------------------- routing

    def ensure_policy(self):
        rule = "fwmark %s lookup %s" % (self.mark, self.table)
        shown = self._run("ip", "-4", "rule", "show")
        if rule not in (shown.stdout or ""):
            done = self._run("ip", "-4", "rule", "add", "fwmark", self.mark, "lookup", self.table)
            if done.returncode != 0:
                raise RelayError("ip rule add: %s" % ((done.stdout or "").strip()[:160]))
        done = self._run("ip", "-4", "route", "replace", "local", "0.0.0.0/0", "dev", "lo", "table", self.table)
        if done.returncode != 0:
            raise RelayError("ip route: %s" % ((done.stdout or "").strip()[:160]))
        return True

    def ensure_rules(self, interfaces):
        self._iptables("-N", self.chain)  # ignore "already exists"
        self._iptables("-F", self.chain)
        for iface in interfaces:
            done = self._iptables("-A", self.chain, "-i", iface, "-p", "udp", "--dport", "443",
                                  "-m", "set", "--match-set", self.ipset, "dst", "-j", "DROP")
            if done.returncode != 0:
                raise RelayError("TProxy UDP rule: %s" % ((done.stdout or "").strip()[:160]))
            done = self._iptables("-A", self.chain, "-i", iface, "-p", "tcp",
                                  "-m", "multiport", "--dports", "80,443",
                                  "-m", "set", "--match-set", self.ipset, "dst",
                                  "-j", "TPROXY", "--tproxy-mark", "%s/%s" % (self.mark, self.mark_mask),
                                  "--on-port", str(self.port))
            if done.returncode != 0:
                raise RelayError("TProxy TCP rule: %s" % ((done.stdout or "").strip()[:160]))
        hooked = self._iptables("-C", "PREROUTING", "-j", self.chain)
        if hooked.returncode != 0:
            done = self._iptables("-I", "PREROUTING", "1", "-j", self.chain)
            if done.returncode != 0:
                raise RelayError("TProxy hook: %s" % ((done.stdout or "").strip()[:160]))
        return True

    def remove_rules(self):
        self._iptables("-D", "PREROUTING", "-j", self.chain)
        self._iptables("-F", self.chain)
        self._iptables("-X", self.chain)

    def remove_policy(self):
        self._run("ip", "-4", "rule", "del", "fwmark", self.mark, "lookup", self.table)
        self._run("ip", "-4", "route", "flush", "table", self.table)

    def remove_ipset(self):
        self._run("ipset", "destroy", self.ipset)
        self._run("ipset", "destroy", self.ipset + "-n")

    # ---------------------------------------------------------- xray

    def _stop_process(self):
        if self.process is not None:
            try:
                self.process.terminate()
                self.process.wait(timeout=5)
            except Exception:
                try:
                    self.process.kill()
                except Exception:
                    pass
            self.process = None
        self.peer_fingerprint = None

    def _start_process(self, config):
        os.makedirs(self.work_dir, exist_ok=True)
        with open(self.config_path, "w") as handle:
            json.dump(config, handle, ensure_ascii=False, indent=2)
        check = subprocess.run([self.xray_bin, "run", "-test", "-c", self.config_path],
                               stdout=subprocess.PIPE, stderr=subprocess.STDOUT,
                               universal_newlines=True, timeout=15)
        if check.returncode != 0:
            raise RelayError("xray config: %s" % ((check.stdout or "").strip()[-300:]))
        with open(self.log_path, "a") as log_handle:
            self.process = subprocess.Popen([self.xray_bin, "run", "-c", self.config_path],
                                            stdout=log_handle, stderr=subprocess.STDOUT)

    # ---------------------------------------------------------- public

    def sync(self, enabled, peer, domains, interfaces, upstreams):
        """Bring the tunnel into line; return True when it is fully active."""
        with self.lock:
            if not enabled or not isinstance(peer, dict) or not interfaces:
                self.stop()
                return False
            try:
                if not os.access(self.xray_bin, os.X_OK):
                    raise RelayError("xray binary missing at %s" % self.xray_bin)
                self.domains = list(domains or DEFAULT_DOMAINS)
                if not self.ips or time.time() - self.ips_at >= DNS_REFRESH:
                    fresh = resolve_domains(self.domains, upstreams)
                    self.ips_at = time.time()
                    if fresh:
                        self.ips = fresh
                    elif not self.ips:
                        raise RelayError("could not resolve the Gemini domains")
                if self.ips != self._ipset_ips:
                    self.ensure_ipset(self.ips)
                    self._ipset_ips = list(self.ips)
                if not self._policy_ready:
                    self.ensure_policy()
                    self._policy_ready = True
                new_ifaces = [str(item) for item in interfaces if item]
                if new_ifaces != self.ifaces or not self._rules_ready:
                    self.ifaces = new_ifaces
                    self.ensure_rules(self.ifaces)
                    self._rules_ready = True
                self._configured = True
                fingerprint = json.dumps(peer, sort_keys=True)
                if self.process is not None and self.process.poll() is not None:
                    self.log("gemini relay: xray exited, restarting")
                    self.process = None
                    self.peer_fingerprint = None
                if self.peer_fingerprint != fingerprint or self.process is None:
                    self._stop_process()
                    self._start_process(relay_config(peer, self.domains, self.port))
                    self.peer_fingerprint = fingerprint
                    self.log("gemini relay: started through %s:%s" % (peer.get("address"), peer.get("port")))
                time.sleep(0.2)
                self.active = self.process is not None and self.process.poll() is None
                return self.active
            except Exception as error:
                self.log("gemini relay: %s" % error)
                self.active = False
                return False

    def stop(self):
        with self.lock:
            if (not self._configured and self.process is None and not self.active
                    and not self._rules_ready and not self._policy_ready and self._ipset_ips is None):
                return
            was_active = (self._configured or self.process is not None or self.active
                          or self._rules_ready or self._policy_ready)
            self._stop_process()
            self.remove_rules()
            self.remove_policy()
            self.remove_ipset()
            self.active = False
            self._configured = False
            self._rules_ready = False
            self._policy_ready = False
            self._ipset_ips = None
            if was_active:
                self.log("gemini relay: stopped")
