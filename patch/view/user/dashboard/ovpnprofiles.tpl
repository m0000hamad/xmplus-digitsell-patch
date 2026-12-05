{$ovpnNodes = $user->ovpnNodes()}
{if count($ovpnNodes) > 1}
	<a class="ovpn-get mb-2" href="/xmplus-patch.php?do=ovpn.profile&amp;all=1" download>⬇️ {$translate->get('OvpnAllDownload')}</a>
{/if}
<ul class="ovpn-servers mb-3">
	{foreach $ovpnNodes as $ovpnNode}
		{include file='user/dashboard/ovpnnode.tpl' node=$ovpnNode}
	{/foreach}
</ul>
