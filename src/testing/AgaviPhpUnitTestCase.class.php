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

use PHPUnit\Event\Facade as EventFacade;
use PHPUnit\Framework\TestCase;
use PHPUnit\Metadata\Parser\AttributeParser;
use PHPUnit\TextUI\Configuration\Registry as ConfigurationRegistry;
use SebastianBergmann\GlobalState\Snapshot;

/**
 * AgaviPhpUnitTestCase is the base class for all Agavi Testcases.
 *
 * Since PHPUnit 10 metadata is no longer read from docblock annotations but
 * from attributes only. Agavi's own annotations (agaviIsolationEnvironment,
 * agaviIsolationDefaultContext, agaviClearIsolationCache, agaviBootstrap,
 * agaviDispatchScriptName, agaviRequestMethod and agaviRoutingInput) are
 * therefore still read from the docblocks by this class, while all PHPUnit
 * related metadata has to be declared using PHPUnit attributes.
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
abstract class AgaviPhpUnitTestCase extends TestCase
{
	/**
	 * @var        string  the name of the environment to bootstrap in isolated tests.
	 */
	protected $isolationEnvironment;

	/**
	 * @var        string  the name of the default context to use in isolated tests.
	 */
	protected $isolationDefaultContext;

	/**
	 * @var         bool if the cache in the isolated process should be cleared
	 */
	protected $clearIsolationCache = false;

	/**
	 * @var         array cache for the parsed Agavi annotations
	 */
	private static $annotationCache = array();

	/**
	 * @var        array the files that declare abstract test classes
	 */
	private static $abstractTestFiles = array();

	/**
	 * @var         Parser the PHPUnit metadata parser used to determine whether
	 *                     PHPUnit already runs this test in a separate process
	 */
	private static $metadataParser;

	/**
	 * Apply the Agavi isolation settings before each test.
	 *
	 * Inside an isolated process the settings depend on the test that is about
	 * to run, so they are applied here rather than in the bootstrap script.
	 *
	 * @author     Felix Gilcher <felix.gilcher@bitextender.com>
	 * @since      1.1.0
	 */
	protected function setUp(): void
	{
		parent::setUp();

		if(!$this->isInIsolation()) {
			return;
		}

		self::applyIsolationSettings($this);
	}

	/**
	 * set the environment to bootstrap in isolated tests
	 *
	 * @param        string the name of the environment
	 *
	 * @author       Felix Gilcher <felix.gilcher@bitextender.com>
	 *
	 * @since        1.0.0
	 */
	public function setIsolationEnvironment($environmentName)
	{
		$this->isolationEnvironment = $environmentName;
	}


	/**
	 * get the environment to bootstrap in isolated tests
	 *
	 * @return       string the name of the isolation environment
	 *
	 * @author       Felix Gilcher <felix.gilcher@bitextender.com>
	 *
	 * @since        1.0.2
	 */
	public function getIsolationEnvironment()
	{
		$environmentName = null;

		$annotations = $this->getAnnotations();

		if(!empty($annotations['method']['agaviIsolationEnvironment'])) {
			$environmentName = $annotations['method']['agaviIsolationEnvironment'][0];
		} elseif(!empty($annotations['class']['agaviIsolationEnvironment'])) {
			$environmentName = $annotations['class']['agaviIsolationEnvironment'][0];
		} elseif(!empty($this->isolationEnvironment)) {
			$environmentName = $this->isolationEnvironment;
		}

		return $environmentName;
	}


	/**
	 * set the default context to use in isolated tests
	 *
	 * @param        string the name of the context
	 *
	 * @author       Felix Gilcher <felix.gilcher@bitextender.com>
	 *
	 * @since        1.0.2
	 */
	public function setIsolationDefaultContext($contextName)
	{
		$this->isolationDefaultContext = $contextName;
	}


	/**
	 * get the default context to use in isolated tests
	 *
	 * @return       string the default context to use in isolated tests
	 *
	 * @author       Felix Gilcher <felix.gilcher@bitextender.com>
	 *
	 * @since        1.0.2
	 */
	public function getIsolationDefaultContext()
	{
		$ctxName = null;

		$annotations = $this->getAnnotations();

		if(!empty($annotations['method']['agaviIsolationDefaultContext'])) {
			$ctxName = $annotations['method']['agaviIsolationDefaultContext'][0];
		} elseif(!empty($annotations['class']['agaviIsolationDefaultContext'])) {
			$ctxName = $annotations['class']['agaviIsolationDefaultContext'][0];
		} elseif(!empty($this->isolationDefaultContext)) {
			$ctxName = $this->isolationDefaultContext;
		}

		return $ctxName;
	}


	/**
	 * set whether the cache should be cleared for the isolated subprocess
	 *
	 * @param        bool true if the cache should be cleared
	 *
	 * @author       Felix Gilcher <felix.gilcher@bitextender.com>
	 *
	 * @since        1.0.2
	 */
	public function setClearCache($flag)
	{
		$this->clearIsolationCache = (bool)$flag;
	}


	/**
	 * check whether to clear the cache in isolated tests
	 *
	 * @return       bool true if the cache is cleared in isolated tests
	 *
	 * @author       Felix Gilcher <felix.gilcher@bitextender.com>
	 *
	 * @since        1.0.2
	 */
	public function getClearCache()
	{
		$flag = null;

		$annotations = $this->getAnnotations();

		if(!empty($annotations['method']['agaviClearIsolationCache'])) {
			$flag = true;
		} elseif(!empty($annotations['class']['agaviClearIsolationCache'])) {
			$flag = true;
		} else {
			$flag = $this->clearIsolationCache;
		}

		return $flag;
	}

	/**
	 * Retrieve the classes and defining files the given class depends on (including the given class)
	 *
	 * @param        ReflectionClass The class to get the dependend classes for.
	 * @param        callable A callback function which takes a file name as argument
	 *                        and returns whether the file is blacklisted.
	 *
	 * @return       string[] An array containing class names as keys and path to the
	 *                        file's defining class as value.
	 *
	 * @author       Dominik del Bondio <dominik.del.bondio@bitextender.com>
	 * @since        1.1.0
	 */
	private function getClassDependendFiles(ReflectionClass $reflectionClass, $isBlacklisted) {
		$requires = array();

		while($reflectionClass) {
			$file = $reflectionClass->getFileName();
			// we don't care for duplicates since we're using require_once anyways
			if(!$isBlacklisted($file) && is_file($file)) {
				$requires[$reflectionClass->getName()] = $file;
			}
			foreach($reflectionClass->getInterfaces() as $interface) {
				$file = $interface->getFileName();
				$requires = array_merge($requires, $this->getClassDependendFiles($interface, $isBlacklisted));
			}
			foreach($reflectionClass->getTraits() as $trait) {
				$file = $trait->getFileName();
				$requires = array_merge($requires, $this->getClassDependendFiles($trait, $isBlacklisted));
			}
			$reflectionClass = $reflectionClass->getParentClass();
		}
		return $requires;
	}

	/**
	 * Get the dependend classes of this test.
	 *
	 * @return       string[] An array containing class names as keys and path to the
	 *                        file's defining class as value.
	 *
	 * @author       Dominik del Bondio <dominik.del.bondio@bitextender.com>
	 * @since        1.1.0
	 */
	private function getDependendClasses() {
		// We need to collect the dependend classes in case there is a test which
		// has set @agaviBootstrap to off. That results in the Agavi autoloader not
		// being started and if the test class depends on any files from Agavi (like
		// AgaviPhpUnitTestCase) it would not be loaded when the test is instantiated

		$classesInTest = array();
		$reflectionClass = new ReflectionClass(get_class($this));
		$testFile = $reflectionClass->getFileName();

		// PHPUnit's own files are irrelevant for the isolated process, they are
		// loaded by PHPUnit's process isolation template itself.
		$phpUnitFiles = array();
		$snapshot = new Snapshot(null, false, false, false, false, false, false, false, false, true);
		foreach($snapshot->includedFiles() as $includedFile) {
			$phpUnitFiles[$includedFile] = true;
		}

		$isBlacklisted = function($file) use ($testFile, $phpUnitFiles) {
			return $file === $testFile || isset($phpUnitFiles[$file]);
		};

		foreach(array('get_declared_classes', 'get_declared_interfaces', 'get_declared_traits') as $getDeclaredFunc) {
			foreach($getDeclaredFunc() as $name) {
				$reflectionClass = new ReflectionClass($name);
				if($testFile === $reflectionClass->getFileName()) {
					$classesInTest[] = $name;
				}
			}
		}

		$classesToFile = array('AgaviTesting' => realpath(__DIR__ . '/AgaviTesting.class.php'));
		foreach($classesInTest as $className) {
			$classesToFile = array_merge(
				$classesToFile,
				$this->getClassDependendFiles(new ReflectionClass($className), $isBlacklisted)
			);
		}

		// abstract base classes of other test files are not part of the class
		// hierarchy of this test, but they are required by the test files that
		// extend them
		$reflectionClass = new ReflectionClass(get_class($this));
		while($reflectionClass) {
			$parentFile = $reflectionClass->getFileName();
			if($parentFile && is_file($parentFile) && !isset($classesToFile[$reflectionClass->getName()])) {
				$classesToFile[$reflectionClass->getName()] = $parentFile;
			}
			$reflectionClass = $reflectionClass->getParentClass();
		}

		return $classesToFile;
	}

	/**
	 * Whether or not an agavi bootstrap should be done in isolation.
	 *
	 * @return       boolean true if agavi should be bootstrapped
	 *
	 * @author       Felix Gilcher <felix.gilcher@bitextender.com>
	 *
	 * @since        1.0.2
	 */
	protected function doBootstrap()
	{
		$flag = true;

		$annotations = $this->getAnnotations();
		if(!empty($annotations['method']['agaviBootstrap'])) {
			$flag = AgaviToolkit::literalize($annotations['method']['agaviBootstrap'][0]);
		} elseif(!empty($annotations['class']['agaviBootstrap'])) {
			$flag = AgaviToolkit::literalize($annotations['class']['agaviBootstrap'][0]);
		}
		return $flag;
	}

	/**
	 * Returns the Agavi annotations for this test.
	 *
	 * @return array
	 */
	public function getAnnotations()
	{
		return self::parseTestMethodAnnotations(
			get_class($this),
			$this->name()
		);
	}


	/**
	 * @param  string $className
	 * @param  string $methodName
	 * @return array
	 * @throws ReflectionException
	 * @since  Method available since Release 3.4.0
	 */
	public static function parseTestMethodAnnotations($className, $methodName = '')
	{
		if (!isset(self::$annotationCache[$className])) {
			$class = new ReflectionClass($className);
			self::$annotationCache[$className] = self::parseAnnotations($class->getDocComment());
		}

		if (!empty($methodName) && !isset(self::$annotationCache[$className . '::' . $methodName])) {
			$method = new ReflectionMethod($className, $methodName);
			self::$annotationCache[$className . '::' . $methodName] = self::parseAnnotations($method->getDocComment());
		}

		return array(
		  'class'  => self::$annotationCache[$className],
		  'method' => !empty($methodName) ? self::$annotationCache[$className . '::' . $methodName] : array()
		);
	}


	/**
	 * @param  string $docblock
	 * @return array
	 * @since  Method available since Release 3.4.0
	 */
	private static function parseAnnotations($docblock)
	{
		$annotations = array();

		if (preg_match_all('/@(?P<name>[A-Za-z_-]+)(?:[ \t]+(?P<value>.*?))?[ \t]*\r?$/m', $docblock, $matches)) {
			$numMatches = count($matches[0]);

			for ($i = 0; $i < $numMatches; ++$i) {
				$annotations[$matches['name'][$i]][] = $matches['value'][$i];
			}
		}

		return $annotations;
	}

	/**
	 * Determine whether PHPUnit runs this test in a separate process, either
	 * because of the test itself, its class or the whole test run.
	 *
	 * @return     bool True if PHPUnit will isolate this test.
	 *
	 * @author     Felix Gilcher <felix.gilcher@bitextender.com>
	 * @since      1.1.0
	 */
	protected function isRunInSeparateProcess()
	{
		if($this->runsTestInSeparateProcess() || $this->isInIsolation()) {
			return true;
		}

		if(self::$metadataParser === null) {
			self::$metadataParser = new AttributeParser(EventFacade::emitter());
		}

		$metadata = self::$metadataParser->forClassAndMethod(get_class($this), $this->name());

		return $metadata->isRunInSeparateProcess()->isNotEmpty() || $metadata->isRunTestsInSeparateProcesses()->isNotEmpty();
	}

	/**
	 * Prepare the PHPUnit process isolation template with the Agavi specific
	 * settings.
	 *
	 * PHPUnit 10 and later no longer expose the template object, so the
	 * additional code is injected into the isolated process by prepending it to
	 * the PHPUnit bootstrap script that is loaded in the isolated process (see
	 * scripts/IsolatedBootstrap.php).
	 *
	 * @author     Felix Gilcher <felix.gilcher@bitextender.com>
	 * @since      1.0.2
	 */
	public static function prepareIsolation(AgaviPhpUnitTestCase $test): void
	{
		if(!$test->isRunInSeparateProcess()) {
			return;
		}

		$test->writeIsolationSettings();
	}

	/**
	 * Apply the Agavi specific settings inside the isolated process.
	 *
	 * The bootstrap of the isolated process only loads the base configuration.
	 * The settings that depend on the test (environment, default context,
	 * cache clearing and whether Agavi should be bootstrapped at all) are
	 * applied when the preparation of the test starts.
	 *
	 * @param      AgaviPhpUnitTestCase The test case that is about to run.
	 *
	 * @author     Felix Gilcher <felix.gilcher@bitextender.com>
	 * @since      1.1.0
	 */
	public static function applyIsolationSettings(AgaviPhpUnitTestCase $test): void
	{
		if(!$test->isRunInSeparateProcess()) {
			return;
		}

		$environment = $test->getIsolationEnvironment();
		$defaultContext = $test->getIsolationDefaultContext();
		$clearCache = $test->getClearCache();
		$bootstrap = $test->doBootstrap();

		if($clearCache) {
			AgaviToolkit::clearCache();
		}

		if($bootstrap) {
			if(isset($GLOBALS['AGAVI_TESTING_PARENT_CONFIG'])) {
				AgaviConfig::fromArray($GLOBALS['AGAVI_TESTING_PARENT_CONFIG']);
			}
			if($environment === null) {
				$environment = AgaviConfig::get('testing.environment');
			}
			AgaviTesting::bootstrap($environment);
		}

		if($defaultContext !== null) {
			AgaviConfig::set('core.default_context', $defaultContext);
		}
	}

	/**
	 * Write the Agavi specific settings for the isolated process.
	 *
	 * @author     Felix Gilcher <felix.gilcher@bitextender.com>
	 * @since      1.1.0
	 */
	protected function writeIsolationSettings(): void
	{

		// We need to restore the included files even without global state, since
		// otherwise the agavi test class files would be missing. We can't write
		// include()s directly since Agavi possibly gets bootstrapped later in the
		// process (but before the test instance is created) and if we'd load any
		// files which are being loaded by the bootstrap process chaos would ensue
		// since the bootstrap process uses plain include()s without _once
		$fileAutoloader = sprintf(
			'spl_autoload_register(function($name) {' . PHP_EOL .
			'	$classMap = %s;' . PHP_EOL .
			'	if(isset($classMap[$name])) {' . PHP_EOL .
			'		include($classMap[$name]);' . PHP_EOL .
			'	}' . PHP_EOL .
			'});',
			var_export($this->getDependendClasses(), true)
		);

		// these constants are either used by our bootstrap wrapper script
		// (AGAVI_TESTING_ORIGINAL_PHPUNIT_BOOTSTRAP) or can be used by the user's
		// bootstrap script (AGAVI_TESTING_IN_SEPERATE_PROCESS)
		$constants = sprintf(
			'define("AGAVI_TESTING_IN_SEPERATE_PROCESS", true);' . PHP_EOL .
			'define("AGAVI_TESTING_ORIGINAL_PHPUNIT_BOOTSTRAP", %s);',
			var_export($this->getOriginalBootstrap(), true)
		);

		$isolatedTestSettings = array(
			'environment' => $this->getIsolationEnvironment(),
			'defaultContext' => $this->getIsolationDefaultContext(),
			'clearCache' => $this->getClearCache(),
			'bootstrap' => $this->doBootstrap(),
		);
		$globals = sprintf(
			'$GLOBALS["AGAVI_TESTING_CONFIG"] = %s;' . PHP_EOL .
			'$GLOBALS["AGAVI_TESTING_ISOLATED_TEST_SETTINGS"] = %s;' . PHP_EOL .
			'$GLOBALS["__PHPUNIT_BOOTSTRAP"] = %s;',
			var_export(AgaviConfig::toArray(), true),
			var_export($isolatedTestSettings, true),
			var_export(__DIR__ . '/scripts/IsolatedBootstrap.php', true)
		);

		$code = '<?php' . PHP_EOL . PHP_EOL . $fileAutoloader . PHP_EOL . PHP_EOL . $constants . PHP_EOL . PHP_EOL . $globals . PHP_EOL;

		$script = tempnam(sys_get_temp_dir(), 'agavi-isolation-');
		file_put_contents($script, $code);

		// PHPUnit only passes global variables to the isolated process when
		// global state is preserved, so the Agavi specific settings are passed
		// through a file in the temporary directory instead. The name contains
		// the process id of the parent process, so that parallel test runs do
		// not interfere with each other.
		$settingsFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'agavi-isolation-' . getmypid() . '.ser';
		file_put_contents($settingsFile, serialize(array(
			'config' => AgaviConfig::toArray(),
			'settings' => $isolatedTestSettings,
			'bootstrap' => $this->getOriginalBootstrap(),
			'script' => $script,
			'abstractTestFiles' => self::getAbstractTestFiles(),
		)));

		putenv('AGAVI_TESTING_ISOLATION=' . $settingsFile);
		$_ENV['AGAVI_TESTING_ISOLATION'] = $settingsFile;
		$_SERVER['AGAVI_TESTING_ISOLATION'] = $settingsFile;
	}

	/**
	 * Register a file that declares an abstract test class.
	 *
	 * Abstract test classes are not part of a test suite, but they are required
	 * by the test files that extend them, so they have to be loaded in the
	 * isolated process as well.
	 *
	 * @param      string The path to the file.
	 *
	 * @author     Felix Gilcher <felix.gilcher@bitextender.com>
	 * @since      1.1.0
	 */
	public static function registerAbstractTestFile($file)
	{
		self::$abstractTestFiles[realpath($file)] = true;
	}

	/**
	 * Get the files that declare abstract test classes.
	 *
	 * @return     array The paths to the files.
	 *
	 * @author     Felix Gilcher <felix.gilcher@bitextender.com>
	 * @since      1.1.0
	 */
	public static function getAbstractTestFiles()
	{
		return array_keys(self::$abstractTestFiles);
	}

	/**
	 * Determine the bootstrap script of the current PHPUnit run.
	 *
	 * @return     string|null The path to the original bootstrap script.
	 *
	 * @author     Felix Gilcher <felix.gilcher@bitextender.com>
	 * @since      1.1.0
	 */
	private function getOriginalBootstrap()
	{
		$bootstrap = null;

		try {
			$configuration = ConfigurationRegistry::get();
			if($configuration->hasBootstrap()) {
				$bootstrap = $configuration->bootstrap();
			}
		} catch(Throwable $e) {
			// no configuration available, fall back to the global
		}

		if($bootstrap === null && isset($GLOBALS['__PHPUNIT_BOOTSTRAP'])) {
			$bootstrap = $GLOBALS['__PHPUNIT_BOOTSTRAP'];
		}

		return $bootstrap;
	}

	/**
	 * Evaluate an HTML or XML string and assert its structure and/or contents.
	 *
	 * The first argument ($matcher) is an associative array that specifies the
	 * match criteria for the assertion:
	 *
	 *  - `id`           : the node with the given id attribute must match the
	 *                     corresponding value.
	 *  - `tag`          : the node type must match the corresponding value.
	 *  - `attributes`   : a hash. The node's attributes must match the
	 *                     corresponding values in the hash.
	 *  - `content`      : The text content must match the given value.
	 *  - `parent`       : a hash. The node's parent must match the
	 *                     corresponding hash.
	 *  - `child`        : a hash. At least one of the node's immediate children
	 *                     must meet the criteria described by the hash.
	 *  - `ancestor`     : a hash. At least one of the node's ancestors must
	 *                     meet the criteria described by the hash.
	 *  - `descendant`   : a hash. At least one of the node's descendants must
	 *                     meet the criteria described by the hash.
	 *  - `children`     : a hash, for counting children of a node.
	 *                     Accepts the keys:
	 *    - `count`        : a number which must equal the number of children
	 *                       that match
	 *    - `less_than`    : the number of matching children must be greater
	 *                       than this number
	 *    - `greater_than` : the number of matching children must be less than
	 *                       this number
	 *    - `only`         : another hash consisting of the keys to use to match
	 *                       on the children, and only matching children will be
	 *                       counted
	 *
	 * <code>
	 * // Matcher that asserts that there is an element with an id="my_id".
	 * $matcher = array('id' => 'my_id');
	 *
	 * // Matcher that asserts that there is a "span" tag.
	 * $matcher = array('tag' => 'span');
	 *
	 * // Matcher that asserts that there is a "span" tag with the content
	 * // "Hello World".
	 * $matcher = array('tag' => 'span', 'content' => 'Hello World');
	 *
	 * // Matcher that asserts that there is a "span" tag with content matching
	 * // the regular expression pattern.
	 * $matcher = array('tag' => 'span', 'content' => 'regexp:/Try P(HP|ython)/');
	 *
	 * // Matcher that asserts that there is a "span" with an "list" class
	 * // attribute.
	 * $matcher = array(
	 *   'tag'        => 'span',
	 *   'attributes' => array('class' => 'list')
	 * );
	 *
	 * // Matcher that asserts that there is a "span" inside of a "div".
	 * $matcher = array(
	 *   'tag'    => 'span',
	 *   'parent' => array('tag' => 'div')
	 * );
	 *
	 * // Matcher that asserts that there is a "span" somewhere inside a
	 * // "table".
	 * $matcher = array(
	 *   'tag'      => 'span',
	 *   'ancestor' => array('tag' => 'table')
	 * );
	 *
	 * // Matcher that asserts that there is a "span" with at least one "em"
	 * // child.
	 * $matcher = array(
	 *   'tag'   => 'span',
	 *   'child' => array('tag' => 'em')
	 * );
	 *
	 * // Matcher that asserts that there is a "span" containing a (possibly
	 * // nested) "strong" tag.
	 * $matcher = array(
	 *   'tag'        => 'span',
	 *   'descendant' => array('tag' => 'strong')
	 * );
	 *
	 * // Matcher that asserts that there is a "span" containing 5-10 "em" tags
	 * // as immediate children.
	 * $matcher = array(
	 *   'tag'      => 'span',
	 *   'children' => array(
	 *     'less_than'    => 11,
	 *     'greater_than' => 4,
	 *     'only'         => array('tag' => 'em')
	 *   )
	 * );
	 *
	 * // Matcher that asserts that there is a "div", with an "ul" ancestor and
	 * // a "li" parent (with class="enum"), and containing a "span" descendant
	 * // that contains an element with id="my_test" and the text "Hello World".
	 * $matcher = array(
	 *   'tag'        => 'div',
	 *   'ancestor'   => array('tag' => 'ul'),
	 *   'parent'     => array(
	 *     'tag'        => 'li',
	 *     'attributes' => array('class' => 'enum')
	 *   ),
	 *   'descendant' => array(
	 *     'tag'   => 'span',
	 *     'child' => array(
	 *       'id'      => 'my_test',
	 *       'content' => 'Hello World'
	 *     )
	 *   )
	 * );
	 *
	 * // Use assertTag() to apply a $matcher to a piece of $html.
	 * $this->assertTag($matcher, $html);
	 *
	 * // Use assertTag() to apply a $matcher to a piece of $xml.
	 * $this->assertTag($matcher, $xml, '', false);
	 * </code>
	 *
	 * The second argument ($actual) is a string containing either HTML or
	 * XML text to be tested.
	 *
	 * The third argument ($message) is an optional message that will be
	 * used if the assertion fails.
	 *
	 * The fourth argument ($html) is an optional flag specifying whether
	 * to load the $actual string into a DOMDocument using the HTML or
	 * XML load strategy.  It is true by default, which assumes the HTML
	 * load strategy.  In many cases, this will be acceptable for XML as well.
	 *
	 * This assertion was removed from PHPUnit in version 4.0, Agavi keeps it
	 * for backwards compatibility of existing test suites.
	 *
	 * @param array  $matcher
	 * @param string $actual
	 * @param string $message
	 * @param bool   $isHtml
	 * @since  Method available since Release 3.3.0
	 */
	public static function assertTag($matcher, $actual, $message = '', $isHtml = true)
	{
		$dom     = self::load($actual, $isHtml);
		$tags    = self::findNodes($dom, $matcher, $isHtml);
		$matched = count($tags) > 0 && $tags[0] instanceof DOMNode;

		self::assertTrue($matched, $message);
	}

	/**
	 * This assertion is the exact opposite of assertTag().
	 *
	 * Rather than asserting that $matcher results in a match, it asserts that
	 * $matcher does not match.
	 *
	 * This assertion was removed from PHPUnit in version 4.0, Agavi keeps it
	 * for backwards compatibility of existing test suites.
	 *
	 * @param array  $matcher
	 * @param string $actual
	 * @param string $message
	 * @param bool   $isHtml
	 * @since  Method available since Release 3.3.0
	 */
	public static function assertNotTag($matcher, $actual, $message = '', $isHtml = true)
	{
		$dom     = self::load($actual, $isHtml);
		$tags    = self::findNodes($dom, $matcher, $isHtml);
		$matched = count($tags) > 0 && $tags[0] instanceof DOMNode;

		self::assertFalse($matched, $message);
	}


	/**
	 * Gets elements by case insensitive tagname.
	 *
	 * @param  DOMDocument $dom
	 * @param  string      $tag
	 * @return DOMNodeList
	 * @since  Method available since Release 3.4.0
	 */
	protected static function getElementsByCaseInsensitiveTagName(DOMDocument $dom, $tag)
	{
		$elements = $dom->getElementsByTagName(strtolower($tag));

		if ($elements->length == 0) {
			$elements = $dom->getElementsByTagName(strtoupper($tag));
		}

		return $elements;
	}

	/**
	 * Get the text value of this node's child text node.
	 *
	 * @param  DOMNode $node
	 * @return string
	 * @since  Method available since Release 3.3.0
	 * @author Mike Naberezny <mike@maintainable.com>
	 * @author Derek DeVries <derek@maintainable.com>
	 */
	protected static function getNodeText(DOMNode $node)
	{
		if (!$node->childNodes instanceof DOMNodeList) {
			return '';
		}

		$result = '';

		foreach ($node->childNodes as $childNode) {
			if ($childNode->nodeType === XML_TEXT_NODE) {
				$result .= trim($childNode->data) . ' ';
			} else {
				$result .= self::getNodeText($childNode);
			}
		}

		return str_replace('  ', ' ', $result);
	}


	/**
	 * Recursively get flat array of all descendants of this node.
	 *
	 * @param  DOMNode $node
	 * @return array
	 * @since  Method available since Release 3.3.0
	 * @author Mike Naberezny <mike@maintainable.com>
	 * @author Derek DeVries <derek@maintainable.com>
	 */
	protected static function getDescendants(DOMNode $node)
	{
		$allChildren = array();
		$childNodes  = $node->childNodes ? $node->childNodes : array();

		foreach ($childNodes as $child) {
			if ($child->nodeType === XML_CDATA_SECTION_NODE ||
				$child->nodeType === XML_TEXT_NODE) {
				continue;
			}

			$children    = self::getDescendants($child);
			$allChildren = array_merge($allChildren, $children, array($child));
		}

		return isset($allChildren) ? $allChildren : array();
	}


	/**
	 * Parse out the options from the tag using DOM object tree.
	 *
	 * @param  DOMDocument $dom
	 * @param  array       $options
	 * @param  boolean     $isHtml
	 * @return array
	 * @since  Method available since Release 3.3.0
	 * @author Mike Naberezny <mike@maintainable.com>
	 * @author Derek DeVries <derek@maintainable.com>
	 */
	public static function findNodes(DOMDocument $dom, array $options, $isHtml = TRUE)
	{
		$valid = array(
		  'id', 'class', 'tag', 'content', 'attributes', 'parent',
		  'child', 'ancestor', 'descendant', 'children'
		);

		$filtered = array();
		$nodes    = array();
		$options  = self::assertValidKeys($options, $valid);

		// find the element by id
		if ($options['id']) {
			$options['attributes']['id'] = $options['id'];
		}

		if ($options['class']) {
			$options['attributes']['class'] = $options['class'];
		}

		// find the element by a tag type
		if ($options['tag']) {
			if ($isHtml) {
				$elements = self::getElementsByCaseInsensitiveTagName(
				  $dom, $options['tag']
				);
			} else {
				$elements = $dom->getElementsByTagName($options['tag']);
			}

			foreach ($elements as $element) {
				$nodes[] = $element;
			}

			if (empty($nodes)) {
				return FALSE;
			}
		}

		// no tag selected, get them all
		else {
			$tags = array(
			  'a', 'abbr', 'acronym', 'address', 'area', 'b', 'base', 'bdo',
			  'big', 'blockquote', 'body', 'br', 'button', 'caption', 'cite',
			  'code', 'col', 'colgroup', 'dd', 'del', 'div', 'dfn', 'dl',
			  'dt', 'em', 'fieldset', 'form', 'frame', 'frameset', 'h1', 'h2',
			  'h3', 'h4', 'h5', 'h6', 'head', 'hr', 'html', 'i', 'iframe',
			  'img', 'input', 'ins', 'kbd', 'label', 'legend', 'li', 'link',
			  'map', 'meta', 'noframes', 'noscript', 'object', 'ol', 'optgroup',
			  'option', 'p', 'param', 'pre', 'q', 'samp', 'script', 'select',
			  'small', 'span', 'strong', 'style', 'sub', 'sup', 'table',
			  'tbody', 'td', 'textarea', 'tfoot', 'th', 'thead', 'title',
			  'tr', 'tt', 'ul', 'var'
			);

			foreach ($tags as $tag) {
				if ($isHtml) {
					$elements = self::getElementsByCaseInsensitiveTagName(
					  $dom, $tag
					);
				} else {
					$elements = $dom->getElementsByTagName($tag);
				}

				foreach ($elements as $element) {
					$nodes[] = $element;
				}
			}

			if (empty($nodes)) {
				return FALSE;
			}
		}

		// filter by attributes
		if ($options['attributes']) {
			foreach ($nodes as $node) {
				$invalid = FALSE;

				foreach ($options['attributes'] as $name => $value) {
					// match by regexp if like "regexp:/foo/i"
					if (preg_match('/^regexp\s*:\s*(.*)/i', $value, $matches)) {
						if (!preg_match($matches[1], $node->getAttribute($name))) {
							$invalid = TRUE;
						}
					}

					// class can match only a part
					else if ($name == 'class') {
						// split to individual classes
						$findClasses = explode(
						  ' ', preg_replace("/\s+/", " ", $value)
						);

						$allClasses = explode(
						  ' ',
						  preg_replace("/\s+/", " ", $node->getAttribute($name))
						);

						// make sure each class given is in the actual node
						foreach ($findClasses as $findClass) {
							if (!in_array($findClass, $allClasses)) {
								$invalid = TRUE;
							}
						}
					}

					// match by exact string
					else {
						if ($node->getAttribute($name) != $value) {
							$invalid = TRUE;
						}
					}
				}

				// if every attribute given matched
				if (!$invalid) {
					$filtered[] = $node;
				}
			}

			$nodes    = $filtered;
			$filtered = array();

			if (empty($nodes)) {
				return FALSE;
			}
		}

		// filter by content
		if ($options['content'] !== NULL) {
			foreach ($nodes as $node) {
				$invalid = FALSE;

				// match by regexp if like "regexp:/foo/i"
				if (preg_match('/^regexp\s*:\s*(.*)/i', $options['content'], $matches)) {
					if (!preg_match($matches[1], self::getNodeText($node))) {
						$invalid = TRUE;
					}
				}

				// match by exact string
				else if (strstr(self::getNodeText($node), $options['content']) === FALSE) {
					$invalid = TRUE;
				}

				if (!$invalid) {
					$filtered[] = $node;
				}
			}

			$nodes    = $filtered;
			$filtered = array();

			if (empty($nodes)) {
				return FALSE;
			}
		}

		// filter by parent node
		if ($options['parent']) {
			$parentNodes = self::findNodes($dom, $options['parent']);
			$parentNode  = isset($parentNodes[0]) ? $parentNodes[0] : NULL;

			foreach ($nodes as $node) {
				if ($parentNode !== $node->parentNode) {
					break;
				}

				$filtered[] = $node;
			}

			$nodes    = $filtered;
			$filtered = array();

			if (empty($nodes)) {
				return FALSE;
			}
		}

		// filter by child node
		if ($options['child']) {
			$childNodes = self::findNodes($dom, $options['child']);
			$childNodes = !empty($childNodes) ? $childNodes : array();

			foreach ($nodes as $node) {
				foreach ($node->childNodes as $child) {
					foreach ($childNodes as $childNode) {
						if ($childNode === $child) {
							$filtered[] = $node;
						}
					}
				}
			}

			$nodes    = $filtered;
			$filtered = array();

			if (empty($nodes)) {
				return FALSE;
			}
		}

		// filter by ancestor
		if ($options['ancestor']) {
			$ancestorNodes = self::findNodes($dom, $options['ancestor']);
			$ancestorNode  = isset($ancestorNodes[0]) ? $ancestorNodes[0] : NULL;

			foreach ($nodes as $node) {
				$parent = $node->parentNode;

				while ($parent && $parent->nodeType != XML_HTML_DOCUMENT_NODE) {
					if ($parent === $ancestorNode) {
						$filtered[] = $node;
					}

					$parent = $parent->parentNode;
				}
			}

			$nodes    = $filtered;
			$filtered = array();

			if (empty($nodes)) {
				return FALSE;
			}
		}

		// filter by descendant
		if ($options['descendant']) {
			$descendantNodes = self::findNodes($dom, $options['descendant']);
			$descendantNodes = !empty($descendantNodes) ? $descendantNodes : array();

			foreach ($nodes as $node) {
				foreach (self::getDescendants($node) as $descendant) {
					foreach ($descendantNodes as $descendantNode) {
						if ($descendantNode === $descendant) {
							$filtered[] = $node;
						}
					}
				}
			}

			$nodes    = $filtered;
			$filtered = array();

			if (empty($nodes)) {
				return FALSE;
			}
		}

		// filter by children
		if ($options['children']) {
			$validChild   = array('count', 'greater_than', 'less_than', 'only');
			$childOptions = self::assertValidKeys(
							  $options['children'], $validChild
							);

			foreach ($nodes as $node) {
				$childNodes = $node->childNodes;
				$children   = array();

				foreach ($childNodes as $childNode) {
					if ($childNode->nodeType !== XML_CDATA_SECTION_NODE &&
						$childNode->nodeType !== XML_TEXT_NODE) {
						$children[] = $childNode;
					}
				}

				// we must have children to pass this filter
				if (!empty($children)) {
					// exact count of children
					if ($childOptions['count'] !== NULL) {
						if (count($children) !== $childOptions['count']) {
							break;
						}
					}

					// range count of children
					else if ($childOptions['less_than']    !== NULL &&
							$childOptions['greater_than'] !== NULL) {
						if (count($children) >= $childOptions['less_than'] ||
							count($children) <= $childOptions['greater_than']) {
							break;
						}
					}

					// less than a given count
					else if ($childOptions['less_than'] !== NULL) {
						if (count($children) >= $childOptions['less_than']) {
							break;
						}
					}

					// more than a given count
					else if ($childOptions['greater_than'] !== NULL) {
						if (count($children) <= $childOptions['greater_than']) {
							break;
						}
					}

					// match each child against a specific tag
					if ($childOptions['only']) {
						$onlyNodes = self::findNodes(
						  $dom, $childOptions['only']
						);

						// try to match each child to one of the 'only' nodes
						foreach ($children as $child) {
							$matched = FALSE;

							foreach ($onlyNodes as $onlyNode) {
								if ($onlyNode === $child) {
									$matched = TRUE;
								}
							}

							if (!$matched) {
								break(2);
							}
						}
					}

					$filtered[] = $node;
				}
			}

			$nodes    = $filtered;
			$filtered = array();

			if (empty($nodes)) {
				return;
			}
		}

		// return the first node that matches all criteria
		return !empty($nodes) ? $nodes : array();
	}


	/**
	 * Load an $actual document into a DOMDocument.  This is called
	 * from the selector assertions.
	 *
	 * If $actual is already a DOMDocument, it is returned with
	 * no changes.  Otherwise, $actual is loaded into a new DOMDocument
	 * as either HTML or XML, depending on the value of $isHtml.
	 *
	 * Note: prior to PHPUnit 3.3.0, this method loaded a file and
	 * not a string as it currently does.  To load a file into a
	 * DOMDocument, use loadFile() instead.
	 *
	 * @param  string|DOMDocument  $actual
	 * @param  boolean             $isHtml
	 * @param  string              $filename
	 * @return DOMDocument
	 * @since  Method available since Release 3.3.0
	 * @author Mike Naberezny <mike@maintainable.com>
	 * @author Derek DeVries <derek@maintainable.com>
	 */
	public static function load($actual, $isHtml = FALSE, $filename = '')
	{
		if ($actual instanceof DOMDocument) {
			return $actual;
		}

		$internal  = libxml_use_internal_errors(TRUE);
		$reporting = error_reporting(0);
		$dom       = new DOMDocument;

		if ($isHtml) {
			$loaded = $dom->loadHTML($actual);
		} else {
			$loaded = $dom->loadXML($actual);
		}

		libxml_use_internal_errors($internal);
		error_reporting($reporting);

		if ($loaded === FALSE) {
			$message = '';

			foreach (libxml_get_errors() as $error) {
				$message .= $error->message;
			}

			if ($filename != '') {
				throw new \PHPUnit\Framework\Exception(
				  sprintf(
					'Could not load "%s".%s',

					$filename,
					$message != '' ? "\n" . $message : ''
				  )
				);
			} else {
				throw new \PHPUnit\Framework\Exception($message);
			}
		}

		return $dom;
	}


	/**
	 * Validate list of keys in the associative array.
	 *
	 * @param  array $hash
	 * @param  array $validKeys
	 * @return array
	 * @throws InvalidArgumentException
	 * @since  Method available since Release 3.3.0
	 * @author Mike Naberezny <mike@maintainable.com>
	 * @author Derek DeVries <derek@maintainable.com>
	 */
	public static function assertValidKeys(array $hash, array $validKeys)
	{
		$valids = array();

		// Normalize validation keys so that we can use both indexed and
		// associative arrays.
		foreach ($validKeys as $key => $val) {
			is_int($key) ? $valids[$val] = NULL : $valids[$key] = $val;
		}

		$validKeys = array_keys($valids);

		// Check for invalid keys.
		foreach ($hash as $key => $value) {
			if (!in_array($key, $validKeys)) {
				$unknown[] = $key;
			}
		}

		if (!empty($unknown)) {
			throw new InvalidArgumentException(
			  'Unknown key(s): ' . implode(', ', $unknown)
			);
		}

		// Add default values for any valid keys that are empty.
		foreach ($valids as $key => $value) {
			if (!isset($hash[$key])) {
				$hash[$key] = $value;
			}
		}

		return $hash;
	}

}
