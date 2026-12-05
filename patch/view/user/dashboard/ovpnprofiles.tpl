{$ovpnNodes = $user->ovpnNodes()}
{if count($ovpnNodes) > 1}
	<a class="vpn-profile-button vpn-profile-button--smart mb-2" href="/xmplus-patch.php?do=ovpn.profile&amp;all=1" download>
		<span class="vpn-profile-star" aria-hidden="true">✦</span> {$translate->get('OvpnAllDownload')}
	</a>
{/if}
<ul class="ovpn-servers mb-3">
	{foreach $ovpnNodes as $ovpnNode}
		{include file='user/dashboard/ovpnnode.tpl' node=$ovpnNode}
	{/foreach}
</ul>
