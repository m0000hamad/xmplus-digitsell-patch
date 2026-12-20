<?php
namespace App\Jobs;

use App\Http\Models\User;
use App\Provider\ConfigProvider;
use Illuminate\Database\Capsule\Manager as DB;

/*
 * Pays referral commission straight into the referrer's wallet.
 *
 * Before this job existed the commission only piled up in user.payout_balance and
 * somebody had to approve a withdrawal by hand. Now every new row in `affiliate`
 * is moved into user.money within a minute and written to commission_log, which
 * is what the dashboard popup and the commission history read.
 *
 * The money is MOVED, not added: payout_balance already holds it, so crediting
 * the wallet without deducting there would pay the same commission twice.
 */
class CommissionJob
{
	/* settings key holding the highest affiliate row already paid out */
	const WATERMARK = 'commission_last_affiliate_id';

	public function dispatch()
	{
		ini_set('memory_limit', '-1');

		$this->createTable();
        $this->directCampaigns();

		$config = new ConfigProvider;
		$last = (int) $config->get(self::WATERMARK);

		$rows = DB::connection('default')->table('affiliate')
			->where('id', '>', $last)
			->orderBy('id')
			->limit(500)
			->get();

		if (count($rows) === 0) {
			return 0;
		}

		$paid = 0;
		$highest = $last;

		$retry = false;
        foreach ($rows as $row) {
            try {
                if ($this->credit($row)) $paid++;
                if (!$retry) $highest = max($highest,(int)$row->id);
            } catch (\Throwable $e) {
                $retry = true;
                error_log('Commission pending for affiliate '.(int)$row->id);
            }
		}

		$config->set(self::WATERMARK, $highest);

		return $paid;
	}

