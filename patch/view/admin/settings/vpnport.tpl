<div class="input-group input-group-sm" data-vpn-port{if $vpnPortRelay} data-vpn-relay-port="{$vpnPortRelay}"{/if}>
	<select class="form-select" aria-label="{$vpnPortLabel|escape:'html'}">
		<option value="auto">{$translate->get('VpnPortAuto')}</option>
		<option value="custom">{$translate->get('VpnPortCustom')}</option>
		{if $vpnPortOff}<option value="off">{$translate->get('VpnPortDisabled')}</option>{/if}
	</select>
	<input type="text" class="form-control" {if $vpnPortId}id="{$vpnPortId}"{/if} dir="ltr" maxlength="112"
		aria-label="{$vpnPortLabel|escape:'html'}" placeholder="{$vpnPortExample|escape:'html'}" disabled>
</div>
