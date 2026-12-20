<?php
namespace App\Console\Commands;

use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

final class TaskCommand extends Command
{
    protected function configure(): void
    {
        parent::configure();

        $this->setName('job:run');
		
        $this->setDescription('Run Cron Job');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {		
		ini_set('memory_limit', '-1');
		
        require_once dirname(__DIR__, 2) . '/Patch/TehranHost.php';
        \App\Patch\Tehran::apply();
        // A full site restore can skip install.php and all recorded migrations.
        try {
            $ok = \App\Patch\TehranHost::sync();
            if (!$ok && date('H:i') === '00:00') {
                error_log('Panel uses Asia/Tehran. Host timezone unconfirmed. Check timedatectl as root.');
            }
            // An expiring check for the admin only, independent of the web worker's open_basedir.
            \Illuminate\Database\Capsule\Manager::table('settings')->updateOrInsert(
                ['name' => 'patch_tehran_check'], ['value' => time() . ':' . ($ok ? 'verified' : 'unconfirmed')]
            );
        } catch (\Throwable $e) {
            error_log('Host timezone check unavailable. Continuing with the Tehran panel schedule.');
        }

		$scheduler = new \Jobby\Jobby();

		$scheduler->add('ServerCommand', array(
			'command' => 'php '.BASE_PATH.'/xmplus serverstatus',
			'schedule' => "*/5 * * * *",
			'output' => BASE_PATH.'/storage/logs/serverstatus.log',
			'lock_dir' => BASE_PATH.'/storage/cron/',
			'enabled' => true,
		));

		$scheduler->add('ResetCommand', array(
			'command' => 'php '.BASE_PATH.'/xmplus datareset',
			'schedule' => "0 0 * * *",
			'output' => BASE_PATH.'/storage/logs/datareset.log',
			'lock_dir' => BASE_PATH.'/storage/cron/',
			'enabled' => true,
		));

		$scheduler->add('LogsCommand', array(
			'command' => 'php '.BASE_PATH.'/xmplus clearlogs',
			'schedule' => "0 */6 * * *",
			'output' => BASE_PATH.'/storage/logs/clearlogs.log',
			'lock_dir' => BASE_PATH.'/storage/cron/',
			'enabled' => true,
		));

		$scheduler->add('BackupCommand', array(
			'command' => 'php '.BASE_PATH.'/xmplus backup',
			'schedule' => "0 */1 * * *",
			'output' => BASE_PATH.'/storage/logs/backup.log',
			'lock_dir' => BASE_PATH.'/storage/cron/',
			'enabled' => true,
		));

		$scheduler->add('UserCommand', array(
			'command' => 'php '.BASE_PATH.'/xmplus userstatus',
			'schedule' => "*/2 * * * *",
			'output' => BASE_PATH.'/storage/logs/userstatus.log',
			'lock_dir' => BASE_PATH.'/storage/cron/',
			'enabled' => true,
		));

		$scheduler->add('QueueCommand', array(
			'command' => 'php '.BASE_PATH.'/xmplus queue',
			'schedule' => "*/10 * * * *",
			'output' => BASE_PATH.'/storage/logs/queue.log',
			'lock_dir' => BASE_PATH.'/storage/cron/',
			'enabled' => true,
		));

		$scheduler->add('VersionCommand', array(
			'command' => 'php '.BASE_PATH.'/xmplus check_update',
			'schedule' => "0 */1 * * *",
			'output'  => BASE_PATH.'/storage/logs/check_update.log',
			'lock_dir' => BASE_PATH.'/storage/cron/',
			'enabled' => true,
		));

		// the console command list lives in the encoded bootstrap, so the
		// commission payout is scheduled as a plain script instead
		$scheduler->add('CommissionJob', array(
			'command' => 'php '.BASE_PATH.'/bin/commissions.php',
			'schedule' => "* * * * *",
			'output' => BASE_PATH.'/storage/logs/commissions.log',
			'lock_dir' => BASE_PATH.'/storage/cron/',
			'enabled' => true,
		));

		// paid time plans are granted here, because the order pipeline that
		// would normally do it is encoded
		$scheduler->add('TimePlanJob', array(
			'command' => 'php '.BASE_PATH.'/bin/timeplans.php',
			'schedule' => "* * * * *",
			'output' => BASE_PATH.'/storage/logs/timeplans.log',
			'lock_dir' => BASE_PATH.'/storage/cron/',
			'enabled' => true,
		));

		// reserved plans: a paid reserve order is linked to its reservation and
		// the subscription is started once the current plan ends / the date comes
		$scheduler->add('ReserveJob', array(
			'command' => 'php '.BASE_PATH.'/bin/reserve.php',
			'schedule' => "* * * * *",
			'output' => BASE_PATH.'/storage/logs/reserve.log',
			'lock_dir' => BASE_PATH.'/storage/cron/',
			'enabled' => true,
		));

		// card-to-card: keeps waiting orders open, sends the admin the approval
		// message, tells customers the outcome, expires unanswered requests
		$scheduler->add('Card2CardJob', array(
			'command' => 'php '.BASE_PATH.'/bin/c2c.php',
			'schedule' => "* * * * *",
			'output' => BASE_PATH.'/storage/logs/c2c.log',
			'lock_dir' => BASE_PATH.'/storage/cron/',
			'enabled' => true,
		));

		// one-time gift for joining the Telegram channel; asks the Bot API who is a member
		$scheduler->add('TgJoinJob', array(
			'command' => 'php '.BASE_PATH.'/bin/tgjoin.php',
			'schedule' => "* * * * *",
			'output' => BASE_PATH.'/storage/logs/tgjoin.log',
			'lock_dir' => BASE_PATH.'/storage/cron/',
			'enabled' => true,
		));

		// tells the customer on Telegram that a redeemed gift card was applied;
		// /portal/redeem is encoded, so this reads giftcard_logs
		$scheduler->add('GiftCardNotifyJob', array(
			'command' => 'php '.BASE_PATH.'/bin/giftcards.php',
			'schedule' => "* * * * *",
			'output' => BASE_PATH.'/storage/logs/giftcards.log',
			'lock_dir' => BASE_PATH.'/storage/cron/',
			'enabled' => true,
		));

		// promotions on subscription plans: prizes, closing, list prices back
		$scheduler->add('PromoJob', array(
			'command' => 'php '.BASE_PATH.'/bin/promos.php',
			'schedule' => "* * * * *",
			'output' => BASE_PATH.'/storage/logs/promos.log',
			'lock_dir' => BASE_PATH.'/storage/cron/',
			'enabled' => true,
		));

		// pay-as-you-go wallet: charges, billing on balance, plan-ending notices
		$scheduler->add('PaygJob', array(
			'command' => 'php '.BASE_PATH.'/bin/payg.php',
			'schedule' => "* * * * *",
			'output' => BASE_PATH.'/storage/logs/payg.log',
			'lock_dir' => BASE_PATH.'/storage/cron/',
			'enabled' => true,
		));

		$scheduler->add('TransitionNotifyJob', array(
			'command' => 'php '.BASE_PATH.'/bin/transition-notify.php',
			'schedule' => "* * * * *",
			'output' => BASE_PATH.'/storage/logs/transition-notify.log',
			'lock_dir' => BASE_PATH.'/storage/cron/',
			'enabled' => true,
		));

		// OpenVPN servers: online / offline messages to the admin on Telegram
		$scheduler->add('OvpnJob', array(
			'command' => 'php '.BASE_PATH.'/bin/ovpn.php',
			'schedule' => "* * * * *",
			'output' => BASE_PATH.'/storage/logs/ovpn.log',
			'lock_dir' => BASE_PATH.'/storage/cron/',
			'enabled' => true,
		));

		// WireGuard servers: the same messages, for the same reason
		$scheduler->add('WgJob', array(
			'command' => 'php '.BASE_PATH.'/bin/wg.php',
			'schedule' => "* * * * *",
			'output' => BASE_PATH.'/storage/logs/wg.log',
			'lock_dir' => BASE_PATH.'/storage/cron/',
			'enabled' => true,
		));

		// the panel's own link builders (app/Http/Schema) crash on xhttp nodes and
		// take every subscription link and the Servers page down; a panel update
		// puts the original files back, so they are checked every hour
		$scheduler->add('SchemaFixJob', array(
			'command' => 'php '.BASE_PATH.'/bin/schemafix.php',
			'schedule' => "17 * * * *",
			'output' => BASE_PATH.'/storage/logs/schemafix.log',
			'lock_dir' => BASE_PATH.'/storage/cron/',
			'enabled' => true,
		));

        $scheduler->add('CheckoutFundsJob', array(
            'command' => 'php '.BASE_PATH.'/bin/checkout-funds.php',
            'schedule' => '* * * * *',
            'output' => BASE_PATH.'/storage/logs/checkout-funds.log',
            'lock_dir' => BASE_PATH.'/storage/cron/',
            'enabled' => true,
        ));

        $scheduler->add('TicketJob', [
            'command' => 'php '.BASE_PATH.'/bin/tickets.php',
            'schedule' => '* * * * *',
            'output' => BASE_PATH.'/storage/logs/tickets.log',
            'lock_dir' => BASE_PATH.'/storage/cron/',
            'enabled' => true,
        ]);

		$scheduler->run();
		return 0;
    }
}
	