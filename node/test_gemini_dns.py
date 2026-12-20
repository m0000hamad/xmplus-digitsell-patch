import os
import socket
import struct
import sys
import unittest

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import gemini_dns


def make_query(name, qtype, ident=0x1234):
    labels = b"".join(bytes([len(part)]) + part.encode("ascii") for part in name.split("."))
    question = labels + b"\x00" + struct.pack("!HH", qtype, 1)
    header = struct.pack("!HHHHHH", ident, 0x0100, 1, 0, 0, 0)
    return header + question


class GeminiDnsTests(unittest.TestCase):
    def test_parse_question(self):
        query = make_query("Gemini.Google.com", 28)
        info = gemini_dns.parse_question(query)
        self.assertEqual(info["name"], "gemini.google.com")
        self.assertEqual(info["qtype"], 28)
        self.assertEqual(info["id"], 0x1234)
        self.assertEqual(query[12:info["question_end"]], query[12:])
        self.assertIsNone(gemini_dns.parse_question(b"short"))

    def test_gemini_name_matching(self):
        domains = gemini_dns.GEMINI_DOMAINS
        self.assertTrue(gemini_dns.is_gemini_name("gemini.google.com", domains))
        self.assertTrue(gemini_dns.is_gemini_name("www.gemini.google.com", domains))
        self.assertTrue(gemini_dns.is_gemini_name("antigravity.google.", domains))
        self.assertFalse(gemini_dns.is_gemini_name("google.com", domains))
        self.assertFalse(gemini_dns.is_gemini_name("notgemini.google.com", domains))

    def test_filter_drops_ipv6_hints_only_for_gemini_when_enabled(self):
        filterer = gemini_dns.GeminiFilter()
        forwarded = []

        def fake_forward(query, tcp=False):
            forwarded.append(query)
            return b"forwarded"

        filterer.forward = fake_forward
        for qtype in (28, 64, 65):
            query = make_query("gemini.google.com", qtype)
            filterer.enabled = True
            reply = filterer.answer(query)
            self.assertEqual(reply[:2], query[:2])
            flags, qd, an = struct.unpack("!HHH", reply[2:8])
            self.assertEqual(flags & 0xF, 0)
            self.assertEqual(flags & 0x8000, 0x8000)
            self.assertEqual((qd, an), (1, 0))
            self.assertEqual(reply[12:], query[12:])
        self.assertEqual(forwarded, [])
        filterer.enabled = True
        filterer.answer(make_query("gemini.google.com", 1))
        filterer.answer(make_query("antigravity.google", 28))
        filterer.answer(make_query("example.com", 28))
        self.assertEqual(len(forwarded), 2)
        filterer.enabled = False
        self.assertEqual(filterer.answer(make_query("gemini.google.com", 28)), b"forwarded")
        self.assertEqual(len(forwarded), 3)

    def test_custom_domain_list_is_normalized(self):
        filterer = gemini_dns.GeminiFilter()
        filterer.set_domains([" Example.COM. ", "", "bad", "a.b"])
        self.assertIn("example.com", filterer.domains)
        self.assertIn("a.b", filterer.domains)
        self.assertEqual(filterer.domains, ["example.com", "a.b"])

    def test_servfail_when_upstreams_unavailable(self):
        filterer = gemini_dns.GeminiFilter(upstreams=["127.0.0.1"])
        query = make_query("example.com", 1)
        reply = filterer.answer(query)
        self.assertEqual(reply[:2], query[:2])
        self.assertEqual(struct.unpack("!H", reply[2:4])[0] & 0xF, 2)

    def test_udp_and_tcp_listeners_answer(self):
        filterer = gemini_dns.GeminiFilter()
        filterer.enabled = True
        filterer.forward = lambda query, tcp=False: query
        dns = gemini_dns.TunnelDns(filterer, port=15353)
        gateways = [("lo", "127.0.0.1")]
        try:
            dns.sync(gateways)
            self.assertTrue(dns.wait_ready(gateways, timeout=2))
            query = make_query("gemini.google.com", 28)
            sock = socket.socket(socket.AF_INET, socket.SOCK_DGRAM)
            sock.settimeout(2)
            sock.sendto(query, ("127.0.0.1", 15353))
            reply, _ = sock.recvfrom(4096)
            sock.close()
            self.assertEqual(struct.unpack("!HHH", reply[2:8]), (0x8180, 1, 0))
            tcp = socket.create_connection(("127.0.0.1", 15353), timeout=2)
            tcp.sendall(struct.pack("!H", len(query)) + query)
            length = struct.unpack("!H", gemini_dns.GeminiFilter._recv_exact(tcp, 2))[0]
            reply = gemini_dns.GeminiFilter._recv_exact(tcp, length)
            tcp.close()
            self.assertEqual(struct.unpack("!HHH", reply[2:8]), (0x8180, 1, 0))
        finally:
            dns.stop()

    def test_ipv4_interfaces_parsing(self):
        class Done:
            stdout = ("1: lo    inet 127.0.0.1/8 scope host lo\n"
                      "2: tun1    inet 10.8.0.1/16 brd 10.8.255.255 scope global tun1\n"
                      "3: wg0    inet 10.7.0.1/16 scope global wg0\n")
        original = gemini_dns.subprocess.run
        gemini_dns.subprocess.run = lambda *a, **k: Done()
        try:
            self.assertEqual(gemini_dns.ipv4_interfaces(lambda n: n.startswith("tun")), [("tun1", "10.8.0.1")])
        finally:
            gemini_dns.subprocess.run = original


if __name__ == "__main__":
    unittest.main()
