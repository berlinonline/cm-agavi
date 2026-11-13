<?php

// +---------------------------------------------------------------------------+
// | This file is part of the Agavi package.                                   |
// | Copyright (c) 2005-2014 the Agavi Project.                                |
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
use PHPUnit\Framework\TestSuite as PhpUnitTestSuite;
use PHPUnit\Runner\Extension\ExtensionCapabilities;
use PHPUnit\Runner\TestRunHistory\NullTestRunHistory;
use PHPUnit\Runner\Version;
use PHPUnit\TestRunner\TestResult\Facade as TestResultFacade;
use PHPUnit\TextUI\CliArguments\Builder as CliConfigurationBuilder;
use PHPUnit\TextUI\CliArguments\Configuration as CliConfiguration;
use PHPUnit\TextUI\CliArguments\Exception as CliArgumentsException;
use PHPUnit\TextUI\CliArguments\XmlConfigurationFileFinder;
use PHPUnit\TextUI\Configuration\Configuration;
use PHPUnit\TextUI\Configuration\File;
use PHPUnit\TextUI\Configuration\FileCollection;
use PHPUnit\TextUI\Configuration\Registry;
use PHPUnit\TextUI\Configuration\TestDirectory;
use PHPUnit\TextUI\Configuration\TestDirectoryCollection;
use PHPUnit\TextUI\Configuration\TestFile;
use PHPUnit\TextUI\Configuration\TestFileCollection;
use PHPUnit\TextUI\Configuration\TestSuite;
use PHPUnit\TextUI\Output\Facade as OutputFacade;
use PHPUnit\TextUI\ShellExitCodeCalculator;
use PHPUnit\TextUI\TestRunner;
use PHPUnit\TextUI\XmlConfiguration\DefaultConfiguration;
use PHPUnit\TextUI\XmlConfiguration\Loader as XmlConfigurationLoader;
use PHPUnit\Util\VersionComparisonOperator;
use SebastianBergmann\Timer\Timer;

/**
 * Main framework class used for running tests on the command line interface.
 *
 * PHPUnit 10 and later no longer offer a command line interface that can be
 * extended by subclasses. This class therefore reimplements the parts of
 * PHPUnit's TextUI\Application that Agavi needs to hook into: it parses the
 * command line, bootstraps Agavi, builds the test suite from Agavi's own
 * suites.xml configuration file and then runs PHPUnit's regular test runner
 * with the resulting configuration.
 *
 * @package    agavi
 * @subpackage testing
 *
 * @author     Dominik del Bondio <dominik.del.bondio@bitextender.com>
 * @copyright  Authors
 * @copyright  The Agavi Project
 *
 * @since      1.1.0
 */
class AgaviPhpUnitCli
{
	/**
	 * @var        array cache for the result of isAbstractTestFile()
	 */
	private static $abstractTestFiles = array();

	/**
	 * The name of the environment to bootstrap Agavi with.
	 *
	 * @var        string
	 */
	protected $environment;

	/**
	 * The names of the Agavi test suites to include in the test run. An empty
	 * array means all suites.
	 *
	 * @var        string[]
	 */
	protected $includeSuites = array();

	/**
	 * The names of the Agavi test suites to exclude from the test run.
	 *
	 * @var        string[]
	 */
	protected $excludeSuites = array();

	/**
	 * Whether configuration variables in the PHPUnit configuration file should
	 * be expanded.
	 *
	 * @var        bool
	 */
	protected $expandConfiguration = true;

	/**
	 * The parsed command line configuration.
	 *
	 * @var        CliConfiguration
	 */
	protected $cliConfiguration;

	/**
	 * The path to the PHPUnit configuration file, or false if there is none.
	 *
	 * @var        string|false
	 */
	protected $configurationFile = false;

	/**
	 * @author     Dominik del Bondio <dominik.del.bondio@bitextender.com>
	 * @since      1.1.0
	 */
	public function __construct()
	{
		$this->environment = !empty($_SERVER['AGAVI_ENVIRONMENT']) ? $_SERVER['AGAVI_ENVIRONMENT'] : 'testing';
	}

	/**
	 * Dispatch the test run.
	 *
	 * @param      array An array containing the command line arguments
	 * @param      bool  Whether exit() should be called with an appropriate shell
	 *                   exit status to indicate success or failures/errors.
	 *
	 * @return     int   The return process return code (if $exit was false)
	 *
	 * @author     Dominik del Bondio <dominik.del.bondio@bitextender.com>
	 * @since      1.1.0
	 */
	public static function dispatch($argv, $exit = true)
	{
		$command = new static();
		return $command->run($argv, $exit);
	}

