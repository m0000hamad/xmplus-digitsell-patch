{$ovpnNodes = $user->ovpnNodes()}
{if count($ovpnNodes) > 1}
	<a class="vpn-profile-button vpn-profile-button--smart" href="/xmplus-patch.php?do=ovpn.profile&amp;all=1" download>
		<span class="vpn-profile-star" aria-hidden="true">✦</span> {$translate->get('OvpnAllDownload')}
	</a>
	<p class="vpn-smart-note">
		{$translate->get('OvpnAllCompatibility')}
		<a href="https://play.google.com/store/apps/details?id=de.blinkt.openvpn" target="_blank" rel="noopener noreferrer" dir="ltr">OpenVPN for Android</a>
	</p>
	<p class="vpn-smart-note mb-3">{$translate->get('VpnSmartAllHint')} {$translate->get('VpnSmartUsageHint')}</p>
{/if}
<ul class="ovpn-servers mb-3">
	{foreach $ovpnNodes as $ovpnNode}
		{include file='user/dashboard/ovpnnode.tpl' node=$ovpnNode}
	{/foreach}
</ul>
