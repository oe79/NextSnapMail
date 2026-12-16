<?php

use MailSo\Base\Utils;
use RainLoop\Providers\Storage\FileStorage;
use RainLoop\Providers\Storage\Enumerations\StorageType;

$posix = '/' === DIRECTORY_SEPARATOR || in_array('--simulate-posix', $argv, true);
if (DIRECTORY_SEPARATOR !== '/' && $posix) {
	// Exercise the POSIX selection logic on Windows using the same PHP code.
	define('MailSo\\Base\\DIRECTORY_SEPARATOR', '/');
}
$base = __DIR__.'/../app/snappymail/v/2.38.2/app/libraries/';
require $base.'MailSo/Base/Utils.php';
require $base.'MailSo/Log/Inherit.php';
require $base.'RainLoop/Providers/Storage/IStorage.php';
require $base.'RainLoop/Providers/Storage/Enumerations/StorageType.php';
require $base.'RainLoop/Providers/Storage/FileStorage.php';

function expect($actual, $expected): void
{
	if ($actual !== $expected) {
		throw new RuntimeException(var_export([$actual, $expected], true));
	}
}

$directory = sys_get_temp_dir().'/nextsnapmail-profile-test-'.bin2hex(random_bytes(8));
$email = 'ordinary.user@example-mail.test';
$legacy = 'example-mail.test/ordinary.user';
$isolated = Utils::AccountStoragePath($email);
$legacyCandidate = new ReflectionMethod(Utils::class, 'ExistingLegacyAccountProfilePath');
$additionalCandidate = new ReflectionMethod(Utils::class, 'ExistingLegacyAdditionalAccountSegment');
$storage = new FileStorage($directory);

try {
	mkdir($directory.'/'.$isolated, 0700, true);
	file_put_contents($directory.'/'.$isolated.'/identities', 'New profile');
	expect($legacyCandidate->invoke(null, $directory, $email), null);
	expect($storage->GenerateFilePath($email, StorageType::CONFIG), $directory.'/'.$isolated.'/');

	mkdir($directory.'/'.$legacy, 0700, true);
	foreach (['identities', 'additionalaccounts', '.cryptkey'] as $name) {
		file_put_contents($directory.'/'.$legacy.'/'.$name, 'Original '.$name);
	}
	expect($legacyCandidate->invoke(null, $directory, $email), $legacy);
	$active = $posix ? $legacy : $isolated;
	expect($storage->GenerateFilePath($email, StorageType::ROOT), $directory.'/'.$active.'/');
	expect($storage->GenerateFilePath($email, StorageType::PGP), $directory.'/'.$active.'/.pgp/');
	expect($storage->GenerateFilePath($email, StorageType::SESSION), $directory.'/'.$isolated.'/.sessions/');
	expect($storage->GenerateFilePath($email, StorageType::SIGN_ME), $directory.'/'.$isolated.'/.sign_me/');
	if ($posix) {
		foreach (['identities', 'additionalaccounts', '.cryptkey'] as $name) {
			$type = '.cryptkey' === $name ? StorageType::ROOT : StorageType::CONFIG;
			expect($storage->Get($email, $type, $name), 'Original '.$name);
		}
	}
	expect(file_get_contents($directory.'/'.$isolated.'/identities'), 'New profile');

	// A secondary mailbox can also have only the domain hyphenated.
	$secondary = 'sales@second-domain.test';
	mkdir($directory.'/'.$legacy.'/'.$secondary);
	expect($additionalCandidate->invoke(null, $directory.'/'.$legacy, $secondary), $secondary);
	expect(Utils::ResolveAdditionalAccountProfileSegment($directory.'/'.$legacy, $secondary),
		$posix ? $secondary : Utils::AdditionalAccountStorageSegment($secondary));

	// A hyphen in the mailbox name must NOT restore the old shared path.
	mkdir($directory.'/example-mail.test/team-sales');
	foreach (['team+sales@example-mail.test', 'team-sales@example-mail.test',
		'ordinary.user@example+mail.test', 'ordinary.user@Example-mail.test',
		'ordinary.user@example-mail..test'] as $unsafe) {
		expect($legacyCandidate->invoke(null, $directory, $unsafe), null);
		expect(Utils::ResolveAccountProfilePath($directory, $unsafe), Utils::AccountStoragePath($unsafe));
	}
	if ($posix) {
		// The test account has both profiles: an explicit deletion must clear both.
		expect($storage->DeleteStorage($email), true);
		expect(is_dir($directory.'/'.$legacy), false);
		expect(is_dir($directory.'/'.$isolated), false);
	}
	echo "Profile path recovery checks passed\n";
} finally {
	if (is_dir($directory)) {
		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ($iterator as $entry) {
			$entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
		}
		rmdir($directory);
	}
}
