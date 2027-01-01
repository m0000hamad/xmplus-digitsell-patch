"""Synthetic host key parsing and error classification. No network connections."""
import base64
import importlib
from pathlib import Path
import socket
import sys
import unittest
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "patch/bin"))
bridge = importlib.import_module("node-transfer")


class HostKeys(unittest.TestCase):
    @patch.object(bridge.subprocess, "run")
    def test_banner(self, run):
        blob = b"\0\0\0\x0bssh-ed25519\0\0\0\x20" + bytes(range(32))
        line = b"[8.8.8.8]:2222 ssh-ed25519 " + base64.b64encode(blob)
        info = {"ip": "8.8.8.8", "port": "2222"}
        run.return_value.returncode = 0
        run.return_value.stdout = b"# SSH-2.0-OpenSSH\n" + line + b"\n"
        self.assertEqual(bridge.lookup(info)[0], line.decode())
        for bad in (line + b"\n" + line, line.replace(b"2222", b"22"), line[:-4]):
            run.return_value.stdout = bad
            with self.assertRaises(bridge.Invalid):
                bridge.lookup(info)

    @patch.object(bridge.socket, "create_connection")
    @patch.object(bridge.subprocess, "run")
    def test_unreachable(self, run, connect):
        run.return_value.returncode = 1
        run.return_value.stdout = b""
        for error, reason in [(socket.timeout(), "timeout"), (ConnectionRefusedError(), "refused")]:
            connect.side_effect = error
            with self.assertRaisesRegex(bridge.Invalid, reason):
                bridge.lookup({"ip": "8.8.8.8", "port": 22})


if __name__ == "__main__":
    unittest.main()
