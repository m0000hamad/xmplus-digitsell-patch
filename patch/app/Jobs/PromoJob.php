<?php
namespace App\Jobs;

use App\Http\Models\Package;
use App\Http\Models\Queue;
use App\Patch\CouponCampaigns;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * Runs promotions on subscription plans (see Package::PROMO_SETTING).
 *
 * Every minute, from bin/promos.php:
 *
 *  1. Paid orders on a promoted plan are logged once each in `promo_log`
 *     (UNIQUE orderid, claimed before anything else happens). A prize plan
 *     draws its prize at that point and applies it. Orders are only picked up
 *     PRIZE_DELAY seconds after payment: the encoded pipeline that runs on
 *     payment sets the plan's traffic and expiry, and a prize added before it
 *     finished would be overwritten.
 *  2. A promotion whose end date passed or whose sales limit was reached is
 *     closed and, for a discount, the list prices are written back into
 *     price_option.
 *  3. The customer (Telegram and e-mail) and the admin chats hear about each
 *     promoted purchase and prize; the admin chats also hear about a
 *     promotion starting and ending.
 *  5. A promotion saved with "channel" is posted in the Telegram channel set
 *     in `promo_channel_id`, like the plan card: tags, list and promo price
 *     per cycle, prize, occasion, deadline, stock, and a buy button. The post
 *     is edited when the promotion changes (or its stock drops) and marked as
 *     ended when it closes.
 *  4. A promotion saved with "announce" is sent to every customer, BROADCAST
 *     per run, each one claimed in `promo_broadcast` first so nobody gets it
 *     twice. Telegram and e-mail are separate switches ("announce_telegram",
 *     "announce_email"), so either can be sent on its own; "announce" is the
 *     master flag that opens the broadcast. Customers who switched notices off
 *     in their settings are skipped.
 *
 * Times are compared in PHP: MySQL's NOW() runs on UTC on this server while
 * expire_in is stored in local time (+03:30), and pay_date is an epoch.
 */
class PromoJob
{
	/** seconds to wait after payment before a prize is applied */
	const PRIZE_DELAY = 60;

	/** orders handled per run */
	const BATCH = 100;

	/** customers told about a new promotion per run - Telegram allows ~30/s */
	const BROADCAST = 150;

	private $token = '';

	public function dispatch()
	{
		$this->ensureTables();
		$this->disableExpiredCoupons();

		$this->token = $this->setting('telegram') == 1 ? trim((string) $this->setting('telegramtoken')) : '';

		$logged = 0;

		foreach ($this->map() as $key => $entry) {
			if (!is_array($entry) || empty($entry['started_at'])) {
				continue;
			}

			$logged += $this->logOrders((int) $key, $entry);
		}

		foreach ($this->map() as $key => $entry) {
			if (!is_array($entry)) {
				continue;
			}

			$this->closeIfDone((int) $key, $entry);
		}

		foreach ($this->map() as $key => $entry) {
			if (!is_array($entry)) {
				continue;
			}

			$this->announce((int) $key, $entry);
		}

		foreach ($this->map() as $key => $entry) {
			if (is_array($entry) && !empty($entry['announce']) && empty($entry['broadcast_done'])) {
				$this->broadcast((int) $key, $entry);
			}
		}

		foreach ($this->map() as $key => $entry) {
			if (is_array($entry) && (!empty($entry['channel']) || !empty($entry['channel_msg']))) {
				$this->channel((int) $key, $entry);
			}
		}

		try {
			$this->announceCouponCampaigns();
		} catch (\Throwable $error) {
			error_log('Coupon campaign announcements: ' . $error->getMessage());
		}
		return $logged;
	}

