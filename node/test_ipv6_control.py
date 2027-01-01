import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch
import ipv6_control as v


class TestIPv6(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        base = Path(tmp.name)
        mock = patch.multiple(v, PROC=base, CONF=base/'settings.conf', OFF=base/'off.conf', _cache=(0, {}))
        mock.start()
        self.addCleanup(mock.stop)
        (base/'eth0').mkdir()
        self.old = {k: int(k == "disable_ipv6") for k in v.VALUES}
        v.write("eth0", self.old)

    def test_roundtrip(self):
        v.change("eth0", True)
        v.change("eth0", True)
        self.assertEqual(v.state("eth0"), v.VALUES)
        self.assertEqual(v.original("eth0"), self.old)
        v.change("eth0", False)
        self.assertEqual(v.state("eth0"), self.old)
        self.assertFalse(v.CONF.exists())

    def test_external_change(self):
        v.change("eth0", True)
        v.write("eth0", self.old)
        with self.assertRaises(ValueError):
            v.change("eth0", False)

    @patch.object(v.subprocess, "run")
    @patch.object(v, "ip")
    def test_native_disable_resume(self, ip, run):
        ip.side_effect = [[{"addr_info":[{"local":"2001:db8::1","prefixlen":64}]}],
                          [{"gateway":"fe80::1","metric":100}]]
        v.write("eth0", v.VALUES)
        v.disable("eth0")
        self.assertTrue(v.OFF.exists())
        self.assertEqual(v.state("eth0")["disable_ipv6"], 1)
        with self.assertRaises(ValueError):
            v.resume("eth1")
        v.resume("eth0")
        self.assertFalse(v.OFF.exists())
        self.assertEqual(v.state("eth0"), v.VALUES)
        self.assertIn("2001:db8::1/64", run.call_args_list[0].args[0])
        self.assertIn("fe80::1", run.call_args_list[1].args[0])

    @patch.object(v, "identity", return_value="different")
    @patch.object(v, "uplink", return_value="eth0")
    def test_wrong_host(self, *args):
        v.apply(dict(host="wrong", op="enable", nonce="1"*24))
        self.assertFalse(v.CONF.exists())
        self.assertEqual(v.state("eth0"), self.old)

    @patch.object(v, "identity", return_value="a"*24)
    @patch.object(v, "ip")
    def test_report(self, ip, _):
        ip.side_effect = [[{"dev":"eth0"}], [{"addr_info":[{"local":"2606:4700:4700::1111"}]}], [{}]]
        v.write("eth0", v.VALUES)
        self.assertTrue(v.report()["route"])
        self.assertTrue(v.report()["address"])


if __name__ == "__main__":
    unittest.main()
