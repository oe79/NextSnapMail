<?php

namespace OCA\NextSnapMail\Util;

use OCP\ISession;
use OCP\IUserSession;

/** Keep the webmail credential cookies tied to one authenticated Nextcloud session. */
final class WebmailSession
{
	private const KEY = 'nextsnapmail-webmail-session-key';

	public static function cookieKey(string $purpose, bool $create = false): ?string
	{
		$server = \OC::$server;
		$uid = $server->get(IUserSession::class)->getUser()?->getUID();
		if (null === $uid) {
			return null;
		}
		$session = $server->get(ISession::class);
		$secret = $session->get(self::KEY);
		if (!\is_string($secret) || '' === $secret) {
			if (!$create) {
				return null;
			}
			$secret = \bin2hex(\random_bytes(32));
			$session->set(self::KEY, $secret);
		}
		return \hash_hmac('sha256', $purpose . "\0" . $uid, $secret);
	}

	public static function clear(): void
	{
		\OC::$server->get(ISession::class)->remove(self::KEY);
	}
}