	private function announceCouponCampaigns(): void
	{
		$chat = trim((string) $this->setting('promo_channel_id'));
		if ($chat === '' || $this->token === '' || (string) $this->setting('allow_coupon_use') !== '1') {
			return;
		}
		require_once dirname(__DIR__) . '/Patch/CouponCampaigns.php';
		$entries = CouponCampaigns::read($this->setting(CouponCampaigns::SETTING));
		$site = $this->siteUrl();
		foreach ($entries as $id => $entry) {
			if (empty($entry['notify']) || empty($entry['enabled'])) {
				continue;
			}
			$coupon = CouponCampaigns::schedule($entry);
			$now = time();
			$event = CouponCampaigns::announcement($entry, $coupon, $now);
			if (!$event && $coupon && CouponCampaigns::isActive($entry, $coupon, $now) && !empty($entry['message_id'])) {
				$post = $this->couponCampaignData((string) $id, $site, $entry, $coupon);
				if ((string) ($entry['announced_hash'] ?? '') !== $post['hash']) {
					$event = 'edit';
				}
			}
			if (!$event) {
				continue;
			}
			CouponCampaigns::change(DB::connection()->getPdo(), function (array $current) use ($id, $chat, $site) {
				$entry = $current[$id] ?? null;
				if (empty($entry['notify']) || empty($entry['enabled'])) {
					return $current;
				}
				$coupon = CouponCampaigns::schedule($entry);
				$now = time();
				$event = CouponCampaigns::announcement($entry, $coupon, $now);
				$data = null;
				if (!$event && $coupon && CouponCampaigns::isActive($entry, $coupon, $now) && !empty($entry['message_id'])) {
					$data = $this->couponCampaignData((string) $id, $site, $entry, $coupon);
					if ((string) ($entry['announced_hash'] ?? '') !== $data['hash']) {
						$event = 'edit';
					}
				}
				if (!$event) {
					return $current;
				}
				if ($event === 'end') {
					$messageId = (int) ($entry['message_id'] ?? 0);
					$text = self::couponCampaignEnd((string) $entry['title'], (string) ($entry['code'] ?? ''));
					$reply = $this->api('sendMessage', [
						'chat_id' => $chat,
						'parse_mode' => 'HTML',
						'text' => $text,
					]);
					if (!empty($reply['ok']) && !empty($reply['result']['message_id'])) {
						$current[$id]['ended'] = $entry['sent'];
						$current[$id]['message_id'] = (int) $reply['result']['message_id'];
						$current[$id]['announced_hash'] = hash('sha256', $text . "\n" . json_encode(['inline_keyboard' => []], JSON_UNESCAPED_UNICODE));
						if ($messageId > 0 && $messageId !== (int) $reply['result']['message_id']) {
							$deleted = $this->api('deleteMessage', ['chat_id' => $chat, 'message_id' => $messageId]);
							if (empty($deleted['ok'])) {
								$this->editCampaignMessage($chat, $messageId, '⛔ این طرح به پایان رسید.', null);
							}
						}
						return $current;
					}
					if ($messageId > 0 && $this->editCampaignMessage($chat, $messageId, $text, null)) {
						$current[$id]['ended'] = $entry['sent'];
					}
					return $current;
				}
				$rate = (float) ($entry['referral'] ?? 0);
				$data = $data ?: $this->couponCampaignData((string) $id, $site, $entry, $coupon);
				$post = $data['post'];
				$keyboard = json_encode(['inline_keyboard' => $post['keyboard']], JSON_UNESCAPED_UNICODE);
				$messageId = (int) ($entry['message_id'] ?? 0);
				$edited = $messageId > 0
					? $this->editCampaignMessage($chat, $messageId, $post['text'], $keyboard)
					: false;
				if ($edited) {
					$current[$id]['sent'] = $coupon['start'];
					$current[$id]['announced_rate'] = $rate;
					$current[$id]['announced_end'] = $coupon['end'];
					$current[$id]['announced_hash'] = $data['hash'];
					$current[$id]['ended'] = null;
					return $current;
				}
				$reply = $this->api('sendMessage', [
					'chat_id' => $chat,
					'text' => $post['text'],
					'parse_mode' => 'HTML',
					'reply_markup' => $keyboard,
				]);
				if (!empty($reply['ok']) && !empty($reply['result']['message_id'])) {
					$current[$id]['message_id'] = (int) $reply['result']['message_id'];
					$current[$id]['sent'] = $coupon['start'];
					$current[$id]['announced_rate'] = $rate;
					$current[$id]['announced_end'] = $coupon['end'];
					$current[$id]['announced_hash'] = $data['hash'];
					$current[$id]['ended'] = null;
				} else {
					error_log('Coupon campaign channel announcement was not confirmed: ' . $id);
				}
				return $current;
			});
		}
	}

	private function couponCampaignData(string $id, string $site, array $entry, array $coupon): array
	{
		$fresh = (bool) DB::table('patch_coupon_rules')->where('coupon_id', $coupon['id'])->value('fresh');
		$newuser = (bool) DB::table('coupon')->where('id', $coupon['id'])->value('newuser');
		$post = self::couponCampaignPost($id, $site, $entry, $coupon, $fresh, $newuser, $this->currencyUnit());
		$hash = hash('sha256', $post['text'] . "\n" . json_encode($post['keyboard'], JSON_UNESCAPED_UNICODE));
		return ['post' => $post, 'hash' => $hash];
	}

	private function editCampaignMessage(string $chat, int $messageId, string $text, ?string $keyboard): bool
	{
		$params = [
			'chat_id' => $chat,
			'message_id' => $messageId,
			'parse_mode' => 'HTML',
			'text' => $text,
		];
		if ($keyboard !== null) {
			$params['reply_markup'] = $keyboard;
		} else {
			$params['reply_markup'] = json_encode(['inline_keyboard' => []], JSON_UNESCAPED_UNICODE);
		}
		$reply = $this->api('editMessageText', $params);
		return !empty($reply['ok']);
	}

