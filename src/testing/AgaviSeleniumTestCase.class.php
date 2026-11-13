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
 * AgaviSeleniumTestCase is the base class for all selenium testcases and provides
 * the necessary assertions
 *
 * phpunit/phpunit-selenium only supports PHPUnit 9 and earlier. When the
 * extension is not available the base class falls back to AgaviFlowTestCase,
 * so that existing test suites still work without remote browser support.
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
if(class_exists('PHPUnit\Extensions\Selenium2TestCase')) {
	abstract class AgaviSeleniumTestCase extends PHPUnit\Extensions\Selenium2TestCase implements AgaviIRemoteTestCase
	{
	}
} else {
	abstract class AgaviSeleniumTestCase extends AgaviFlowTestCase implements AgaviIRemoteTestCase
	{
	}
}
