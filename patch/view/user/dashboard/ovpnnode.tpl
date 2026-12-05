{* Downloads for one OpenVPN server, shared by the dashboard and app card. *}
<li class="ovpn-server">
	<span class="ovpn-dot{if !$node.live} is-down{/if}" title="{if $node.live}{$translate->get('OvpnServerUp')}{else}{$translate->get('OvpnServerDown')}{/if}"></span>
	<span class="ovpn-server-name">{$node.name}</span>
	<div class="vpn-profile-downloads" role="group" aria-label="{$translate->get('VpnProfileDownload')|escape:'html'}">
		<div class="vpn-profile-download-title">{$translate->get('VpnProfileDownload')}</div>
		<div class="vpn-profile-actions">
			{if $node.relays}
				<a class="ovpn-get vpn-profile-button vpn-profile-button--smart" href="/xmplus-patch.php?do=ovpn.profile&amp;node={$node.id}" data-route-name="{$translate->get('VpnProfileSmart')|escape:'html'}" download>
					<span class="vpn-profile-star" aria-hidden="true">✦</span> {$translate->get('VpnProfileSmart')}
				</a>
			{/if}
			{if $node.primary}
				<a class="ovpn-get vpn-profile-button vpn-profile-button--primary" href="/xmplus-patch.php?do=ovpn.profile&amp;node={$node.id}{if $node.relays}&amp;route=0{/if}" data-route-name="{$translate->get('VpnProfilePrimary')|escape:'html'}" download>
					{$translate->get('VpnProfilePrimary')}
				</a>
			{/if}
			{foreach $node.relays as $index => $route}
				{$routeLabel = $route.name|default:$route.host}
				<a class="ovpn-get vpn-profile-button {if isset($route.rate) && $route.rate > $node.rate}vpn-profile-button--premium{else}vpn-profile-button--relay{/if}" href="/xmplus-patch.php?do=ovpn.profile&amp;node={$node.id}&amp;route={$index + 1}" data-route-name="{$routeLabel|escape:'html'}" download>
					<bdi>{$routeLabel|escape:'html'}</bdi>
					{if !empty($route.connected)}<span class="vpn-profile-connected" aria-label="{$translate->get('VpnRelayConnected')|escape:'html'}" title="{$translate->get('VpnRelayConnected')|escape:'html'}">✓</span>{/if}
				</a>
			{/foreach}
			{if count($node.protos) > 1}
				{foreach $node.protos as $proto}
					<a class="vpn-profile-button vpn-profile-button--protocol" href="/xmplus-patch.php?do=ovpn.profile&amp;node={$node.id}&amp;proto={$proto}" aria-label="{$translate->get('OvpnProtoOnly')|escape:'html'} {$proto|upper}" download>{$proto|upper}</a>
				{/foreach}
			{/if}
		</div>
	</div>
</li>