	/*
	 * Move one commission row into the referrer's wallet. Returns false when the
	 * row cannot or should not be paid (missing user, zero amount, already done).
	 */
	/*
	 * One commission row. **Where** it lands is the admin's choice (the
	 * affiliate page) or the customer's own pick when the admin allows one:
	 *
	 *   payout -> left in payout_balance, ready to be withdrawn
	 *   money  -> moved into user.money, spendable anywhere in the panel
	 *   wallet -> commission_wallet, spendable on plans only
	 *
	 * Every path is written to commission_log so the dashboard can show it.
	 */
	private function directCampaigns(): void
    {
        $rows=DB::connection('default')->select("SELECT p.orderid,p.inviter AS ref_by,p.amount AS ref_get,
            p.buyer AS userid,u.username,o.packageid AS package_id,NULL AS id
            FROM patch_referral_payment p JOIN orders o ON o.id=p.orderid AND o.status=1
            JOIN user u ON u.id=p.buyer WHERE p.direct_pay=1 AND p.settled IS NULL AND p.amount>0 LIMIT 100");
        foreach ($rows as $row) {
            try { $this->credit($row,true); }
            catch (\Throwable $e) { error_log('Pending campaign order '.(int)$row->orderid); }
        }
    }

    private function credit($row, bool $direct=false)
	{
		$amount = (float) $row->ref_get;
		$userid = (int) $row->ref_by;

		if ($amount < 0 || $userid <= 0) {
			return false;
		}

		$already = DB::connection('default')->table('commission_log')
			->where('affiliate_id', (int) $row->id)->exists();

		if (!$direct && $already) {
			return false;
		}

		$user = User::find($userid);
		if (!$user) {
			return false;
		}

		$route = $user->commissionDestination();

		$connection = DB::connection('default');
		$connection->beginTransaction();

		try {
			$user=$connection->table('user')->where('id',$userid)->lockForUpdate()->first();
            if (!$user) throw new \RuntimeException('Missing referrer');
            $native = $direct ? 0.0 : $amount;
            $campaign = null;
            if ($direct) {
                $campaign=$connection->table('patch_referral_payment')->where('orderid',$row->orderid)
                    ->where('direct_pay',1)->whereNull('settled')->lockForUpdate()->first();
                if (!$campaign) { $connection->rollBack(); return false; }
            } else {
                if ($connection->table('commission_log')->where('affiliate_id',$row->id)->exists()) {
                    $connection->rollBack();
                    return false;
                }
                // Native affiliate records have no guaranteed order ID. Only accept one matching purchase.
                $date=$row->datetime??'';
                $stamp=is_numeric($date) ? (int)$date : (int)strtotime((string)$date);
                $orders=$connection->table('orders')->where('userid',$row->userid)->where('packageid',$row->package_id)
                    ->where('status',1)->where('packagetype',2)->whereBetween('pay_date',[$stamp-120,$stamp+120])
                    ->limit(2)->pluck('id');
                if (count($orders)===1) {
                    $campaign=$connection->table('patch_referral_payment')->where('orderid',$orders[0])
                        ->where('inviter',$userid)->where('buyer',$row->userid)->where('direct_pay',0)
                        ->whereNull('settled')->lockForUpdate()->first();
                }
            }
            if (!$campaign && !$amount) { $connection->rollBack(); return false; }
            if ($campaign) {
                if ($native>0 && round((float)$user->payout_balance,2)<round($native,2)) {
                    throw new \RuntimeException('Native credit not yet available for campaign settlement');
                }
                $amount=(float)$campaign->amount;
                $connection->table('patch_referral_payment')->where('orderid',$campaign->orderid)
                    ->update(['settled'=>time(),'affiliate_id'=>$row->id]);
                if (!$direct) $connection->table('affiliate')->where('id',$row->id)->update(['ref_get'=>$amount]);
            }
            if ($route === 'payout') {
				// the checkout already put it in payout_balance, leave it there
				$destination = 'payout';
				$balance = round((float)$user->payout_balance + $amount - $native,2);
                if ($campaign) $connection->table('user')->where('id',$userid)->update(['payout_balance'=>$balance]);
			} elseif ($route === 'wallet' && $this->separateWallet()) {
				// kept out of user.money: spendable on subscription plans only,
				// through app/Patch/Payg.php (commission.apply)
				$destination = 'wallet';
				$pending = (float) $user->payout_balance - $native;

				$connection->table('user')->where('id', $userid)->update([
					'payout_balance' => $pending > 0 ? $pending : 0,
				]);

				$connection->statement('INSERT IGNORE INTO commission_wallet (userid, updated) VALUES (?, ?)', [$userid, time()]);
				$wallet = $connection->table('commission_wallet')->where('userid', $userid)->lockForUpdate()->first();
				$balance = (float) $wallet->balance + $amount;

				$connection->table('commission_wallet')->where('userid', $userid)->update([
					'balance' => $balance,
					'earned'  => $connection->raw('earned + ' . (float) $amount),
					'updated' => time(),
				]);

				$connection->table('commission_wallet_log')->insert([
					'userid'        => $userid,
					'kind'          => 'commission',
					'ref'           => $direct ? 'campaign:'.$row->orderid : 'affiliate:' . (int) $row->id,
					'amount'        => $amount,
					'balance_after' => $balance,
					'note'          => (string) $row->username,
					'created'       => time(),
				]);
			} else {
				// user.money: spendable anywhere in the panel
				$destination = 'wallet';
				$balance = (float) $user->money + $amount;
				$pending = (float) $user->payout_balance - $native;

				$connection->table('user')->where('id', $userid)->update([
					'money'          => $balance,
					'payout_balance' => $pending > 0 ? $pending : 0,
				]);
			}

			$connection->table('commission_log')->insert([
				'userid'         => $userid,
				'affiliate_id'   => $direct ? null : (int) $row->id,
				'amount'         => $amount,
				'balance_after'  => $balance,
				'buyer_username' => (string) $row->username,
				'package_id'     => $row->package_id,
				'source'         => $campaign ? 'campaign' : 'affiliate',
				'destination'    => $destination,
				'seen'           => 0,
				'datetime'       => time(),
			]);

			$connection->commit();
		} catch (\Throwable $e) {
			$connection->rollBack();
            throw $e;
		}

		return true;
	}

	/* switched on from the admin wallet settings; see app/Jobs/PaygJob.php */
	private function separateWallet()
	{
		try {
			return (new ConfigProvider)->get('commission_wallet_enabled') == 1
				&& DB::connection('default')->getSchemaBuilder()->hasTable('commission_wallet');
		} catch (\Throwable $e) {
			return false;
		}
	}

	/*
	 * One-off transfer of commission that had already piled up before the job
	 * was introduced. $filter narrows who gets it; $dryRun only reports.
	 */
	public function migrate($activeOnly = true, $skipStaff = true, $dryRun = true)
	{
		$this->createTable();

		$query = DB::connection('default')->table('user')->where('payout_balance', '>', 0);

		if ($activeOnly) {
			$query->where('expire_in', '>', date('Y-m-d H:i:s'));
		}
		if ($skipStaff) {
			$query->where('role', 0);
		}

		$users = $query->orderBy('id')->get();

		$report = ['users' => 0, 'total' => 0.0, 'rows' => []];

		foreach ($users as $user) {
			$amount = (float) $user->payout_balance;
			if ($amount <= 0) {
				continue;
			}

			$report['users']++;
			$report['total'] += $amount;
			$report['rows'][] = [
				'id'       => (int) $user->id,
				'username' => (string) $user->username,
				'amount'   => $amount,
			];

			if ($dryRun) {
				continue;
			}

			$connection = DB::connection('default');
			$connection->beginTransaction();

			try {
				$balance = (float) $user->money + $amount;

				$connection->table('user')->where('id', $user->id)->update([
					'money'          => $balance,
					'payout_balance' => 0,
				]);

				$connection->table('commission_log')->insert([
					'userid'         => (int) $user->id,
					'affiliate_id'   => null,
					'amount'         => $amount,
					'balance_after'  => $balance,
					'buyer_username' => '',
					'package_id'     => null,
					'source'         => 'migration',
					'seen'           => 0,
					'datetime'       => time(),
				]);

				$connection->commit();
			} catch (\Throwable $e) {
				$connection->rollBack();
			}
		}

		return $report;
	}

	public function createTable()
	{
		DB::connection('default')->statement("
			CREATE TABLE IF NOT EXISTS `commission_log` (
			  `id` BIGINT(20) NOT NULL AUTO_INCREMENT,
			  `userid` BIGINT(20) NOT NULL,
			  `affiliate_id` BIGINT(20) DEFAULT NULL,
			  `amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
			  `balance_after` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
			  `buyer_username` VARCHAR(300) NOT NULL DEFAULT '',
			  `package_id` INT(11) DEFAULT NULL,
			  `source` VARCHAR(20) NOT NULL DEFAULT 'affiliate',
			  `seen` TINYINT(1) NOT NULL DEFAULT 0,
			  `datetime` BIGINT(20) NOT NULL,
			  PRIMARY KEY (`id`),
			  UNIQUE KEY `uniq_affiliate` (`affiliate_id`),
			  KEY `idx_user_time` (`userid`,`datetime`),
			  KEY `idx_user_seen` (`userid`,`seen`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
		");
	}
}