	/**
	 * Run the test suite.
	 *
	 * @param      array An array containing the command line arguments
	 * @param      bool  Whether exit() should be called with an appropriate shell
	 *                   exit status to indicate success or failures/errors.
	 *
	 * @return     int   The process return code (if $exit was false)
	 *
	 * @author     Dominik del Bondio <dominik.del.bondio@bitextender.com>
	 * @since      1.1.0
	 */
	public function run(array $argv, $exit = true)
	{
		$exitCode = $this->execute($argv);

		if($exit) {
			exit($exitCode);
		}

		return $exitCode;
	}

	/**
	 * Parse the command line, bootstrap Agavi and run the tests.
	 *
	 * @param      array The command line arguments.
	 *
	 * @return     int   The shell exit code.
	 *
	 * @author     Dominik del Bondio <dominik.del.bondio@bitextender.com>
	 * @since      1.1.0
	 */
	protected function execute(array $argv)
	{
		$this->handleArguments($argv);

		if($this->cliConfiguration->help()) {
			$this->showHelp();
			return 0;
		}

		$this->bootstrap($this->environment);

		$configuration = $this->createConfiguration();

		OutputFacade::init($configuration, ExtensionCapabilities::none());

		TestResultFacade::init();

		EventFacade::instance()->registerSubscriber(new AgaviPhpUnitIsolationSubscriber());

		EventFacade::instance()->seal();

		$testSuite = $this->createTestSuite($configuration);

		$timer = new Timer();
		$timer->start();

		$runner = new TestRunner(EventFacade::emitter());
		$runner->run($configuration, new NullTestRunHistory(), $testSuite);

		$duration = $timer->stop();

		$result = TestResultFacade::result();

		OutputFacade::printResult($result, null, $duration, $configuration->hasSpecificDeprecationToStopOn());

		$exitCode = (new ShellExitCodeCalculator())->calculate($configuration, $result);

		EventFacade::emitter()->applicationFinished($exitCode);

		return $exitCode;
	}

	/**
	 * Parse the command line arguments and build the CLI configuration.
	 *
	 * @param      array The command line arguments.
	 *
	 * @author     Dominik del Bondio <dominik.del.bondio@bitextender.com>
	 * @since      1.1.0
	 */
	protected function handleArguments(array $argv)
	{
		$longOptions = array(
			'environment=',
			'include-suite=',
			'exclude-suite=',
			'no-expand-configuration',
		);

		$filteredArgv = array($argv[0]);
		$values = array();

		for($i = 1; $i < count($argv); $i++) {
			$argument = $argv[$i];

			if(!preg_match('/^--([^=]+)(?:=(.*))?$/', $argument, $matches)) {
				$filteredArgv[] = $argument;
				continue;
			}

			$name = $matches[1];
			$value = isset($matches[2]) ? $matches[2] : null;

			switch($name) {
				case 'environment':
				case 'include-suite':
				case 'exclude-suite':
					if($value === null) {
						if(!isset($argv[$i + 1])) {
							$this->exitWithErrorMessage(sprintf('Option --%1$s requires a value.', $name));
						}
						$value = $argv[++$i];
					}
					$values[$name][] = $value;
					break;

				case 'no-expand-configuration':
					$values[$name] = true;
					break;

				default:
					$filteredArgv[] = $argument;
					break;
			}
		}

		if(!empty($values['environment'])) {
			$this->environment = end($values['environment']);
		}

		if(!empty($values['include-suite'])) {
			foreach($values['include-suite'] as $value) {
				$this->includeSuites = array_merge($this->includeSuites, explode(',', $value));
			}
		}

		if(!empty($values['exclude-suite'])) {
			foreach($values['exclude-suite'] as $value) {
				$this->excludeSuites = array_merge($this->excludeSuites, explode(',', $value));
			}
		}

		if(!empty($values['no-expand-configuration'])) {
			$this->expandConfiguration = false;
		}

		try {
			$this->cliConfiguration = (new CliConfigurationBuilder(EventFacade::emitter()))->fromParameters($filteredArgv);
		} catch(CliArgumentsException $e) {
			$this->exitWithErrorMessage($e->getMessage());
		}

		// use the default configuration only if another configuration was not given as command line argument
		$configurationFile = (new XmlConfigurationFileFinder())->find($this->cliConfiguration);

		if($configurationFile === false) {
			$defaultConfigPath = AgaviConfig::get('core.testing_dir') . '/config/phpunit.xml';
			if(!$this->cliConfiguration->hasConfigurationFile() && is_file($defaultConfigPath)) {
				$configurationFile = realpath($defaultConfigPath);
			}
		}

		if($configurationFile !== false && $this->expandConfiguration) {
			$configurationFile = $this->expandConfiguration($configurationFile);
		}

		$this->configurationFile = $configurationFile;
	}

