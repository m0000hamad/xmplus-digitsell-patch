<?php
namespace App\Jobs;

use App\Helpers\Helpers;
use App\Http\Models\Queue;
use App\Http\Models\User;
use App\Http\Models\Order;
use App\Http\Models\Currency;
use Illuminate\Database\Capsule\Manager;

class UserJob
{
	public $settings;
	
	public $translate;
	
	public function __construct()
    {
		$this->settings  = new \App\Provider\ConfigProvider;
		$this->translate = new \App\Library\Localization\Localization;
	}	
	
	public function genUUID()
	{
		echo 'Resetting all users uuid' . PHP_EOL;
		$users = Manager::table(User::getTableName())->get();
		foreach ($users as $user) {
			Manager::table(User::getTableName())->where('id', $user->id)->update([
				"uuid" => (new Helpers)->gUID(true),
			]);
		}
		echo 'Resetting all users uuid complete' . PHP_EOL;
	}	
	
	/*
	 * One row per user, overwritten at every expiry. Written defensively: a
	 * missing table must never stop the expiry job from running.
	 */
	private function snapshotTraffic($user)
	{
		try {
			Manager::table('timeplan_snapshot')->updateOrInsert(
				['userid' => $user->id],
				[
					'transfer_enable' => $user->transfer_enable,
					'u'               => $user->u,
					'd'               => $user->d,
					'used'            => $user->used,
					'total_data_used' => $user->total_data_used,
					'expire_in'       => $user->expire_in,
					'taken_at'        => time(),
				]
			);
		} catch (\Throwable $error) {
			// nothing to do - the grace-window restore simply has no snapshot
		}
	}

	public function dispatch()
	{
		require_once dirname(__DIR__) . '/Patch/Tehran.php';
		\App\Patch\Tehran::apply();
		ini_set('memory_limit', '-1');
	
		$orders =  Manager::table(Order::getTableName())->where('status', 0)->where("gateway_expire", "<", time())->get();
		if($orders){
			foreach ($orders as $order) {
				Manager::table(Order::getTableName())->where('id', $order->id)->update([
					'status' => -1
				]);
			}
		}
		
		$users =  Manager::table(User::getTableName())->get();
		$now   = date('Y-m-d H:i:s');
		$stamp = time();
		
		foreach ($users as $user) {	
			if($user->currency != $this->settings->get("default_currency")){
				$ex = Manager::table(Currency::getTableName())
					->where('currency', strtoupper($this->settings->get("default_currency")))->first();
			
				Manager::table(User::getTableName())->where('id', $user->id)->update([
					"money" => $user->money * $ex->rate,
					'currency' => $this->settings->get("default_currency")
				]);
			}
			
			if ((strtotime($user->expire_in) < $stamp) && $user->data_expire_cron == 0)
			{
				/*
				 * Claim the wipe against the row as it is now. The list above
				 * is read before the loop, and ReserveJob can start a fresh
				 * plan for this account in the same minute: the stale copy
				 * must not wipe the plan that just replaced the expired one.
				 */
				$claimed = Manager::table(User::getTableName())
					->where('id', $user->id)
					->where('data_expire_cron', 0)
					->where('expire_in', $user->expire_in)
					->where('expire_in', '<', $now)
					->update([
						"transfer_enable" => 0,
						'u' => 0,
						'd' => 0,
						'used' => 0,
						'total_data_used' => 0,
						'data_expire_cron'=> 1
					]);

				if ($claimed > 0) {
					/*
					 * The traffic is about to be wiped. Someone who buys extra
					 * time during the grace window right after expiry paid for
					 * days, not for data, so what they had left is kept here and
					 * put back by bin/timeplans.php - see app/Http/Models/Package.php.
					 */
					$this->snapshotTraffic($user);

					$notification = json_decode($user->notification,true);
				
					if ($this->settings->get('enablenotifications') == 1 && 
						$this->settings->get('maildriver') == 1 && 
						(isset($notification['dataexpire']) && $notification['dataexpire'] == 1) 
					){
						$subject  = $this->settings->get('appName') . " - " . $this->translate->get('ExpireNotice');					
						$array = [
							'username' => $user->username,
						] + \App\Patch\EmailAction::fields('/portal/plans', 'خرید یا تمدید اشتراک');

						Queue::insert([
							'to_email' 	=> $user->email,
							'subject' 	=> $subject,
							'telegramid' => $user->telegram_id,
							'template' 	=> 'expired.tpl',
							'array'	=> \json_encode($array),
							'time' 		=> time()
						]);
					}
				}
			}else{
				Manager::table(User::getTableName())
					->where('id', $user->id)
					->where('data_expire_cron', 1)
					->where('expire_in', '>', $now)
					->update([
						'data_expire_cron'=> 0
					]);
            }
			
			$claimedUsed = Manager::table(User::getTableName())
				->where('id', $user->id)
				->where('data_used_cron', 0)
				->where('expire_in', '>', $now)
				->whereRaw('transfer_enable <= u + d')
				->update([
					'data_used_cron'=> 1
				]);

			if ($claimedUsed > 0)
			{
				$used = Manager::table(User::getTableName())
					->where('id', $user->id)
					->first(['transfer_enable', 'u', 'd']);
				$notification = json_decode($user->notification,true);
			
				if ($this->settings->get('enablenotifications') == 1 && 
					$this->settings->get('maildriver') == 1 && 
					(isset($notification['dataused']) && $notification['dataused'] == 1) 
				){
					$subject  = $this->settings->get('appName') . " - " . $this->translate->get('DataUsedUpNotice');
					$array = [
						'username' => $user->username,
						'enableddata'=> (new Helpers)->trafficConvert($used ? $used->transfer_enable : $user->transfer_enable),
						'useddata'	=> (new Helpers)->trafficConvert($used ? ($used->u + $used->d) : ($user->u + $user->d)),
					] + \App\Patch\EmailAction::fields('/portal/plans', 'خرید حجم یا اشتراک');

					Queue::insert([
						'to_email' 	=> $user->email,
						'subject' 	=> $subject,
						'telegramid' => $user->telegram_id,
						'template' 	=> 'dataused.tpl',
						'array'	=> \json_encode($array),
						'time' 		=> time()
					]);
				}
            } else {
				Manager::table(User::getTableName())
					->where('id', $user->id)
					->where('data_used_cron', 1)
					->where(function ($query) use ($now) {
						$query->where('expire_in', '<', $now)
							->orWhere(function ($query) use ($now) {
								$query->where('expire_in', '>', $now)
									->whereRaw('transfer_enable > u + d');
							});
					})
					->update([
						'data_used_cron'=> 0
					]);
            }	
		}
	}
}
