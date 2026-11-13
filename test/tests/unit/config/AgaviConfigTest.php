<?php

require_once(__DIR__ . '/../../../../src/config/AgaviConfig.class.php');

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * @agaviBootstrap off
 */
#[PreserveGlobalState(false)]
#[RunTestsInSeparateProcesses]
class AgaviConfigTest extends AgaviPhpUnitTestCase
{
	/**
	 * Return the configuration without the directives that are defined by
	 * including Agavi itself (they are read-only and always present).
	 *
	 * @return     array The configuration values set by the test.
	 */
	protected function getTestConfig()
	{
		$config = AgaviConfig::toArray();
		foreach(array('core.minimum_php_version', 'core.agavi_dir', 'exception.default_template', 'agavi.name', 'agavi.major_version', 'agavi.minor_version', 'agavi.micro_version', 'agavi.status', 'agavi.branch', 'agavi.version', 'agavi.release', 'agavi.url', 'agavi_info') as $directive) {
			unset($config[$directive]);
		}
		return $config;
	}

	public function testInitiallyEmpty()
	{
		$this->assertEquals(array(), $this->getTestConfig());
		$this->assertNull(AgaviConfig::get('something'));
	}

	#[DataProvider('providerGetSet')]
	public function testGetSet($key, $value)
	{
		$this->assertTrue(AgaviConfig::set($key, $value));
		$this->assertEquals($value, AgaviConfig::get($key));
		$this->assertTrue(AgaviConfig::has($key));
		$this->assertFalse(AgaviConfig::isReadonly($key));
		$this->assertTrue(AgaviConfig::remove($key));
	}
	public static function providerGetSet()
	{
		return array(
			'string key'                => array('foobar', 'baz'),
			'string key with period'    => array('some.thing', 'ohai'),
			// 'string key with null byte' => array("f\0oo", 'nullbyte'), // can't do this because PHPUnit doesn't do var_export(serialize(...)), so the null byte fucks everything up
			'integer key'               => array(123, 'qwe'),
			'octal number key'          => array(0123, 'yay'),
		);
	}

	public function testHas()
	{
		AgaviConfig::set('fubar', '123qwe');
		$this->assertTrue(AgaviConfig::has('fubar'));
	}

	public function testClear()
	{
		AgaviConfig::clear();
		$this->assertEquals(array(), $this->getTestConfig());
	}

	public function testRemove()
	{
		AgaviConfig::set('opa', 'yay');
		$this->assertTrue(AgaviConfig::remove('opa'));
		$this->assertFalse(AgaviConfig::remove('blu'));
		$this->assertFalse(AgaviConfig::has('opa'));
		$this->assertFalse(AgaviConfig::has('blu'));
	}

	public function testFromArray()
	{
		$data = array('foo' => 'bar', 'bar' => 'baz');
		AgaviConfig::clear();
		AgaviConfig::fromArray($data);
		$this->assertEquals($data, $this->getTestConfig());
	}

	public function testFromArrayMerges()
	{
		$data = array('foo' => 'bar', 'bar' => 'baz');
		AgaviConfig::clear();
		AgaviConfig::set('baz', 'lol');
		AgaviConfig::fromArray($data);
		$this->assertEquals(array('baz' => 'lol') + $data, $this->getTestConfig());
	}

	public function testFromArrayMergesAndOverwrites()
	{
		$data = array('foo' => 'bar', 'bar' => 'baz', 'baz' => 'qux');
		AgaviConfig::clear();
		AgaviConfig::set('baz', 'lol');
		AgaviConfig::fromArray($data);
		$this->assertEquals(array('baz' => 'qux') + $data, $this->getTestConfig());
	}

	public function testFromArrayMergesAndReindexes()
	{
		$data = array('zomg', 'lol');
		AgaviConfig::clear();
		AgaviConfig::set(2, 'yay');
		AgaviConfig::set(1, 'aha');
		AgaviConfig::set(0, 'omg', true, true);
		AgaviConfig::fromArray($data);
		$this->assertEquals(array(2 => 'yay', 0 => 'omg', 1 => 'lol'), $this->getTestConfig());
	}

	public function testHasNullValue()
	{
		AgaviConfig::set('fubar', null);
		$this->assertTrue(AgaviConfig::has('fubar'));
		$this->assertFalse(AgaviConfig::has('fubaz'));
	}

	public function testGetDefault()
	{
		AgaviConfig::set('some.where', 'ohai');
		$this->assertEquals('ohai', AgaviConfig::get('some.where'));
		$this->assertEquals('ohai', AgaviConfig::get('some.where', 'bai'));
		$this->assertEquals('bai', AgaviConfig::get('not.there', 'bai'));
	}

	public function testSetOverwrite()
	{
		AgaviConfig::set('foo.bar', '123');
		$this->assertEquals('123', AgaviConfig::get('foo.bar'));
		$this->assertFalse(AgaviConfig::set('foo.bar', '456', false));
		$this->assertEquals('123', AgaviConfig::get('foo.bar'));
		$this->assertTrue(AgaviConfig::set('foo.bar', '456', true));
		$this->assertEquals('456', AgaviConfig::get('foo.bar'));
		$this->assertTrue(AgaviConfig::set('foo.bar', '789'));
		$this->assertEquals('789', AgaviConfig::get('foo.bar'));
	}

	public function testSetReadonly()
	{
		AgaviConfig::set('bulletproof', 'abc', true, true);
		$this->assertEquals('abc', AgaviConfig::get('bulletproof'));
		$this->assertFalse(AgaviConfig::set('bulletproof', '123'));
		$this->assertEquals('abc', AgaviConfig::get('bulletproof'));
		$this->assertFalse(AgaviConfig::set('bulletproof', '123', true));
		$this->assertEquals('abc', AgaviConfig::get('bulletproof'));
		$this->assertFalse(AgaviConfig::set('bulletproof', '123', true, true));
		$this->assertEquals('abc', AgaviConfig::get('bulletproof'));
	}

	public function testIsReadonly()
	{
		AgaviConfig::set('WORM', 'yay', true, true);
		AgaviConfig::set('WMRM', 'yay');
		$this->assertTrue(AgaviConfig::isReadonly('WORM'));
		$this->assertFalse(AgaviConfig::isReadonly('WMRM'));
	}

	public function testReadonlySurvivesClear()
	{
		AgaviConfig::set('WORM', 'yay', true, true);
		AgaviConfig::set('WMRM', 'yay');
		AgaviConfig::clear();
		$this->assertTrue(AgaviConfig::has('WORM'));
		$this->assertFalse(AgaviConfig::has('WMRM'));
	}

	public function testFromArrayMergesButDoesNotOverwriteReadonlies()
	{
		$data = array('foo' => 'bar', 'bar' => 'baz', 'baz' => 'qux');
		AgaviConfig::clear();
		AgaviConfig::set('baz', 'lol', true, true);
		AgaviConfig::fromArray($data);
		$this->assertEquals(array('baz' => 'lol') + $data, $this->getTestConfig());
	}

	public function testReadonlySurvivesRemove()
	{
		AgaviConfig::set('bla', 'goo', true, true);
		$this->assertFalse(AgaviConfig::remove('bla'));
		$this->assertTrue(AgaviConfig::has('bla'));
	}

	public function testGetSetStringInteger() {
		AgaviConfig::set('10', 'ten');
		$this->assertEquals('ten', AgaviConfig::get(10));
		AgaviConfig::set(21, 'twentyone');
		$this->assertEquals('twentyone', AgaviConfig::get('21'));
	}

}