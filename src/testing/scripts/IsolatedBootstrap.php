<?php

// +---------------------------------------------------------------------------+
// | This file is part of the Agavi package.                                   |
// | Copyright (c) 2005-2011 the Agavi Project.                                |
// |                                                                           |
// | For the full copyright and license information, please view the LICENSE   |
// | file that was distributed with this source code. You can also view the    |
// | LICENSE file online at http://www.agavi.org/LICENSE.txt                   |
// |   vi: set noexpandtab:                                                    |
// |   Local Variables:                                                        |
// |   indent-tabs-mode: t                                                     |
// |   End:                                                                    |
// +---------------------------------------------------------------------------+

/**
 * Bootstrap script that is loaded in isolated test processes.
 *
 * PHPUnit 10 and later no longer expose the process isolation template, so
 * AgaviPhpUnitTestCase::prepareIsolation() writes the Agavi specific part of
 * the isolated process setup into temporary files and passes their location in
 * the environment variable AGAVI_TESTING_ISOLATION. This file is then used as
 * the bootstrap script of the isolated process.
 *
 * The test specific settings (environment, default context, cache clearing and
 * whether Agavi should be bootstrapped at all) are applied later by
 * AgaviPhpUnitIsolationSubscriber, because they differ between the tests that
 * run in this process.
 *
 * @package    agavi
 * @subpackage testing
 *
 * @author     Felix Gilcher <felix.gilcher@bitextender.com>
 * @copyright  The Agavi Project
 *
 * @since      1.1.0
 */

$agaviIsolationFile = getenv('AGAVI_TESTING_ISOLATION');
if($agaviIsolationFile === false) {
	$agaviIsolationFile = isset($_SERVER['AGAVI_TESTING_ISOLATION']) ? $_SERVER['AGAVI_TESTING_ISOLATION'] : null;
}

if($agaviIsolationFile && is_file($agaviIsolationFile)) {
	$agaviIsolation = unserialize(file_get_contents($agaviIsolationFile));
} else {
	$agaviIsolation = array(
		'config' => array(),
		'bootstrap' => null,
		'script' => null,
		'abstractTestFiles' => array(),
	);
}

if($agaviIsolation['script'] && is_file($agaviIsolation['script'])) {
	require($agaviIsolation['script']);
}

if(!empty($agaviIsolation['abstractTestFiles'])) {
	foreach($agaviIsolation['abstractTestFiles'] as $abstractTestFile) {
		if(is_file($abstractTestFile)) {
			require_once($abstractTestFile);
		}
	}
}

require(__DIR__ . '/../../testing.php');

if(!empty($agaviIsolation['config'])) {
	$GLOBALS['AGAVI_TESTING_PARENT_CONFIG'] = $agaviIsolation['config'];
}

if(!defined('AGAVI_TESTING_BOOTSTRAPPED')) {
	// when PHPUnit runs with preserve global state enabled, AGAVI_TESTING_BOOTSTRAPPED will already be defined
	define('AGAVI_TESTING_BOOTSTRAPPED', true);
}

if($agaviIsolation['bootstrap']) {
	require_once($agaviIsolation['bootstrap']);
}
