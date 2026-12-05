{*
  One OpenVPN server row: status dot, name, and its file(s). Shared by
  ovpn.tpl and ovpnapp.tpl. Parameter: node - an entry of User::ovpnNodes().
  With both protocols on offer, the main button gets the file that carries
  both (UDP first, TCP where UDP is blocked) and UDP / TCP get their own.
*}
<li class="ovpn-server">
	<span class="ovpn-dot{if !$node.live} is-down{/if}" title="{if $node.live}{$translate->get('OvpnServerUp')}{else}{$translate->get('OvpnServerDown')}{/if}"></span>
	<span class="ovpn-server-name">{$node.name}</span>
	{if count($node.protos) > 1}
		{foreach $node.protos as $proto}
			<a class="ovpn-proto" href="/xmplus-patch.php?do=ovpn.profile&amp;node={$node.id}&amp;proto={$proto}" download title="{$translate->get('OvpnProtoOnly')} {$proto|upper}">{$proto|upper}</a>
		{/foreach}
		<a class="ovpn-get" href="/xmplus-patch.php?do=ovpn.profile&amp;node={$node.id}&amp;proto=both" download title="{$translate->get('OvpnBothHint')}">⬇️ {if $node.relays}{$translate->get('VpnRelayAutoDownload')}{else}{$translate->get('OvpnDownload')}{/if}</a>
	{else}
		<span class="ovpn-proto is-static">{$node.protos[0]|upper}</span>
		<a class="ovpn-get" href="/xmplus-patch.php?do=ovpn.profile&amp;node={$node.id}" download>⬇️ {if $node.relays}{$translate->get('VpnRelayAutoDownload')}{else}{$translate->get('OvpnDownload')}{/if}</a>
	{/if}
	{if $node.relays}
		<div class="ovpn-relay-options">
			<div class="ovpn-relay-downloads">
				{if $node.primary}
					<a class="ovpn-get ovpn-proto" href="/xmplus-patch.php?do=ovpn.profile&amp;node={$node.id}&amp;route=0" data-route-name="{$translate->get('VpnPrimaryDownload')|escape:'html'}" download>
						{$translate->get('VpnPrimaryDownload')} <bdi>{$node.primary|escape:'html'}</bdi>
					</a>
				{/if}
				{foreach $node.relays as $index => $route}
					<a class="ovpn-get ovpn-proto" dir="ltr" href="/xmplus-patch.php?do=ovpn.profile&amp;node={$node.id}&amp;route={$index + 1}" data-route-name="{if !empty($route.name)}{$route.name|escape:'html'}{else}{$route.host|escape:'html'}{/if}" download>
						<bdi>{if !empty($route.name)}{$route.name|escape:'html'}{else}{$route.host|escape:'html'}{/if}</bdi>{if $route.udp && !in_array($route.udp, ['auto', 'off']) && in_array('udp', $node.protos)} · UDP {$route.udp|escape:'html'}{/if}{if $route.tcp && !in_array($route.tcp, ['auto', 'off']) && in_array('tcp', $node.protos)} · TCP {$route.tcp|escape:'html'}{/if}
						{if isset($route.rate)}<span dir="ltr">×{$route.rate}</span>{/if}
						{if !empty($route.connected)}<span class="badge bg-success" title="{$translate->get('VpnRelayConnected')|escape:'html'}">✓</span>{/if}
					</a>
				{/foreach}
			</div>
		</div>
	{/if}
</li>
