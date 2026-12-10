{*
  OpenVPN servers on the same subscription - admin side.
  Included by admin/servers/index.tpl (the servers page, since 1.15.0; it was
  on the settings page before); talks to /xmplus-patch.php?do=ovpn.*
  (app/Patch/Ovpn.php).
  A server is added here, which gives it a key shown once; the install command
  built from it sets OpenVPN and the agent up on the server
  (node/openvpn/install.sh in the patch repository).
*}
<div class="card card-shadow shadow-lg rounded mb-3 mb-lg-5" id="OvpnSettings">
	<div class="card-header">
		<h4 class="card-header-title">🛡️ {$translate->get('OvpnAdmTitle')}</h4>
	</div>
	<div class="card-body ov">
		<p class="text-muted small">{$translate->get('OvpnAdmIntro')}</p>

		<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
			<div class="d-flex flex-column gap-2">
				<label class="ov-check"><input type="checkbox" id="ovEnabled"> {$translate->get('OvpnAdmEnabled')}</label>
				<label class="ov-check"><input type="checkbox" id="ovNotify"> {$translate->get('OvpnAdmNotify')}</label>
			</div>
			<div class="d-flex flex-wrap gap-2">
				<button type="button" class="btn btn-outline-secondary btn-sm" id="ovNotifyTest">✉️ {$translate->get('OvpnAdmNotifyTest')}</button>
				<button type="button" class="btn btn-primary btn-sm" id="ovSaveEnabled">💾 {$translate->get('Save')}</button>
			</div>
		</div>
		<p class="small mb-3" id="ovJob"></p>

		<h5 class="ov-h">🖥 {$translate->get('OvpnAdmServers')}</h5>
		<div class="table-responsive">
			<table class="table table-sm ov-table">
				<thead><tr>
					<th>{$translate->get('OvpnAdmName')}</th>
					<th>{$translate->get('OvpnAdmState')}</th>
					<th>{$translate->get('OvpnAdmAddress')}</th>
					<th>{$translate->get('OvpnAdmGroups')}</th>
					<th>{$translate->get('OvpnAdmRate')}</th>
					<th>{$translate->get('OvpnAdmToday')}</th>
					<th></th>
				</tr></thead>
				<tbody id="ovNodes"><tr><td colspan="7" class="text-muted">…</td></tr></tbody>
			</table>
		</div>

		<h5 class="ov-h" id="ovFormTitle">➕ {$translate->get('OvpnAdmAdd')}</h5>
		<input type="hidden" id="ovId" value="0">
		<div class="row g-3">
			<div class="col-md-6">
				<label class="form-label" for="ovName">{$translate->get('OvpnAdmName')}</label>
				<input type="text" class="form-control" id="ovName" maxlength="100" placeholder="Germany 1">
			</div>
			<div class="col-md-3">
				<label class="form-label" for="ovRate">{$translate->get('OvpnAdmRate')}</label>
				<input type="text" class="form-control" id="ovRate" dir="ltr" value="1">
			</div>
			<div class="col-md-3">
				<label class="form-label" for="ovSort">{$translate->get('OvpnAdmSort')}</label>
				<input type="text" class="form-control" id="ovSort" dir="ltr" value="0">
			</div>
			<div class="col-md-6">
				<label class="form-label" for="ovBackendIp">{$translate->get('OvpnAdmBackendIp')}</label>
				<input type="text" class="form-control" id="ovBackendIp" dir="ltr" maxlength="45" placeholder="203.0.113.10">
				<small class="text-muted">{$translate->get('OvpnAdmBackendIpHint')}</small>
			</div>
			<div class="col-md-6">
				<label class="form-label" for="ovHost">{$translate->get('OvpnAdmHost')}</label>
				<input type="text" class="form-control" id="ovHost" dir="ltr" maxlength="253" placeholder="vpn.example.com">
				<small class="text-muted">{$translate->get('OvpnAdmHostHint')}</small>
			</div>
			<div class="col-12">
				<label class="form-label" for="ovOffer">{$translate->get('OvpnAdmOffer')}</label>
				<select class="form-select" id="ovOffer">
					<option value="">{$translate->get('OvpnAdmOfferAuto')}</option>
					<option value="both">{$translate->get('OvpnAdmOfferBoth')}</option>
					<option value="udp">{$translate->get('OvpnAdmOfferUdp')}</option>
					<option value="tcp">{$translate->get('OvpnAdmOfferTcp')}</option>
				</select>
				<small class="text-muted">{$translate->get('OvpnAdmOfferHint')}</small>
			</div>
			<div class="col-md-6">
				<label class="form-label" for="ovPorts">{$translate->get('OvpnAdmPortsUdp')}</label>
				{include file='admin/settings/vpnport.tpl' vpnPortId='ovPorts' vpnPortRelay='' vpnPortLabel=$translate->get('OvpnAdmPortsUdp') vpnPortExample='1194, 2083, 25000-25003' vpnPortOff=false}
			</div>
			<div class="col-md-6">
				<label class="form-label" for="ovPortsTcp">{$translate->get('OvpnAdmPortsTcp')}</label>
				{include file='admin/settings/vpnport.tpl' vpnPortId='ovPortsTcp' vpnPortRelay='' vpnPortLabel=$translate->get('OvpnAdmPortsTcp') vpnPortExample='443, 8443, 25000-25003' vpnPortOff=false}
			</div>
			<div class="col-12">
				<small class="text-muted">{$translate->get('OvpnAdmPortsHint')}</small>
			</div>
			{include file='admin/settings/vpnrelay.tpl' vpnRelayId='ovRelayRoutes' vpnRelayUdpOnly=false}
			<div class="col-md-6">
				<label class="form-label">{$translate->get('OvpnAdmGroups')}</label>
				<div class="ov-groups" id="ovGroups"></div>
				<small class="text-muted">{$translate->get('OvpnAdmGroupsHint')}</small>
			</div>
			<div class="col-12">
				<label class="ov-check"><input type="checkbox" id="ovNodeEnabled" checked> {$translate->get('OvpnAdmNodeEnabled')}</label>
			</div>
		</div>
		<div class="d-flex justify-content-end gap-2 mt-3">
			<button type="button" class="btn btn-outline-secondary btn-sm d-none" id="ovCancel">{$translate->get('OvpnAdmCancel')}</button>
			<button type="button" class="btn btn-primary btn-sm" id="ovSaveNode">💾 {$translate->get('Save')}</button>
		</div>

		<div class="ov-install d-none" id="ovInstall">
			<h5 class="ov-h">🚀 {$translate->get('OvpnAdmInstall')}</h5>
			<p class="small text-muted mb-2">{$translate->get('OvpnAdmInstallHint')}</p>
			<div class="row g-2 mb-2">
				<div class="col-md-8">
					<label class="form-label small" for="ovPanelUrl">{$translate->get('OvpnAdmPanelUrl')}</label>
					<input type="text" class="form-control form-control-sm" id="ovPanelUrl" dir="ltr">
				</div>
				<div class="col-md-2">
					<label class="form-label small" for="ovPort">Port</label>
					<input type="text" class="form-control form-control-sm" id="ovPort" dir="ltr" value="auto">
				</div>
				<div class="col-md-2">
					<label class="form-label small" for="ovProto">Proto</label>
					<select class="form-select form-select-sm" id="ovProto"><option value="both">UDP + TCP</option><option value="udp">UDP</option><option value="tcp">TCP</option></select>
				</div>
			</div>
			<pre class="ov-cmd copy-text" id="ovCmd" dir="ltr"></pre>
			<p class="small text-danger mb-0">{$translate->get('OvpnAdmKeyOnce')}</p>
		</div>

		<details class="ov-more mt-3">
			<summary>🗑 {$translate->get('OvpnAdmUninstall')}</summary>
			<p class="small text-muted my-2">{$translate->get('OvpnAdmUninstallHint')}</p>
			<pre class="ov-cmd copy-text" id="ovUninstallCmd" dir="ltr"></pre>
		</details>

		<details class="ov-more mt-3" id="ovSessionsBox">
			<summary>👥 {$translate->get('OvpnAdmSessions')}</summary>
			<div class="table-responsive">
				<table class="table table-sm ov-table">
					<thead><tr>
						<th>{$translate->get('OvpnAdmName')}</th>
						<th>{$translate->get('OvpnAdmUser')}</th>
						<th>IP</th>
						<th>{$translate->get('OvpnAdmVolume')}</th>
						<th>{$translate->get('OvpnAdmSince')}</th>
					</tr></thead>
					<tbody id="ovSessions"></tbody>
				</table>
			</div>
		</details>

		<h5 class="ov-h" id="OvpnBypass">🇮🇷 {$translate->get('OvpnAdmBypass')}</h5>
		<p class="small text-muted">{$translate->get('OvpnAdmBypassIntro')}</p>
		<label class="ov-check mb-2"><input type="checkbox" id="ovBypassIran"> {$translate->get('OvpnAdmBypassIran')}</label>
		<p class="small text-muted mb-2">
			<span id="ovIranInfo"></span>
			<button type="button" class="btn btn-link btn-sm p-0 ms-2" id="ovIranRefresh">🔄 {$translate->get('OvpnAdmIranRefresh')}</button>
		</p>
		<label class="form-label" for="ovBypassCustom">{$translate->get('OvpnAdmBypassCustom')}</label>
		<textarea class="form-control" id="ovBypassCustom" rows="6" dir="ltr" placeholder="bmi.ir&#10;shaparak.ir&#10;digikala.com&#10;185.143.232.0/22&#10;# 1.2.3.4"></textarea>
		<small class="text-muted d-block mb-2">{$translate->get('OvpnAdmBypassCustomHint')}</small>
		<div class="small mb-2" id="ovBypassHosts"></div>
		<label class="ov-check mb-1"><input type="checkbox" id="ovBypassXray"> {$translate->get('OvpnAdmBypassXray')}</label>
		<small class="text-muted d-block mb-2">{$translate->get('OvpnAdmBypassXrayHint')}</small>
		<div class="d-flex justify-content-end">
			<button type="button" class="btn btn-primary btn-sm" id="ovBypassSave">💾 {$translate->get('Save')}</button>
		</div>

		<p class="small mt-3 mb-1 d-none" id="ovTest">🧪 {$translate->get('OvpnAdmTest')} <code dir="ltr" id="ovTestLogin"></code> / <code dir="ltr" id="ovTestPass"></code></p>
		<p class="small text-muted mt-3 mb-0">{$translate->get('OvpnAdmPriceNote')}</p>
		<p class="small text-muted mt-2 mb-0">📱 {$translate->get('OvpnAdmAppNote')}</p>
	</div>