	/** Channel post for a running coupon campaign; also used by tools/coupon-announcement-test.php. */
	public static function couponCampaignPost(string $campaignId, string $site, array $entry, array $coupon, bool $fresh, bool $newuser, string $unit = ''): array
	{
		$e = static function ($text): string {
			return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		};
		$n = static function ($value): string {
			$text = number_format((float) $value, 2, '.', '٬');
			if (strpos($text, '.') !== false) {
				$text = rtrim(rtrim($text, '0'), '.');
			}
			return \App\Patch\Tehran::digits($text);
		};

		$credit = $coupon['credit'] ?? null;
		$hasCredit = is_numeric($credit) && (float) $credit > 0;
		$percent = $hasCredit && !empty($coupon['percentage']);
		if ($percent) {
			$headline = '🔥 <b>' . $n($credit) . '٪ تخفیف ویژه</b>';
		} elseif ($hasCredit && trim($unit) !== '') {
			$headline = '🔥 <b>' . $n($credit) . ' ' . $e(trim($unit)) . ' تخفیف ویژه</b>';
		} else {
			$headline = '🔥 <b>تخفیف ویژه</b>';
		}

		$lines = ['🎉 <b>' . $e($entry['title'] ?? '') . '</b>', '━━━━━━━━━━━━━━━━━', '', $headline];
		$audience = in_array($entry['audience'] ?? 'all', ['new', 'old'], true) ? $entry['audience'] : 'all';
		if ($audience === 'old') {
			$lines[] = '🎯 ویژه‌ی مشتریان قدیمی (دارای خرید قبلی)';
		} elseif ($fresh && $newuser) {
			$lines[] = '🎯 ویژه‌ی کاربران جدید — فقط روی اولین خرید اشتراک';
		} elseif ($newuser) {
			$lines[] = '🎯 فقط روی اولین خرید اشتراک';
		} elseif ($fresh) {
			$lines[] = '🎯 ویژه‌ی کاربران تازه‌ثبت‌نام';
		} elseif ($audience === 'new') {
			$lines[] = '🎯 ویژه‌ی کاربران جدید (بدون خرید قبلی)';
		} else {
			$lines[] = '🎯 قابل استفاده برای همه کاربران';
		}
		$lines[] = '';
		$lines[] = '🎟 کد تخفیف: <code>' . $e($coupon['code'] ?? '') . '</code>';
		$lines[] = '⏳ مهلت استفاده: تا ' . \App\Patch\Tehran::display($coupon['end'] ?? 0) . ' به وقت تهران';

		$site = rtrim($site, '/');
		$keyboard = [[[
			'text' => $percent ? '🛒 خرید با ' . $n($credit) . '٪ تخفیف' : '🛒 خرید با تخفیف',
			'url' => $site . '/portal/plans?offer=' . rawurlencode($campaignId),
		]]];
		$rate = (float) ($entry['referral'] ?? 0);
		if ($rate > 0) {
			if ($percent) {
				$discount = 'تخفیف <b>' . $n($credit) . '٪</b>';
			} elseif ($hasCredit && trim($unit) !== '') {
				$discount = 'تخفیف <b>' . $n($credit) . ' ' . $e(trim($unit)) . '</b>';
			} else {
				$discount = 'تخفیف <b>ویژه</b>';
			}
			$lines[] = '';
			$lines[] = '━━━━━━━━━━━━━━━━━';
			$lines[] = '👥 <b>دعوت دوستان</b>';
			$lines[] = '';
			$lines[] = 'در مدت این طرح، دوستان شما می‌توانند از ' . $discount . ' استفاده کنند و با دعوت آن‌ها <b>' . $n($rate) . '٪</b> از مبلغ خریدشان (بدون کارمزد درگاه) به حساب پورسانت شما اضافه می‌شود.';
			$lines[] = '';
			$lines[] = '⚠️ این نرخ جایگزین پورسانت عادی همین خرید است و فقط تا پایان طرح معتبر است.';
			$keyboard[] = [[
				'text' => '👥 ' . $n($rate) . '٪ پاداش دعوت',
				'url' => $site . '/portal/affiliate#invite',
			]];
		}

		return ['text' => implode("\n", $lines), 'keyboard' => $keyboard];
	}

	/** Channel post once the campaign window and its coupon code have ended. */
	public static function couponCampaignEnd(string $title, string $code = ''): string
	{
		$e = static function ($text): string {
			return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		};
		$lines = [
			'🏁 <b>' . $e($title) . '</b>',
			'━━━━━━━━━━━━━━━━━',
		];
		$lines[] = trim($code) !== ''
			? '⏰ مهلت کد تخفیف <code>' . $e($code) . '</code> و پورسانت ویژه‌ی این طرح به پایان رسید.'
			: '⏰ مهلت تخفیف و پورسانت ویژه‌ی این طرح به پایان رسید.';
		$lines[] = '💳 از این پس پورسانت خریدهای جدید طبق روال عادی محاسبه می‌شود.';
		return implode("\n", $lines);
	}

	private function disableExpiredCoupons(): void
	{
		$now = (new \DateTimeImmutable('now', new \DateTimeZone(\App\Patch\Tehran::ZONE)))->format('Y-m-d H:i:s');
		DB::update(
			"UPDATE coupon SET status=0 WHERE status=1 AND expire_date IS NOT NULL
			 AND expire_date>'1970-01-01 00:00:00' AND expire_date<=?",
			[$now]
		);
	}

	private function setting($name)
	{
		return DB::table('settings')->where('name', $name)->value('value');
	}

	/**
	 * Reads the panel URL from General Settings (appName), falling back to baseUrl,
	 * telegram_url, or other configured hosts.
	 */
	private function siteUrl()
	{
		// 1. Explicit override if set in database
		$site = trim((string) $this->setting('promo_site_url'));
		if (!empty($site)) {
			return rtrim($site, '/');
		}

		// 2. Read appName from General Settings (تنظیمات عمومی -> نام سایت)
		$appName = trim((string) $this->setting('appName'));
		if (!empty($appName)) {
			if (preg_match('~^https?://~i', $appName)) {
				return rtrim($appName, '/');
			}
			if (strpos($appName, '.') !== false && !preg_match('/\s/', $appName)) {
				return 'https://' . rtrim($appName, '/');
			}
		}

		// 3. Fallback: baseUrl from settings
		$baseUrl = trim((string) $this->setting('baseUrl'));
		if (!empty($baseUrl)) {
			if (preg_match('~^https?://~i', $baseUrl)) {
				return rtrim($baseUrl, '/');
			}
			if (strpos($baseUrl, '.') !== false && !preg_match('/\s/', $baseUrl)) {
				return 'https://' . rtrim($baseUrl, '/');
			}
		}

		// 4. Fallback: telegram_url from settings
		$tgUrl = trim((string) $this->setting('telegram_url'));
		if (!empty($tgUrl) && preg_match('~^https?://~i', $tgUrl)) {
			return rtrim($tgUrl, '/');
		}

		// 5. Fallback: SubUrl from config or HTTP host
		if (!empty($_ENV['SubUrl']) && preg_match('~^https?://~i', $_ENV['SubUrl'])) {
			return rtrim($_ENV['SubUrl'], '/');
		}
		if (!empty($_SERVER['HTTP_HOST'])) {
			$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
			return $scheme . '://' . $_SERVER['HTTP_HOST'];
		}

		return 'https://p.digitsell-shop.ir';
	}

	/* read fresh every time: the admin may save the plan form while this runs */
	private function map()
	{
		$decoded = json_decode((string) $this->setting(Package::PROMO_SETTING), true);

		return is_array($decoded) ? $decoded : [];
	}

