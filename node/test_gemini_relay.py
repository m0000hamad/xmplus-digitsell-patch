import os
import struct
import sys
import unittest

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import gemini_relay


class GeminiRelayTests(unittest.TestCase):
    def test_parse_a_answers(self):
        question = b"\x07example\x03com\x00" + struct.pack("!HH", 1, 1)
        answer = b"\xc0\x0c" + struct.pack("!HHIH", 1, 1, 60, 4) + bytes([1, 2, 3, 4])
        response = struct.pack("!HHHHHH", 0x1234, 0x8180, 1, 1, 0, 0) + question + answer
        self.assertEqual(gemini_relay.parse_a_answers(response), ["1.2.3.4"])
        self.assertEqual(gemini_relay.parse_a_answers(b"short"), [])
        self.assertEqual(gemini_relay.parse_a_answers(response[:2] + b"\x81\x83" + response[4:]), [])

    def test_resolve_domains_unions_answers(self):
        original = gemini_relay.query_a
        answers = {"gemini.google.com": ["142.250.1.1", "142.250.1.2"],
                   "antigravity.google": ["142.250.1.2", "142.250.1.3"]}
        gemini_relay.query_a = lambda domain, upstreams, timeout=1.5: answers.get(domain, [])
        try:
            result = gemini_relay.resolve_domains(["gemini.google.com", "antigravity.google"], ["1.1.1.1"])
            self.assertEqual(result, ["142.250.1.1", "142.250.1.2", "142.250.1.3"])
        finally:
            gemini_relay.query_a = original

    def test_relay_config_routes_only_gemini_domains_through_exit(self):
        peer = {"address": "144.202.55.249", "port": 443, "serverName": "s2.test",
                "network": "ws", "path": "/openai?ed=2560", "host": "s2.test",
                "flow": "", "key": "2aa63d84-056d-40c3-8db7-053011b4d081"}
        config = gemini_relay.relay_config(peer, ["gemini.google.com", "antigravity.google"], 12345)
        inbound = config["inbounds"][0]
        self.assertEqual(inbound["protocol"], "dokodemo-door")
        self.assertTrue(inbound["settings"]["followRedirect"])
        self.assertEqual(inbound["streamSettings"]["sockopt"]["tproxy"], "tproxy")
        self.assertTrue(inbound["sniffing"]["enabled"])
        self.assertEqual(inbound["sniffing"]["destOverride"], ["tls"])
        rule = config["routing"]["rules"][0]
        self.assertEqual(rule["outboundTag"], "relay")
        self.assertEqual(rule["domain"], ["full:gemini.google.com", "full:antigravity.google"])
        self.assertEqual(rule["port"], "80,443")
        self.assertEqual(config["routing"]["rules"][1]["outboundTag"], "direct")
        outbound = config["outbounds"][0]
        self.assertEqual(outbound["protocol"], "vless")
        target = outbound["settings"]["vnext"][0]
        self.assertEqual((target["address"], target["port"]), ("144.202.55.249", 443))
        self.assertEqual(target["users"][0]["id"], peer["key"])
        self.assertEqual(outbound["streamSettings"]["network"], "ws")
        self.assertEqual(outbound["streamSettings"]["tlsSettings"]["serverName"], "s2.test")
        self.assertEqual(outbound["streamSettings"]["wsSettings"]["path"], "/openai?ed=2560")
        self.assertEqual(outbound["streamSettings"]["wsSettings"]["host"], "s2.test")


if __name__ == "__main__":
    unittest.main()
