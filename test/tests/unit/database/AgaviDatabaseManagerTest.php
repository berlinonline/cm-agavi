<?php

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * @agaviIsolationEnvironment testing-use_database_on
 */
#[RunTestsInSeparateProcesses]
class AgaviDatabaseManagerTest extends AgaviUnitTestCase
{
	private $_dbm = null;
	
	public function setUp(): void
	{
		parent::setUp();
		$this->_dbm = $this->getContext()->getDatabaseManager();
	}

	public function tearDown(): void
	{
		$this->_dbm = null;
		parent::tearDown();
	}

	public function testInitialization()
	{
		$this->assertInstanceOf('AgaviDatabaseManager', $this->_dbm);
	}

}
?>