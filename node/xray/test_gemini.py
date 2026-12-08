import importlib.util
import json
from pathlib import Path
import unittest
from unittest.mock import Mock

spec = importlib.util.spec_from_file_location('gemini_agent_test', Path(__file__).with_name('xray-agent.py'))
agent = importlib.util.module_from_spec(spec)
spec.loader.exec_module(agent)


class GeminiTests(unittest.TestCase):
    def test_hot_updates_are_per_node_and_keep_blocks_ahead_of_gemini(self):
        instance = agent.Agent.__new__(agent.Agent)
        instance.conf = {'block_bittorrent': True}
        instance.specs = {
            1: {'tag': 'n1', 'rules': [], 'relay': False, 'send_through': ''},
            2: {'tag': 'n2', 'rules': [], 'relay': False, 'send_through': '0.0.0.0'},
        }
        instance.gemini_wants = {2: True}
        instance.gemini_applied = set()
        instance.exit_tags = set()
        instance.blocked = {}
        instance.pushed_rules = None
        applied = []

        def capture(command, file, **kwargs):
            self.assertEqual(command, 'adrules')
            applied[:] = json.loads(Path(file).read_text())['routing']['rules']

        instance.api = Mock(side_effect=capture)
        instance.push_rules()
        self.assertEqual([rule['ruleTag'] for rule in applied], ['bittorrent', 'gemini-ipv4-n2', 'via-n2'])
        self.assertEqual(applied[1]['inboundTag'], ['n2'])
        self.assertIn('full:gemini.google.com', applied[1]['domain'])
        self.assertIn('full:daily-cloudcode-pa.googleapis.com', applied[1]['domain'])
        self.assertEqual(instance.gemini_applied, {2})

        instance.gemini_wants = {1: True}
        instance.api.side_effect = agent.XrayError('unavailable')
        instance.push_rules()
        self.assertEqual(instance.gemini_applied, {2})
        instance.api.side_effect = capture
        instance.push_rules()
        self.assertEqual(instance.gemini_applied, {1})
        self.assertEqual(applied[1]['inboundTag'], ['n1'])

        instance.gemini_wants = {}
        instance.push_rules()
        self.assertEqual(instance.gemini_applied, set())
        self.assertEqual([rule['ruleTag'] for rule in applied], ['bittorrent', 'via-n2'])


if __name__ == '__main__':
    unittest.main()
