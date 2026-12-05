{* Downloads for one WireGuard server, shared by the dashboard and app card. *}
<li class="wg-server">
	<span class="wg-dot{if !$node.live} is-down{/if}" title="{if $node.live}{$translate->get('WgServerUp')}{else}{$translate->get('WgServerDown')}{/if}"></span>
	<span class="wg-server-name">{$node.name}</span>
	<div class="vpn-profile-downloads" role="group" aria-label="{$translate->get('VpnProfileDownload')|escape:'html'}">
		<div class="vpn-profile-download-title">{$translate->get('VpnProfileDownload')}</div>
		<div class="vpn-profile-actions">
			<a class="wg-get vpn-profile-button vpn-profile-button--primary" href="/xmplus-patch.php?do=wg.profile&amp;node={$node.id}" download title="{$translate->get('WgFileHint')|escape:'html'}">{$translate->get('VpnProfilePrimary')}</a>
			{foreach $node.routes as $route}
				{$routeLabel = $route.name|default:$route.host}
				<a class="wg-get vpn-profile-button {if $route.id == 0}vpn-profile-button--primary{else}vpn-profile-button--relay{/if}" href="/xmplus-patch.php?do=wg.profile&amp;node={$node.id}&amp;route={$route.id}{if $route.explicit_port}&amp;port={$route.port}{/if}" download data-route-name="{$routeLabel|escape:'html'}"><bdi>{$routeLabel|escape:'html'}</bdi></a>
			{/foreach}
		</div>
	</div>
</li>
