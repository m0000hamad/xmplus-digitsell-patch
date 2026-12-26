{$ovpnNodes = $user->ovpnNodes()}
<ul class="ovpn-servers mb-3">
	{foreach $ovpnNodes as $ovpnNode}
		{include file='user/dashboard/ovpnnode.tpl' node=$ovpnNode}
	{/foreach}
</ul>
