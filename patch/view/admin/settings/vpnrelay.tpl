<fieldset id="{$vpnRelayId|escape:'html'}" class="col-12">
	<legend class="form-label fs-6 mb-1">{$translate->get('VpnRelayRoutes')}</legend>
	<p class="small text-muted mb-2">{if $vpnRelayUdpOnly}{$translate->get('VpnRelayWireGuardHint')}{else}{$translate->get('VpnRelayOpenVpnHint')}{/if}</p>
	{if !$vpnRelayUdpOnly}<p class="small text-muted mb-2">{$translate->get('VpnRelayRateHint')}</p>{/if}
	<div data-vpn-relay-rows></div>
	<button type="button" class="btn btn-outline-secondary btn-sm" data-vpn-relay-add>＋ {$translate->get('VpnRelayAdd')}</button>
	<template>
		<div class="row g-2 align-items-center mb-2" data-vpn-relay-row>
			<div class="col-6 col-md">
				<label class="form-label small mb-1">{$translate->get('VpnRelayName')}</label>
				<input type="text" class="form-control form-control-sm" data-vpn-relay="name" maxlength="100"
					aria-label="{$translate->get('VpnRelayName')|escape:'html'}">
			</div>
			<div class="col-6 col-md">
				<label class="form-label small mb-1">{$translate->get('VpnRelayDomain')}</label>
				<input type="text" class="form-control form-control-sm" data-vpn-relay="host" dir="ltr" maxlength="253"
					aria-label="{$translate->get('VpnRelayDomain')|escape:'html'}" placeholder="relay.example.com">
			</div>
			<div class="col-12 col-md">
				<label class="form-label small mb-1">{$translate->get('VpnRelayUdpPorts')}</label>
				{include file='admin/settings/vpnport.tpl' vpnPortId='' vpnPortRelay='udp' vpnPortLabel=$translate->get('VpnRelayUdpPorts') vpnPortExample='51820, 25000-25003' vpnPortOff=!$vpnRelayUdpOnly}
			</div>
			{if !$vpnRelayUdpOnly}
			<div class="col-12 col-md">
				<label class="form-label small mb-1">{$translate->get('VpnRelayTcpPorts')}</label>
				{include file='admin/settings/vpnport.tpl' vpnPortId='' vpnPortRelay='tcp' vpnPortLabel=$translate->get('VpnRelayTcpPorts') vpnPortExample='443, 8443' vpnPortOff=true}
			</div>
			<div class="col-6 col-md-2">
				<label class="form-label small mb-1">{$translate->get('VpnRelayRate')}</label>
				<input type="text" inputmode="decimal" class="form-control form-control-sm" data-vpn-relay="rate" dir="ltr"
					aria-label="{$translate->get('VpnRelayRate')|escape:'html'}" placeholder="1">
			</div>
			{/if}
			<div class="col-auto">
				<button type="button" class="btn btn-outline-danger btn-sm" data-vpn-relay-remove
					aria-label="{$translate->get('VpnRelayRemove')|escape:'html'}">×</button>
			</div>
		</div>
	</template>
</fieldset>
{literal}
<script>
(function () {
	var editor = document.currentScript.previousElementSibling;
	var rows = editor.querySelector('[data-vpn-relay-rows]');
	var add = editor.querySelector('[data-vpn-relay-add]');
	var template = editor.querySelector('template');

	function setPort(control, value) {
		var mode = control.querySelector('select');
		var input = control.querySelector('input');
		mode.value = !value || value === 'auto' ? 'auto' : (value === 'off' ? 'off' : 'custom');
		input.value = mode.value === 'custom' ? value : '';
		mode.onchange = function () { input.disabled = mode.value !== 'custom'; };
		mode.onchange();
	}

	function readPort(control, automatic) {
		var mode = control.querySelector('select').value;
		if (mode === 'auto') { return automatic; }
		if (mode === 'off') { return 'off'; }
		return control.querySelector('input').value.trim() || 'custom';
	}

	function addRow(route) {
		var row = template.content.firstElementChild.cloneNode(true);
		row.querySelector('[data-vpn-relay="host"]').value = route.host || '';
		row.querySelector('[data-vpn-relay="name"]').value = route.name || '';
		var rate = row.querySelector('[data-vpn-relay="rate"]');
		if (rate) { rate.value = route.rate == null ? '' : String(route.rate); }
		row.querySelectorAll('[data-vpn-relay-port]').forEach(function (control) {
			var value = route[control.dataset.vpnRelayPort] || '';
			setPort(control, value || (route.udp || route.tcp ? 'off' : 'auto'));
		});
		row.querySelector('[data-vpn-relay-remove]').addEventListener('click', function () {
			row.remove();
			add.disabled = false;
		});
		rows.appendChild(row);
		add.disabled = rows.childElementCount >= 8;
		return row;
	}

	add.addEventListener('click', function () {
		addRow({}).querySelector('[data-vpn-relay="host"]').focus();
	});

	editor.vpnRoutes = {
		get: function () {
			return Array.from(rows.children, function (row) {
				var host = row.querySelector('[data-vpn-relay="host"]').value.trim();
				var name = row.querySelector('[data-vpn-relay="name"]').value.trim();
				var route = { host: host, name: name, udp: '', tcp: '' };
				var rate = row.querySelector('[data-vpn-relay="rate"]');
				if (rate && rate.value.trim() !== '') { route.rate = rate.value.trim(); }
				row.querySelectorAll('[data-vpn-relay-port]').forEach(function (control) {
					route[control.dataset.vpnRelayPort] = readPort(control, 'auto');
				});
				if (!host && !name && route.rate == null && route.udp === 'auto' && (route.tcp === '' || route.tcp === 'auto')) {
					return { host: '', udp: '', tcp: '' };
				}
				return route;
			});
		},
		set: function (routes) {
			rows.textContent = '';
			add.disabled = false;
			routes.forEach(addRow);
		},
		setPort: function (input, value) { setPort(input.closest('[data-vpn-port]'), value); },
		readPort: function (input) { return readPort(input.closest('[data-vpn-port]'), ''); }
	};
})();
</script>
{/literal}