</div>
<script>
	/* new Object(), not a brace literal: Smarty would read the brace as a tag */
	window.OvpnWords = new Object();
	window.OvpnWords.saved    = "{$translate->get('OvpnAdmSaved')|escape:'javascript'}";
	window.OvpnWords.failed   = "{$translate->get('OvpnAdmFailed')|escape:'javascript'}";
	window.OvpnWords.live     = "{$translate->get('OvpnAdmLive')|escape:'javascript'}";
	window.OvpnWords.down     = "{$translate->get('OvpnAdmDown')|escape:'javascript'}";
	window.OvpnWords.waiting  = "{$translate->get('OvpnAdmWaiting')|escape:'javascript'}";
	window.OvpnWords.off      = "{$translate->get('OvpnAdmOff')|escape:'javascript'}";
	window.OvpnWords.all      = "{$translate->get('OvpnAdmAllGroups')|escape:'javascript'}";
	window.OvpnWords.edit     = "{$translate->get('OvpnAdmEdit')|escape:'javascript'}";
	window.OvpnWords.newKey   = "{$translate->get('OvpnAdmNewKey')|escape:'javascript'}";
	window.OvpnWords.remove   = "{$translate->get('OvpnAdmDelete')|escape:'javascript'}";
	window.OvpnWords.confirmKey = "{$translate->get('OvpnAdmConfirmKey')|escape:'javascript'}";
	window.OvpnWords.confirmDel = "{$translate->get('OvpnAdmConfirmDelete')|escape:'javascript'}";
	window.OvpnWords.add      = "{$translate->get('OvpnAdmAdd')|escape:'javascript'}";
	window.OvpnWords.editing  = "{$translate->get('OvpnAdmEditing')|escape:'javascript'}";
	window.OvpnWords.none     = "{$translate->get('OvpnAdmNone')|escape:'javascript'}";
	window.OvpnWords.online   = "{$translate->get('OvpnAdmOnline')|escape:'javascript'}";
	window.OvpnWords.partDown = "{$translate->get('OvpnAdmPartDown')|escape:'javascript'}";
	window.OvpnWords.jobLast  = "{$translate->get('OvpnAdmJobLast')|escape:'javascript'}";
	window.OvpnWords.jobNever = "{$translate->get('OvpnAdmJobNever')|escape:'javascript'}";
	window.OvpnWords.jobLate  = "{$translate->get('OvpnAdmJobLate')|escape:'javascript'}";
	window.OvpnWords.testSent = "{$translate->get('OvpnAdmTestSent')|escape:'javascript'}";
	window.OvpnWords.autoPorts = "{$translate->get('OvpnAdmAutoPorts')|escape:'javascript'}";
	window.OvpnWords.iranInfo = "{$translate->get('OvpnAdmIranInfo')|escape:'javascript'}";
	window.OvpnWords.iranCapped = "{$translate->get('OvpnAdmIranCapped')|escape:'javascript'}";
	window.OvpnWords.routes   = "{$translate->get('OvpnAdmRoutes')|escape:'javascript'}";
	window.OvpnWords.notFound = "{$translate->get('OvpnAdmNotFound')|escape:'javascript'}";
	window.OvpnWords.certOk   = "{$translate->get('OvpnAdmCertOk')|escape:'javascript'}";
	window.OvpnWords.certWait = "{$translate->get('OvpnAdmCertWait')|escape:'javascript'}";
	window.OvpnWords.certOld  = "{$translate->get('OvpnAdmCertOld')|escape:'javascript'}";
	window.OvpnWords.dnsOther = "{$translate->get('OvpnAdmDnsOther')|escape:'javascript'}";
	window.OvpnWords.dnsMissing = "{$translate->get('OvpnAdmDnsMissing')|escape:'javascript'}";
	window.OvpnWords.backendIp = "{$translate->get('OvpnAdmBackendIp')|escape:'javascript'}";
	window.OvpnWords.autoDownload = "{$translate->get('VpnRelayAutoDownload')|escape:'javascript'}";
	window.OvpnWords.primaryDownload = "{$translate->get('VpnPrimaryDownload')|escape:'javascript'}";
	window.OvpnWords.autoTag  = "{$translate->get('OvpnAdmAutoTag')|escape:'javascript'}";
	window.OvpnWords.download = "{$translate->get('OvpnAdmDownload')|escape:'javascript'}";
	window.OvpnWords.allPorts = "{$translate->get('OvpnAdmAllPorts')|escape:'javascript'}";
	window.OvpnWords.portBad  = "{$translate->get('OvpnAdmPortBad')|escape:'javascript'}";