	/**
	 * Build the merged PHPUnit configuration from the command line and the
	 * (possibly expanded) XML configuration file.
	 *
	 * @return     Configuration The PHPUnit configuration to run with.
	 *
	 * @author     Dominik del Bondio <dominik.del.bondio@bitextender.com>
	 * @since      1.1.0
	 */
	protected function createConfiguration()
	{
		if($this->configurationFile === false) {
			$xmlConfiguration = DefaultConfiguration::create();
		} else {
			$xmlConfiguration = (new XmlConfigurationLoader(EventFacade::emitter()))->load($this->configurationFile);
		}

		return Registry::init($this->cliConfiguration, $xmlConfiguration, EventFacade::emitter());
	}

	/**
	 * Build the test suite from the Agavi suites configuration file.
	 *
	 * @param      Configuration The PHPUnit configuration of this run.
	 *
	 * @return     PhpUnitTestSuite The test suite to run.
	 *
	 * @author     Dominik del Bondio <dominik.del.bondio@bitextender.com>
	 * @since      1.1.0
	 */
	protected function createTestSuite(Configuration $configuration)
	{
		$suites = require(AgaviConfigCache::checkConfig(AgaviConfig::get('core.testing_dir') . '/config/suites.xml'));

		$includeSuites = $this->includeSuites;
		$excludeSuites = $this->excludeSuites;

		if($includeSuites === array()) {
			$includeSuites = $configuration->includeTestSuites();
		}

		if($excludeSuites === array()) {
			$excludeSuites = $configuration->excludeTestSuites();
		}

		$configuredSuites = array();
		$excludes = array();

		foreach($suites as $name => $suite) {
			if($includeSuites !== array() && !in_array($name, $includeSuites)) {
				continue;
			}

			if(in_array($name, $excludeSuites)) {
				continue;
			}

			$configuredSuites[$name] = array(
				'suite' => $this->createSuiteConfiguration($name, $suite),
				'includes' => $suite['includes'],
			);

			foreach($suite['excludes'] as $exclude) {
				$excludes[] = basename($exclude);
			}
		}

		if($configuredSuites === array()) {
			$this->exitWithErrorMessage('No test suites found.');
		}

		$masterSuite = PhpUnitTestSuite::empty('Master', EventFacade::emitter());

		foreach($configuredSuites as $configuredSuite) {
			$masterSuite->addTest($this->buildSuite($configuredSuite['suite'], $configuredSuite['includes'], $excludes));
		}

		return $masterSuite;
	}

	/**
	 * Build a PHPUnit test suite from an Agavi suite definition.
	 *
	 * @param      TestSuite The test suite configuration value.
	 * @param      array     The include patterns of the suite.
	 * @param      array     The names of files that must not be added.
	 *
	 * @return     PhpUnitTestSuite The test suite to add to the master suite.
	 *
	 * @author     Dominik del Bondio <dominik.del.bondio@bitextender.com>
	 * @since      1.1.0
	 */
	protected function buildSuite(TestSuite $suite, array $includes = array(), array $excludes = array())
	{
		$testSuite = PhpUnitTestSuite::empty($suite->name(), EventFacade::emitter());

		foreach($suite->directories() as $directory) {
			$files = array();
			$iterator = new RecursiveIteratorIterator(
				new AgaviRecursiveDirectoryFilterIterator(
					new RecursiveDirectoryIterator($directory->path()),
					$includes,
					$excludes
				),
				RecursiveIteratorIterator::CHILD_FIRST
			);
			foreach($iterator as $fileInfo) {
				if($fileInfo->isFile()) {
					$files[] = $fileInfo->getPathName();
				}
			}
			// ensure that the execution order of the tests is always in deterministic
			// order and doesn't depend on the filesystem order
			sort($files);

			// abstract base classes (e.g. AgaviWebRequestDataHolderTest) are not
			// added to the suite, but have to be loaded before the tests that
			// extend them
			$testFiles = array();
			foreach($files as $file) {
				if($this->isAbstractTestFile($file)) {
					require_once($file);
					AgaviPhpUnitTestCase::registerAbstractTestFile($file);
				} else {
					$testFiles[] = $file;
				}
			}

			foreach($testFiles as $file) {
				$testSuite->addTestFile($file);
			}
		}

		foreach($suite->files() as $file) {
			$testSuite->addTestFile($file->path());
		}

		$this->prepareIsolation($testSuite);

		return $testSuite;
	}

