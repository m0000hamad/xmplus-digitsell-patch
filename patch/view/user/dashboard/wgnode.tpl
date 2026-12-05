{*
  One WireGuard server row: status dot, name, and its files. Shared by wg.tpl
  and wgapp.tpl. Parameter: node - an entry of User::wgNodes().
*}
<li class="wg-server">
	<span class="wg-dot{if !$node.live} is-down{/if}" title="{if $node.live}{$translate->get('WgServerUp')}{else}{$translate->get('WgServerDown')}{/if}"></span>
	<span class="wg-server-name">{$node.name}</span>
	<span class="wg-proto is-static">{$translate->get('WgUdp')}</span>
	<a class="wg-get" href="/xmplus-patch.php?do=wg.profile&amp;node={$node.id}" download title="{$translate->get('WgFileHint')}">⬇️ {if $node.routes}{$translate->get('WgDefaultDownload')}{else}{$translate->get('WgDownload')}{/if}</a>
	{if $node.routes}
		<details class="wg-route-options">
			<summary>{$translate->get('WgOtherRoutes')}</summary>
			<div class="wg-route-downloads">
				{foreach $node.routes as $route}
					<a class="wg-get wg-route-get" href="/xmplus-patch.php?do=wg.profile&amp;node={$node.id}&amp;route={$route.id}{if $route.explicit_port}&amp;port={$route.port}{/if}" download data-route-name="{if $route.name}{$route.name|escape:'html'} · {$route.port}{else}{$route.host|escape:'html'}:{$route.port}{/if}">⬇️ <bdi>{if $route.name}{$route.name|escape:'html'} · {$route.port}{else}{$route.host|escape:'html'}:{$route.port}{/if}</bdi></a>
				{/foreach}
			</div>
		</details>
	{/if}
</li>
