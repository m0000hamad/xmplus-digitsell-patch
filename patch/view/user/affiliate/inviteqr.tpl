{*
 * Invite link as a QR code: a friend sitting next to you scans it with the phone
 * camera and lands on the sign-up page with your code already attached.
 * Opened from the "QR code" button on the affiliate page's link card. The code is
 * drawn in the browser - no library, no CDN (the site sits behind an Iranian CDN
 * and public/assets is outside the updater's paths) - from the link in
 * #invitelink, so a reset link is what gets drawn.
 *}
{literal}
<style>
.aq-modal .modal-content { border: 0; border-radius: 20px; overflow: hidden; }
.aq-modal .modal-dialog { max-width: 380px; }
.aq-head {
	position: relative;
	padding: 18px 22px;
	background: linear-gradient(135deg, #4f46e5, #7c3aed);
	color: #fff;
	overflow: hidden;
}
.aq-head::after {
	content: "";
	position: absolute;
	inset-block-start: -50px;
	inset-inline-end: -40px;
	width: 150px;
	height: 150px;
	border-radius: 50%;
	background: rgba(255, 255, 255, .12);
}
.aq-title { position: relative; font-size: 14.5px; font-weight: 800; margin-bottom: 4px; }
.aq-note { position: relative; font-size: 11.5px; font-weight: 600; opacity: .9; line-height: 1.9; }
.aq-close {
	position: absolute;
	top: 14px;
	inset-inline-start: 16px;
	z-index: 3;
	border: 0;
	background: rgba(255, 255, 255, .2);
	color: #fff;
	width: 28px;
	height: 28px;
	border-radius: 50%;
	font-size: 15px;
	line-height: 1;
	cursor: pointer;
}
.aq-head .aq-title, .aq-head .aq-note { padding-inline-start: 36px; }
.aq-body { padding: 18px 20px 20px; }
/* a QR needs a light ground to stay scannable, dark mode included */
.aq-code {
	background: #fff;
	border-radius: 18px;
	padding: 10px;
	margin: 0 auto;
	width: 100%;
	max-width: 280px;
	box-shadow: inset 0 0 0 1.5px rgba(23, 32, 61, .1), 0 10px 26px -14px rgba(79, 70, 229, .45);
}
.aq-code canvas { display: block; width: 100%; height: auto; image-rendering: pixelated; }
.aq-link {
	margin: 12px 0 14px;
	text-align: center;
	direction: ltr;
	unicode-bidi: isolate;
	font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
	font-size: 11.5px;
	color: #4f46e5;
	word-break: break-all;
}
.aq-row { display: flex; gap: 8px; flex-wrap: wrap; }
.aq-btn {
	flex: 1 1 0;
	min-width: 0;
	display: inline-flex;
	align-items: center;
	justify-content: center;
	gap: 6px;
	border: 0;
	border-radius: 12px;
	padding: 11px 10px;
	font-family: inherit;
	font-size: 12.5px;
	font-weight: 700;
	line-height: 1.2;
	white-space: nowrap;
	cursor: pointer;
	color: #fff !important;
	text-decoration: none !important;
	transition: transform .14s ease, filter .14s ease;
}
.aq-btn:hover { transform: translateY(-1px); filter: brightness(1.05); }
.aq-btn[hidden] { display: none; }
.aq-save { background: linear-gradient(135deg, #4f46e5, #7c3aed); box-shadow: 0 7px 18px rgba(99, 102, 241, .3); }
.aq-share { background: linear-gradient(135deg, #2aabee, #229ed9); }
.aq-copy { background: rgba(23, 32, 61, .07); color: #16203d !important; }
.aq-copy.aq-done { background: #10b981; color: #fff !important; }

/* the button on the link card */
.af-btn-qr { background: rgba(255, 255, 255, .22); color: #fff !important; }

html[data-hs-theme="dark"] .aq-modal .modal-content { background: #18213a; }
html[data-hs-theme="dark"] .aq-link { color: #a5b4fc; }
html[data-hs-theme="dark"] .aq-copy { background: rgba(255, 255, 255, .09); color: #e7eaf3 !important; }
</style>
{/literal}

<div class="modal fade aq-modal" id="afQrModal" tabindex="-1" role="dialog" aria-labelledby="afQrTitle" aria-hidden="true">
	<div class="modal-dialog modal-dialog-centered" role="document">
		<div class="modal-content">
			<div class="aq-head">
				<button type="button" class="aq-close" data-bs-dismiss="modal" aria-label="Close">&times;</button>
				<div class="aq-title" id="afQrTitle">📱 {$translate->get('InviteQrTitle')}</div>
				<div class="aq-note">{$translate->get('InviteQrNote')}</div>
			</div>
			<div class="aq-body">
				<div class="aq-code"><canvas id="afQrCanvas" width="1" height="1" role="img" aria-label="{$translate->get('InviteQrTitle')|escape:'html'}"></canvas></div>
				<div class="aq-link" id="afQrLink"></div>
				<div class="aq-row">
					<button type="button" class="aq-btn aq-save" id="afQrSave">⬇️ {$translate->get('InviteQrSave')}</button>
					<button type="button" class="aq-btn aq-share" id="afQrShare" hidden>📤 {$translate->get('InviteQrShare')}</button>
					<button type="button" class="aq-btn aq-copy" id="afQrCopy" data-done="✅ {$translate->get('InviteShareCopied')|escape:'html'}">📋 {$translate->get('InviteShareCopy')}</button>
				</div>
			</div>
		</div>
	</div>
</div>

{literal}
<script>
(function () {
{/literal}{include file='common/configqr.tpl'}{literal}
	var modal = document.getElementById('afQrModal');
	if (!modal) { return; }

	var canvas = document.getElementById('afQrCanvas');
	var linkBox = document.getElementById('afQrLink');
	var saveBtn = document.getElementById('afQrSave');
	var shareBtn = document.getElementById('afQrShare');
	var copyBtn = document.getElementById('afQrCopy');
	var FILE = 'digitsell-invite.png';
	var drawn = '';

	function currentLink() {
		var field = document.getElementById('invitelink');
		return field ? field.value.trim() : '';
	}

	// 4 modules of white margin all round - scanners need it to find the code
	function draw(link) {
		if (link === drawn) { return; }
		if (!drawLocalQr(canvas, link)) return;
		linkBox.textContent = link;
		drawn = link;
	}

	function withBlob(done) {
		if (canvas.toBlob) {
			canvas.toBlob(function (blob) { done(blob); }, 'image/png');
		} else {
			done(null);
		}
	}

	modal.addEventListener('show.bs.modal', function () { draw(currentLink()); });
	// the same, for a panel build whose modal does not raise Bootstrap events
	document.addEventListener('click', function (event) {
		if (event.target.closest('[data-bs-target="#afQrModal"]')) { draw(currentLink()); }
	});

	saveBtn.addEventListener('click', function () {
		withBlob(function (blob) {
			var a = document.createElement('a');
			a.download = FILE;
			a.href = blob ? URL.createObjectURL(blob) : canvas.toDataURL('image/png');
			document.body.appendChild(a);
			a.click();
			document.body.removeChild(a);
			if (blob) { window.setTimeout(function () { URL.revokeObjectURL(a.href); }, 4000); }
		});
	});

	// phones: hand the picture itself to Telegram, WhatsApp, Instagram...
	var canShareFiles = false;
	try {
		canShareFiles = !!(navigator.share && navigator.canShare && window.File &&
			navigator.canShare({ files: [new File([''], FILE, { type: 'image/png' })] }));
	} catch (e) {}
	if (canShareFiles) {
		shareBtn.hidden = false;
		shareBtn.addEventListener('click', function () {
			withBlob(function (blob) {
				if (!blob) { return; }
				navigator.share({
					files: [new File([blob], FILE, { type: 'image/png' })],
					text: drawn
				}).catch(function () {});
			});
		});
	}

	copyBtn.addEventListener('click', function () {
		var link = drawn || currentLink();
		function done() {
			var label = copyBtn.innerHTML;
			copyBtn.classList.add('aq-done');
			copyBtn.innerHTML = copyBtn.getAttribute('data-done');
			window.setTimeout(function () { copyBtn.classList.remove('aq-done'); copyBtn.innerHTML = label; }, 1800);
		}
		if (navigator.clipboard && window.isSecureContext) {
			navigator.clipboard.writeText(link).then(done, function () {});
			return;
		}
		var area = document.createElement('textarea');
		area.value = link;
		area.setAttribute('readonly', '');
		area.style.position = 'fixed';
		area.style.opacity = '0';
		document.body.appendChild(area);
		area.select();
		try { document.execCommand('copy'); } catch (e) {}
		document.body.removeChild(area);
		done();
	});
})();
</script>
{/literal}