	/**
	 * Prepare the Agavi isolation settings for all tests in the given suite.
	 *
	 * PHPUnit 10 and later no longer call a hook method before a test is run in
	 * isolation, so the settings have to be written before the test run starts.
	 *
	 * @param      PhpUnitTestSuite The test suite to prepare.
	 *
	 * @author     Felix Gilcher <felix.gilcher@bitextender.com>
	 * @since      1.1.0
	 */
	protected function prepareIsolation(PhpUnitTestSuite $suite)
	{
		foreach($suite as $test) {
			if($test instanceof PhpUnitTestSuite) {
				$this->prepareIsolation($test);
				continue;
			}

			if($test instanceof AgaviPhpUnitTestCase) {
				AgaviPhpUnitTestCase::prepareIsolation($test);
			}
		}
	}

	/**
	 * Determine whether the given file declares an abstract test class.
	 *
	 * Abstract test classes are base classes for other tests and must not be
	 * added to the test suite, but they have to be loaded so that the tests
	 * extending them can be instantiated.
	 *
	 * @param      string The path to the test file.
	 *
	 * @return     bool   True if the file declares an abstract test class.
	 *
	 * @author     Dominik del Bondio <dominik.del.bondio@bitextender.com>
	 * @since      1.1.0
	 */
	protected function isAbstractTestFile($file)
	{
		$realpath = realpath($file);

		if(isset(self::$abstractTestFiles[$realpath])) {
			return self::$abstractTestFiles[$realpath];
		}

		try {
			require_once($file);
		} catch(Throwable $e) {
			return self::$abstractTestFiles[$realpath] = false;
		}

		$result = false;
		foreach(get_declared_classes() as $className) {
			$reflection = new ReflectionClass($className);
			if($reflection->getFileName() === $realpath && $reflection->isAbstract()) {
				$result = true;
				break;
			}
		}

		return self::$abstractTestFiles[$realpath] = $result;
	}

	/**
	 * Create a PHPUnit test suite configuration value from an Agavi suite
	 * definition.
	 *
	 * @param      string The name of the suite.
	 * @param      array  The suite definition from suites.xml.
	 *
	 * @return     TestSuite The test suite configuration value.
	 *
	 * @author     Dominik del Bondio <dominik.del.bondio@bitextender.com>
	 * @since      1.1.0
	 */
	protected function createSuiteConfiguration($name, array $suite)
	{
		$base = (null == $suite['base']) ? 'tests' : $suite['base'];
		if(!AgaviToolkit::isPathAbsolute($base)) {
			$base = AgaviConfig::get('core.testing_dir') . '/' . $base;
		}

		$directories = array();
		$excludes = array();

		if(!empty($suite['includes'])) {
			$directories[] = new TestDirectory(
				$base,
				'',
				'.php',
				PHP_VERSION,
				new VersionComparisonOperator('>='),
				array()
			);

			foreach($suite['excludes'] as $exclude) {
				$excludes[] = new File($base . '/' . ltrim($exclude, '/'));
			}
		}

		$files = array();
		foreach($suite['testfiles'] as $file) {
			if(!AgaviToolkit::isPathAbsolute($file)) {
				$file = $base . '/' . $file;
			}
			$files[] = new TestFile(
				$file,
				PHP_VERSION,
				new VersionComparisonOperator('>='),
				array()
			);
		}

		return new TestSuite(
			$name,
			TestDirectoryCollection::fromArray($directories),
			TestFileCollection::fromArray($files),
			FileCollection::fromArray($excludes)
		);
	}

	/**
	 * Show the help message.
	 *
	 * @author     Dominik del Bondio <dominik.del.bondio@bitextender.com>
	 * @since      1.1.0
	 */
	protected function showHelp()
	{
		echo 'Agavi PHPUnit runner (PHPUnit ' . Version::id() . ')' . PHP_EOL . PHP_EOL;
		echo 'Usage: run-tests.php [options] [--] <test file or directory>' . PHP_EOL . PHP_EOL;
		echo 'All PHPUnit command line options are supported, see "phpunit --help".' . PHP_EOL . PHP_EOL;
		echo <<<EOT
Agavi specific arguments:

  --environment <envname>   use environment named <envname> to run the tests.
                            Defaults to "testing".
  --include-suite <suites>  run only suites named <suite>, accepts a list of
                            suites, comma separated.
  --exclude-suite <suites>  run all but suites named <suite>, accepts a list
                            of suites, comma separated.
  --no-expand-configuration Don't expand configuration variables in the
                            configuration file

NOTE:
  Unless --no-expand-configuration is given the configuration file given to
  PHPUnit is generated in Agavi's cache directory. So you can't use relative
  paths in the configuration file. Use  %agavi.app_dir%, %core.testing_dir% or
  something applicable to your case.


EOT;
	}

