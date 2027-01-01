"""Distinct inbounds must share credentials, limits and quota, without mixing usage."""
import importlib.util
import json
from pathlib import Path
import unittest
from unittest.mock import Mock

loader = importlib.util.spec_from_file_location('profile_agent_test', Path(__file__).with_name('xray-agent.py'))
m = importlib.util.module_from_spec(loader)
loader.loader.exec_module(m)


class ProfileTests(unittest.TestCase):
    def spec(self):
        return {'id': 25, 'tag': 'n25', 'port': '443', 'profile_billing': {
            'enabled': True, 'ports': {'1': 443, '2': 8443}, 'revision': 'a' * 64}}

    def test_single_listener_uses_native_limit_and_split_ignores_it(self):
        spec = {"port": "8443", "speedlimit": 20, "network": "raw", "type": "vless"}
        rules = m.port_speed_rules({73: spec})
        self.assertEqual(len(rules), 2)
        self.assertIn("tcp th dport 8443 limit rate over 2500000 bytes/second", rules[0])
        self.assertIn("tcp th sport 8443 limit rate over 2500000 bytes/second", rules[1])
        for value in (0, -1):
            self.assertEqual(m.port_speed_rules({73: dict(spec, speedlimit=value)}), [])
        self.assertEqual(m.port_speed_rules({73: dict(spec, port="8443-8445")}), [])
        spec["profile_billing"] = self.spec()["profile_billing"]
        self.assertEqual(m.port_speed_rules({73: spec}), [])
        spec["profile_billing"]["speeds"] = {"1": 0, "2": 8}
        self.assertEqual(len(m.port_speed_rules({73: spec})), 2)
        self.assertIn("1000000 bytes/second", m.port_speed_rules({73: spec})[0])

    def test_speed_rules(self):
        spec = self.spec()
        self.assertEqual(m.port_speed_rules({25: spec}), [])
        spec["profile_billing"]["speeds"] = {"1": 10, "2": 20}
        rules = m.port_speed_rules({25: spec})
        self.assertEqual(len(rules), 4)
        self.assertIn("dport 443 limit rate over 1250000 bytes/second", rules[0])
        self.assertIn("sport 8443 limit rate over 2500000 bytes/second", rules[3])
        spec["profile_billing"]["speeds"]["1"] = 0
        self.assertEqual(len(m.port_speed_rules({25: spec})), 2)

    def test_two_ports_keep_same_credential_and_separate_counter_names(self):
        variants = m.profile_specs(self.spec())
        self.assertEqual([v['port'] for v in variants], ['443', '8443'])
        client = {'id': 'fixed-uuid', 'email': 'n25|fixture|7'}
        emails = []
        for spec in variants:
            child = m.profile_clients([client], spec)[0]
            self.assertEqual(child['id'], client['id'])
            self.assertEqual(m.email_node_uid(child['email']), (25, 7))
            self.assertEqual(m.profile_identity(child['email'])[0], client['email'])
            emails.append(child['email'])
        self.assertNotEqual(*emails)

    def test_block_exit_and_relay_rules_cover_both_ports(self):
        rules = [{'inboundTag': ['n25'], 'outboundTag': 'block'},
                 {'user': ['n25|fixture|7'], 'outboundTag': 'shared-relay'}]
        result = m.profile_rules(rules, {25: self.spec()})
        self.assertEqual(result[0]['inboundTag'], ['n25p1', 'n25p2'])
        self.assertEqual(len(result[1]['user']), 2)
        self.assertEqual(result[1]['outboundTag'], 'shared-relay')
        self.assertEqual(rules[0]['inboundTag'], ['n25'])

    def test_counter_retry_keeps_frozen_batch_and_never_uses_legacy_endpoint(self):
        agent = m.Agent.__new__(m.Agent)
        agent.panels = {25: Mock()}
        agent.state = {'pending': {}, 'status': {}}
        agent.save_state = Mock(return_value=True)
        variants = m.profile_specs(self.spec())
        stats = [{'name': 'user>>>%s>>>traffic>>>downlink' % m.profile_email('n25|fixture|7', spec),
                  'value': 100} for spec in variants]
        agent.api = Mock(side_effect=[json.dumps({'stat': stats}), '{}'])
        agent.panels[25].patch_call.side_effect = [m.PanelError('lost response'), {'accepted': True}]
        agent.report_traffic()
        frozen = dict(agent.state['profile_batches']['25'])
        agent.report_traffic()
        self.assertEqual(agent.panels[25].patch_call.call_args_list[0].args[1], frozen)
        self.assertEqual(agent.panels[25].patch_call.call_args_list[1].args[1], frozen)
        self.assertEqual([r['profile'] for r in frozen['data']], [1, 2])
        self.assertFalse(agent.state['profile_batches'])
        agent.panels[25].post.assert_not_called()

    def test_same_device_across_two_ports_uses_one_ip_slot(self):
        agent = m.Agent.__new__(m.Agent)
        variants = m.profile_specs(self.spec())
        agent.read_online = Mock(return_value={m.profile_email('n25|fixture|7', spec): {'198.51.100.1': 1} for spec in variants})
        agent.conf = {'ip_limit': True}; agent.ipstate = {}; agent.limits = {'n25|fixture|7': 1}
        agent.blocked = {}; agent.push_rules = Mock()
        self.assertTrue(agent.enforce_limits())
        self.assertEqual(agent.online, {'n25|fixture|7': ['198.51.100.1']})
        self.assertEqual(agent.blocked, {})

    def test_legacy_node_remains_single_inbound(self):
        spec = {'id': 25, 'tag': 'n25', 'port': '443'}
        self.assertEqual(m.profile_specs(spec), [spec])

    def test_full_generated_config_has_two_inbounds_with_shared_credentials(self):
        raw = {'server': {'type': 'Trojan', 'listeningport': '443', 'networkSettings': {'transport': 'tcp'}, 'security': 'none'},
               'profile_billing': self.spec()['profile_billing']}
        spec = m.parse_node(25, raw)
        agent = m.Agent.__new__(m.Agent)
        agent.conf = dict(m.DEFAULTS)
        agent.specs = {25: spec}; agent.node_conf = {25: {}}; agent.certs = {25: None}; agent.subs = {}
        agent.clients = {25: {'n25|fixture|7': {'password': 'fixed-password', 'email': 'n25|fixture|7'}}}
        agent.exit_outbound = Mock(return_value=None)
        config = agent.build_config()
        self.assertEqual([str(i['port']) for i in config['inbounds']], ['443', '8443'])
        self.assertEqual([i['tag'] for i in config['inbounds']], ['n25p1', 'n25p2'])
        self.assertEqual([i['settings']['clients'][0]['password'] for i in config['inbounds']], ['fixed-password'] * 2)

    def test_unpersisted_batch_is_never_sent_for_billing(self):
        agent = m.Agent.__new__(m.Agent)
        agent.collect_traffic = Mock(); agent.save_state = Mock(return_value=False)
        agent.panels = {25: Mock()}
        key = '7:1:' + 'a' * 64
        agent.state = {'pending': {'25': {key: [100, 200]}}}
        agent.report_traffic()
        agent.panels[25].patch_call.assert_not_called()

    def test_profile_online_uses_traffic_to_disambiguate_shared_uuid(self):
        agent = m.Agent.__new__(m.Agent)
        agent.panels = {25: Mock()}; agent.state = {'status': {}}; agent.online_snapshot = {}; agent.last_online = {}
        agent.specs = {25: self.spec()}
        variants = m.profile_specs(self.spec())
        emails = [m.profile_email('n25|fixture|7', spec) for spec in variants]
        agent.read_online = Mock(return_value={email: {'198.51.100.1': 1} for email in emails})
        agent.online_traffic = {emails[0]: 100, emails[1]: 0}
        agent.conf = {'ip_limit': True}; agent.ipstate = {}; agent.limits = {'n25|fixture|7': 1}
        agent.blocked = {}; agent.push_rules = Mock()
        agent.report_online()
        body = agent.panels[25].patch_call.call_args.args[1]
        self.assertEqual(body['data'], [{'subscription_id': 7, 'ip': '198.51.100.1'}])
        self.assertEqual([r['profile'] for r in body['profiles']], [1])
        self.assertTrue(body['profiles_active'])
        agent.online_traffic = {emails[0]: 100, emails[1]: 50}
        agent.report_online()
        body = agent.panels[25].patch_call.call_args.args[1]
        self.assertEqual([r['profile'] for r in body['profiles']], [2])
        agent.read_online.return_value = {}
        agent.report_online()
        self.assertEqual(agent.panels[25].patch_call.call_args.args[1]['profiles'], [])

    def test_blocked_ip_is_not_reported_as_an_online_profile_member(self):
        agent = m.Agent.__new__(m.Agent)
        variants = m.profile_specs(self.spec())
        agent.read_online = Mock(return_value={
            m.profile_email('n25|fixture|7',variants[0]): {'198.51.100.1':1},
            m.profile_email('n25|fixture|7',variants[1]): {'198.51.100.2':1}})
        agent.online_traffic = {m.profile_email('n25|fixture|7', variant): 100 for variant in variants}
        agent.conf = {'ip_limit': True}; agent.ipstate = {}; agent.limits = {'n25|fixture|7':1}
        agent.blocked = {}; agent.push_rules = Mock()
        agent.enforce_limits()
        self.assertEqual(agent.profile_online[25], [{'subscription_id':7,'ip':'198.51.100.1','profile':1}])


if __name__ == '__main__':
    unittest.main()
