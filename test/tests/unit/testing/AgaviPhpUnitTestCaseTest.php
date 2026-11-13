<?php

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * @agaviIsolationEnvironment testing.testIsolation
 * @agaviIsolationDefaultContext web-isolated
 */
#[RunTestsInSeparateProcesses]
class AgaviPhpUnitTestCaseTest extends AgaviPhpUnitTestCase
{
	/**
	 * @var        string the name of the environment to bootstrap in isolated tests.
	 */
	protected $isolationEnvironment = 'testing.testIsolation'; // equivalent to the annotation @AgaviIsolationEnvironment on the testcase class

	public function testIsolationEnvironment()
	{
		$this->assertEquals('testing.testIsolation', AgaviConfig::get('testing.environment'));
	}
	
	/**
	 * @agaviIsolationEnvironment testing.testIsolationAnnotated
	 */
	public function testIsolationEnvironmentAnnotated()
	{
		$this->assertEquals('testing.testIsolationAnnotated', AgaviConfig::get('testing.environment'));
	}
	
	public function testIsolationDefaultContext()
	{
		$this->assertEquals('web-isolated', AgaviConfig::get('core.default_context'));
	}
	
	/**
	 * @agaviIsolationDefaultContext web-isolated-annotated-method
	 */
	public function testIsolationDefaultContextAnnotated()
	{
		$this->assertEquals('web-isolated-annotated-method', AgaviConfig::get('core.default_context'));
	}
	
	#[PreserveGlobalState(true)]
	public function testPreserveGlobalStateOnWorks() {
		// this test just needs to run to signal success
		$this->assertTrue(true);
	}

	#[PreserveGlobalState(false)]
	public function testPreserveGlobalStateOffWorks() {
		// this test just needs to run to signal success
		$this->assertTrue(true);
	}
	
}

?>
