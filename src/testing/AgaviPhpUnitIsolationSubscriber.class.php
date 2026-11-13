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

use PHPUnit\Event\Code\TestMethod;
use PHPUnit\Event\Test\PreparationStarted;
use PHPUnit\Event\Test\PreparationStartedSubscriber;

/**
 * Applies the Agavi specific settings for a test that runs in a separate
 * process.
 *
 * PHPUnit 10 and later no longer call a hook method on the test case before a
 * test is run in isolation, so the settings are applied by an event subscriber
 * that listens to the start of the test preparation inside the isolated
 * process.
 *
 * @package    agavi
 * @subpackage testing
 *
 * @author     Felix Gilcher <felix.gilcher@bitextender.com>
 * @copyright  The Agavi Project
 *
 * @since      1.1.0
 */
final class AgaviPhpUnitIsolationSubscriber implements PreparationStartedSubscriber
{
	/**
	 * @param      PreparationStarted The event.
	 *
	 * @author     Felix Gilcher <felix.gilcher@bitextender.com>
	 * @since      1.1.0
	 */
	public function notify(PreparationStarted $event): void
	{
		$test = $event->test();

		if(!$test instanceof TestMethod) {
			return;
		}

		$className = $test->className();
		$methodName = $test->methodName();

		if(!class_exists($className) || !is_subclass_of($className, 'AgaviPhpUnitTestCase')) {
			return;
		}

		$testCase = new $className($methodName);

		AgaviPhpUnitTestCase::applyIsolationSettings($testCase);
	}
}
