<?php

/*
 * Limits how many wrong admin passwords each address can try: after MAX_FAILURES in WINDOW_SECONDS, the address must
 * wait until the oldest of them is WINDOW_SECONDS old, so the password can't be guessed quickly.
 *
 * Behind a reverse proxy that doesn't pass on visitors' addresses, every request comes from the proxy's address, so the
 * limit applies to everyone together: someone guessing would then make the owner wait too, but still couldn't guess.
 */

namespace App\Auth;

use Programster\PgsqlLib\PgSqlConnection;
use SiteSpecific;

final readonly class SignInThrottle
{
    public const int MAX_FAILURES = 5;
    public const int WINDOW_SECONDS = 900;

    private PgSqlConnection $m_db;


    public function __construct(PgSqlConnection $db)
    {
        $this->m_db = $db;
    }


    public static function create() : self
    {
        return new self(SiteSpecific::getDb());
    }


    /**
     * How long an address must wait before it may try again, in seconds: 0 if it may try now.
     */
    public function getWaitSeconds(string $ipAddress, int $now) : int
    {
        $query =
            'SELECT COUNT(*) AS "num_failures", MIN("failed_at") AS "oldest" FROM "sign_in_failure" '
            . 'WHERE "ip_address" = $1 AND "failed_at" > $2';

        $row = pg_fetch_assoc($this->m_db->query($query, [$ipAddress, $now - self::WINDOW_SECONDS]));
        $numFailures = is_array($row) ? (int) $row['num_failures'] : 0;
        $oldest = is_array($row) ? (int) $row['oldest'] : $now;
        return ($numFailures >= self::MAX_FAILURES) ? max($oldest + self::WINDOW_SECONDS - $now, 1) : 0;
    }


    /**
     * Record a wrong password from an address, and forget those too old to count, so the table stays small.
     */
    public function recordFailure(string $ipAddress, int $now) : void
    {
        $insert = 'INSERT INTO "sign_in_failure" ("ip_address", "failed_at") VALUES ($1, $2)';
        $this->m_db->query($insert, [$ipAddress, $now]);
        $this->m_db->query('DELETE FROM "sign_in_failure" WHERE "failed_at" < $1', [$now - self::WINDOW_SECONDS]);
    }
}
