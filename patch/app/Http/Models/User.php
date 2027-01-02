<?php
namespace App\Http\Models;

use App\Helpers\Helpers;
use App\Patch\TrafficUsage;
use App\Patch\Tehran;
require_once dirname(__DIR__, 2) . '/Patch/Tehran.php';
use App\Services\MailService;
use Illuminate\Database\Capsule\Manager as DB;

final class User extends Model
{
	public $isLogin;
	
    protected $connection = 'default';
    protected $table = 'user';
	
    protected $casts = [
        'status'          => 'int',
        'role'        	  => 'int',
        'speedlimit'      => 'float',
		'ref_by'          => 'int'
    ];

    /* the account whose sold-but-unlinked reservations were pulled in already */
    private static $reserveLinkedFor = 0;
    private $todayUsage;

    private function profileAccount(): array
    {
        require_once dirname(__DIR__, 2) . '/Patch/WalletProfiles.php';
        return \WalletProfiles::account(DB::connection('default')->getPdo(), (int) $this->id,
            (int) $this->server_group, $this->paygEnabled());
    }

    public function serverProfileCards($servers): array
    {
        require_once dirname(__DIR__, 2) . '/Patch/ServerProfileCards.php';
        $config = new \App\Provider\ConfigProvider;
        return \ServerProfileCards::expand($servers, $config->get(), $this->profileAccount());
    }

    public function subscriptionProfiles(): array
    {
        require_once dirname(__DIR__, 2) . '/Patch/SubscriptionProfiles.php';
        $config = new \App\Provider\ConfigProvider;
        $profiles = \SubscriptionProfiles::read((string) $config->get('sub_profiles'));
        if (!$profiles) return [['id' => 0, 'name' => '', 'description' => '']];
        $result = [];
        $account = $this->profileAccount();
        foreach ($profiles as $i => $profile) {
            if (\SubscriptionProfiles::allowed($profile, $account)) {
                $result[] = ['id' => $i + 1, 'name' => $profile['name'], 'description' => $profile['description'] ?? ''];
            }
        }
        $combined = \SubscriptionProfiles::combined((string) $config->get('sub_profiles_combined'));
        if (\SubscriptionProfiles::resolve($profiles, '3', $account, $combined)) {
            $result[] = ['id' => 3, 'name' => $combined['name'], 'description' => $combined['description']];
        }
        return $result;
    }

    public function image()
    {
        $hash = md5(strtolower(trim($this->email)));
        return 'https://api.dicebear.com/6.x/identicon/svg?seed=' . $hash;
    }
	
	public function enableTraffic()
    {
        return (new Helpers)->trafficConvert($this->transfer_enable);
    }
	
    public function usedTraffic()
    {
        $total = $this->u + $this->d;
        return (new Helpers)->trafficConvert($total);
    }
	
	public function enableTrafficInGB()
    {
        $transfer_enable = $this->transfer_enable;
        return (new Helpers)->flowToGB($transfer_enable);
    }
	
    public function unusedTraffic()
    {
        $total = $this->u + $this->d;
        $transfer_enable = $this->transfer_enable;
        return (new Helpers)->trafficConvert($transfer_enable - $total);
    }
	
    public function TodayTraffic()
    {
        $total = $this->liveTodayUsage()['total'];
        return (new Helpers)->trafficConvert($total['u'] + $total['d']);
    }
	
	public function usedTrafficPercent(): float
    {
        // PDO hands this back as a string, so === never matched "0" and an
        // account with no quota divided by zero and took the dashboard down
        if ((float) $this->transfer_enable <= 0) {
            return 0;
        }
        $percent = ($this->u + $this->d) / $this->transfer_enable;
        $percent = round($percent, 2);
        return (float) $percent * 100;
    }
	
	public function unusedTrafficPercent(): float
    {
        if ((float) $this->transfer_enable <= 0) {
            return 0;
        }
        $unused = $this->transfer_enable - ($this->u + $this->d);
		if ($unused == 0) {
            return 0;
        }
        $percent = $unused / $this->transfer_enable;
        $percent = round($percent, 2);
        return $percent * 100;
    }

    public function getRawUnusedTrafficUsage()
    {
        return $this->transfer_enable - ($this->u + $this->d);
    }
	
	public function getRawusedTrafficUsage()
    {
        return  ($this->u + $this->d);
    }

    public function getRawTotalTraffic()
    {
        return $this->transfer_enable;
    }
	
    public function UserHash()
    {
        return hash_hmac('sha256',$this->email, (new \App\Provider\ConfigProvider)->get('tawkapi'));
    }

	private function IpCount()
    {
		$db = DB::getPdo();
        $res = [];
		foreach ($db->query("SELECT `userid`, COUNT(DISTINCT `ip`) AS `count` FROM `online_ip` WHERE `datetime` >= UNIX_TIMESTAMP(NOW()) - 120 GROUP BY `userid`") as $line) {
            $res[strval($line->userid)] = $line->count;
        }
        return $res;
    }
	
	
	public function online_ip_count(): int
    {
		$ip_count = 0;
		$ipcount = $this->IpCount();
		if(isset($ipcount[strval($this->id)])){
			$ip_count += $ipcount[strval($this->id)];
		}
		return $ip_count;
    }	
	
