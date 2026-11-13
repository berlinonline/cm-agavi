<?php

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

class AgaviPhpUnitTestCaseDependenciesTestDummy extends SandboxTestingChildClass {} 

#[RunTestsInSeparateProcesses]
class AgaviPhpUnitTestCaseDependenciesTest extends AgaviPhpUnitTestCase
{
	#[PreserveGlobalState(true)]
	public function testDependenciesAreLoadedWithGlobalState()
	{
		// this test is successful as soon as the test runs.
		// It would fail way before if any of the dependencies 
		// from SandboxTestingChildClass didn't load
		$this->assertTrue(true);
	}
	
	#[PreserveGlobalState(false)]
	public function testDependenciesAreLoadedWithoutGlobalState()
	{
		// this test is successful as soon as the test runs.
		// It would fail way before if any of the dependencies 
		// from SandboxTestingChildClass didn't load
		$this->assertTrue(true);
	}
	
}

?>
