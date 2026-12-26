import importlib.util
import json
import os
from pathlib import Path
import tempfile
import types
import unittest
from unittest.mock import patch

spec = importlib.util.spec_from_file_location('adguard_agent_test', Path(__file__).with_name('xray-agent.py'))
agent = importlib.util.module_from_spec(spec)
spec.loader.exec_module(agent)
ag_spec = importlib.util.spec_from_file_location('adguard_worker_test', Path(__file__).with_name('adguard-worker.py'))
adguard = importlib.util.module_from_spec(ag_spec)
ag_spec.loader.exec_module(adguard)


class AdguardTests(unittest.TestCase):
    def instance(self):
        a = agent.Agent.__new__(agent.Agent)
        a.conf = {}
        a.specs = {i: {'tag': 'n%d' % i, 'rules': [], 'relay': False} for i in (1, 2)}
        a.adguard_wants = {1: True, 2: False}
        a.adguard = agent.AdguardWorker()
        a.adguard_applied = set()
        return a

    def test_per_server_readiness_and_disable(self):
        a = self.instance()
        self.assertEqual(a.adguard_rules(a.specs), [])
        a.adguard.ready = True
        rule, = a.adguard_rules(a.specs)
        self.assertEqual(rule['inboundTag'], ['n1'])
        self.assertEqual(rule['port'], '53')
        self.assertEqual(rule['network'], 'tcp,udp')
        a.adguard_wants[1] = False
        self.assertEqual(a.adguard_rules(a.specs), [])

    def test_security_blocks_precede_dns(self):
        a = self.instance()
        a.adguard.ready = True
        a.specs[1]['rules'] = ['forbidden']
        rules = a.static_rules()
        self.assertEqual(rules[0]['outboundTag'], 'block')
        self.assertEqual(rules[1]['outboundTag'], 'adguard-dns')

    def test_off_never_installs_and_failure_is_reported(self):
        w = agent.AdguardWorker()
        with patch.object(w, 'ensure') as ensure:
            w.step()
            ensure.assert_not_called()
        w.wanted = True
        with patch.object(w, 'ensure', side_effect=RuntimeError('download failed')):
            w.step()
        self.assertFalse(w.ready)
        self.assertEqual(w.report['state'], 'failed')

    def test_health_recovery_and_shared_service_retained(self):
        w = agent.AdguardWorker()
        w.wanted = True
        with patch.object(w, 'ensure'), patch.object(w, 'probe'):
            w.step()
        self.assertTrue(w.ready)
        with patch.object(w, 'ensure') as ensure, patch.object(w, 'probe'):
            w.step()
            ensure.assert_not_called()
        w.wanted = False
        with patch.object(w, 'command') as command:
            w.step()
            command.assert_not_called()
        self.assertFalse(w.ready)

    def test_active_requires_applied_running_xray(self):
        a = self.instance()
        a.adguard.report = {'state': 'ready', 'error': ''}
        a.xray_active = lambda: True
        self.assertEqual(a.adguard_report(1)['state'], 'ready')
        a.adguard_applied.add(1)
        self.assertEqual(a.adguard_report(1)['state'], 'active')
        a.xray_active = lambda: False
        self.assertEqual(a.adguard_report(1)['state'], 'ready')
        self.assertEqual(a.adguard_report(2)['state'], 'off')

    def test_adguard_outbound_allows_loopback_redirect(self):
        outbound = agent.adguard_outbound()
        self.assertEqual(outbound['tag'], 'adguard-dns')
        self.assertEqual(outbound['settings']['redirect'], '127.0.0.1:55353')
        self.assertEqual(outbound['settings']['finalRules'],
                         [{'action': 'allow', 'ip': ['geoip:private']}])

    def test_existing_settings_get_android_tv_allowlist_and_nxdomain(self):
        old = {'filtering': {'blocking_mode': 'default'},
               'user_rules': ['||digitsell-adguard-check.invalid^', '||custom.invalid^']}
        fixed, changed = adguard.managed_settings(old)
        self.assertTrue(changed)
        self.assertEqual(fixed['user_rules'], [
            '||digitsell-adguard-check.invalid^', '||custom.invalid^',
            '@@||androidtvwatsonfe-pa.googleapis.com^', '@@||androidtvchannels-pa.googleapis.com^'])
        self.assertEqual(fixed['filtering']['blocking_mode'], 'nxdomain')
        again, changed = adguard.managed_settings(fixed)
        self.assertFalse(changed)
        self.assertEqual(again, fixed)

    def test_custom_blocking_mode_and_existing_rules_are_kept(self):
        settings = {'filtering': {'blocking_mode': 'refused'},
                    'user_rules': list(adguard.ALLOW_RULES)}
        fixed, changed = adguard.managed_settings(settings)
        self.assertFalse(changed)
        self.assertEqual(fixed['filtering']['blocking_mode'], 'refused')
        self.assertEqual(fixed['user_rules'], list(adguard.ALLOW_RULES))

    def test_update_config_rewrites_only_managed_fields(self):
        with tempfile.TemporaryDirectory() as tmp:
            path = os.path.join(tmp, 'AdGuardHome.yaml')
            with open(path, 'w') as handle:
                handle.write("filtering:\n  blocking_mode: default\n  protection_enabled: true\n"
                             "user_rules:\n  - '||keep.invalid^'\n")
            w = adguard.AdguardWorker()
            self.assertTrue(w.update_config(path))
            self.assertFalse(w.update_config(path))
            with open(path) as handle:
                saved = json.load(handle)
            self.assertTrue(saved['filtering']['protection_enabled'])
            self.assertEqual(saved['filtering']['blocking_mode'], 'nxdomain')
            self.assertEqual(saved['user_rules'][0], '||keep.invalid^')
            for rule in adguard.ALLOW_RULES:
                self.assertIn(rule, saved['user_rules'])


if __name__ == '__main__':
    unittest.main()
