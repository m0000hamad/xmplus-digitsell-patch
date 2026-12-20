#!/usr/bin/env python3
"""IPv4-only DNS filtering for Gemini and Antigravity on the VPN nodes.

OpenVPN and WireGuard tunnels on this platform carry IPv4 only, but a customer
whose device has native IPv6 still resolves AAAA records and may send Gemini
traffic around the tunnel. When the panel enables Gemini for a VPN node, the
node redirects its tunnel customers' DNS to this small forwarder; for the
Gemini and Antigravity names it answers A normally and suppresses AAAA (and
HTTPS/SVCB hints) so clients stay on the tunnel's IPv4 path. Everything else
is forwarded unchanged, and with the switch off every query is passed through.

Python 3.6+, standard library only.
"""

import re
import socket
import socketserver
import struct
import subprocess
import threading
import time

GEMINI_DOMAINS = (
    "gemini.google.com", "antigravity.google", "generativelanguage.googleapis.com",
    "aicode.googleapis.com", "cloudcode-pa.googleapis.com", "daily-cloudcode-pa.googleapis.com",
    "businessaicode.googleapis.com", "aiplatform.googleapis.com", "oauth2.googleapis.com",
)
DNS_PORT = 53
UPSTREAM_TIMEOUT = 2.5


def parse_question(data):
    """Return the question of a DNS query, or None if it is malformed."""
    if len(data) < 12:
        return None
    ident, flags, qdcount = struct.unpack("!HHH", data[:6])
    if qdcount < 1:
        return None
    labels = []
    offset = 12
    total = 0
    while True:
        if offset >= len(data):
            return None
        length = data[offset]
        offset += 1
        if length == 0:
            break
        if length & 0xC0 or offset + length > len(data) or total > 253:
            return None
        labels.append(data[offset:offset + length].decode("ascii", "replace"))
        offset += length
        total += length + 1
    if offset + 4 > len(data):
        return None
    qtype, qclass = struct.unpack("!HH", data[offset:offset + 4])
    offset += 4
    return {
        "id": ident, "flags": flags, "name": ".".join(labels).lower().rstrip("."),
        "qtype": qtype, "qclass": qclass, "question_end": offset,
    }


def is_gemini_name(name, domains):
    name = (name or "").lower().rstrip(".")
    for domain in domains:
        domain = domain.lower()
        if name == domain or name.endswith("." + domain):
            return True
    return False


def empty_response(query, info, rcode=0):
    """A response with the same question and no answers (NODATA for rcode 0)."""
    flags = 0x8000 | (info["flags"] & 0x0100) | 0x0080 | (rcode & 0x000F)
    header = struct.pack("!HHHHHH", info["id"], flags, 1, 0, 0, 0)
    return header + query[12:info["question_end"]]


class GeminiFilter:
    """Answers DNS queries with Gemini names kept on IPv4 while enabled."""

    def __init__(self, upstreams=None, domains=None, log=None):
        self.upstreams = list(upstreams or ["1.1.1.1", "8.8.8.8"])
        self.domains = list(domains or GEMINI_DOMAINS)
        self.enabled = False
        self.log = log or (lambda *parts: None)
        self.lock = threading.Lock()
        self.queries = 0
        self.filtered = 0

    def set_domains(self, domains):
        clean = []
        for item in domains or []:
            value = str(item).strip().lower().rstrip(".")
            if value and "." in value and len(value) < 254:
                clean.append(value)
        if clean:
            self.domains = clean

    def answer(self, query, tcp=False):
        info = parse_question(query)
        if info is None:
            return self.forward(query, tcp)
        if self.enabled and is_gemini_name(info["name"], self.domains):
            # AAAA, SVCB and HTTPS records would advertise IPv6 (or hints for
            # it); tell the client there are none so it uses the A record.
            if info["qtype"] in (28, 64, 65):
                with self.lock:
                    self.queries += 1
                    self.filtered += 1
                return empty_response(query, info)
        with self.lock:
            self.queries += 1
        return self.forward(query, tcp)

    # ------------------------------------------------------------ upstream

    def forward(self, query, tcp=False):
        info = parse_question(query)
        for server in self.upstreams:
            try:
                reply = self._query_tcp(server, query) if tcp else self._query_udp(server, query)
            except Exception as error:
                self.log("gemini dns: upstream", server, "failed:", error)
                continue
            if reply and (info is None or len(reply) < 2 or reply[:2] == query[:2]):
                if len(reply) >= 4 and (reply[2] & 0x02) and not tcp:
                    try:
                        return self._query_tcp(server, query) or reply
                    except Exception:
                        return reply
                return reply
        self.log("gemini dns: every upstream failed for", info["name"] if info else "query")
        if info is not None:
            return empty_response(query, info, 2)
        return None

    def _query_udp(self, server, query):
        family = socket.AF_INET6 if ":" in server else socket.AF_INET
        sock = socket.socket(family, socket.SOCK_DGRAM)
        sock.settimeout(UPSTREAM_TIMEOUT)
        try:
            sock.sendto(query, (server, 53))
            reply, _ = sock.recvfrom(4096)
            return reply
        finally:
            sock.close()

    def _query_tcp(self, server, query):
        family = socket.AF_INET6 if ":" in server else socket.AF_INET
        sock = socket.socket(family, socket.SOCK_STREAM)
        sock.settimeout(UPSTREAM_TIMEOUT)
        try:
            sock.connect((server, 53))
            sock.sendall(struct.pack("!H", len(query)) + query)
            header = self._recv_exact(sock, 2)
            if len(header) < 2:
                return None
            length = struct.unpack("!H", header)[0]
            return self._recv_exact(sock, length)
        finally:
            sock.close()

    @staticmethod
    def _recv_exact(sock, length):
        chunks = []
        remaining = length
        while remaining > 0:
            part = sock.recv(remaining)
            if not part:
                break
            chunks.append(part)
            remaining -= len(part)
        return b"".join(chunks)


