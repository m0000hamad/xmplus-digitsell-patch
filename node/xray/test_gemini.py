import importlib.util
import json
from pathlib import Path
import unittest
from unittest.mock import Mock

spec = importlib.util.spec_from_file_location('gemini_agent_test', Path(__file__).with_name('xray-agent.py'))
agent = importlib.util.module_from_spec(spec)
spec.loader.exec_module(agent)


class GeminiTests(unittest.TestCase):
    def test_relay_is_domain_scoped_and_has_no_customer_identity(self):
        instance = agent.Agent.__new__(agent.Agent)
        instance.conf = {}
        instance.specs = {
            58: {'tag': 'n58', 'rules': [], 'relay': False},
            59: {'tag': 'n59', 'rules': [], 'relay': False},
        }
        key = '2aa63d84-056d-40c3-8db7-053011b4d081'
        peer = {'address': '8.8.8.8', 'port': 443, 'serverName': 'example.test',
                'network': 'ws', 'path': '/relay', 'key': key}
        instance.gemini_wants = {58: True, 59: True}
        instance.gemini_routes = {58: {'clients': {'59': key}}, 59: {'target': 58, 'peer': peer}}
        instance.gemini_outbounds = {agent.gemini_relay_tag(59, 58)}
        credential, = instance.gemini_clients(58)
        self.assertEqual(credential['level'], 1)
        self.assertEqual(agent.email_node_uid(credential['email']), (None, None))
        allow, deny, direct, source = instance.static_rules()
        self.assertIn(credential['email'], allow['user'])
        self.assertEqual(allow['domain'], agent.GEMINI_DOMAIN_RULE)
        self.assertEqual(deny['outboundTag'], 'block')
        self.assertEqual(direct['outboundTag'], agent.GEMINI_OUTBOUND)
        self.assertEqual(source['inboundTag'], ['n59'])
        self.assertEqual(source['domain'], agent.GEMINI_DOMAIN_RULE)
        outbound = agent.gemini_peer_outbound(59, 58, peer)
        self.assertEqual(source['outboundTag'], outbound['tag'])
        self.assertEqual(outbound['streamSettings']['tlsSettings'], {'serverName': 'example.test'})
        self.assertEqual(outbound['streamSettings']['wsSettings'], {'path': '/relay'})
        instance.gemini_routes[59].pop('peer')
        self.assertEqual(instance.gemini_rules()[-1]['outboundTag'], 'block')

    def test_egress_does_not_count_relay_bytes_as_customer_traffic(self):
        instance = agent.Agent.__new__(agent.Agent)
        instance.state = {'pending': {}}
        instance.panels = {58: Mock(), 59: Mock()}
        instance.save_state = Mock()
        instance.api = Mock(return_value=json.dumps({'stat': [
            {'name': 'user>>>gemini-egress-58-59>>>traffic>>>uplink', 'value': 1024},
            {'name': 'user>>>n59|fixture|42>>>traffic>>>uplink', 'value': 2048},
        ]}))
        instance.collect_traffic()
        self.assertNotIn('58', instance.state['pending'])
        self.assertIn('59', instance.state['pending'])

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
