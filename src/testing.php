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
 * bootstrap file for the AgaviTesting
 *
 * @package    agavi
 * @subpackage testing
 *
 * @author     Felix Gilcher <felix.gilcher@bitextender.com>
 * @copyright  The Agavi Project
 *
 * @since      1.0.0
 *
 * @version    $Id$
 */

use PHPUnit\Runner\Version;

$here = realpath(__DIR__);

$isComposerInstall = false;
foreach(array($here . '/../vendor/autoload.php', $here . '/../../../autoload.php') as $composerAutoload) {
	if(file_exists($composerAutoload)) {
		require($composerAutoload);
		$isComposerInstall = true;
		break;
	}
}

// load Agavi basics (this defines the core.* configuration directives, which
// the composer classmap autoloader does not do)
require_once($here . '/agavi.php');

if(version_compare(Version::id(), '13.0.0', '<')) {
	trigger_error('Agavi requires PHPUnit version 13.0.0 or higher', E_USER_ERROR);
}

if($isComposerInstall) {
	// starting with phpunit 4.0 PHPUNIT_COMPOSER_INSTALL doesn't get set in the autoloader anymore, but
	// in the phpunit cli script. we need to make sure it is defined for the process isolation autoloading
	// to work
	if(!defined('PHPUNIT_COMPOSER_INSTALL')) {
		define('PHPUNIT_COMPOSER_INSTALL', $composerAutoload);
	}
}

// testing base classes
require_once($here . '/testing/AgaviTesting.class.php');
require_once($here . '/testing/AgaviPhpUnitCli.class.php');