</script>
{literal}
<style>
.ov-h { font-size: 15px; font-weight: 700; margin: 18px 0 10px; }
.ov-check { display: inline-flex; align-items: center; gap: 7px; font-weight: 600; cursor: pointer; }
.ov-table td, .ov-table th { vertical-align: middle; white-space: nowrap; }
.ov-table .ov-note { display: inline-block; max-width: 280px; white-space: normal; }
.ov-dot { display: inline-block; width: 9px; height: 9px; border-radius: 50%; margin-inline-end: 5px; background: #94a3b8; }
.ov-dot.is-live { background: #10b981; }
.ov-dot.is-down { background: #f43f5e; }
.ov-dot.is-part { background: #f59e0b; }
.ov-groups { display: flex; flex-wrap: wrap; gap: 6px 14px; padding: 6px 0; }
.ov-groups label { display: inline-flex; gap: 5px; align-items: center; cursor: pointer; font-size: 13px; }
.ov-cmd {
	white-space: pre-wrap;
	word-break: break-all;
	font-size: 12px;
	padding: 12px;
	border-radius: 10px;
	background: #0f172a;
	color: #e2e8f0;
	cursor: pointer;
	text-align: left;
}
.ov-more summary { cursor: pointer; font-weight: 600; }
.ov-actions { display: flex; gap: 4px; justify-content: flex-end; }
</style>
<script>
(function () {
	var endpoint = '/xmplus-patch.php';
	var words = window.OvpnWords || {};
	var token = '';
	var state = { nodes: [], groups: [], repo: '', branch: 'main', sessions: [] };
	var lastKey = null; // { id, key } right after a server was added or re-keyed

	function $(id) { return document.getElementById(id); }

	function esc(text) {
		return String(text == null ? '' : text).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}

	function say(text) {
		if (window.layer && layer.msg) {
			layer.msg(text, { time: 5000, offset: '100px' });
		} else {
			alert(text);
		}
	}

	function gb(bytes) {
		return (Number(bytes || 0) / 1073741824).toFixed(2) + ' GB';
	}

	function get(action) {
		return fetch(endpoint + '?do=' + action + '&_=' + Date.now(), { credentials: 'same-origin', cache: 'no-store' })
			.then(function (r) { return r.json(); });
	}

	function post(action, fields) {
		var body = new FormData();
		body.append('token', token);
		Object.keys(fields).forEach(function (name) {
			var value = fields[name];
			if (Array.isArray(value)) {
				value.forEach(function (item) { body.append(name + '[]', item); });
			} else {
				body.append(name, value);
			}
		});
		return fetch(endpoint + '?do=' + action, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (r) { return r.json(); });
	}

	function groupName(id) {
		for (var i = 0; i < state.groups.length; i++) {
			if (Number(state.groups[i].id) === Number(id)) { return state.groups[i].name + ' (#' + id + ')'; }
		}
		return '#' + id;
	}

	function renderNodes() {
		var body = $('ovNodes');
		if (!state.nodes.length) {
			body.innerHTML = '<tr><td colspan="7" class="text-muted">' + esc(words.none) + '</td></tr>';
			return;
		}

		body.innerHTML = state.nodes.map(function (node) {
			var dot, stateText;
			if (!node.enabled) {
				dot = ''; stateText = words.off;
			} else if (!node.heartbeat) {
				dot = ''; stateText = words.waiting;
			} else if (node.live && node.down_protos && node.down_protos.length) {
				dot = 'is-part'; stateText = words.partDown + ' ' + node.down_protos.join(', ').toUpperCase() + ' · ' + node.online + ' ' + words.online;
			} else if (node.live) {
				dot = 'is-live'; stateText = words.live + ' · ' + node.online + ' ' + words.online;
			} else {
				dot = 'is-down'; stateText = words.down;
			}

			var host = node.client_host;
			var lines = [];
			if (node.backend_host && node.backend_host !== host) {
				lines.push('<small class="ov-note text-muted">' + esc(words.backendIp)
					+ ' <span dir="ltr">' + esc(node.backend_host) + '</span></small>');
			}
			['udp', 'tcp'].forEach(function (proto) {
				var item = node.listen[proto];
				if (!item) { return; }
				var offered = node.offered.indexOf(proto) !== -1;
				// a chosen port the server cannot serve: not every port open, or taken by another program
				var bad = host && host !== node.backend_host ? [] : item.ports.filter(function (p) {
					return (!item.all_ports && p !== item.port) || item.excluded.indexOf(p) !== -1;
				});
				// no ports chosen for this protocol: the ones the server found free
				var chosen = proto === 'udp' ? node.public_ports : node.public_ports_tcp;
				var line = '<span dir="ltr"' + (offered ? '' : ' class="text-muted text-decoration-line-through"') + '>'
					+ proto.toUpperCase() + ' ' + esc(host) + ' : ' + esc(item.ports.join(', ')) + '</span>'
					+ (!chosen && item.auto && item.auto.length ? ' <small class="text-muted">(' + esc(words.autoTag) + ')</small>' : '');
				if (bad.length) {
					line += ' <small class="text-danger">⚠️ ' + esc(words.portBad) + ' ' + esc(bad.join(', ')) + '</small>';
				} else if (item.all_ports) {
					line += ' <small class="text-success">' + esc(words.allPorts) + '</small>';
				}
				lines.push(line);
			});
			// the certificate for the server's domain (agents from 1.4.0 issue it)
			if (node.cert) {
				var cert = node.cert;
				var certLine = cert.ready
					? '<small class="ov-note text-success">🔒 ' + esc(words.certOk) + ' <span dir="ltr">' + esc(cert.name) + '</span></small>'
					: '<small class="ov-note ' + (cert.can ? 'text-muted">⏳ ' + esc(words.certWait) : 'text-warning">🔒 ' + esc(words.certOld)) + '</small>';
				if (!cert.points.length) {
					certLine += '<br><small class="ov-note text-danger">⚠️ ' + esc(words.dnsMissing) + '</small>';
				} else if (cert.points_ok === false) {
					certLine += '<br><small class="ov-note text-muted">' + esc(words.dnsOther)
						+ ' <span dir="ltr">' + esc(cert.points.join(', ')) + '</span></small>';
				}
				lines.push(certLine);
			}
			var addressCell = lines.length ? lines.join('<br>') : '—';
			var groups = node.groups.length ? node.groups.map(groupName).join('، ') : words.all;

			return '<tr>'
				+ '<td><b>' + esc(node.name) + '</b>' + (node.version ? ' <small class="text-muted">v' + esc(node.version) + '</small>' : '') + '</td>'
				+ '<td><span class="ov-dot ' + dot + '"></span>' + esc(stateText) + '</td>'
				+ '<td>' + addressCell + '</td>'
				+ '<td>' + esc(groups) + '</td>'
				+ '<td dir="ltr">×' + esc(node.rate) + '</td>'
				+ '<td dir="ltr">' + gb(node.today_bytes) + '</td>'
				+ '<td><div class="ov-actions">'
				+ (node.ready ? '<a class="btn btn-outline-success btn-xs btn-sm" href="' + endpoint + '?do=ovpn.profile&amp;node=' + node.id + '" download>📥 ' + esc(Object.keys(node.relay_downloads).length ? words.autoDownload : words.download) + '</a>' : '')
				+ (node.ready && node.offered.length > 1 ? node.offered.map(function (proto) {
					return '<a class="btn btn-outline-success btn-xs btn-sm" href="' + endpoint + '?do=ovpn.profile&amp;node=' + node.id + '&amp;proto=' + proto + '" download>' + proto.toUpperCase() + '</a>';
				}).join('') : '')
				+ (node.ready && node.client_host && Object.keys(node.relay_downloads).length
					? '<a class="btn btn-outline-success btn-xs btn-sm" href="' + endpoint + '?do=ovpn.profile&amp;node=' + node.id + '&amp;route=0" download>' + esc(words.primaryDownload) + '</a>' : '')
				+ (node.ready ? Object.keys(node.relay_downloads).map(function (index) {
					var route = node.relay_downloads[index];
					return '<a class="btn btn-outline-success btn-xs btn-sm" href="' + endpoint + '?do=ovpn.profile&amp;node=' + node.id + '&amp;route=' + (Number(index) + 1) + '" download>' + esc(route.name || route.host) + '</a>';
				}).join('') : '')
				+ '<button type="button" class="btn btn-outline-primary btn-xs btn-sm" data-ov-edit="' + node.id + '">' + esc(words.edit) + '</button>'
				+ '<button type="button" class="btn btn-outline-warning btn-xs btn-sm" data-ov-key="' + node.id + '">' + esc(words.newKey) + '</button>'
				+ '<button type="button" class="btn btn-outline-danger btn-xs btn-sm" data-ov-del="' + node.id + '">' + esc(words.remove) + '</button>'
				+ '</div></td>'
				+ '</tr>';
		}).join('');
	}

	function renderGroups(selected) {
		var chosen = (selected || []).map(Number);
		$('ovGroups').innerHTML = state.groups.map(function (group) {
			var on = chosen.indexOf(Number(group.id)) !== -1 ? ' checked' : '';
			return '<label><input type="checkbox" value="' + Number(group.id) + '"' + on + '> ' + esc(group.name) + ' <small class="text-muted">#' + Number(group.id) + '</small></label>';
		}).join('');
	}

	function resetForm() {
		$('ovId').value = '0';
		$('ovName').value = '';
		$('ovRate').value = '1';
		$('ovSort').value = '0';
		$('ovBackendIp').value = '';
		$('ovBackendIp').placeholder = '203.0.113.10';
		$('ovHost').value = '';
		$('ovRelayRoutes').vpnRoutes.set([]);
		$('ovRelayRoutes').vpnRoutes.setPort($('ovPorts'), '');
		$('ovRelayRoutes').vpnRoutes.setPort($('ovPortsTcp'), '');
		$('ovOffer').value = '';
		$('ovNodeEnabled').checked = true;
		$('ovFormTitle').textContent = '➕ ' + words.add;
		$('ovCancel').classList.add('d-none');
		renderGroups([]);
	}

	function editNode(id) {
		var node = state.nodes.filter(function (n) { return n.id === id; })[0];
		if (!node) { return; }
		$('ovId').value = String(node.id);
		$('ovName').value = node.name;
		$('ovRate').value = String(node.rate);
		$('ovSort').value = String(node.sort);
		$('ovBackendIp').value = node.backend_ip;
		$('ovBackendIp').placeholder = node.host || '203.0.113.10';
		$('ovHost').value = node.host_override;
		$('ovRelayRoutes').vpnRoutes.set(node.relay_routes);
		$('ovRelayRoutes').vpnRoutes.setPort($('ovPorts'), node.public_ports);
		$('ovRelayRoutes').vpnRoutes.setPort($('ovPortsTcp'), node.public_ports_tcp);
		// empty means the ports the server found free by itself
		['udp', 'tcp'].forEach(function (proto) {
			var item = node.listen[proto];
			var box = $(proto === 'udp' ? 'ovPorts' : 'ovPortsTcp');
			box.placeholder = item && item.auto && item.auto.length ? words.autoPorts + ' ' + item.auto.join(', ') : (proto === 'udp' ? '1194, 2083' : '443, 8443');
		});
		$('ovOffer').value = node.offer;
		$('ovNodeEnabled').checked = !!node.enabled;
		$('ovFormTitle').textContent = '✏️ ' + words.editing + ' ' + node.name;
		$('ovCancel').classList.remove('d-none');
		renderGroups(node.groups);
		$('ovName').focus();
	}

	function shellQuote(text) {
		return "'" + String(text).replace(/'/g, "'\\''") + "'";
	}

	function renderInstall() {
		if (!lastKey) {
			$('ovInstall').classList.add('d-none');
			return;
		}
		var panel = $('ovPanelUrl').value.trim().replace(/\/+$/, '');
		var script = 'https://raw.githubusercontent.com/' + state.repo + '/' + state.branch + '/node/openvpn/install.sh';
		$('ovCmd').textContent = 'curl -fsSL ' + script + ' -o ovpn-install.sh && sudo bash ovpn-install.sh'
			+ ' --panel ' + shellQuote(panel)
			+ ' --node ' + lastKey.id
			+ ' --key ' + lastKey.key
			+ ' --port ' + (parseInt($('ovPort').value, 10) || 'auto')
			+ ' --proto ' + $('ovProto').value;
		$('ovCmd').setAttribute('data-clipboard-text', $('ovCmd').textContent);
		$('ovInstall').classList.remove('d-none');
	}

	function renderUninstall() {
		var script = 'https://raw.githubusercontent.com/' + state.repo + '/' + state.branch + '/node/openvpn/uninstall.sh';
		$('ovUninstallCmd').textContent = 'curl -fsSL ' + script + ' -o ovpn-uninstall.sh && sudo bash ovpn-uninstall.sh';
		$('ovUninstallCmd').setAttribute('data-clipboard-text', $('ovUninstallCmd').textContent);
	}

	function renderSessions(rows) {
		var names = {};
		state.nodes.forEach(function (n) { names[n.id] = n.name; });
		$('ovSessions').innerHTML = rows.length ? rows.map(function (row) {
			return '<tr>'
				+ '<td>' + esc(names[row.node] || ('#' + row.node)) + '</td>'
				+ '<td>' + row.email + ' <small class="text-muted">u' + Number(row.userid) + '</small></td>'
				+ '<td dir="ltr">' + esc(row.ip) + '</td>'
				+ '<td dir="ltr">' + gb(row.bytes) + '</td>'
				+ '<td dir="ltr">' + esc(DigitsellDate.format(Number(row.started))) + '</td>'
				+ '</tr>';
		}).join('') : '<tr><td colspan="5" class="text-muted">' + esc(words.none) + '</td></tr>';
	}

	function load() {
		return get('ovpn.admin').then(function (data) {
			if (!data.ok) { throw new Error(data.error || 'failed'); }
			token = data.token || '';
			state.nodes = data.nodes || [];
			state.groups = data.groups || [];
			state.repo = data.repo || '';
			state.branch = data.branch || 'main';
			// the same snapshot the card's online count came from
			state.sessions = data.sessions || [];
			if (data.test && data.test.pass) {
				$('ovTestLogin').textContent = data.test.login;
				$('ovTestPass').textContent = data.test.pass;
				$('ovTest').classList.remove('d-none');
			}
			$('ovEnabled').checked = !!data.enabled;
			$('ovNotify').checked = data.notify !== false;
			renderJob(data.job_last, data.now);
			renderBypass(data.bypass);
			renderNodes();
			renderSessions(state.sessions);
			renderUninstall();
			if ($('ovId').value === '0') { renderGroups([]); }
		}).catch(function (error) {
			$('ovNodes').innerHTML = '<tr><td colspan="7" class="text-danger">' + esc(error.message) + '</td></tr>';
		});
	}

	function ago(seconds) {
		var m = Math.max(1, Math.round(seconds / 60));
		return m < 60 ? m + "'" : Math.floor(m / 60) + 'h ' + (m % 60) + "'";
	}

	// whether the scheduler runs the job that sends the Telegram messages
	function renderJob(last, now) {
		var box = $('ovJob');
		if (!last) {
			box.className = 'small mb-3 text-danger';
			box.textContent = '⚠️ ' + words.jobNever;
		} else if (now - last > 300) {
			box.className = 'small mb-3 text-danger';
			box.textContent = '⚠️ ' + words.jobLate + ' ' + ago(now - last);
		} else {
			box.className = 'small mb-3 text-success';
			box.textContent = '✓ ' + words.jobLast + ' ' + ago(now - last);
		}
	}

	function renderBypass(bypass) {
		if (!bypass) { return; }
		$('ovBypassIran').checked = !!bypass.iran;
		$('ovBypassXray').checked = !!bypass.xray;
		$('ovBypassCustom').value = bypass.custom || '';
		$('ovIranInfo').textContent = words.iranInfo.replace('%count%', bypass.iran_ranges).replace('%date%', DigitsellDate.format(bypass.iran_date))
			+ ' · ' + words.routes.replace('%count%', bypass.routes)
			// the file has room for part of the list only (OpenVPN Connect's size limit)
			+ (bypass.iran && bypass.iran_used < bypass.iran_ranges
				? ' · ' + words.iranCapped.replace('%used%', bypass.iran_used).replace('%share%', bypass.iran_share) : '');
		var hosts = bypass.hosts || {};
		$('ovBypassHosts').innerHTML = Object.keys(hosts).map(function (domain) {
			var ips = hosts[domain] || [];
			return '<div dir="ltr"><b>' + esc(domain) + '</b> → '
				+ (ips.length ? esc(ips.join(', ')) : '<span class="text-danger">' + esc(words.notFound) + '</span>') + '</div>';
		}).join('');
	}

	$('ovNotifyTest').addEventListener('click', function () {
		post('ovpn.notifytest', {}).then(function (data) {
			if (!data.ok) { say(words.failed + ': ' + data.error); return; }
			say(Object.keys(data.results).map(function (chat) {
				return chat + ': ' + (data.results[chat] === 'sent' ? words.testSent : data.results[chat]);
			}).join(' · '));
		});
	});

	$('ovBypassSave').addEventListener('click', function () {
		post('ovpn.bypasssave', { iran: $('ovBypassIran').checked ? '1' : '0', xray: $('ovBypassXray').checked ? '1' : '0', custom: $('ovBypassCustom').value }).then(function (data) {
			if (!data.ok) { say(words.failed + ': ' + data.error); return; }
			renderBypass(data.bypass);
			say(words.saved + (data.failed && data.failed.length ? ' · ' + words.notFound + ': ' + data.failed.join(', ') : ''));
		});
	});

	$('ovIranRefresh').addEventListener('click', function () {
		post('ovpn.iranrefresh', {}).then(function (data) {
			if (!data.ok) { say(words.failed + ': ' + data.error); return; }
			renderBypass(data.bypass);
			say(words.saved);
		});
	});

	$('ovPanelUrl').value = location.origin;
	['ovPanelUrl', 'ovPort', 'ovProto'].forEach(function (id) {
		$(id).addEventListener('input', renderInstall);
		$(id).addEventListener('change', renderInstall);
	});

	$('ovSaveEnabled').addEventListener('click', function () {
		post('ovpn.save', { enabled: $('ovEnabled').checked ? '1' : '0', notify: $('ovNotify').checked ? '1' : '0' }).then(function (data) {
			say(data.ok ? words.saved : words.failed + ': ' + data.error);
		});
	});

	$('ovCancel').addEventListener('click', resetForm);

	$('ovSaveNode').addEventListener('click', function () {
		var groups = Array.prototype.map.call($('ovGroups').querySelectorAll('input:checked'), function (box) { return box.value; });
		post('ovpn.nodesave', {
			id: $('ovId').value,
			name: $('ovName').value,
			rate: $('ovRate').value,
			sort: $('ovSort').value,
			backend_ip: $('ovBackendIp').value,
			host_override: $('ovHost').value,
			relay_routes: JSON.stringify($('ovRelayRoutes').vpnRoutes.get()),
			public_ports: $('ovRelayRoutes').vpnRoutes.readPort($('ovPorts')),
			public_ports_tcp: $('ovRelayRoutes').vpnRoutes.readPort($('ovPortsTcp')),
			offer: $('ovOffer').value,
			enabled: $('ovNodeEnabled').checked ? '1' : '0',
			groups: groups
		}).then(function (data) {
			if (!data.ok) { say(words.failed + ': ' + data.error); return; }
			say(words.saved);
			if (data.key) {
				lastKey = { id: data.node.id, key: data.key };
				renderInstall();
			}
			resetForm();
			load();
		});
	});

	$('ovNodes').addEventListener('click', function (event) {
		var button = event.target.closest('button');
		if (!button) { return; }

		if (button.hasAttribute('data-ov-edit')) {
			editNode(Number(button.getAttribute('data-ov-edit')));
		} else if (button.hasAttribute('data-ov-key')) {
			if (!confirm(words.confirmKey)) { return; }
			post('ovpn.nodekey', { id: button.getAttribute('data-ov-key') }).then(function (data) {
				if (!data.ok) { say(words.failed + ': ' + data.error); return; }
				lastKey = { id: data.id, key: data.key };
				renderInstall();
				$('ovInstall').scrollIntoView({ behavior: 'smooth', block: 'center' });
			});
		} else if (button.hasAttribute('data-ov-del')) {
			if (!confirm(words.confirmDel)) { return; }
			post('ovpn.nodedel', { id: button.getAttribute('data-ov-del') }).then(function (data) {
				if (!data.ok) { say(words.failed + ': ' + data.error); return; }
				load();
			});
		}
	});

	$('ovSessionsBox').addEventListener('toggle', function () {
		if (!this.open) { return; }
		// refresh the nodes and the list together, so the card's count and the
		// rows below it are always the same snapshot
		load();
	});

	$('ovRelayRoutes').vpnRoutes.setPort($('ovPorts'), '');
	$('ovRelayRoutes').vpnRoutes.setPort($('ovPortsTcp'), '');
	load();
})();
</script>
{/literal}
