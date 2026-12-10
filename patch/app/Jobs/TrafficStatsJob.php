<?php
namespace App\Jobs;

use App\Patch\TrafficUsage;
use Illuminate\Database\Capsule\Manager as DB;

/*
 * Rolls the raw trafficlog rows up into the traffic_daily summary table.
 * trafficlog is pruned every day by LogsJob, so this has to run before the
 * delete happens or the history is gone for good.
 *
 * The statement is idempotent: for every (user, day, server) still present in
 * trafficlog it recomputes the sums and overwrites the stored row, so running
 * it twice on the same data changes nothing.
 */
class TrafficStatsJob
{
	public function dispatch()
	{
		require_once dirname(__DIR__) . '/Patch/Tehran.php';
		\App\Patch\Tehran::apply();
		ini_set('memory_limit', '-1');

		$this->createTable();
        $cutoff = strtotime('today 00:00:00');
        $offset = (int) date('Z', $cutoff);
        $daySql = "DATE(DATE_ADD('1970-01-01', INTERVAL (datetime + {$offset}) SECOND))";
        $chargedUp = TrafficUsage::chargedBytesSql('u');
        $chargedDown = TrafficUsage::chargedBytesSql('d');
        DB::connection('default')->transaction(function () use ($daySql, $cutoff, $chargedUp, $chargedDown) {

		// Rebuild every user/day still represented by raw rows. This also removes
		// the former one-row-per-node aggregate when profile names are split.
		DB::connection('default')->statement("
			DELETE td FROM `traffic_daily` td
			INNER JOIN (
				SELECT DISTINCT `userid`, {$daySql} AS `day`
				FROM `trafficlog` WHERE `datetime` < {$cutoff}
			) raw ON raw.`userid` = td.`userid` AND raw.`day` = td.`day`
		");

		DB::connection('default')->statement("
			INSERT INTO `traffic_daily` (`userid`,`day`,`serverid`,`servername`,`u`,`d`,`total`,`charged_u`,`charged_d`)
			SELECT `userid`,
			       {$daySql} AS `day`,
			       `serverid`,
			       SUBSTRING(MAX(`servername`),1,191),
			       SUM(`u`), SUM(`d`), SUM(`total`), SUM({$chargedUp}), SUM({$chargedDown})
			FROM `trafficlog` WHERE `datetime` < {$cutoff}
			GROUP BY `userid`, `day`, `serverid`, `servername`
			ON DUPLICATE KEY UPDATE
			  `servername` = VALUES(`servername`),
			  `u` = VALUES(`u`),
			  `d` = VALUES(`d`),
			  `total` = VALUES(`total`),
			  `charged_u` = VALUES(`charged_u`),
			  `charged_d` = VALUES(`charged_d`)
		");

		DB::connection('default')->table('trafficlog')->where('datetime', '<', $cutoff)->delete();
        });

        // keep two years of history, that is enough for the yearly chart
		DB::connection('default')->table('traffic_daily')
			->where('day', '<', date('Y-m-d', strtotime('-730 days')))
			->delete();
	}

	public function createTable()
	{
		DB::connection('default')->statement("
			CREATE TABLE IF NOT EXISTS `traffic_daily` (
			  `id` BIGINT(20) NOT NULL AUTO_INCREMENT,
			  `userid` INT(11) NOT NULL,
			  `day` DATE NOT NULL,
			  `serverid` INT(11) NOT NULL DEFAULT 0,
			  `servername` VARCHAR(191) NOT NULL DEFAULT '',
			  `u` BIGINT(20) NOT NULL DEFAULT 0,
			  `d` BIGINT(20) NOT NULL DEFAULT 0,
			  `total` BIGINT(20) NOT NULL DEFAULT 0,
			  `charged_u` BIGINT(20) NULL,
			  `charged_d` BIGINT(20) NULL,
			  PRIMARY KEY (`id`),
			  UNIQUE KEY `uniq_user_day_server` (`userid`,`day`,`serverid`,`servername`),
			  KEY `idx_user_day` (`userid`,`day`),
			  KEY `idx_day` (`day`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
		");
	}
}