	/* changes a few fields of one entry, re-reading the row so an admin save is not lost */
	private function patchEntry($packageId, array $fields)
	{
		$map = $this->map();
		$key = (string) $packageId;

		if (!isset($map[$key]) || !is_array($map[$key])) {
			return;
		}

		$map[$key] = array_merge($map[$key], $fields);

		DB::table('settings')->where('name', Package::PROMO_SETTING)
			->update(['value' => json_encode($map, JSON_UNESCAPED_UNICODE)]);
	}

	private function ensureTables()
	{
		DB::statement(
			'CREATE TABLE IF NOT EXISTS promo_log (
				id BIGINT(20) NOT NULL AUTO_INCREMENT,
				orderid BIGINT(20) NOT NULL,
				userid INT(11) NOT NULL,
				packageid BIGINT(20) NOT NULL,
				kind VARCHAR(16) NOT NULL DEFAULT \'\',
				percent INT(11) NOT NULL DEFAULT 0,
				prize_kind VARCHAR(8) NULL,
				prize_amount INT(11) NOT NULL DEFAULT 0,
				applied TINYINT(1) NOT NULL DEFAULT 0,
				expire_before DATETIME NULL,
				expire_after DATETIME NULL,
				created_at BIGINT(20) NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY orderid (orderid),
				KEY userid (userid),
				KEY packageid (packageid)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

		// the dashboard's prize popup (User::newGifts); rows from before it existed
		// count as seen, so nobody gets a popup for an old prize
		if (count(DB::select("SHOW COLUMNS FROM promo_log LIKE 'seen'")) === 0) {
			DB::statement('ALTER TABLE promo_log ADD COLUMN seen TINYINT(1) NOT NULL DEFAULT 1');
		}

		DB::statement(
			'CREATE TABLE IF NOT EXISTS promo_broadcast (
				id BIGINT(20) NOT NULL AUTO_INCREMENT,
				promo VARCHAR(32) NOT NULL,
				userid INT(11) NOT NULL,
				sent_at BIGINT(20) NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY promo_user (promo, userid)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
	}

	// ------------------------------------------------------------ purchases

	private function logOrders($packageId, array $entry)
	{
		$until = !empty($entry['closed_at']) ? (int) $entry['closed_at'] : 0;

		// a closed promotion stops accepting orders at its close; one closed long
		// ago has nothing left to pick up
		if ($until > 0 && $until < time() - 7 * 86400) {
			return 0;
		}

		$query = DB::table('orders')
			->leftJoin('promo_log', 'promo_log.orderid', '=', 'orders.id')
			->where('orders.packageid', $packageId)
			->where('orders.status', 1)
			->whereNotNull('orders.pay_date')
			->where('orders.pay_date', '>=', (int) $entry['started_at'])
			->where('orders.pay_date', '<=', time() - self::PRIZE_DELAY)
			->whereNull('promo_log.id');

		if ($until > 0) {
			$query->where('orders.pay_date', '<=', $until);
		}

		$orders = $query
			->select('orders.id', 'orders.userid', 'orders.packageid', 'orders.pay_date', 'orders.total_amount')
			->orderBy('orders.id', 'asc')
			->limit(self::BATCH)
			->get();

		$logged = 0;

		foreach ($orders as $order) {
			if ($this->logOrder($order, $entry)) {
				$logged++;
			}
		}

		return $logged;
	}

	private function logOrder($order, array $entry)
	{
		$user = DB::table('user')->where('id', $order->userid)->first();

		if (!$user) {
			return false;
		}

		$prize = !empty($entry['prize']['on']) ? $this->draw($entry['prize']) : null;

		// claim first: a duplicate key means another run already has this order
		try {
			DB::table('promo_log')->insert([
				'orderid'       => $order->id,
				'userid'        => $order->userid,
				'packageid'     => $order->packageid,
				'kind'          => (string) ($entry['kind'] ?? 'none'),
				'percent'       => (int) ($entry['percent'] ?? 0),
				'prize_kind'    => $prize ? $prize['kind'] : null,
				'prize_amount'  => $prize ? $prize['amount'] : 0,
				'applied'       => 0,
				'expire_before' => $user->expire_in,
				'expire_after'  => null,
				'created_at'    => time(),
				// a drawn prize waits for its popup on the dashboard
				'seen'          => $prize ? 0 : 1,
			]);
		} catch (\Throwable $error) {
			return false;
		}

		if ($prize) {
			$this->applyPrize($user, $prize);
		}

		$after = DB::table('user')->where('id', $user->id)->value('expire_in');

		DB::table('promo_log')->where('orderid', $order->id)->update([
			'applied'      => $prize ? 1 : 0,
			'expire_after' => $after,
		]);

		echo date('Y-m-d H:i:s') . sprintf(' order %d: user %d, package %d, %s%s',
			$order->id, $order->userid, $order->packageid, $entry['kind'] ?? 'none',
			$prize ? " + prize {$prize['amount']} {$prize['kind']}" : '') . PHP_EOL;

		$this->tellCustomer($user, $order, $entry, $prize);
		$this->tellAdmins($this->adminPurchase($user, $order, $entry, $prize));

		return true;
	}

	/* a whole number in the admin's range; "either" tosses a coin first */
	private function draw(array $prize)
	{
		$mode = $prize['mode'] ?? 'either';

		if ($mode === 'either') {
			$mode = random_int(0, 1) === 0 ? 'gb' : 'days';
		}

		if ($mode === 'gb') {
			$min = max(1, (int) ($prize['gb_min'] ?? 1));
			$max = max($min, (int) ($prize['gb_max'] ?? $min));

			return ['kind' => 'gb', 'amount' => random_int($min, $max)];
		}

		$min = max(1, (int) ($prize['days_min'] ?? 1));
		$max = max($min, (int) ($prize['days_max'] ?? $min));

		return ['kind' => 'days', 'amount' => random_int($min, $max)];
	}

	private function applyPrize($user, array $prize)
	{
		if ($prize['kind'] === 'gb') {
			DB::update('UPDATE user SET transfer_enable = transfer_enable + ? WHERE id = ?',
				[(int) $prize['amount'] * 1073741824, $user->id]);
			return;
		}

		// from the later of the plan's end and now, worked out in PHP (see above)
		$current = DB::table('user')->where('id', $user->id)->value('expire_in');
		$base = max((int) strtotime((string) $current), time());

		DB::table('user')->where('id', $user->id)->update([
			'expire_in' => date('Y-m-d H:i:s', $base + (int) $prize['amount'] * 86400),
		]);
	}

	// ------------------------------------------------------------ open / close

	private function sold($packageId, array $entry)
	{
		$query = DB::table('orders')
			->where('packageid', $packageId)
			->where('status', 1)
			->where('pay_date', '>=', (int) ($entry['started_at'] ?? 0));

		if (!empty($entry['closed_at'])) {
			$query->where('pay_date', '<=', (int) $entry['closed_at']);
		}

		return $query->count();
	}

	private function closeIfDone($packageId, array $entry)
	{
		if (!empty($entry['closed_at'])) {
			return;
		}

		$reason = '';
		$max = (int) ($entry['max_sales'] ?? 0);

		if (!empty($entry['ends_at']) && (int) $entry['ends_at'] <= time()) {
			$reason = 'time';
		} elseif ($max > 0 && $this->sold($packageId, $entry) >= $max) {
			$reason = 'sold_out';
		}

		$package = DB::table('package')->where('id', $packageId)->first(['id', 'type']);

		if (!$package) {
			$reason = 'deleted';
		}

		if ($reason === '') {
			return;
		}

		// the admin may have saved a new promotion on this plan since it was read
		$fresh = $this->map()[(string) $packageId] ?? null;
		if (!is_array($fresh) || !empty($fresh['closed_at'])
			|| (int) ($fresh['updated_at'] ?? 0) !== (int) ($entry['updated_at'] ?? 0)) {
			return;
		}

		if ($package && ($entry['kind'] ?? '') === 'discount' && isset($entry['original']) && is_array($entry['original'])) {
			DB::table('package')->where('id', $packageId)
				->update(['price_option' => json_encode($entry['original'])]);
		}

		$this->patchEntry($packageId, [
			'closed_at'     => time(),
			'closed_reason' => $reason,
			'end_told'      => 0,
		]);

		echo date('Y-m-d H:i:s') . " promotion on package {$packageId} closed ({$reason})" . PHP_EOL;
	}

	/* start and end notes for the admin chats, each sent once */
	private function announce($packageId, array $entry)
	{
		$name = (string) DB::table('package')->where('id', $packageId)->value('name');
		$name = $name !== '' ? $name : "#{$packageId}";

		if (empty($entry['closed_at']) && empty($entry['start_told']) && !empty($entry['started_at'])) {
			$this->patchEntry($packageId, ['start_told' => 1]);
			$this->tellAdmins("🚀 شروع پروموشن\n📦 {$name}\n" . $this->describe($entry));
			return;
		}

		if (!empty($entry['closed_at']) && empty($entry['end_told'])) {
			$this->patchEntry($packageId, ['end_told' => 1]);

			$reasons = [
				'time'     => 'مهلت تمام شد',
				'sold_out' => 'ظرفیت فروش تکمیل شد',
				'admin'    => 'ادمین آن را بست',
				'deleted'  => 'پکیج حذف شده',
			];
			$reason = $reasons[$entry['closed_reason'] ?? ''] ?? (string) ($entry['closed_reason'] ?? '');
			$sold = $this->sold($packageId, $entry);

			$text = "🏁 پایان پروموشن\n📦 {$name}\n❔ دلیل: {$reason}\n🛒 فروش در این پروموشن: {$sold}";
			if (($entry['kind'] ?? '') === 'discount') {
				$text .= "\n💰 قیمت‌ها به قیمت اصلی برگشت.";
			}

			$this->tellAdmins($text);
		}
	}

	// ------------------------------------------------------------ the channel

	const CYCLE_NAMES = [
		'onetime' => 'یکبار', 'month' => 'ماهانه', 'quater' => 'سه‌ماهه',
		'semiannual' => 'شش‌ماهه', 'annual' => 'سالانه', 'custom' => 'دوره‌ی ویژه',
	];

	private function channel($packageId, array $entry)
	{
		$chat = trim((string) $this->setting('promo_channel_id'));

		if ($chat === '' || $this->token === '') {
			return;
		}

		$posted = (int) ($entry['channel_msg'] ?? 0);

		// closed: the post says so and loses its button, once
		if (!empty($entry['closed_at'])) {
			if ($posted > 0 && empty($entry['channel_closed'])) {
				$this->patchEntry($packageId, ['channel_closed' => 1]);
				$this->api('editMessageText', [
					'chat_id'    => $chat,
					'message_id' => $posted,
					'text'       => "⛔️ <b>این پروموشن به پایان رسید</b>\n\n" . $this->channelText($packageId, $entry),
					'parse_mode' => 'HTML',
				]);
			}
			return;
		}

		// run out but not closed yet: the next run closes it and handles the post
		if (empty($entry['channel']) || !Package::promoRunning($entry + ['packageid' => $packageId])) {
			return;
		}

		$text = $this->channelText($packageId, $entry);
		$site = $this->siteUrl();
		$hash = md5($text . '|' . $site);

		if ($posted > 0 && $hash === (string) ($entry['channel_hash'] ?? '')) {
			return;
		}

		$params = [
			'chat_id'      => $chat,
			'text'         => $text,
			'parse_mode'   => 'HTML',
			'reply_markup' => json_encode(['inline_keyboard' => [[[
				'text' => '🛒 خرید همین پکیج',
				'url'  => "{$site}/portal/plan/details?id={$packageId}",
			]]]], JSON_UNESCAPED_UNICODE),
		];

		if ($posted > 0) {
			$reply = $this->api('editMessageText', $params + ['message_id' => $posted]);
			// "message is not modified" is fine: the text on Telegram is already right
			$this->patchEntry($packageId, ['channel_hash' => $hash]);
			return;
		}

		$reply = $this->api('sendMessage', $params);

		if (is_array($reply) && !empty($reply['ok']) && !empty($reply['result']['message_id'])) {
			$this->patchEntry($packageId, ['channel_msg' => (int) $reply['result']['message_id'], 'channel_hash' => $hash]);
			echo date('Y-m-d H:i:s') . " promotion on package {$packageId} posted in the channel" . PHP_EOL;
		} else {
			echo date('Y-m-d H:i:s') . " channel post for package {$packageId} refused: "
				. (is_array($reply) ? (string) ($reply['description'] ?? '?') : 'no answer') . PHP_EOL;
		}
	}

	/* the plan card, in Telegram's HTML */
	private function channelText($packageId, array $entry)
	{
		$package = DB::table('package')->where('id', $packageId)->first();

		if (!$package) {
			return '';
		}

		$e = function ($text) {
			return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		};

		$tags = [];
		if (($entry['kind'] ?? '') === 'discount') {
			$tags[] = '🔥 <b>' . $this->offText($entry) . '</b>';
		}
		if (!empty($entry['special']) || ($entry['kind'] ?? '') === 'special') {
			$tags[] = '⭐ <b>ویژه</b>';
		}
		if (!empty($entry['prize']['on'])) {
			$tags[] = '🎁 <b>جایزه‌دار</b>';
		}

		$lines = [];
		if ($tags) {
			$lines[] = implode('  ·  ', $tags);
			$lines[] = '━━━━━━━━━━━━━━';
		}
		$lines[] = '📦 <b>' . $e($package->name) . '</b>';

		$now = json_decode((string) $package->price_option, true);
		$now = is_array($now) ? $now : [];
		$list = ($entry['kind'] ?? '') === 'discount' && isset($entry['original']) && is_array($entry['original'])
			? $entry['original'] : $now;
		$unit = $this->currencyUnit();

		foreach (self::CYCLE_NAMES as $cycle => $label) {
			if (!isset($now[$cycle]['price']) || $now[$cycle]['price'] === '' || $now[$cycle]['price'] === null) {
				continue;
			}

			if ($cycle === 'custom' && !empty($now['custom']['expire'])) {
				$label = (int) $now['custom']['expire'] . ' روزه';
			}

			$price = (float) $now[$cycle]['price'];
			$was = isset($list[$cycle]['price']) ? (float) $list[$cycle]['price'] : $price;
			$line = "💰 {$label}: ";

			if ($was > $price) {
				$line .= '<s>' . number_format($was) . '</s> ⬅️ ';
			}

			$lines[] = $line . '<b>' . number_format($price) . '</b>' . ($unit !== '' ? " {$unit}" : '');
		}

		$specs = [];
		if ((float) $package->bandwidth > 0) {
			$specs[] = '📶 ' . ((float) $package->bandwidth >= 10000 ? 'نامحدود' : rtrim(rtrim(number_format((float) $package->bandwidth, 2, '.', ''), '0'), '.') . ' گیگ');
		}
		if ((int) $package->iplimit > 0) {
			$specs[] = '👥 ' . (int) $package->iplimit . ' کاربر همزمان';
		}
		if ($specs) {
			$lines[] = implode('  ·  ', $specs);
		}

		$extra = [];
		if (!empty($entry['prize']['on'])) {
			$p = $entry['prize'];
			$gb = (int) ($p['gb_min'] ?? 0) . ' تا ' . (int) ($p['gb_max'] ?? 0) . ' گیگ';
			$days = (int) ($p['days_min'] ?? 0) . ' تا ' . (int) ($p['days_max'] ?? 0) . ' روز';
			$mode = $p['mode'] ?? 'either';
			$extra[] = '🎁 هر خرید جایزه دارد: <b>' . ($mode === 'gb' ? $gb : ($mode === 'days' ? $days : "{$gb} یا {$days}")) . '</b>';
		}
		if (trim((string) ($entry['occasion'] ?? '')) !== '') {
			$extra[] = '📣 ' . $e(trim((string) $entry['occasion']));
		}
		if (!empty($entry['ends_at'])) {
			$extra[] = '⏳ مهلت: تا ' . $this->date((int) $entry['ends_at'], true);
		}
		$max = (int) ($entry['max_sales'] ?? 0);
		if ($max > 0 && !empty($entry['show_left'])) {
			$left = max(0, $max - $this->sold($packageId, $entry));
			$extra[] = "🔢 فقط <b>{$left}</b> عدد باقی مانده";
		}

		if ($extra) {
			$lines[] = '';
			$lines = array_merge($lines, $extra);
		}

		return implode("\n", $lines);
	}

	/* "تومان" / "ریال" as the site shows it, or nothing */
	private function currencyUnit()
	{
		static $unit = null;

		if ($unit === null) {
			$unit = '';
			try {
				$row = \App\Http\Models\Currency::where('currency', $this->setting('default_currency'))->first();
				if ($row) {
					$unit = trim((string) $row->symbol_right) !== '' ? trim((string) $row->symbol_right) : trim((string) $row->symbol_left);
				}
			} catch (\Throwable $error) {
				$unit = '';
			}
		}

		return $unit;
	}

	// ------------------------------------------------------------ announcing

	/*
	 * Tells every customer about a running promotion, a batch per run. The key
	 * is package + start time, so a promotion reopened later is announced
	 * again but one that is only edited is not.
	 */
	private function broadcast($packageId, array $entry)
	{
		if (!empty($entry['closed_at']) || !Package::promoRunning($entry + ['packageid' => $packageId])) {
			return;
		}

		$promo = $packageId . ':' . (int) $entry['started_at'];

		$users = DB::table('user')
			->leftJoin('promo_broadcast', function ($join) use ($promo) {
				$join->on('promo_broadcast.userid', '=', 'user.id')->where('promo_broadcast.promo', '=', $promo);
			})
			->where('user.role', 0)
			->whereNull('promo_broadcast.id')
			->select('user.id', 'user.username', 'user.email', 'user.telegram_id', 'user.notification')
			->orderBy('user.id', 'asc')
			->limit(self::BROADCAST)
			->get();

		if (count($users) === 0) {
			$this->patchEntry($packageId, ['broadcast_done' => 1]);
			echo date('Y-m-d H:i:s') . " promotion on package {$packageId} announced to every customer" . PHP_EOL;
			return;
		}

		$text = $this->announcement($packageId, $entry);

		// entries saved before the channels were split have no per-channel keys:
		// fall back to the old master switch, which meant both channels
		$telegram = array_key_exists('announce_telegram', $entry)
			? !empty($entry['announce_telegram']) : !empty($entry['announce']);
		$email = array_key_exists('announce_email', $entry)
			? !empty($entry['announce_email']) : !empty($entry['announce']);

		$sent = 0;

		foreach ($users as $user) {
			try {
				DB::table('promo_broadcast')->insert(['promo' => $promo, 'userid' => $user->id, 'sent_at' => time()]);
			} catch (\Throwable $error) {
				continue;
			}

			// the "notices" switch on the settings page; unset means on
			$prefs = json_decode((string) $user->notification, true);
			if (is_array($prefs) && isset($prefs['sendnotices']) && (int) $prefs['sendnotices'] === 0) {
				continue;
			}

			if ($telegram && $this->token !== '' && !empty($user->telegram_id)) {
				$this->api('sendMessage', ['chat_id' => $user->telegram_id, 'text' => $text]);
				usleep(40000);
			}

			if ($email) {
				$this->mail($user, '🔥 پروموشن جدید', $text, '/portal/plans', 'مشاهده و خرید پروموشن');
			}

			$sent++;
		}

		echo date('Y-m-d H:i:s') . " promotion on package {$packageId}: announced to {$sent} customer(s)" . PHP_EOL;
	}

	private function announcement($packageId, array $entry)
	{
		$name = (string) DB::table('package')->where('id', $packageId)->value('name');
		$site = $this->siteUrl();

		return "🔥 پروموشن جدید: «{$name}»\n"
			. $this->describe($entry)
			. "\n\n👉 خرید: {$site}/portal/plan/details?id={$packageId}";
	}

	// ------------------------------------------------------------ messages

	/* "20٪ تخفیف · 🎁 1 تا 5 گیگ · ⏳ تا … · 🔢 سقف 10" */
	private function describe(array $entry)
	{
		$lines = [];

		if (($entry['kind'] ?? '') === 'discount') {
			$lines[] = '🏷 ' . $this->offText($entry);
		}
		if (!empty($entry['special']) || ($entry['kind'] ?? '') === 'special') {
			$lines[] = '⭐ پکیج ویژه';
		}

		if (!empty($entry['prize']['on'])) {
			$p = $entry['prize'];
			$gb = (int) ($p['gb_min'] ?? 0) . ' تا ' . (int) ($p['gb_max'] ?? 0) . ' گیگ';
			$days = (int) ($p['days_min'] ?? 0) . ' تا ' . (int) ($p['days_max'] ?? 0) . ' روز';
			$mode = $p['mode'] ?? 'either';
			$lines[] = '🎁 جایزه: ' . ($mode === 'gb' ? $gb : ($mode === 'days' ? $days : "{$gb} یا {$days}"));
		}

		if (!empty($entry['ends_at'])) {
			$lines[] = '⏳ پایان: ' . $this->date((int) $entry['ends_at'], true);
		}

		if (!empty($entry['max_sales'])) {
			$lines[] = '🔢 سقف فروش: ' . (int) $entry['max_sales'];
		}

		if (trim((string) ($entry['occasion'] ?? '')) !== '') {
			$lines[] = '📣 ' . trim((string) $entry['occasion']);
		}

		return implode("\n", $lines);
	}

	/* "20٪ تخفیف", or "رایگان (۱۰۰٪ تخفیف)" for a free promotion */
	private function offText(array $entry)
	{
		$percent = (int) ($entry['percent'] ?? 0);

		return $percent >= 100 ? '🎁 رایگان (۱۰۰٪ تخفیف)' : $percent . '٪ تخفیف';
	}

	/* Solar Hijri, on Tehran time: "۱۰ مهر ۱۴۰۵ ساعت ۲۳:۵۹" */
	private function date($stamp, $withTime = false)
	{
		return Package::jalaliText((int) $stamp, $withTime);
	}

	private function prizeText(array $prize)
	{
		return $prize['kind'] === 'gb' ? "{$prize['amount']} گیگ حجم" : "{$prize['amount']} روز اعتبار";
	}

	/* where the plan stands now, read after the prize was applied */
	private function balance($userId)
	{
		$u = DB::table('user')->where('id', $userId)->first(['transfer_enable', 'u', 'd', 'expire_in']);

		if (!$u) {
			return '';
		}

		$left = max(0, ((float) $u->transfer_enable - (float) $u->u - (float) $u->d) / 1073741824);
		$left = $left < 1
			? (int) round($left * 1024) . ' مگ'
			: rtrim(rtrim(number_format($left, 2, '.', ''), '0'), '.') . ' گیگ';
		$until = strtotime((string) $u->expire_in);

		return $until > time()
			? "📦 حجم باقی‌مانده: {$left} · اعتبار تا " . $this->date($until)
			: '';
	}

	private function customerText($user, $order, array $entry, $prize)
	{
		$name = (string) DB::table('package')->where('id', $order->packageid)->value('name');
		$text = "🎉 خرید «{$name}» با موفقیت انجام شد.\n";

		if (($entry['kind'] ?? '') === 'discount') {
			$text .= (int) $entry['percent'] >= 100
				? "🎁 این پکیج را رایگان (۱۰۰٪ تخفیف پروموشن) گرفتی.\n"
				: '🏷 با ' . (int) $entry['percent'] . "٪ تخفیف پروموشن خریدی.\n";
		}
		if (!empty($entry['special']) || ($entry['kind'] ?? '') === 'special') {
			$text .= "⭐ این یکی از پکیج‌های ویژه بود.\n";
		}

		if ($prize) {
			$text .= '🎁 جایزه‌ات: ' . $this->prizeText($prize) . " که همین الان به اشتراکت اضافه شد.\n";
		}

		return $text . "\n" . $this->balance($user->id);
	}

	private function tellCustomer($user, $order, array $entry, $prize)
	{
		$text = $this->customerText($user, $order, $entry, $prize);

		if ($this->token !== '' && !empty($user->telegram_id)) {
			$this->api('sendMessage', ['chat_id' => $user->telegram_id, 'text' => $text]);
		}

		$this->mail($user, $prize ? '🎁 جایزه‌ی خرید پروموشن' : '🎉 خرید پروموشن', $text, '/portal/dashboard', 'مشاهده اشتراک');
	}

	private function adminPurchase($user, $order, array $entry, $prize)
	{
		$name = (string) DB::table('package')->where('id', $order->packageid)->value('name');
		$who = "👤 {$user->username} (#{$user->id})";

		if ((string) ($user->telegram_name ?? '') !== '') {
			$who .= " · @{$user->telegram_name}";
		}

		$text = "🛍 خرید پکیج پروموشن‌دار\n{$who}\n📦 {$name} · سفارش #{$order->id}";

		if (isset($order->total_amount)) {
			$text .= ' · ' . number_format((float) $order->total_amount);
		}

		if (($entry['kind'] ?? '') === 'discount') {
			$text .= "\n🏷 " . $this->offText($entry);
		}
		if (!empty($entry['special']) || ($entry['kind'] ?? '') === 'special') {
			$text .= "\n⭐ ویژه";
		}

		if ($prize) {
			$text .= "\n🎁 جایزه: " . $this->prizeText($prize);
		}

		$max = (int) ($entry['max_sales'] ?? 0);
		if ($max > 0) {
			$text .= "\n🔢 فروش: " . $this->sold((int) $order->packageid, $entry) . " از {$max}";
		}

		$balance = $this->balance($user->id);

		return $text . ($balance !== '' ? "\n{$balance}" : '');
	}

	private function tellAdmins($text)
	{
		if ($this->token === '') {
			return;
		}

		$chats = trim((string) $this->setting('tgjoin_admin_chats'));
		if ($chats === '') {
			$chats = trim((string) $this->setting('telegramchatid'));
		}

		foreach (preg_split('~[\s,]+~', $chats, -1, PREG_SPLIT_NO_EMPTY) as $chat) {
			$this->api('sendMessage', ['chat_id' => $chat, 'text' => $text]);
		}
	}

	/*
	 * E-mail goes through the panel's own queue, the way UserJob sends its
	 * notices, so it uses whatever the admin configured under Settings → Mail
	 * and only when mail is switched on (`maildriver` = 1). `telegramid` is left
	 * empty on purpose: the Telegram message was sent above.
	 */
	private function mail($user, $subject, $text, $path = '/portal/dashboard', $label = 'مشاهده در پنل')
	{
		if ($this->setting('maildriver') != 1 || !filter_var((string) $user->email, FILTER_VALIDATE_EMAIL)) {
			return;
		}

		$template = trim((string) $this->setting('promo_mail_template'));

		$action = \App\Patch\EmailAction::fields($path, $label);
		try {
			Queue::insert([
				'to_email'   => $user->email,
				'subject'    => $this->setting('appName') . ' - ' . $subject,
				'telegramid' => 0,
				'template'   => $template !== '' ? $template : 'promo.tpl',
				'array'      => json_encode([
					'username' => $user->username,
					'title'    => $subject,
					'lines'    => array_values(array_filter(explode("\n", str_replace("\u{200E}", '', $text)), 'strlen')),
				] + $action, JSON_UNESCAPED_UNICODE),
				'time'       => time(),
			]);
		} catch (\Throwable $error) {
			echo date('Y-m-d H:i:s') . ' mail not queued for user ' . $user->id . ': ' . $error->getMessage() . PHP_EOL;
		}
	}

	protected function api($method, array $params)
	{
		$ch = curl_init('https://api.telegram.org/bot' . $this->token . '/' . $method);
		curl_setopt_array($ch, [
			CURLOPT_POST           => true,
			CURLOPT_POSTFIELDS     => http_build_query($params),
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => 5,
			CURLOPT_TIMEOUT        => 10,
		]);
		$body = curl_exec($ch);
		curl_close($ch);

		return $body === false ? null : json_decode($body, true);
	}
}