# --------------------------------------------------------------- sockets

class _UdpHandler(socketserver.BaseRequestHandler):
    def handle(self):
        data, sock = self.request
        try:
            reply = self.server.filter.answer(data, tcp=False)
        except Exception:
            reply = None
        if reply:
            try:
                sock.sendto(reply, self.client_address)
            except OSError:
                pass


class _TcpHandler(socketserver.BaseRequestHandler):
    def handle(self):
        conn = self.request
        conn.settimeout(10)
        try:
            while True:
                header = GeminiFilter._recv_exact(conn, 2)
                if len(header) < 2:
                    return
                length = struct.unpack("!H", header)[0]
                if length == 0 or length > 4096:
                    return
                query = GeminiFilter._recv_exact(conn, length)
                if len(query) < length:
                    return
                reply = self.server.filter.answer(query, tcp=True)
                if not reply:
                    return
                conn.sendall(struct.pack("!H", len(reply)) + reply)
        except (OSError, socket.timeout):
            return
        finally:
            try:
                conn.close()
            except OSError:
                pass


class _UdpServer(socketserver.ThreadingUDPServer):
    allow_reuse_address = True
    daemon_threads = True


class _TcpServer(socketserver.ThreadingTCPServer):
    allow_reuse_address = True
    daemon_threads = True


class TunnelDns:
    """DNS listeners on the node's tunnel gateway addresses (port 53)."""

    def __init__(self, filterer, log=None, port=DNS_PORT):
        self.filter = filterer
        self.log = log or filterer.log
        self.port = port
        self.servers = {}
        self.lock = threading.Lock()

    def sync(self, gateways):
        """gateways: iterable of (interface, ipv4 address) to listen on."""
        wanted = sorted({str(ip) for _, ip in gateways if ip})
        with self.lock:
            for key in list(self.servers):
                if key[0] not in wanted:
                    self._stop_one(key)
            for ip in wanted:
                for proto in ("udp", "tcp"):
                    key = (ip, proto)
                    if key in self.servers:
                        continue
                    try:
                        self._start_one(ip, proto)
                    except Exception as error:
                        self.log("gemini dns: cannot listen on %s/%s port %s: %s" % (ip, proto, self.port, error))

    def _start_one(self, ip, proto):
        base = _UdpServer if proto == "udp" else _TcpServer
        handler = _UdpHandler if proto == "udp" else _TcpHandler
        server = base((ip, self.port), handler)
        server.filter = self.filter
        thread = threading.Thread(target=server.serve_forever, kwargs={"poll_interval": 0.3}, daemon=True)
        thread.start()
        self.servers[(ip, proto)] = (server, thread)

    def _stop_one(self, key):
        server, thread = self.servers.pop(key)
        try:
            server.shutdown()
        except Exception:
            pass
        try:
            server.server_close()
        except Exception:
            pass
        try:
            thread.join(timeout=1)
        except Exception:
            pass

    def bound(self, gateways):
        ips = {str(ip) for _, ip in gateways if ip}
        if not ips:
            return False
        return all((ip, proto) in self.servers for ip in ips for proto in ("udp", "tcp"))

    def stop(self):
        with self.lock:
            for key in list(self.servers):
                self._stop_one(key)

    def wait_ready(self, gateways, timeout=2.0):
        deadline = time.time() + timeout
        while time.time() < deadline:
            if self.bound(gateways):
                return True
            time.sleep(0.05)
        return self.bound(gateways)