    public function sendMail(string $subject, string $template, array $arr = [], array $files = [], $is_queue = false): bool
    {
        if ($is_queue) {
            // the column holds JSON (UserJob writes it the same way) - assigning
            // the raw array through the model failed with "Array to string
            // conversion" and the mail was never queued
            Queue::insert([
                'to_email'   => $this->email,
                'subject'    => $subject,
                'telegramid' => $this->telegram_id,
                'template'   => $template,
                'array'      => \json_encode($arr),
                'time'       => time()
            ]);
            return true;
        }

        if (!filter_var($this->email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        try {
            // $arr was dropped here and [] passed instead, so every template
            // went out without its code, link or name
            (new MailService)->send(
                $this->email,
                $subject,
                $template,
                $arr,
                $files
            );
            return true;
        } catch (\Throwable $e) {
            // this used to return the message, which a bool return turns into
            // true - a failed send was reported as sent and nothing was logged
            error_log('sendMail to ' . $this->email . ' failed: ' . $e->getMessage());
            return false;
        }
    }	
	
	public function trafficChart()
    {
		ini_set('memory_limit', '-1');
	
		$userslog = [];
		$time = [];
		
		$now = date('H',strtotime('now'))+1;
		for ($hour = 0; $hour < $now; $hour++)
		{
			$times = strtotime('today 00:00:00') + ($hour * 3600);
			$userslog[] = (new Helpers)->flowToMB(TrafficLog::where('userid', $this->id)->where("datetime", ">=",$times)->where('datetime', '<',$times + 3600)->sum('total'));
			$time[] = date('H:i',$times);
		}

		$data["data"]   = $userslog;
		$data["labels"] = $time;

		return $data;	
	}	
	
	/* ------------------------------------------------------------------
	 * Usage statistics used by the dashboard chart.
	 * Today comes from one trafficlog snapshot. Archived days use the
	 * charged totals when available, falling back to legacy daily totals.
	 * ------------------------------------------------------------------ */

	private function toMB($up, $down)
	{
		return [
			'up'    => round($up / 1048576, 2),
			'down'  => round($down / 1048576, 2),
			'total' => round(($up + $down) / 1048576, 2),
		];
	}

	private function liveTodayUsage()
	{
		if ($this->todayUsage !== null) {
			return $this->todayUsage;
		}

		$start = strtotime('today 00:00:00');
		$hours = (int) date('G') + 1;
		$zero = ['u' => 0.0, 'd' => 0.0];
		$buckets = array_fill(0, $hours, $zero);
		$total = $zero;
		$servers = [];
		$chargedUp = TrafficUsage::chargedBytesSql('u');
		$chargedDown = TrafficUsage::chargedBytesSql('d');
		$rows = TrafficLog::where('userid', $this->id)
			->where('datetime', '>=', $start)
			->where('datetime', '<', $start + $hours * 3600)
			->selectRaw("FLOOR((datetime - ?) / 3600) AS bucket, serverid, servername, SUM({$chargedUp}) AS su, SUM({$chargedDown}) AS sd", [$start])
			->groupBy('bucket', 'serverid', 'servername')
			->get();

		foreach ($rows as $row) {
			$id = (int) $row->serverid;
			$name = (string) $row->servername;
			$key = $id . ':' . $name;
			$servers[$key] = $servers[$key] ?? ['id' => $id, 'name' => $name] + $zero;
			foreach (['u' => (float) $row->su, 'd' => (float) $row->sd] as $direction => $bytes) {
				$servers[$key][$direction] += $bytes;
				$buckets[(int) $row->bucket][$direction] += $bytes;
				$total[$direction] += $bytes;
			}
		}

		return $this->todayUsage = ['buckets' => $buckets, 'servers' => $servers, 'total' => $total];
	}

	private function historyByDay($fromDate)
	{
		$map = [];
		try {
			$rows = TrafficDaily::where('userid', $this->id)
				->where('day', '>=', $fromDate)
				->where('day', '<', date('Y-m-d'))
				->selectRaw('day, SUM(COALESCE(charged_u, u)) AS su, SUM(COALESCE(charged_d, d)) AS sd')
				->groupBy('day')
				->get();

			foreach ($rows as $row) {
				$map[substr((string) $row->day, 0, 10)] = ['u' => (float) $row->su, 'd' => (float) $row->sd];
			}
		} catch (\Throwable $e) {
			$map = [];
		}

		$map[date('Y-m-d')] = $this->liveTodayUsage()['total'];
		return $map;
	}

	private function historyByServer($fromDate, $until = null)
	{
		$map = [];
		try {
			$rows = TrafficDaily::where('userid', $this->id)
				->where('day', '>=', $fromDate)
				->where('day', '<', $until ?: date('Y-m-d'))
				->selectRaw('serverid, servername AS sname, SUM(COALESCE(charged_u, u)) AS su, SUM(COALESCE(charged_d, d)) AS sd')
				->groupBy('serverid', 'servername')
				->get();

			foreach ($rows as $row) {
				$map[(int) $row->serverid . ':' . (string) $row->sname] = [
					'id'   => (int) $row->serverid,
					'name' => (string) $row->sname,
					'u'    => (float) $row->su,
					'd'    => (float) $row->sd,
				];
			}
		} catch (\Throwable $e) {
			$map = [];
		}

		if ($until && $until <= date('Y-m-d')) return $map;
		foreach ($this->liveTodayUsage()['servers'] as $key => $server) {
			if (isset($map[$key])) {
				$map[$key]['u'] += $server['u'];
				$map[$key]['d'] += $server['d'];
				if ($server['name'] != '') {
					$map[$key]['name'] = $server['name'];
				}
			} else {
				$map[$key] = $server;
			}
		}

		return $map;
	}

	private function serverList($map, array $vpnAliases)
	{
		/* A split node can still have a small unsuffixed row from before profile
		 * accounting was enabled. Keep its bytes, but fold it into link 1 so the
		 * customer sees exactly the two configured ports. */
		$split = [];
		try {
			$settings = DB::table('settings')
				->where('name', 'like', 'server_profile_billing_%')
				->orWhere('name', 'like', 'server_profile_names_%')
				->get();
			foreach ($settings as $setting) {
				if (preg_match('/^server_profile_billing_([1-9][0-9]*)$/D', (string) $setting->name, $match)) {
					$value = json_decode((string) $setting->value, true);
					if (!empty($value['enabled'])) {
						$rates = isset($value['rates']) && is_array($value['rates']) ? $value['rates'] : [];
						$split[(int) $match[1]] = ['names' => [], 'rates' => $rates];
					}
				}
			}
			foreach ($settings as $setting) {
				if (preg_match('/^server_profile_names_([1-9][0-9]*)$/D', (string) $setting->name, $match)
					&& isset($split[(int) $match[1]])) {
					$value = json_decode((string) $setting->value, true);
					$split[(int) $match[1]]['names'] = is_array($value) ? $value : [];
				}
			}
		} catch (\Throwable $e) {
			$split = [];
		}

		$grouped = [];
		foreach ($map as $server) {
			$id = (int) $server['id'];
			$name = $vpnAliases[$id][$server['name']] ?? $server['name'];
			if (isset($grouped[$id][$name])) {
				$grouped[$id][$name]['u'] += $server['u'];
				$grouped[$id][$name]['d'] += $server['d'];
			} else {
				$server['name'] = $name;
				$grouped[$id][$name] = $server;
			}
		}
		$map = [];
		foreach ($grouped as $id => $rows) {
			if (!isset($split[$id])) {
				foreach ($rows as $row) $map[] = $row;
				continue;
			}
			$slots = [1 => null, 2 => null]; $legacy = ['u' => 0.0, 'd' => 0.0];
			foreach ($rows as $row) {
				$slot = null;
				foreach ([1, 2] as $candidate) {
					$custom = trim((string) ($split[$id]['names'][$candidate] ?? ''));
					if (($custom !== '' && $row['name'] === $custom)
						|| preg_match('/\[link ' . $candidate . '\]$/i', (string) $row['name'])) $slot = $candidate;
				}
				if ($slot === null) {
					$legacy['u'] += $row['u']; $legacy['d'] += $row['d'];
				} elseif ($slots[$slot] === null) {
					$row['profile'] = $slot;
					$slots[$slot] = $row;
				} else {
					$slots[$slot]['u'] += $row['u']; $slots[$slot]['d'] += $row['d'];
				}
			}
			if ($legacy['u'] || $legacy['d']) {
				if ($slots[1] === null) {
					$name = trim((string) ($split[$id]['names'][1] ?? ''));
					$slots[1] = ['id' => $id, 'profile' => 1, 'name' => $name ?: ('#' . $id . ' [link 1]'), 'u' => 0, 'd' => 0];
				}
				$slots[1]['u'] += $legacy['u']; $slots[1]['d'] += $legacy['d'];
			}
			foreach ($slots as $slot => $row) {
				if ($row === null) continue;
				if (isset($split[$id]['rates'][$slot]) && is_numeric($split[$id]['rates'][$slot])) {
					$row['rate'] = (float) $split[$id]['rates'][$slot];
				}
				$map[] = $row;
			}
		}

		/* Xray servers keep their multiplier on the server row; split nodes use
		 * the per-link rates read from their billing settings above. */
		$serverRates = [];
		try {
			$rateIds = [];
			foreach ($map as $server) {
				$id = (int) $server['id'];
				if (!array_key_exists('rate', $server) && $id > 0 && $id < 900000) {
					$rateIds[$id] = true;
				}
			}
			if ($rateIds !== []) {
				$rows = DB::table('servers')->whereIn('id', array_keys($rateIds))->get(['id', 'server_rate']);
				foreach ($rows as $row) {
					$value = $row->server_rate;
					$serverRates[(int) $row->id] = is_numeric($value) ? (float) $value : null;
				}
			}
		} catch (\Throwable $e) {
			$serverRates = [];
		}

		/* WireGuard traffic is logged under its node's virtual id (950000 + id)
		 * and uses the node's single multiplier. */
		$wgRates = [];
		try {
			$hasWg = false;
			foreach ($map as $server) {
				if ((int) $server['id'] >= 950000) {
					$hasWg = true;
					break;
				}
			}
			if ($hasWg) {
				$rows = DB::table('wg_node')->get(['id', 'rate']);
				foreach ($rows as $row) {
					$value = $row->rate;
					$wgRates[950000 + (int) $row->id] = is_numeric($value) ? (float) $value : null;
				}
			}
		} catch (\Throwable $e) {
			$wgRates = [];
		}

		$list = [];
		foreach ($map as $server) {
			$mb = $this->toMB($server['u'], $server['d']);
			if ($mb['total'] <= 0) {
				continue;
			}
			$id = (int) $server['id'];
			if (array_key_exists('rate', $server)) {
				$rate = $server['rate'];
			} elseif (array_key_exists($id, $wgRates)) {
				$rate = $wgRates[$id];
			} else {
				$rate = $serverRates[$id] ?? null;
			}
			$entry = [
				'id'    => $id,
				'profile' => (int) ($server['profile'] ?? 0),
				'name'  => $server['name'] != '' ? $server['name'] : ('#' . $id),
				'up'    => $mb['up'],
				'down'  => $mb['down'],
				'total' => $mb['total'],
			];
			if ($rate !== null) {
				$entry['rate'] = $rate;
			}
			$list[] = $entry;
		}

		usort($list, function ($a, $b) {
			if ($a['total'] == $b['total']) {
				return 0;
			}
			return ($a['total'] < $b['total']) ? 1 : -1;
		});

		return $list;
	}

	private function sumSeries($series)
	{
		return [
			'up'    => round(array_sum($series['up']), 2),
			'down'  => round(array_sum($series['down']), 2),
			'total' => round(array_sum($series['total']), 2),
		];
	}

	public function usageStats()
	{
		ini_set('memory_limit', '-1');

		$stats = ['ranges' => [], 'servers' => [], 'totals' => []];

		/* ---- today, hour by hour ---- */
		$today = $this->liveTodayUsage();
		$day = ['labels' => [], 'up' => [], 'down' => [], 'total' => []];
		foreach ($today['buckets'] as $hour => $bucket) {
			$mb = $this->toMB($bucket['u'], $bucket['d']);
			$day['labels'][] = sprintf('%02d:00', $hour);
			$day['up'][]     = $mb['up'];
			$day['down'][]   = $mb['down'];
			$day['total'][]  = $mb['total'];
		}
		$stats['ranges']['day'] = $day;

		/* ---- the day history feeding week / month / year ---- */
		$history = $this->historyByDay(date('Y-m-d', strtotime('-370 days')));

		$byDays = function ($days) use ($history) {
			$series = ['labels' => [], 'up' => [], 'down' => [], 'total' => []];
			for ($i = $days - 1; $i >= 0; $i--) {
				$date   = date('Y-m-d', strtotime('-' . $i . ' days'));
				$bucket = isset($history[$date]) ? $history[$date] : ['u' => 0, 'd' => 0];
				$mb     = $this->toMB($bucket['u'], $bucket['d']);

				$series['labels'][] = $date;
				$series['up'][]     = $mb['up'];
				$series['down'][]   = $mb['down'];
				$series['total'][]  = $mb['total'];
			}
			return $series;
		};

		$stats['ranges']['week']  = $byDays(7);
		$stats['ranges']['month'] = $byDays(30);

		$year = ['labels' => [], 'up' => [], 'down' => [], 'total' => []];
		[$yearStart, $months] = Tehran::yearUsage($history, time());
		foreach ($months as $month => $bucket) {
			$mb = $this->toMB($bucket['u'], $bucket['d']);
			$year['labels'][] = $month;
			$year['up'][]     = $mb['up'];
			$year['down'][]   = $mb['down'];
			$year['total'][]  = $mb['total'];
		}
		$stats['ranges']['year'] = $year;

		/* ---- totals + per server breakdown for every range ---- */
		$froms = [
			'day'   => date('Y-m-d'),
			'week'  => date('Y-m-d', strtotime('-6 days')),
			'month' => date('Y-m-d', strtotime('-29 days')),
			'year'  => $yearStart,
		];

		$onlineSince = time() - 120;
		$stats['live'] = [];
		$stats['live_profiles'] = [];
		$stats['vpn_usage'] = [];
		$stats['vpn_observed_nodes'] = [];
		$vpnAliases = [];
		foreach ($this->ovpnNodes() as $node) {
			$serverId = \ovpnServerId($node['id']);
			$stats['vpn_observed_nodes'][$serverId] = (bool) $node['relays'];
			$vpnAliases[$serverId] = \ovpnUsageAliasMap($node['usage']);
			foreach ($node['usage'] as $entry) {
				unset($entry['usage_aliases']);
				$key = $serverId . ':' . $entry['log_name'];
				if (isset($stats['vpn_usage'][$key])) {
					$existing = &$stats['vpn_usage'][$key];
					$existing['online'] += $entry['online'];
					if ($existing['rate'] !== $entry['rate']) {
						$existing['rate'] = null;
					}
					unset($existing);
				} else {
					$stats['vpn_usage'][$key] = $entry + ['id' => $serverId];
				}
			}
		}
		foreach ($stats['ranges'] as $range => $series) {
			$stats['totals'][$range] = $range === 'day'
				? $this->toMB($today['total']['u'], $today['total']['d']) : $this->sumSeries($series);
			$servers = $range === 'day' ? $today['servers'] : $this->historyByServer($froms[$range]);
			$stats['servers'][$range] = $this->serverList($servers, $vpnAliases);
		}
		try {
			$stats['live'] = DB::table('online_ip')
				->where('userid', $this->id)
				->where('datetime', '>=', $onlineSince)
				->selectRaw('serverid, COUNT(DISTINCT ip) AS ip_count')
				->groupBy('serverid')
				->pluck('ip_count', 'serverid')
				->map(function ($count) { return (int) $count; })
				->all();
		} catch (\Throwable $e) {
			$stats['live'] = [];
		}

		try {
			$stats['live_profiles'] = DB::table('node_user_profile_online')
				->where('userid', $this->id)
				->where('datetime', '>=', $onlineSince)
				->get(['serverid', 'profile', 'ip_count'])
				->mapWithKeys(function ($row) {
					return [$row->serverid . ':' . $row->profile => (int) $row->ip_count];
				})
				->all();
		} catch (\Throwable $e) {
			$stats['live_profiles'] = [];
		}

        $from = $_GET['usage_from'] ?? '';
        $to = $_GET['usage_to'] ?? '';
        $validDate = static function ($value) {
            return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)
                && date('Y-m-d', strtotime($value)) === $value;
        };
        if ($validDate($from) && $validDate($to) && $from <= $to
            && $from >= date('Y-m-d', strtotime('-729 days')) && $to <= date('Y-m-d')) {
            $history = $this->historyByDay($from);
            $series = ['labels'=>[], 'up'=>[], 'down'=>[], 'total'=>[]];
            $up = $down = 0;
            for ($day = $from; $day <= $to; $day = date('Y-m-d', strtotime($day . ' +1 day'))) {
                $bytes = $history[$day] ?? ['u'=>0, 'd'=>0];
                $up += $bytes['u'];
                $down += $bytes['d'];
                $series['labels'][] = $day;
                foreach ($this->toMB($bytes['u'], $bytes['d']) as $key => $value) $series[$key][] = $value;
            }
            $stats['ranges']['custom'] = $series;
            $stats['totals']['custom'] = $this->toMB($up, $down);
            $stats['servers']['custom'] = $this->serverList($this->historyByServer($from, $day), $vpnAliases);
        }
		return $stats;
	}

	/* ------------------------------------------------------------------
	 * Plan clock helpers for the dashboard subscription card.
	 * There is no plan-start column, so the remaining share of the cycle is
	 * derived from the billing period stored on the account.
	 * ------------------------------------------------------------------ */

	/*
	 * Share of the device slots currently in use, for the little tile bar.
	 */
	public function ipPercent()
	{
		$limit = (int) $this->iplimit;

		if ($limit <= 0) {
			return 0;
		}

		$percent = ($this->online_ip_count() / $limit) * 100;

		return $percent > 100 ? 100 : round($percent, 1);
	}

	public function planIsActive()
	{
		return $this->expire_in > date('Y-m-d H:i:s', time());
	}

	/*
	 * Lifetime accounts come in two shapes: the 'onetime' billing plan, and
	 * accounts the admin set up by hand with an expiry decades away. Both must
	 * read as permanent rather than "9,000 days left".
	 */
	public function planNeverExpires()
	{
		// an expired one-time plan is expired, not permanent
		if (!$this->planIsActive()) {
			return false;
		}

		if ($this->plan == 'onetime') {
			return true;
		}

		return strtotime($this->expire_in) > strtotime('+10 years');
	}

	public function secondsLeft()
	{
		$left = strtotime($this->expire_in) - time();
		return $left > 0 ? $left : 0;
	}

	public function daysLeft()
	{
		return (int) floor($this->secondsLeft() / 86400);
	}

	public function hoursLeft()
	{
		return (int) floor(($this->secondsLeft() % 86400) / 3600);
	}

	public function planCycleDays()
	{
		$cycles = [
			'month'        => 30,
			'month_price'  => 30,
			'quarter'      => 90,
			'half_year'    => 182,
			'year'         => 365,
			'two_year'     => 730,
			'three_year'   => 1095,
		];

		$plan = (string) $this->plan;
		return isset($cycles[$plan]) ? $cycles[$plan] : 30;
	}

	/*
	 * How much of the current billing period is still ahead, as a percentage.
	 */
	public function planTimePercent()
	{
		if ($this->planNeverExpires()) {
			return 100;
		}

		$days = $this->secondsLeft() / 86400;
		$cycle = $this->planCycleDays();

		if ($cycle <= 0) {
			return 0;
		}

		$percent = ($days / $cycle) * 100;

		if ($percent > 100) { $percent = 100; }
		if ($percent < 0) { $percent = 0; }

		return round($percent, 1);
	}

	/*
	 * good / warn / critical / expired - drives the colour of the card.
	 */
	public function planHealth()
	{
		if ($this->planNeverExpires()) {
			return 'good';
		}
		if (!$this->planIsActive()) {
			return 'expired';
		}

		$days = $this->daysLeft();

		if ($days <= 2) {
			return 'critical';
		}
		if ($days <= 7) {
			return 'warn';
		}
		return 'good';
	}

	/* ------------------------------------------------------------------
	 * A reserved plan waiting to start (app/Patch/Reserve.php).
	 * ------------------------------------------------------------------ */

	/*
	 * Whether the plan pages offer a reservation at all. Read from the setting
	 * the admin card writes; missing means on, which is how it ships.
	 */
	public function reserveFeatureOn()
	{
		$value = Settings::where('name', 'reserve_enabled')->value('value');

		return $value === null || $value === '' || (int) $value === 1;
	}

	/*
	 * A first purchase (or a signup trial without a package) must start the
	 * plan it buys, not reserve it. Only an account already on a running plan
	 * can park another one for later.
	 */
	public function canReservePlan()
	{
		if ((int) $this->packageid <= 0) {
			return false;
		}

		return $this->planIsActive();
	}

	/*
	 * The current plan is still in time but has no traffic left - the moment a
	 * waiting reservation offers the choice between a top-up and starting now.
	 */
	public function planTrafficExhausted()
	{
		if (!$this->planIsActive()) {
			return false;
		}

		return (float) $this->transfer_enable <= ((float) $this->u + (float) $this->d);
	}

	/*
	 * The paid reservation this account is sitting on, or null. The table is
	 * created by the migration and, as a fallback, by ReserveJob, so a missing
	 * one must never take the dashboard down.
	 *
	 * A just-paid reserve order is pulled in here, on the first page load,
	 * rather than waiting for the cron - so the card is there the moment the
	 * customer is back from the gateway.
	 */
	public function planReserveWaiting()
	{
		if (self::$reserveLinkedFor !== (int) $this->id) {
			self::$reserveLinkedFor = (int) $this->id;

			try {
				(new \App\Jobs\ReserveJob)->linkForUser((int) $this->id);
			} catch (\Throwable $error) {
				// the cron will catch up; a failure here must not break the page
			}
		}

		try {
			$row = DB::table('plan_reserve')
				->where('userid', $this->id)
				->where('status', 1)
				->orderBy('id', 'desc')
				->first();
		} catch (\Throwable $error) {
			return null;
		}

		if (!$row) {
			return null;
		}

		return [
			'id'          => (int) $row->id,
			'name'        => (string) $row->name,
			'cycle'       => (string) $row->cycle,
			'days'        => (int) $row->days,
			'mode'        => (string) $row->mode,
			'activate_at' => (int) $row->activate_at,
			'amount'      => (float) $row->amount,
			'bandwidth'   => (int) $row->bandwidth,
		];
	}

	/*
	 * The reservation notices this account has not seen yet, newest first - or
	 * null when there are none. Read by user/layout/reservebanner.tpl on every
	 * page (a plain array, so the template can simply test it for truth).
	 */
	public function planReserveNotices()
	{
		try {
			// notice ref is "r:<plan_reserve id>" for "booked" (and "s:..."
			// for "started"); a "booked" notice makes sense only while its
			// reservation still exists and is still waiting (status 1) -
			// cancelled, started or deleted means the row is gone or
			// settled, and a stale "you have a reserved plan" must not
			// come back. One SQL, no extra SELECT per notice. A "started"
			// notice has no such life cycle and always shows.
			$rows = DB::table('reserve_notice')
				->leftJoin('plan_reserve', function ($join): void {
					$join->on(DB::raw("SUBSTRING(reserve_notice.ref, 3)"), '=', 'plan_reserve.id');
				})
				->where('reserve_notice.userid', $this->id)
				->where('reserve_notice.seen', 0)
				->where(function ($query): void {
					$query->whereNotIn('reserve_notice.kind', ['reserved', 'choice'])
						->orWhere('plan_reserve.status', 1);
				})
				->orderBy('reserve_notice.id', 'desc')
				->limit(5)
				->select('reserve_notice.*')
				->get()
				->all();
		} catch (\Throwable $error) {
			return null;
		}

		// the template reads them with {$row.field}, which Smarty resolves as an
		// array index - a stdClass row would throw "Cannot use object as array"
		$exhausted = $this->planTrafficExhausted();
		$rows = array_values(array_filter(array_map(function ($row) {
			return (array) $row;
		}, $rows), function ($row) use ($exhausted) {
			return ($row['kind'] ?? '') !== 'choice' || $exhausted;
		}));

		return $rows ? $rows : null;
	}

	/*
	 * The card-to-card confirmations this account has not seen yet, newest
	 * first - or null when there are none. Read by user/layout/c2cbanner.tpl on
	 * every page; a plain array so the template can test it for truth and use
	 * {$row.field}.
	 */
	public function cardToCardNotices()
	{
		try {
			$rows = DB::table('c2c_notice')
				->where('userid', $this->id)
				->where('seen', 0)
				->orderBy('id', 'desc')
				->limit(5)
				->get()
				->all();
		} catch (\Throwable $error) {
			// the table is created by the migration or by Card2CardJob
			return null;
		}

		$rows = array_map(function ($row) {
			return (array) $row;
		}, $rows);

		return $rows ? $rows : null;
	}

	/* ------------------------------------------------------------------
	 * Buying extra days ("time plans").
	 * ------------------------------------------------------------------ */

	/*
	 * The button only appears once the subscription is close to running out,
	 * and stays reachable for a short grace window after it has. Both limits
	 * are settings so the admin can retune them without a release.
	 */
	public function timePlanWindowDays()
	{
		$days = (int) Settings::where('name', 'timeplan_visible_days')->value('value');
		return $days > 0 ? $days : 7;
	}

	public function timePlanGraceHours()
	{
		$hours = Settings::where('name', 'timeplan_grace_hours')->value('value');
		return $hours === null || $hours === '' ? 24 : (int) $hours;
	}

	public function timePlanVisible()
	{
		// a lifetime account has no expiry to extend
		if ($this->planNeverExpires() || $this->expire_in === null) {
			return false;
		}

		// on the wallet the expiry is the billing job's, not a plan's
		if ($this->paygOnBalance()) {
			return false;
		}

		if ($this->planIsActive()) {
			return $this->daysLeft() <= $this->timePlanWindowDays();
		}

		$grace = $this->timePlanGraceHours();

		if ($grace <= 0) {
			return false;
		}

		return time() - strtotime($this->expire_in) <= $grace * 3600;
	}

	/* ------------------------------------------------------------------
	 * OpenVPN servers on the same subscription - app/Patch/Ovpn.php
	 * ------------------------------------------------------------------ */

	private static $ovpnRows = null;

	private static function ovpnSetting($name)
	{
		try {
			return (string) DB::connection('default')->table('settings')->where('name', $name)->value('value');
		} catch (\Throwable $e) {
			return '';
		}
	}

	/* the OpenVPN servers this account can download a profile for */
	public function ovpnNodes()
	{
		require_once dirname(__DIR__, 2) . '/Patch/Ovpn.php';

		if (self::$ovpnRows === null) {
			self::$ovpnRows = [];

			if (self::ovpnSetting('ovpn_enabled') === '1') {
				try {
					self::$ovpnRows = DB::connection('default')->table('ovpn_node')
						->where('enabled', 1)
						->orderBy('sort', 'asc')->orderBy('id', 'asc')
						->get()
						->all();
				} catch (\Throwable $e) {
					self::$ovpnRows = [];
				}
			}
		}

		$group = (int) $this->server_group;
		$list = [];
		$observedIngress = null;

		foreach (self::$ovpnRows as $node) {
			if (trim((string) $node->ca) === '' || trim((string) $node->tls_crypt) === '') {
				continue; // its agent has not reported in yet
			}

			$groups = array_values(array_filter(array_map('intval', explode(',', (string) $node->allowed_groups))));

			$userGroups = [$group];
			if (!empty($this->user_group)) {
				foreach (explode(',', (string) $this->user_group) as $g) {
					$gid = (int) trim($g);
					if ($gid > 0) {
						$userGroups[] = $gid;
					}
				}
			}

			if ($groups === [] || array_intersect($userGroups, $groups) === []) {
				continue;
			}

			$protos = self::ovpnOffered($node);
			$relays = \vpnNodeRelayRoutes((array) $node, $protos);
			$primary = \vpnNodeHost((array) $node);

			if ($protos === [] || ($primary === '' && $relays === [])) {
				continue; // offers a protocol the server does not run
			}

			$usage = [];
			if ($relays !== []) {
				$routes = \ovpnObservedRoutes((array) $node);
				$usage[0] = ['name' => (string) $node->name, 'primary' => true, 'rate' => (float) $node->rate];
				foreach ($relays as $index => $route) {
					$usage[$index + 1] = [
						'name' => $route['name'] ?? $route['host'], 'primary' => false,
						'rate' => (float) ($route['rate'] ?? $node->rate),
						'usage_aliases' => $route['usage_aliases'] ?? [],
					];
				}
				if ($observedIngress === null) {
					$observedIngress = [];
					try {
						$active = DB::connection('default')->table('ovpn_session')
							->where('userid', (int) $this->id)->where('closed', 0)
							->where('seen', '>', time() - 180)->where('ingress_port', '>', 0)
							->get(['nodeid', 'ingress_proto', 'ingress_port', 'ip']);
						foreach ($active as $session) {
							$observedIngress[(int) $session->nodeid][] = $session;
						}
					} catch (\Throwable $e) {
						// Nodes and profiles still render during a schema upgrade.
					}
				}
				$addresses = [];
				foreach ($observedIngress[(int) $node->id] ?? [] as $session) {
					$entry = $routes[$session->ingress_proto][(int) $session->ingress_port] ?? null;
					if ($entry !== null) {
						$routeId = $entry['id'];
						$addresses[$routeId][(string) $session->ip] = true;
						if ($routeId > 0) {
							$relays[$routeId - 1]['connected'] = true;
						}
					}
				}
				foreach ($usage as $routeId => &$entry) {
					$entry['log_name'] = \ovpnUsageName((string) $node->name, $routeId === 0 ? '' : $entry['name']);
					$entry['online'] = count($addresses[$routeId] ?? []);
				}
				unset($entry);
			}

			$list[] = [
				'id'     => (int) $node->id,
				'name'   => htmlspecialchars((string) $node->name, ENT_QUOTES, 'UTF-8'),
				'live'   => self::ovpnLive($node, $protos),
				// more than one: the default file carries both, and each has its own
				'protos' => $protos,
				'relays' => $relays,
				'primary' => $primary,
				'rate'   => (float) $node->rate,
				'usage'  => $usage,
			];
		}

		return $list;
	}

	/* keep in step with ovpnListen() / ovpnOffered() in app/Patch/Ovpn.php */
	private static function ovpnOffered($node)
	{
		$running = [];
		$listen = json_decode((string) (isset($node->listen_json) ? $node->listen_json : ''), true);

		if (is_array($listen) && $listen !== []) {
			foreach (['udp', 'tcp'] as $proto) {
				if (isset($listen[$proto])) {
					$running[] = $proto;
				}
			}
		} else {
			$running[] = strpos(strtolower((string) (isset($node->proto) ? $node->proto : 'udp')), 'tcp') === 0 ? 'tcp' : 'udp';
		}

		$offer = isset($node->offer) ? (string) $node->offer : '';
		$wanted = in_array($offer, ['udp', 'tcp'], true) ? [$offer] : ['udp', 'tcp'];

		return array_values(array_filter(['udp', 'tcp'], function ($proto) use ($running, $wanted) {
			return in_array($proto, $running, true) && in_array($proto, $wanted, true);
		}));
	}

	/* keep in step with ovpnNodeLive() in app/Patch/Ovpn.php */
	private static function ovpnLive($node, $offered)
	{
		if ((int) $node->heartbeat <= time() - 180) {
			return false;
		}

		$up = json_decode((string) (isset($node->up_json) ? $node->up_json : ''), true);

		if (!is_array($up) || $up === []) {
			return true;
		}

		foreach ($offered as $proto) {
			if (!isset($up[$proto]) || !empty($up[$proto])) {
				return true;
			}
		}

		return false;
	}

	public function ovpnEnabled()
	{
		return count($this->ovpnNodes()) > 0;
	}

	public function ovpnLogin()
	{
		return 'u' . (int) $this->id;
	}

	/* keep in step with ovpnPassword() in app/Patch/Ovpn.php */
	public function ovpnPassword()
	{
		$secret = self::ovpnSetting('ovpn_secret');
		$uuid = strtolower(trim((string) $this->uuid));

		if ($secret === '' || $uuid === '') {
			return '';
		}

		$alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
		$raw = hash_hmac('sha256', (int) $this->id . ':' . $uuid, $secret, true);
		$out = '';

		for ($i = 0; $i < 12; $i++) {
			$out .= $alphabet[ord($raw[$i]) % strlen($alphabet)];
		}

		return $out;
	}

	/* ------------------------------------------------------------------
	 * WireGuard servers on the same subscription - app/Patch/Wg.php
	 * ------------------------------------------------------------------ */

	private static $wgRows = null;

	private static function wgSetting($name)
	{
		try {
			return (string) DB::connection('default')->table('settings')->where('name', $name)->value('value');
		} catch (\Throwable $e) {
			return '';
		}
	}

	/* the WireGuard servers this account can download a file for */
	public function wgNodes()
	{
		require_once dirname(__DIR__, 2) . '/Patch/Vpn.php';

		if (self::$wgRows === null) {
			self::$wgRows = [];

			if (self::wgSetting('wg_enabled') === '1') {
				try {
					self::$wgRows = DB::connection('default')->table('wg_node')
						->where('enabled', 1)
						->orderBy('sort', 'asc')->orderBy('id', 'asc')
						->get()
						->all();
				} catch (\Throwable $e) {
					self::$wgRows = [];
				}
			}
		}

		$group = (int) $this->server_group;
		$list = [];

		foreach (self::$wgRows as $node) {
			$routes = \vpnWireGuardRoutes((array) $node);
			// its agent has not reported in yet, or the panel cannot derive a key
			if ($routes === [] || trim((string) $node->pubkey) === '') {
				continue;
			}

			$groups = array_values(array_filter(array_map('intval', explode(',', (string) $node->allowed_groups))));

			$userGroups = [$group];
			if (!empty($this->user_group)) {
				foreach (explode(',', (string) $this->user_group) as $g) {
					$gid = (int) trim($g);
					if ($gid > 0) {
						$userGroups[] = $gid;
					}
				}
			}

			if ($groups === [] || array_intersect($userGroups, $groups) === []) {
				continue;
			}

			$list[] = [
				'id'     => (int) $node->id,
				'name'   => htmlspecialchars((string) $node->name, ENT_QUOTES, 'UTF-8'),
				'live'   => (int) $node->heartbeat > time() - 180,
				'routes' => \vpnWireGuardAlternatives($routes),
			];
		}

		return $list;
	}

	public function wgEnabled()
	{
		return count($this->wgNodes()) > 0;
	}

	/* WireGuard has no login; this account's name is only shown on the card */
	public function wgLogin()
	{
		return 'u' . (int) $this->id;
	}

	public function wgDevices()
	{
		require_once dirname(__DIR__, 2) . '/Patch/Wg.php';
		return wgUserDevices((int) $this->id, (string) $this->uuid);
	}

	public function wgDeviceLimit()
	{
		require_once dirname(__DIR__, 2) . '/Patch/Wg.php';
		return wgUserLimit($this->toArray());
	}

	/*
	 * The account's public key, which is what the node's agent reports its peers
	 * by. '' when the panel is missing the sodium extension, or when wg_secret
	 * is not set - the card then says why instead of offering a file that
	 * cannot work. Keep in step with wgPublicKey() in app/Patch/Wg.php.
	 */
	public function wgPublicKey()
	{
		$secret = self::wgSetting('wg_secret');
		$uuid = strtolower(trim((string) $this->uuid));

		if ($secret === '' || $uuid === ''
			|| !function_exists('sodium_crypto_box_secretkey')) {
			return '';
		}

		$known = '';
		try {
			$found = DB::connection('default')->table('wg_credential')
				->where('userid', (int) $this->id)
				->value('pubkey');
			$known = !empty($found) ? (string) $found : '';
		} catch (\Throwable $e) {
			// no table yet: carry on and derive it
		}

		// the same derivation wgPrivateKey() / wgPublicKey() in app/Patch/Wg.php
		// take, so the card and the file can never disagree
		$scalar = hash_hmac('sha256', 'key:' . (int) $this->id . ':' . $uuid, $secret, true);
		$scalar[0] = chr(ord($scalar[0]) & 248);
		$scalar[31] = chr((ord($scalar[31]) & 127) | 64);
		$key = sodium_bin2base64(
			sodium_crypto_scalarmult($scalar, "\x09" . str_repeat("\0", 31)),
			SODIUM_BASE64_VARIANT_ORIGINAL);

		try {
			// a stored key can be stale: resetting the subscription link
			// changes the uuid and the key that is derived from it. This card
			// must show the fresh key the next file will carry, so replace the
			// old one and drop the dead key's sessions - the same repair
			// wgPublicKey() in app/Patch/Wg.php does on the file path.
			if (!empty($known) && $known !== $key) {
				DB::connection('default')->table('wg_credential')
					->where('userid', (int) $this->id)
					->where('pubkey', $known)
					->update([
						'pubkey'   => $key,
						'nodeid'   => null,
						'address'  => null,
						'updated'  => time(),
					]);
				DB::connection('default')->table('wg_session')
					->where('pubkey', $known)
					->delete();
			} else {
				DB::connection('default')->table('wg_credential')->insert([
					'userid'   => (int) $this->id,
					'pubkey'   => $key,
					'updated'  => time(),
				]);
			}
		} catch (\Throwable $e) {
			// the key is still good for this page; it is written next time
		}

		return $key;
	}

	/* ------------------------------------------------------------------
	 * Pay-as-you-go wallet - app/Jobs/PaygJob.php
	 * ------------------------------------------------------------------ */

	/*
	 * Per-request caches. Static on purpose: an Eloquent model keeps its data in
	 * attributes, and a plain property on it is one more thing to go wrong.
	 */
	private static $paygRows = [];

	private static $paygSettings = null;

	private static function paygSetting($name, $fallback)
	{
		if (self::$paygSettings === null) {
			try {
				self::$paygSettings = DB::connection('default')->table('settings')
					->whereIn('name', ['payg_enabled', 'payg_show_toman', 'payg_default_price',
						'commission_wallet_enabled', 'commission_destination', 'commission_user_choice',
						'commission_user_options'])
					->pluck('value', 'name')->all();
			} catch (\Throwable $e) {
				self::$paygSettings = [];
			}
		}

		$value = self::$paygSettings[$name] ?? null;

		return $value === null || $value === '' ? $fallback : (string) $value;
	}

	public function paygEnabled()
	{
		return self::paygSetting('payg_enabled', '0') === '1';
	}

	public function paygWallet()
	{
		$id = (int) $this->id;

		if (!array_key_exists($id, self::$paygRows)) {
			try {
				self::$paygRows[$id] = DB::connection('default')->table('payg_wallet')
					->where('userid', $id)->first();
			} catch (\Throwable $e) {
				self::$paygRows[$id] = null;
			}
		}

		return self::$paygRows[$id];
	}

	/* plan, balance (the wallet pays) or empty (it paid until it ran dry) */
	public function paygMode()
	{
		$wallet = $this->paygWallet();

		return $wallet ? (string) $wallet->mode : 'plan';
	}

	public function paygOnBalance()
	{
		return $this->paygMode() !== 'plan';
	}

	public function paygBalance()
	{
		$wallet = $this->paygWallet();

		return $wallet ? (float) $wallet->balance : 0.0;
	}

	/* the balance in the unit customers see - toman unless the admin chose rial */
	public function paygToman()
	{
		return self::paygSetting('payg_show_toman', '0') === '1';
	}

	public function paygBalanceShown()
	{
		$balance = $this->paygBalance();

		return number_format(round($this->paygToman() ? $balance / 10 : $balance));
	}

	/*
	 * What the balance buys at the dearest enabled server, in GB, the same sum
	 * PaygJob grants as quota. Null when every server is free.
	 */
	public function paygHeadroomGb()
	{
		$max = (float) self::paygSetting('payg_default_price', '0');

		try {
			$custom = DB::connection('default')->table('payg_rate')
				->join('servers', 'servers.id', '=', 'payg_rate.serverid')
				->where('servers.status', 1)
				->max('payg_rate.price');
			$max = max($max, (float) $custom);
		} catch (\Throwable $e) {
		}

		// OpenVPN servers are priced under 900000 + node id (app/Patch/Ovpn.php)
		try {
			$custom = DB::connection('default')->table('payg_rate')
				->join('ovpn_node', DB::raw('900000 + ovpn_node.id'), '=', 'payg_rate.serverid')
				->where('ovpn_node.enabled', 1)
				->max('payg_rate.price');
			$max = max($max, (float) $custom);
		} catch (\Throwable $e) {
		}

		if ($max <= 0) {
			return null;
		}

		return round(max(0.0, $this->paygBalance()) / $max, 1);
	}

	/* English-formatted balance (toman/rial with comma thousands separator) */
	public function paygBalanceEn()
	{
		$balance = $this->paygBalance();
		$shown = $this->paygToman() ? $balance / 10 : $balance;
		return number_format(round($shown), 0, '.', ',');
	}

	/* English-formatted GB (with dot decimal) */
	public function paygGbEn()
	{
		$gb = $this->paygHeadroomGb();
		return $gb !== null ? number_format($gb, 1, '.', ',') : 'unlimited';
	}

	/* messages from the billing job not shown yet */
	public function paygUnseen()
	{
		try {
			return (int) DB::connection('default')->table('payg_notice')
				->where('userid', $this->id)->where('seen', 0)->count();
		} catch (\Throwable $e) {
			return 0;
		}
	}

	public function commissionWalletEnabled()
	{
		return self::paygSetting('commission_wallet_enabled', '0') === '1';
	}

	/* referral commission kept apart from money, for subscription plans only */
	public function commissionWalletBalance()
	{
		try {
			return (float) DB::connection('default')->table('commission_wallet')
				->where('userid', $this->id)->value('balance');
		} catch (\Throwable $e) {
			return 0.0;
		}
	}

	/* ------------------------------------------------------------------
	 * Where a new commission lands: payout | money | wallet.
	 *
	 * The admin picks the default in the affiliate page; the customer may
	 * override it only while the admin's "let them choose" switch is on.
	 * With no default stored, the routing the panel shipped with applies
	 * (wallet when that feature is on, otherwise cash for an active account
	 * and money for everybody else).
	 * ------------------------------------------------------------------ */

	public function commissionDestinationDefault()
	{
		$value = (string) self::paygSetting('commission_destination', '');

		if (in_array($value, ['payout', 'money', 'wallet'], true)) {
			if ($value === 'wallet' && !$this->commissionWalletEnabled()) {
				return 'money';
			}

			return $value;
		}

		if ($this->commissionWalletEnabled()) {
			return 'wallet';
		}

		return $this->planIsActive() && $this->hasContinuousSubscription() ? 'payout' : 'money';
	}

	public function commissionChoiceEnabled()
	{
		return self::paygSetting('commission_user_choice', '0') === '1'
			&& count($this->commissionAvailableOptions()) > 0;
	}

	/* the destinations the admin lets the customer pick from */
	public function commissionUserOptions()
	{
		$raw = (string) self::paygSetting('commission_user_options', '');
		$options = [];

		foreach (explode(',', $raw) as $value) {
			$value = trim($value);
			if (in_array($value, ['payout', 'money', 'wallet'], true) && !in_array($value, $options, true)) {
				$options[] = $value;
			}
		}

		// nothing stored yet: the three choices, as before
		return count($options) > 0 ? $options : ['payout', 'money', 'wallet'];
	}

	/* the same list with options that are unusable right now removed */
	public function commissionAvailableOptions()
	{
		$options = $this->commissionUserOptions();

		if (!$this->commissionWalletEnabled()) {
			$options = array_values(array_filter($options, function ($value) {
				return $value !== 'wallet';
			}));
		}

		return $options;
	}

	/* the customer's own pick, empty when they have not chosen */
	public function commissionDestinationChoice()
	{
		try {
			$value = (string) DB::connection('default')->table('commission_pref')
				->where('userid', $this->id)->value('destination');
		} catch (\Throwable $e) {
			return '';
		}

		return in_array($value, ['payout', 'money', 'wallet'], true) ? $value : '';
	}

	/* where the next commission actually lands */
	public function commissionDestination()
	{
		$destination = $this->commissionDestinationDefault();

		if ($this->commissionChoiceEnabled()) {
			$choice = $this->commissionDestinationChoice();
			if ($choice !== '' && in_array($choice, $this->commissionAvailableOptions(), true)) {
				$destination = $choice;
			}
		}

		if ($destination === 'wallet' && !$this->commissionWalletEnabled()) {
			return 'money';
		}

		return $destination;
	}

	/* ------------------------------------------------------------------
	 * Referral commission paid straight into the wallet.
	 * ------------------------------------------------------------------ */

	/* commission that went into the spendable wallet */
	public function commissionCredited()
	{
		try {
			return (float) CommissionLog::where('userid', $this->id)
				->where('destination', 'wallet')->sum('amount');
		} catch (\Throwable $e) {
			return 0;
		}
	}

	/* commission left in the withdrawable pot because the account qualifies for cash */
	public function commissionWithdrawable()
	{
		try {
			return (float) CommissionLog::where('userid', $this->id)
				->where('destination', 'payout')->sum('amount');
		} catch (\Throwable $e) {
			return 0;
		}
	}

	public function commissionTotalEarned()
	{
		try {
			return (float) CommissionLog::where('userid', $this->id)->sum('amount');
		} catch (\Throwable $e) {
			return 0;
		}
	}

	/*
	 * Wallet money that did not come from commission - manual top-ups, refunds
	 * and the like. Shown next to the commission figure so the two are never
	 * confused with each other.
	 */
	public function walletTopUp()
	{
		$rest = (float) $this->money - $this->commissionCredited();
		return $rest > 0 ? $rest : 0;
	}

	public function commissionHistory($limit = 30)
	{
		try {
			return CommissionLog::where('userid', $this->id)
				->orderBy('id', 'desc')->limit($limit)->get();
		} catch (\Throwable $e) {
			return [];
		}
	}

	/*
	 * Credits the visitor has not been told about yet. Reading them marks them as
	 * seen, so the popup fires once per payment on whatever device gets there
	 * first - there is no route available to acknowledge it from the browser.
	 */
	public function newCommissions()
	{
		try {
			$rows = CommissionLog::where('userid', $this->id)->where('seen', 0)
				->orderBy('id', 'desc')->limit(5)->get();

			// An admin looking at someone else's portal sets $_SESSION['adminview'];
			// they still see the popup as a preview, but it stays unread so the
			// person it belongs to gets it too.
			$preview = !empty($_SESSION['adminview']);

			if (count($rows) > 0 && !$preview) {
				CommissionLog::where('userid', $this->id)->where('seen', 0)
					->update(['seen' => 1]);
			}

			return $rows;
		} catch (\Throwable $e) {
			return [];
		}
	}

	/*
	 * Which referred account produced how much commission - the money view the
	 * affiliate page shows, straight from the affiliate ledger.
	 */
	public function commissionByReferral($limit = 50)
	{
		try {
			return DB::connection('default')->table('affiliate')
				->selectRaw('userid, MAX(username) AS username, COUNT(*) AS purchases, SUM(ref_get) AS total, MAX(datetime) AS last_at')
				->where('ref_by', $this->id)
				->groupBy('userid')
				->orderByRaw('SUM(ref_get) DESC')
				->limit($limit)
				->get();
		} catch (\Throwable $e) {
			return [];
		}
	}

	/*
	 * How many accounts signed up through this user's invite link - the invite
	 * popup shows it so the nudge talks about the visitor's own numbers.
	 */
	public function referralCount()
	{
		try {
			return (int) self::where('ref_by', $this->id)->count();
		} catch (\Throwable $e) {
			return 0;
		}
	}

	/*
	 * The visitor's own invite numbers, for the invite popup and the affiliate
	 * page to talk about: who they brought in, who bought, what it earned, and
	 * what the ones who have not bought yet would bring. `per_buy` is the real
	 * average commission of one purchase over the last 90 days (falling back to
	 * the commission rate on the average paid amount), so the estimate follows
	 * actual prices instead of a made-up figure. `ask` is the handful of idle
	 * referrals the estimate is phrased around - five, or fewer if that is all.
	 */
	public function inviteInsight()
	{
		static $perBuy = null;

		$out = ['invited' => 0, 'buyers' => 0, 'earned' => 0.0, 'idle' => 0, 'per_buy' => 0.0, 'ask' => 0, 'potential' => 0.0];

		try {
			$out['invited'] = $this->referralCount();

			$mine = DB::connection('default')->table('affiliate')->where('ref_by', $this->id)
				->selectRaw('COUNT(DISTINCT userid) AS buyers, COALESCE(SUM(ref_get), 0) AS earned')
				->first();
			$out['buyers'] = (int) ($mine ? $mine->buyers : 0);
			$out['earned'] = (float) ($mine ? $mine->earned : 0);

			if ($perBuy === null) {
				$avg = DB::connection('default')->table('affiliate')
					->where('datetime', '>', time() - 90 * 86400)
					->selectRaw('AVG(ref_get) AS per_buy, AVG(paid_amount) AS paid')
					->first();
				$perBuy = (float) ($avg ? $avg->per_buy : 0);
				if ($perBuy <= 0 && $avg && $avg->paid > 0) {
					$rate = (float) (new \App\Provider\ConfigProvider)->get('commission');
					$perBuy = $avg->paid * $rate / 100;
				}
			}
			$out['per_buy'] = $perBuy;

			$out['idle'] = max(0, $out['invited'] - $out['buyers']);
			$out['ask'] = min(5, $out['idle']);
			$out['potential'] = $out['ask'] * $perBuy;
		} catch (\Throwable $e) {
		}

		return $out;
	}

	/*
	 * Telegram gifts (bot link, channel) this account has not been shown yet,
	 * for the congratulation popup on the dashboard. Reading them marks them
	 * seen - except for an admin previewing someone's portal, same as
	 * newCommissions(). Each row: source (bind|channel), kind (gb|free), gb, days.
	 */
	public function newGifts()
	{
		$out = [];

		try {
			$preview = !empty($_SESSION['adminview']);

			foreach (['bind' => 'tgbind_log', 'channel' => 'tgjoin_log'] as $source => $table) {
				$rows = DB::table($table)->where('userid', $this->id)->where('seen', 0)
					->whereIn('kind', ['gb', 'free'])->get();

				foreach ($rows as $row) {
					$out[] = [
						'source' => $source,
						'kind'   => $row->kind,
						'gb'     => (float) $row->gb,
						'mb'     => (int) round((float) $row->gb * 1024),
						'days'   => isset($row->days) ? (int) $row->days : 0,
					];
				}

				if (count($rows) > 0 && !$preview) {
					DB::table($table)->where('userid', $this->id)->where('seen', 0)->update(['seen' => 1]);
				}
			}
		} catch (\Throwable $e) {
			// the tables or the seen column do not exist before TgJoinJob's first run
		}

		// a prize won with a promoted plan (PromoJob)
		try {
			$rows = DB::table('promo_log')
				->leftJoin('package', 'package.id', '=', 'promo_log.packageid')
				->where('promo_log.userid', $this->id)->where('promo_log.seen', 0)
				->where('promo_log.applied', 1)->whereIn('promo_log.prize_kind', ['gb', 'days'])
				->select('promo_log.id', 'promo_log.prize_kind', 'promo_log.prize_amount', 'package.name')
				->get();

			foreach ($rows as $row) {
				$out[] = [
					'source' => 'promo',
					'kind'   => $row->prize_kind,
					'gb'     => $row->prize_kind === 'gb' ? (float) $row->prize_amount : 0,
					'mb'     => $row->prize_kind === 'gb' ? (int) $row->prize_amount * 1024 : 0,
					'days'   => $row->prize_kind === 'days' ? (int) $row->prize_amount : 0,
					'plan'   => (string) $row->name,
				];
			}

			if (count($rows) > 0 && empty($_SESSION['adminview'])) {
				DB::table('promo_log')->whereIn('id', $rows->pluck('id')->all())->update(['seen' => 1]);
			}
		} catch (\Throwable $e) {
			// promo_log or its seen column is created by PromoJob's first run
		}

		return $out;
	}

	/*
	 * ------------------------------------------------------------------
	 * Prizes won with a promoted plan (PromoJob, promo_log)
	 * ------------------------------------------------------------------
	 * The prizes that belong to the running subscription: those drawn for
	 * orders paid since the last subscription purchase. A renewal starts a new
	 * plan, and the prize of the old one is gone with its traffic.
	 */
	private $promoPrizeCache = null;

	public function promoPrize()
	{
		if ($this->promoPrizeCache !== null) {
			return $this->promoPrizeCache;
		}

		$prize = ['gb' => 0, 'days' => 0];

		try {
			if ($this->planIsActive()) {
				$since = (int) DB::table('orders')->where('userid', $this->id)->where('status', 1)
					->where('packagetype', 2)->max('pay_date');

				$rows = DB::table('promo_log')
					->join('orders', 'orders.id', '=', 'promo_log.orderid')
					->where('promo_log.userid', $this->id)
					->where('promo_log.applied', 1)
					->where('orders.pay_date', '>=', $since)
					->selectRaw('promo_log.prize_kind AS kind, SUM(promo_log.prize_amount) AS amount')
					->groupBy('promo_log.prize_kind')
					->get();

				foreach ($rows as $row) {
					if ($row->kind === 'gb' || $row->kind === 'days') {
						$prize[$row->kind] = (int) $row->amount;
					}
				}
			}
		} catch (\Throwable $e) {
			// promo_log is created by PromoJob's first run
		}

		return $this->promoPrizeCache = $prize;
	}

	/* prize traffic still unused: usage eats the prize first, then the plan's own */
	public function promoPrizeLeftBytes()
	{
		$prize = (float) $this->promoPrize()['gb'] * 1073741824;

		return max(0, $prize - ((float) $this->u + (float) $this->d));
	}

	public function promoPrizeLeft()
	{
		return (new Helpers)->trafficConvert($this->promoPrizeLeftBytes());
	}

	/* the plan's own traffic still unused, the prize not counted */
	public function promoPlanLeft()
	{
		$prize = (float) $this->promoPrize()['gb'] * 1073741824;
		$used = (float) $this->u + (float) $this->d;

		return (new Helpers)->trafficConvert(max(0, (float) $this->transfer_enable - max($used, $prize)));
	}

	public function promoPrizeLeftPercent()
	{
		if ((float) $this->transfer_enable <= 0) {
			return 0;
		}

		return round($this->promoPrizeLeftBytes() / (float) $this->transfer_enable * 100, 1);
	}

	/*
	 * A prize is on its way: a paid order on a plan whose running promotion has
	 * a prize, in the last half hour, not drawn yet. The dashboard shows a
	 * "being drawn" note and keeps asking until it lands.
	 */
	public function promoPrizePending()
	{
		try {
			$now = time();
			$starts = [];
			foreach (Package::promoMap() as $id => $entry) {
				$start = (int) ($entry['started_at'] ?? 0);
				if ($start <= 0 || $start > $now || empty($entry['prize']['on'])) {
					continue;
				}
				$entry['packageid'] = (int) $id;
				if (Package::promoRunning($entry, $now)) {
					$starts[(int) $id] = $start;
				}
			}

			if (!$starts) {
				return false;
			}

			// Match each payment to its own campaign, including after a relaunch.
			$orders = DB::table('orders')
				->leftJoin('promo_log', 'promo_log.orderid', '=', 'orders.id')
				->where('orders.userid', $this->id)
				->where('orders.status', 1)
				->whereIn('orders.packageid', array_keys($starts))
				->whereBetween('orders.pay_date', [$now - 1800, $now])
				->whereNull('promo_log.id')
				->get(['orders.packageid', 'orders.pay_date']);

			foreach ($orders as $order) {
				if ((int) $order->pay_date >= $starts[(int) $order->packageid]) {
					return true;
				}
			}
			return false;
		} catch (\Throwable $e) {
			return false;
		}
	}

	/*
	 * Traffic left on the plan in GB, one decimal, for the gift popup.
	 */
	public function giftTrafficLeftMb()
	{
		return (int) round(max(0, (float) $this->transfer_enable - (float) $this->u - (float) $this->d) / 1048576);
	}

	public function giftTrafficLeft()
	{
		$left = max(0, ((float) $this->transfer_enable - (float) $this->u - (float) $this->d) / 1073741824);
		return rtrim(rtrim(number_format($left, 1, '.', ''), '0'), '.');
	}

	/*
	 * Whether linking the bot would earn this account the one-time gift (see
	 * TgJoinJob::bindGifts): switched on, not linked yet, never gifted or
	 * marked existing, a running plan and at least one paid order.
	 */
	public function tgBindGiftOpen()
	{
		try {
			if ((int) $this->telegram_id > 0 || !$this->planIsActive()
				|| Settings::where('name', 'tgbind_gift')->value('value') != 1) {
				return false;
			}

			return !DB::table('tgbind_log')->where('userid', $this->id)->exists()
				&& DB::table('orders')->where('userid', $this->id)->where('status', 1)->exists();
		} catch (\Throwable $e) {
			return false;
		}
	}

	public function telegramInvitations()
	{
		$result = ['channel' => false, 'bot' => $this->tgBindGiftOpen(), 'link' => ''];
		try {
			$settings = Settings::whereIn('name', ['tgjoin_channel_id', 'tgjoin_link', 'telegramtoken'])
				->pluck('value', 'name');
			$result['link'] = trim((string) ($settings['tgjoin_link'] ?? ''));
			$channel = trim((string) ($settings['tgjoin_channel_id'] ?? ''));
			if ($channel === '' || $result['link'] === '') {
				return $result;
			}
			if ((int) $this->telegram_id <= 0) {
				return $result;
			}
			$token = trim((string) ($settings['telegramtoken'] ?? ''));
			if ($token === '') {
				return $result;
			}
			$curl = curl_init('https://api.telegram.org/bot' . $token . '/getChatMember');
			curl_setopt_array($curl, [
				CURLOPT_POST => true,
				CURLOPT_POSTFIELDS => http_build_query(['chat_id' => $channel, 'user_id' => $this->telegram_id]),
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_CONNECTTIMEOUT => 2,
				CURLOPT_TIMEOUT => 3,
			]);
			$reply = json_decode((string) curl_exec($curl), true);
			curl_close($curl);
			if (!empty($reply['ok'])) {
				$member = $reply['result'];
				$status = $member['status'] ?? '';
				$result['channel'] = in_array($status, ['left', 'kicked'], true)
					|| ($status === 'restricted' && empty($member['is_member']));
			}
		} catch (\Throwable $e) {
			// Unknown channel membership must not invite a known member by mistake.
		}
		return $result;
	}


	/*
	 * The Telegram channel gift as the dashboard shows it (see TgJoinJob).
	 * state: off | done (gifted, or closed as an existing member) | link (no
	 * Telegram linked) | join. `free` says which gift is on offer: a free plan
	 * when there is no running subscription, otherwise gigabytes.
	 */
	public function tgJoin()
	{
		$off = ['state' => 'off'];

		try {
			$rows = Settings::whereIn('name', ['tgjoin_channel_id', 'tgjoin_link'])
				->pluck('value', 'name');

			if (trim((string) ($rows['tgjoin_channel_id'] ?? '')) === '' || trim((string) ($rows['tgjoin_link'] ?? '')) === '') {
				return $off;
			}

			$done = DB::table('tgjoin_log')->where('userid', $this->id)
				->orWhere(function ($q) {
					$q->where('telegram_id', '>', 0)->where('telegram_id', (int) $this->telegram_id);
				})->exists();

			if ($done) {
				$state = 'done';
			} elseif ((int) $this->telegram_id <= 0) {
				$state = 'link';
			} else {
				$state = 'join';
			}

			return [
				'state' => $state,
				'link'  => trim($rows['tgjoin_link']),
				'free'  => !$this->planIsActive(),
			];
		} catch (\Throwable $e) {
			// tgjoin_log does not exist until the job's first run
			return $off;
		}
	}

	/*
	 * The payout controller enforces `payoutlimit` server side, so the figure the
	 * page shows has to be that one - a second, display-only minimum would just
	 * disagree with the error the visitor gets back.
	 */
	public function minWithdrawal()
	{
		$config = new \App\Provider\ConfigProvider;

		$limit = (float) $config->get('payoutlimit');
		if ($limit > 0) {
			return $limit;
		}

		return (float) $config->get('min_withdrawal');
	}

	/*
	 * Cash withdrawal is only offered once the withdrawable balance clears the
	 * configured floor - anything below that just makes work for support.
	 */
	public function canWithdraw()
	{
		if ((float) $this->payout_balance <= 0) {
			return false;
		}

		return $this->withdrawBlockReason() === '';
	}

	public function withdrawalShortfall()
	{
		$missing = $this->minWithdrawal() - (float) $this->payout_balance;
		return $missing > 0 ? $missing : 0;
	}

	/* ------------------------------------------------------------------
	 * Cash withdrawal eligibility.
	 *
	 * Commission always lands in the wallet and can always be spent inside the
	 * panel. Paying it out as cash is the restricted path: the account has to be
	 * a current customer, not somebody who bought once two years ago and came
	 * back only to collect.
	 * ------------------------------------------------------------------ */

	public function withdrawMaxGapDays()
	{
		$days = (int) (new \App\Provider\ConfigProvider)->get('withdraw_max_gap_days');
		return $days > 0 ? $days : 90;
	}

	/*
	 * Days the account sat without a subscription between the current one and the
	 * one before it. null when there is no earlier subscription to compare with.
	 */
	public function subscriptionGapDays()
	{
		$orders = Order::where('userid', $this->id)
			->where('status', 1)
			->where('packagetype', 2)
			->orderBy('pay_date', 'desc')
			->limit(2)
			->get();

		if (count($orders) < 2) {
			return null;
		}

		$gap = (int) $orders[0]->pay_date - (int) $orders[1]->expire;

		return $gap > 0 ? (int) floor($gap / 86400) : 0;
	}

	public function hasContinuousSubscription()
	{
		$gap = $this->subscriptionGapDays();

		if ($gap === null) {
			return true;
		}

		return $gap <= $this->withdrawMaxGapDays();
	}

	/*
	 * Empty string when the visitor may withdraw, otherwise the rule that blocks
	 * them - the template turns it into a message.
	 */
	public function withdrawBlockReason()
	{
		if (!$this->planIsActive()) {
			return 'inactive';
		}

		if (!$this->hasContinuousSubscription()) {
			return 'gap';
		}

		if ((float) $this->payout_balance < $this->minWithdrawal()) {
			return 'amount';
		}

		return '';
	}

    public function isAbleToCheckin()
    {
		if($this->last_check_in == null || $this->last_check_in == ""){
			return true;
		}elseif(date('Ymd') !== date('Ymd', $this->last_check_in) && (new Order)->getSubsciption($this->id)){
			return true;
		}
        return false;
    }	

    public function TGCheckin()
    { 
		$return = [];
		$translate =  new \App\Library\Localization\Localization;
		
		if($this->expire_in < date('Y-m-d H:i:s', time())){
			$return['msg'] = $translate->get('NoActivePlan');
			$return['ret'] = 0;
			$return['ok'] = false;
		}elseif(date('Ymd') === date('Ymd', $this->last_check_in)){
			$return['msg'] = $translate->get('CheckedIn');
			$return['ret'] = 0;
			$return['ok'] = false;
		}elseif(!in_array($this->server_group, explode(',', (new \App\Provider\ConfigProvider)->get('CheckInGroup')))){
			$return['msg'] = $translate->get('CheckedNotAllowed');
			$return['ret'] = 0;
			$return['ok'] = false;
		}else{
			switch((new \App\Provider\ConfigProvider)->get('checkinType')){
				case 1:
					$data = random_int((int) (new \App\Provider\ConfigProvider)->get('checkinDataMin'), (int) (new \App\Provider\ConfigProvider)->get('checkinDataMax'));
					$this->transfer_enable += (new Helpers)->toMB($data);
					$return['msg'] =  str_replace(['%data%'], [$data], $translate->get('CheckInDataSuccess'));
					break;
				case 2: 
					$days = mt_rand((int) (new \App\Provider\ConfigProvider)->get('checkinDaysMin'), (int) (new \App\Provider\ConfigProvider)->get('checkinDaysMax'))/10;
					$time = strtotime($this->expire_in) + (86400 * $days);
					$this->expire_in = date('Y-m-d H:i:s', $time);
					$return['msg'] =  str_replace(['%days%'], [$days], $translate->get('CheckInDaySuccess'));
					break;
				case 3:
					$data = random_int ((int) (new \App\Provider\ConfigProvider)->get('checkinDataMin'), (int) (new \App\Provider\ConfigProvider)->get('checkinDataMax'));
					$days = mt_rand((int) (new \App\Provider\ConfigProvider)->get('checkinDaysMin'), (int) (new \App\Provider\ConfigProvider)->get('checkinDaysMax'))/10;
					$this->transfer_enable += (new Helpers)->toMB($data);
					$time = strtotime($this->expire_in) + (86400 * $days);
					$this->expire_in = date('Y-m-d H:i:s', $time);
					$return['msg'] = str_replace(['%days%','%data%' ], [$days, $data], $translate->get('CheckInSuccess'));
					break;
			}
			
			$this->last_check_in = time();
			$this->save();
			
			$return['ret'] = 1;
			$return['ok'] = true;
		}
        return $return;
    }	
}
