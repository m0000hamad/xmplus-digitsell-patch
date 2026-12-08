<?php

namespace App\Patch;

final class TrafficUsage
{
    public static function chargedBytesSql(string $column): string
    {
        // The OpenVPN and WireGuard virtual IDs start above 900000. Their
        // counters are raw. Xray profile accounting already weights its rows.
        // Round each direction per report, just as the quota debit does.
        return "CASE WHEN `serverid` > 900000
                     THEN ROUND(`{$column}` * COALESCE(CAST(`rate` AS DECIMAL(5,2)), 1))
                     ELSE `{$column}` END";
    }
}