# ---------------------------------------------------------- server helpers


def ipv4_interfaces(accept):
    """[(interface, address)] for every IPv4 interface whose name accept()s."""
    try:
        done = subprocess.run(["ip", "-4", "-o", "addr", "show"], stdout=subprocess.PIPE,
                              stderr=subprocess.DEVNULL, universal_newlines=True, timeout=5)
    except (OSError, subprocess.SubprocessError):
        return []
    pattern = re.compile(r"^\d+:\s+(\S+)\s+inet\s+(\d+\.\d+\.\d+\.\d+)/\d+")
    found = []
    for line in (done.stdout or "").splitlines():
        match = pattern.match(line)
        if match and accept(match.group(1)):
            found.append((match.group(1), match.group(2)))
    return sorted(found)


class DnsRedirect:
    """Redirects port 53 of the tunnel interfaces to the local filter."""

    def __init__(self, log=None, iptables="iptables"):
        self.log = log or (lambda *parts: None)
        self.iptables = iptables
        self.interfaces = set()
        self.enabled = False

    def _rule(self, iface, proto):
        return ["-t", "nat", "-p", proto, "--dport", "53", "-j", "REDIRECT", "--to-ports", "53"]

    def _present(self, iface, proto):
        try:
            done = subprocess.run([self.iptables, "-t", "nat", "-C", "PREROUTING", "-i", iface]
                                  + self._rule(iface, proto), stdout=subprocess.DEVNULL,
                                  stderr=subprocess.DEVNULL, timeout=5)
            return done.returncode == 0
        except (OSError, subprocess.SubprocessError):
            return False

    def _add(self, iface, proto):
        if self._present(iface, proto):
            return True
        try:
            done = subprocess.run([self.iptables, "-t", "nat", "-I", "PREROUTING", "1", "-i", iface]
                                  + self._rule(iface, proto), stdout=subprocess.PIPE,
                                  stderr=subprocess.STDOUT, universal_newlines=True, timeout=5)
            if done.returncode != 0:
                self.log("gemini dns: iptables failed for %s/%s: %s" % (iface, proto, (done.stdout or "").strip()[:160]))
            return done.returncode == 0
        except (OSError, subprocess.SubprocessError) as error:
            self.log("gemini dns: iptables failed for %s/%s: %s" % (iface, proto, error))
            return False

    def _remove(self, iface, proto):
        for _ in range(8):
            try:
                done = subprocess.run([self.iptables, "-t", "nat", "-D", "PREROUTING", "-i", iface]
                                      + self._rule(iface, proto), stdout=subprocess.DEVNULL,
                                      stderr=subprocess.DEVNULL, timeout=5)
            except (OSError, subprocess.SubprocessError):
                return
            if done.returncode != 0:
                return

    def apply(self, interfaces, enabled):
        """Bring the iptables redirects in line and return whether they are
        active for every given interface."""
        names = {str(name) for name in interfaces if name}
        removed = self.interfaces - names
        for iface in sorted(removed):
            for proto in ("udp", "tcp"):
                self._remove(iface, proto)
        added = names - self.interfaces
        if enabled:
            for iface in sorted(added):
                for proto in ("udp", "tcp"):
                    self._add(iface, proto)
            # make sure rules that were dropped by a firewall refresh come back
            for iface in sorted(names & self.interfaces):
                for proto in ("udp", "tcp"):
                    self._add(iface, proto)
            active = bool(names) and all(self._present(iface, proto) for iface in names for proto in ("udp", "tcp"))
        else:
            for iface in sorted(names):
                for proto in ("udp", "tcp"):
                    self._remove(iface, proto)
            active = False
        self.interfaces = names if enabled or names else set()
        self.enabled = enabled
        return active

    def clear(self):
        for iface in sorted(self.interfaces):
            for proto in ("udp", "tcp"):
                self._remove(iface, proto)
        self.interfaces = set()
        self.enabled = False
