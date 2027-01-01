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
        outbound = agent.gemini_peer_outbound(59, 58, peer)
        self.assertEqual(outbound['settings']['vnext'][0]['users'][0]['id'], key)
        flat = agent.gemini_peer_outbound(59, 58, dict(peer, flow='xtls-rprx-vision'), True)
        self.assertEqual(flat['settings'], {'address': peer['address'], 'port': 443, 'id': key,
                                           'flow': 'xtls-rprx-vision', 'encryption': 'none'})
        self.assertEqual(source['inboundTag'], ['n59'])
        self.assertEqual(source['domain'], agent.GEMINI_DOMAIN_RULE)
        self.assertEqual(source['outboundTag'], outbound['tag'])
        self.assertEqual(outbound['streamSettings']['tlsSettings'], {'serverName': 'example.test'})
        self.assertEqual(outbound['streamSettings']['wsSettings'], {'path': '/relay'})
        instance.gemini_routes[59].pop('peer')
        self.assertFalse(any(rule['ruleTag'] == 'gemini-ipv4-n59' for rule in instance.gemini_rules()))
        self.assertEqual(instance.gemini_rules()[-1]['ruleTag'], 'gemini-ipv4-n58')

    def test_rejected_only_node_never_replaces_disk_config(self):
        instance = agent.Agent.__new__(agent.Agent)
        instance.conf = {'nodes': [{'id': 59}]}
        instance.specs, instance.clients, instance.subs, instance.errors = {}, {}, {}, {}
        instance.build_config = Mock(return_value={})
        instance.test_config = Mock(return_value='invalid relay')
        instance.write_config = Mock()
        instance.xray_restart = Mock()
        for specs in ({}, {59: {'rules': []}}):
            with self.assertRaises(agent.XrayError):
                instance.apply_full(specs, {}, {}, True)
            self.assertIsNone(instance.applied_fp)
            self.assertEqual(instance.specs, {})
        instance.write_config.assert_not_called()
        instance.xray_restart.assert_not_called()

    def test_relay_outbound_is_added_and_removed_hot_without_blocking(self):
        instance = agent.Agent.__new__(agent.Agent)
        instance.conf = {}
        instance.specs = {
            25: {'tag': 'n25', 'rules': [], 'relay': False, 'send_through': ''},
            58: {'tag': 'n58', 'rules': [], 'relay': False, 'send_through': ''},
        }
        instance.certs = {}
        instance.clients = {}
        instance.subs = {}
        instance.exit_tags = set()
        instance.blocked = {}
        instance.pushed_rules = None
        instance.gemini_applied = set()
        instance.gemini_wants = {25: True}
        key = '2aa63d84-056d-40c3-8db7-053011b4d081'
        peer = {'address': '8.8.8.8', 'port': 443, 'serverName': 'example.test',
                'network': 'ws', 'path': '/relay', 'key': key}
        instance.gemini_routes = {25: {'target': 58, 'peer': peer}}
        instance.gemini_peers = {}
        instance.gemini_outbounds = set()
        instance.gemini_relay_clients = {}
        instance.gemini_accepted = {}
        calls = {'ado': [], 'rmo': [], 'rules': []}

        def api(command, *args, **kwargs):
            if command == 'ado':
                payload = json.loads(Path(args[0]).read_text())
                calls['ado'].extend(out['tag'] for out in payload['outbounds'])
            elif command == 'rmo':
                calls['rmo'].extend(args)
            elif command == 'adrules':
                calls['rules'] = json.loads(Path(args[0]).read_text())['routing']['rules']
            else:
                raise AssertionError(command)
            return 'ok'

        instance.api = Mock(side_effect=api)
        ok, changed, restart = instance.apply_gemini_relays()
        tag = agent.gemini_relay_tag(25, 58)
        self.assertTrue(ok and changed and not restart)
        self.assertEqual(calls['ado'], [tag])
        self.assertEqual(instance.gemini_outbounds, {tag})
        self.assertEqual(instance.gemini_applied, {25})
        source = next(rule for rule in calls['rules'] if rule['ruleTag'] == 'gemini-ipv4-n25')
        self.assertEqual(source['outboundTag'], tag)

        instance.gemini_routes = {25: {'target': 58}}
        ok, changed, restart = instance.apply_gemini_relays()
        self.assertTrue(ok and changed and not restart)
        self.assertEqual(calls['rmo'], [tag])
        self.assertEqual(instance.gemini_outbounds, set())
        self.assertFalse(any(rule['ruleTag'] == 'gemini-ipv4-n25' for rule in calls['rules']))
        self.assertEqual(instance.gemini_applied, set())

    def test_relay_client_is_added_hot_after_guarded_rules_and_removed(self):
        instance = agent.Agent.__new__(agent.Agent)
        instance.conf = {}
        instance.specs = {
            58: {'tag': 'n58', 'port': '443', 'type': 'vless', 'security': 'tls', 'certmode': 'http',
                 'proxy_protocol': False, 'network': 'ws', 'net': {'path': '/openai', 'host': 's2.test'},
                 'flow': '', 'rules': [], 'relay': False, 'send_through': ''},
        }
        instance.certs = {58: ('/tmp/cert.pem', '/tmp/key.pem')}
        instance.clients = {}
        instance.subs = {}
        instance.exit_tags = set()
        instance.blocked = {}
        instance.pushed_rules = None
        instance.gemini_applied = set()
        instance.gemini_wants = {58: True}
        instance.gemini_routes = {}
        instance.gemini_peers = {}
        instance.gemini_outbounds = set()
        instance.gemini_relay_clients = {}
        instance.gemini_accepted = {}
        events = []
        instance.add_relay_client = Mock(side_effect=lambda spec, client: events.append(('add', client['email'])))
        instance.remove_relay_client = Mock(side_effect=lambda spec, email: events.append(('remove', email)))

        def api(command, *args, **kwargs):
            if command == 'adrules':
                rules = json.loads(Path(args[0]).read_text())['routing']['rules']
                events.append(('rules', [rule['ruleTag'] for rule in rules]))
            elif command == 'rmu':
                events.append(('rmu', args))
            else:
                raise AssertionError(command)
            return 'ok'

        instance.api = Mock(side_effect=api)
        key = '2aa63d84-056d-40c3-8db7-053011b4d081'
        instance.gemini_routes = {58: {'clients': {'25': key}}}
        ok, changed, restart = instance.apply_gemini_relays()
        self.assertTrue(ok and changed and not restart)
        self.assertEqual(events[0][0], 'rules')
        self.assertIn('gemini-egress-allow', events[0][1])
        self.assertEqual(events[1], ('add', 'gemini-egress-58-25'))
        self.assertEqual(instance.gemini_accepted, {58: {'25': agent.hashlib.sha256(key.encode()).hexdigest()}})

        events.clear()
        instance.gemini_routes = {58: {}}
        ok, changed, restart = instance.apply_gemini_relays()
        self.assertTrue(ok and changed and not restart)
        self.assertEqual(events[0], ('remove', 'gemini-egress-58-25'))
        self.assertEqual(instance.gemini_accepted, {58: {}})
        self.assertEqual(events[1][0], 'rules')
        self.assertNotIn('gemini-egress-allow', events[1][1])

    def test_disk_config_write_does_not_mark_relays_as_running(self):
        import tempfile
        key = '2aa63d84-056d-40c3-8db7-053011b4d081'
        config = {
            'outbounds': [{'tag': 'direct'}, {'tag': 'gemini-relay-n25-to-58', 'protocol': 'vless'}],
            'inbounds': [{'tag': 'n25p1', 'settings': {'clients': [
                {'id': key, 'level': 1, 'email': 'gemini-egress-25-59'},
            ]}}],
            'routing': {'rules': [{'ruleTag': 'gemini-ipv4-n25'}, {'ruleTag': 'via-n25'}]},
        }
        with tempfile.TemporaryDirectory() as folder:
            instance = agent.Agent.__new__(agent.Agent)
            instance.conf = {'xray_config': str(Path(folder) / 'xray.json')}
            instance.exit_tags = set()
            instance.adguard_applied = set()
            instance.gemini_disk = set()
            instance.gemini_peers = {}
            instance.gemini_outbounds = set()
            instance.gemini_accepted = {}
            instance.gemini_relay_clients = {}
            instance.write_config(config)
            self.assertEqual(instance.gemini_peers, {})
            self.assertEqual(instance.gemini_outbounds, set())
            self.assertEqual(instance.gemini_accepted, {})
            self.assertEqual(instance.gemini_relay_clients, {})
            self.assertEqual(instance.gemini_disk, {25})
            instance.load_gemini_runtime(config)
            self.assertEqual(instance.gemini_outbounds, {'gemini-relay-n25-to-58'})
            self.assertEqual(instance.gemini_relay_clients, {25: {'59': key}})
            self.assertEqual(instance.gemini_accepted, {
                25: {'59': agent.hashlib.sha256(key.encode()).hexdigest()}})

    def test_relay_client_waits_when_rules_cannot_be_published(self):
        instance = agent.Agent.__new__(agent.Agent)
        instance.conf = {}
        instance.specs = {
            58: {'tag': 'n58', 'port': '443', 'type': 'vless', 'security': 'tls', 'certmode': 'http',
                 'proxy_protocol': False, 'network': 'ws', 'net': {'path': '/openai'},
                 'flow': '', 'rules': [], 'relay': False, 'send_through': ''},
        }
        instance.certs = {58: ('/tmp/cert.pem', '/tmp/key.pem')}
        instance.clients = {}
        instance.subs = {}
        instance.exit_tags = set()
        instance.blocked = {}
        instance.pushed_rules = None
        instance.gemini_applied = set()
        instance.gemini_wants = {58: True}
        instance.gemini_routes = {58: {'clients': {'25': '2aa63d84-056d-40c3-8db7-053011b4d081'}}}
        instance.gemini_peers = {}
        instance.gemini_outbounds = set()
        instance.gemini_relay_clients = {}
        instance.gemini_accepted = {}
        instance.add_relay_client = Mock()
        instance.api = Mock(side_effect=agent.XrayError('unavailable'))
        ok, changed, restart = instance.apply_gemini_relays()
        self.assertFalse(ok)
        self.assertFalse(restart)
        instance.add_relay_client.assert_not_called()

    def test_relay_accepts_vpn_source_tokens(self):
        instance = agent.Agent.__new__(agent.Agent)
        key = '2aa63d84-056d-40c3-8db7-053011b4d081'
        instance.gemini_routes = {58: {'clients': {'o5': key, 'w7': key, 'BAD': key, '59': key}}}
        clients = instance.gemini_clients(58)
        emails = [item['email'] for item in clients]
        self.assertEqual(emails, ['gemini-egress-58-59', 'gemini-egress-58-o5', 'gemini-egress-58-w7'])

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
