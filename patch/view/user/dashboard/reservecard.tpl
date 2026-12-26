{*
  The reserved plan this account is waiting on (app/Patch/Reserve.php and
  app/Jobs/ReserveJob.php). Included from subsciption.tpl. Renders nothing when
  there is no paid reservation, so the card stays out of the way for everyone
  else.
*}
{assign var=reserveRow value=$user->planReserveWaiting()}
{if $reserveRow}
{assign var=reserveChoice value=$user->planTrafficExhausted()}
{literal}
<style>
.sub-reserve {
	margin-top: 14px;
	border-radius: 16px;
	border: 1.5px solid rgba(99, 102, 241, .3);
	overflow: hidden;
	background: linear-gradient(135deg, rgba(99, 102, 241, .1), rgba(6, 182, 212, .1));
}
.sub-reserve-head {
	display: flex;
	align-items: center;
	gap: 10px;
	padding: 12px 14px;
	border-bottom: 1px dashed rgba(99, 102, 241, .3);
}
.sub-reserve-emoji {
	flex: 0 0 auto;
	width: 34px;
	height: 34px;
	border-radius: 11px;
	background: rgba(99, 102, 241, .18);
	display: inline-flex;
	align-items: center;
	justify-content: center;
	font-size: 17px;
}
.sub-reserve-title { flex: 1 1 auto; min-width: 0; font-size: 13px; font-weight: 800; color: #16203d; line-height: 1.6; }
.sub-reserve-badge {
	flex: 0 0 auto;
	font-size: 10px;
	font-weight: 800;
	padding: 4px 9px;
	border-radius: 999px;
	color: #4338ca;
	background: rgba(99, 102, 241, .16);
	white-space: nowrap;
}
.sub-reserve-body { padding: 12px 14px; }
.sub-reserve-plan { font-size: 13px; font-weight: 800; color: #16203d; margin-bottom: 9px; line-height: 1.7; }
.sub-reserve-chips { display: flex; flex-wrap: wrap; gap: 6px; }
.sub-reserve-chip {
	display: inline-flex;
	align-items: center;
	gap: 5px;
	font-size: 11.5px;
	font-weight: 600;
	color: #3b4a6b;
	background: rgba(255, 255, 255, .6);
	border-radius: 9px;
	padding: 4px 9px;
}
.sub-reserve-chip b { direction: ltr; unicode-bidi: isolate; color: #16203d; font-weight: 700; }
.sub-reserve-note { margin-top: 10px; font-size: 11px; line-height: 1.9; color: #5c6b8a; }
.sub-reserve-choice {
	margin-top: 10px;
	padding: 9px 11px;
	border-radius: 11px;
	font-size: 11.5px;
	line-height: 1.9;
	color: #92400e;
	background: rgba(245, 158, 11, .14);
	border: 1px solid rgba(245, 158, 11, .32);
}
.sub-reserve-foot { padding: 0 14px 13px; }
.sub-reserve-choices { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 8px; }
.sub-reserve-buy,
.sub-reserve-activate {
	flex: 1 1 130px;
	display: inline-flex;
	align-items: center;
	justify-content: center;
	border: 0;
	cursor: pointer;
	border-radius: 11px;
	padding: 9px 12px;
	font-size: 12.5px;
	font-weight: 800;
	text-decoration: none;
	transition: filter .15s ease;
}
.sub-reserve-buy { color: #0f766e; background: rgba(20, 184, 166, .16); }
.sub-reserve-activate { color: #fff; background: #4f46e5; }
.sub-reserve-buy:hover,
.sub-reserve-activate:hover { filter: brightness(1.06); }
.sub-reserve-cancel {
	width: 100%;
	border: 0;
	cursor: pointer;
	border-radius: 11px;
	padding: 9px 14px;
	font-size: 12.5px;
	font-weight: 800;
	color: #be123c;
	background: rgba(244, 63, 94, .13);
	transition: background .15s ease;
}
.sub-reserve-cancel:hover { background: rgba(244, 63, 94, .22); }
html[data-hs-theme="dark"] .sub-reserve {
	background: linear-gradient(135deg, rgba(99, 102, 241, .2), rgba(6, 182, 212, .12));
}
html[data-hs-theme="dark"] .sub-reserve-title,
html[data-hs-theme="dark"] .sub-reserve-plan,
html[data-hs-theme="dark"] .sub-reserve-chip b { color: #e7eaf3; }
html[data-hs-theme="dark"] .sub-reserve-chip { background: rgba(255, 255, 255, .07); color: #cbd5e1; }
html[data-hs-theme="dark"] .sub-reserve-note { color: #9fb0cc; }
html[data-hs-theme="dark"] .sub-reserve-choice { color: #fcd34d; background: rgba(245, 158, 11, .16); }
html[data-hs-theme="dark"] .sub-reserve-buy { color: #5eead4; background: rgba(20, 184, 166, .2); }
html[data-hs-theme="dark"] .sub-reserve-cancel { color: #fda4af; background: rgba(244, 63, 94, .2); }
</style>
{/literal}

<div class="sub-reserve">
	<div class="sub-reserve-head">
		<span class="sub-reserve-emoji">🗓️</span>
		<span class="sub-reserve-title">{$translate->get('ReserveHaveTitle')}</span>
		<span class="sub-reserve-badge">{if $reserveChoice}{$translate->get('ReserveChoiceBadge')}{else}{$translate->get('ReserveWaitingBadge')}{/if}</span>
	</div>

	<div class="sub-reserve-body">
		<div class="sub-reserve-plan">{$reserveRow.name}</div>
		<div class="sub-reserve-chips">
			<span class="sub-reserve-chip">⏱ <b>
				{if $reserveRow.cycle == 'month'}{$translate->get('Monthly')}
				{elseif $reserveRow.cycle == 'quater'}{$translate->get('Quaterly')}
				{elseif $reserveRow.cycle == 'semiannual'}{$translate->get('SemiAnnually')}
				{elseif $reserveRow.cycle == 'annual'}{$translate->get('Annually')}
				{else}{$translate->get('Custom')}{/if}
			</b></span>
			<span class="sub-reserve-chip">📅 <b>{$reserveRow.days}</b> {$translate->get('Days')}</span>
			<span class="sub-reserve-chip">📶 <b>{if $reserveRow.bandwidth >= 10000}{$translate->get('Unlimited')}{else}{$reserveRow.bandwidth} GB{/if}</b></span>
			<span class="sub-reserve-chip">💳 <b>{$currency->symbol_left} {number_format((float)$reserveRow.amount,(int){$currency->decimals})} {$currency->symbol_right}</b></span>
		</div>

		{if $reserveChoice}
		<div class="sub-reserve-choice">⚠️ {$translate->get('ReserveChoiceNote')}</div>
		{else}
		<div class="sub-reserve-note">
			{if $reserveRow.mode == 'date'}
				🚀 {$translate->get('ReserveStartsOnDate')} <b>{$reserveRow.activate_at|tehran:'date'}</b>
			{else}
				🚀 {$translate->get('ReserveStartsAfter')}{if $user->planIsActive() && !$user->planNeverExpires()} ({$translate->get('Until')} {$user->expire_in|tehran:'date'}){/if}
			{/if}
			<br>{$translate->get('ReserveNotifyHint')}
		</div>
		{/if}
	</div>

	<div class="sub-reserve-foot">
		<div class="sub-reserve-choices">
			{if $reserveChoice}
			{if $timeplan->topupCount() > 0 && $Order->getSubsciption($user->id)}
			<button type="button" class="sub-reserve-buy" onClick="TopupOptions()">📶 {$translate->get('ReserveBuyTraffic')}</button>
			{else}
			<a class="sub-reserve-buy" href="/portal/plans">🛒 {$translate->get('OrderApaln')}</a>
			{/if}
			{/if}
			<button type="button" class="sub-reserve-activate"
				data-reserve-activate
				data-title="{$translate->get('ReserveActivateNow')|escape:'html'}"
				data-confirm="{$translate->get('ReserveActivateConfirm')|escape:'html'}"
				data-no="{$translate->get('Close')|escape:'html'}"
				data-yes="{$translate->get('ReserveActivateYes')|escape:'html'}"
				data-done="{$translate->get('ReserveActivateDone')|escape:'html'}"
				data-error="{$translate->get('ReserveActivateError')|escape:'html'}">⚡ {$translate->get('ReserveActivateNow')}</button>
		</div>
		<button type="button" class="sub-reserve-cancel"
			data-reserve-cancel
			data-title="{$translate->get('ReserveCancel')|escape:'html'}"
			data-confirm="{$translate->get('ReserveCancelConfirm')|escape:'html'}"
			data-no="{$translate->get('Close')|escape:'html'}"
			data-yes="{$translate->get('ReserveCancelYes')|escape:'html'}"
			data-done="{$translate->get('ReserveCancelDone')|escape:'html'}"
			data-error="{$translate->get('ReserveCancelError')|escape:'html'}">{$translate->get('ReserveCancel')}</button>
	</div>
</div>

{literal}
<script>
(function () {
	function bind(selector, action, confirmClass) {
		var button = document.querySelector(selector);
		if (!button) { return; }

		button.addEventListener('click', function () {
			Swal.fire({
				title: button.getAttribute('data-title'),
				html: button.getAttribute('data-confirm'),
				icon: 'warning',
				showCancelButton: true,
				showConfirmButton: true,
				confirmButtonText: button.getAttribute('data-yes'),
				cancelButtonText: button.getAttribute('data-no'),
				allowOutsideClick: false,
				customClass: {
					confirmButton: confirmClass,
					cancelButton: 'btn btn-secondary ms-1'
				},
				buttonsStyling: false
			}).then(function (result) {
				if (!result.isConfirmed) { return; }

				$.ajax({
					type: 'GET',
					url: '/xmplus-patch.php?do=reserve.mine',
					dataType: 'json',
					success: function (mine) {
						if (!mine.ok || !mine.token) {
							layer.msg(button.getAttribute('data-error'));
							return;
						}

						$.ajax({
							type: 'POST',
							url: '/xmplus-patch.php?do=' + action,
							dataType: 'json',
							data: { token: mine.token },
							success: function (data) {
								if (data.ok) {
									layer.msg(button.getAttribute('data-done'));
									window.setTimeout(function () { location.reload(); }, 900);
								} else {
									layer.msg(data.error || button.getAttribute('data-error'));
								}
							},
							error: function () { layer.msg(button.getAttribute('data-error')); }
						});
					},
					error: function () { layer.msg(button.getAttribute('data-error')); }
				});
			});
		});
	}

	bind('[data-reserve-cancel]', 'reserve.cancel', 'btn btn-danger ms-1');
	bind('[data-reserve-activate]', 'reserve.activate', 'btn btn-dark ms-1');
})();
</script>
{/literal}
{/if}
