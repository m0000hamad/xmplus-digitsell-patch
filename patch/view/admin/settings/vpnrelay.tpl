<fieldset id="{$vpnRelayId|escape:'html'}" class="col-12">
	<legend class="form-label fs-6 mb-1">{$translate->get('VpnRelayRoutes')}</legend>
	<p class="small text-muted mb-2">{if $vpnRelayUdpOnly}{$translate->get('VpnRelayWireGuardHint')}{else}{$translate->get('VpnRelayOpenVpnHint')}{/if}</p>
	<div data-vpn-relay-rows></div>
	<button type="button" class="btn btn-outline-secondary btn-sm" data-vpn-relay-add>＋ {$translate->get('VpnRelayAdd')}</button>
	<template>
		<div class="row g-2 align-items-center mb-2" data-vpn-relay-row>
			<div class="col">
				<input type="text" class="form-control form-control-sm" data-vpn-relay="host" dir="ltr" maxlength="253"
					aria-label="{$translate->get('VpnRelayDomain')|escape:'html'}" placeholder="relay.example.com">
			</div>
			<div class="col">
				<input type="text" class="form-control form-control-sm" data-vpn-relay="udp" dir="ltr" maxlength="56"
					aria-label="{$translate->get('VpnRelayUdpPorts')|escape:'html'}" placeholder="{if $vpnRelayUdpOnly}UDP 51820{else}UDP 1194, 2083{/if}">
			</div>
			{if !$vpnRelayUdpOnly}
			<div class="col">
				<input type="text" class="form-control form-control-sm" data-vpn-relay="tcp" dir="ltr" maxlength="56"
					aria-label="{$translate->get('VpnRelayTcpPorts')|escape:'html'}" placeholder="TCP 443, 8443">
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

	function addRow(route) {
		var row = template.content.firstElementChild.cloneNode(true);
		row.querySelectorAll('[data-vpn-relay]').forEach(function (field) {
			field.value = route[field.dataset.vpnRelay] || '';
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
				var route = { host: '', udp: '', tcp: '' };
				row.querySelectorAll('[data-vpn-relay]').forEach(function (field) {
					route[field.dataset.vpnRelay] = field.value.trim();
				});
				return route;
			});
		},
		set: function (routes) {
			rows.textContent = '';
			add.disabled = false;
			routes.forEach(addRow);
		}
	};
})();
</script>
{/literal}
