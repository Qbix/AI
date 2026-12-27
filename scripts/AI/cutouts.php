<?php

/**
 * Usage: php cutouts.php APP_DIR USER_ID
 *        php cutouts.php APP_DIR --all [LIMIT]
 */
if (php_sapi_name() !== 'cli' or count($argv) < 3 or !is_file($argv[1] . '/scripts/Q.inc.php')) {
	fwrite(STDERR, "Usage: php cutouts.php APP_DIR USER_ID|--all [LIMIT]\n");
	exit(1);
}
define('APP_DIR', realpath($argv[1]));
include APP_DIR . '/scripts/Q.inc.php';

if ($argv[2] === '--all') {
	print_r(AI_Cutout::existing((int)Q::ifset($argv, 3, 0)));
} else {
	echo AI_Cutout::make(Users_User::fetch($argv[2], true)), PHP_EOL;
}