	/**
	 * Print the given error message and terminate the process.
	 *
	 * @param      string The error message.
	 *
	 * @author     Dominik del Bondio <dominik.del.bondio@bitextender.com>
	 * @since      1.1.0
	 */
	protected function exitWithErrorMessage($message)
	{
		fwrite(STDERR, PHP_EOL . $message . PHP_EOL . PHP_EOL);
		exit(2);
	}

	/**
	 * Runs AgaviToolkit::expandDirectives() on all attributes and text nodes of
	 * the given file and writes a it to a new file in the Agavi cache directory.
	 *
	 * @param      string The path to the xml file
	 *
	 * @return     string The path to the expanded file
	 *
	 * @author     Dominik del Bondio <dominik.del.bondio@bitextender.com>
	 * @since      1.1.0
	 */
	private static function expandConfiguration($file)
	{
		// file does not exist, let PHPUnit handle that case
		if(!is_readable($file) || !is_file($file)) {
			return $file;
		}

		$doc = new DOMDocument();
		$doc->substituteEntities = true;
		$doc->load($file);
		$xpath = new DOMXPath($doc);
		$attributeNodes = $xpath->query('//@*');
		foreach($attributeNodes as $attributeNode) {
			$attributeNode->value = AgaviToolkit::expandDirectives($attributeNode->value);
		}
		$textNodes = $xpath->query('//text()');
		foreach($textNodes as $textNode) {
			$textNode->nodeValue = AgaviToolkit::expandDirectives($textNode->nodeValue);
		}

		$translatedFile = self::getExpandedConfigurationFile($file);
		if(file_put_contents($translatedFile, $doc->saveXML()) === false) {
			throw new AgaviException(sprintf('Failed to write expanded PHPUnit configuration file "%s".', $translatedFile));
		}
		return $translatedFile;
	}

	/**
	 * Determine the path of the expanded PHPUnit configuration file.
	 *
	 * The file is written to a temporary directory instead of Agavi's cache
	 * directory, because bootstrapping Agavi clears the cache in debug mode.
	 *
	 * @param      string The path to the original configuration file.
	 *
	 * @return     string The path to the expanded configuration file.
	 *
	 * @author     Dominik del Bondio <dominik.del.bondio@bitextender.com>
	 * @since      1.1.0
	 */
	private static function getExpandedConfigurationFile($file)
	{
		$directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'agavi-phpunit';
		if(!is_dir($directory)) {
			mkdir($directory, 0700, true);
		}

		return $directory . DIRECTORY_SEPARATOR . basename($file) . '.' . sha1($file) . '.xml';
	}

	/**
	 * Startup the Agavi core
	 *
	 * @param      string environment the environment to use for this session.
	 *
	 * @author     Felix Gilcher <felix.gilcher@exozet.com>
	 * @author     Dominik del Bondio <dominik.del.bondio@bitextender.com>
	 * @since      1.1.0
	 */
	public static function bootstrap($environment = null)
	{
		if($environment === null) {
			// no env given? let's read one from testing.environment
			$environment = AgaviConfig::get('testing.environment');
		} elseif(AgaviConfig::has('testing.environment') && AgaviConfig::isReadonly('testing.environment')) {
			// env given, but testing.environment is read-only? then we must use that instead and ignore the given setting
			$environment = AgaviConfig::get('testing.environment');
		}

		if($environment === null) {
			// still no env? oh man...
			throw new Exception('You must supply an environment name to AgaviTesting::bootstrap() or set the name of the default environment to be used for testing in the configuration directive "testing.environment".');
		}

		// finally set the env to what we're really using now.
		AgaviConfig::set('testing.environment', $environment, true, true);

		// bootstrap the framework for autoload, config handlers etc.
		Agavi::bootstrap($environment);

		ini_set('include_path', get_include_path().PATH_SEPARATOR.dirname(__DIR__));

		$GLOBALS['AGAVI_CONFIG'] = AgaviConfig::toArray();
	}
}

?>
