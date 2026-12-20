"""Synthetic node layouts only. No privileges, network, package installs or systemd."""
from pathlib import Path
from unittest.mock import patch
import itertools
import json
import sys
import tempfile
import unittest

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "patch/bin"))
import digitsell as m

PASSWORD = "synthetic-only-passphrase"


def write(name, data=b"fixture"):
    path = m.ROOT / name
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_bytes(data if isinstance(data, bytes) else json.dumps(data).encode())


def fixture(kinds):
    if "xray" in kinds:
        write(m.config("xray"), {"nodes": [74, {"id": 75, "cert_file": "/root/site.crt"}]})
        write("root/site.crt", b"certificate")
        write("etc/digitsell-xray/xray.json", {"privateKey": "reality-fixture"})
    if "openvpn" in kinds:
        write(m.config("openvpn"), {"node": 3, "host": "not-real.invalid",
              "instances": [{"proto": "tcp", "port": 1194}, {"proto": "udp", "port": 1194}]})
        for suffix in ["", "-tcp"]:
            write(m.OV + "digitsell" + suffix + ".conf", b"cert /etc/openvpn/server/easy-rsa/pki/issued/server.crt\nkey /etc/openvpn/server/easy-rsa/pki/private/server.key\n")
        write("usr/local/sbin/digitsell-ovpn-cert")
    if "wireguard" in kinds:
        write(m.config("wireguard"), {"node": 5, "interface": "wg0", "host": "192.0.2.1", "listen_port": 51820})
    nodes = m.inspect_nodes()
    for path in m.layout(nodes, lambda n: (m.ROOT/n).read_bytes())[1]:
        if not (m.ROOT/path).exists():
            write(path)
    return nodes


class Migration(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.root = Path(tmp.name)
        m.ROOT = self.root / "source"

    def test_combinations(self):
        for size in (1, 2, 3):
            for kinds in itertools.combinations(m.KINDS, size):
                with self.subTest(kinds=kinds):
                    m.ROOT = self.root / ("source-" + "-".join(kinds))
                    nodes = fixture(kinds)
                    self.assertEqual(set(nodes), set(kinds))
                    before = {p: p.read_bytes() for p in m.ROOT.rglob("*") if p.is_file()}
                    data = m.crypt(m.snapshot(nodes), PASSWORD)
                    self.assertNotIn(b"fixture", data)
                    z, found, units = m.load(data, PASSWORD)
                    self.assertEqual(nodes, found)
                    if "xray" in nodes:
                        self.assertEqual(nodes["xray"], [74, 75])
                        self.assertTrue(any("certs/" in x for x in z.namelist()))
                    if "openvpn" in nodes:
                        self.assertIn("openvpn-server@digitsell-tcp.service", units)
                        self.assertIn("openvpn-server@digitsell.service", units)
                    with self.assertRaises(m.Invalid):
                        m.empty_target(z)
                    m.ROOT = self.root / ("destination-" + "-".join(kinds))
                    (m.ROOT / "usr/local/sbin").mkdir(parents=True)
                    with patch.object(m, "run", return_value=b"") as commands, patch.object(m.time, "sleep"), patch.object(Path, "symlink_to"):
                        m.activate(z, found, units, "192.0.2.55")
                    self.assertEqual(nodes, m.inspect_nodes())
                    self.assertEqual([c.args[-1] for c in commands.call_args_list if c.args[:2] == ("systemctl","enable")], units)
                    self.assertTrue(all(p.read_bytes() == v for p,v in before.items()))
                    if "wireguard" in nodes:
                        self.assertEqual(json.loads((m.ROOT/m.config("wireguard")).read_bytes())["host"], "192.0.2.55")
                        self.assertEqual((m.ROOT/"etc/digitsell-wg/server.key").read_bytes(), b"fixture")
                    if "openvpn" in nodes:
                        self.assertEqual((m.ROOT/m.OV/"tc.key").read_bytes(), b"fixture")
                        self.assertEqual(json.loads((m.ROOT/m.config("openvpn")).read_bytes())["host"], "not-real.invalid")

    def test_reject(self):
        for path in ("../etc/passwd", "etc/digitsell-xray/../shadow", "/etc/passwd", "etc/systemd/system/ssh.service"):
            with self.assertRaises(m.Invalid):
                m.safe(path)
        with self.assertRaises(m.Invalid):
            m.inspect_nodes()
        nodes = fixture(["wireguard"])
        data = m.crypt(m.snapshot(nodes), PASSWORD)
        for blob, password in [(data, PASSWORD+"x"), (data[:-1], PASSWORD), (data[:45]+b"x"+data[46:-1]+b"!", PASSWORD)]:
            with self.assertRaises(m.Invalid):
                m.load(blob,password)
        (m.ROOT/"etc/digitsell-wg/server.key").unlink()
        with self.assertRaises(FileNotFoundError):
            m.snapshot(nodes)


if __name__ == "__main__":
    unittest.main()
