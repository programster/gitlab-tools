<?php

/*
 * Runs the GitLab SDK's smoke tests in testing/tests/, against a fake GitLab, so they never need the network or a
 * token. Run it with: php gitlab-sdk/testing/main.php (from app/, once Composer has installed the dependencies).
 * Exits with 0 if everything passed, or 1 if anything failed.
 */

declare(strict_types = 1);

require_once(__DIR__ . '/../../vendor/autoload.php');
require_once(__DIR__ . '/SmokeTest.php');
require_once(__DIR__ . '/FakeGitlab.php');

use Programster\GitlabSdk\Testing\SmokeTest;

# The tests check things with assert(), which does nothing when zend.assertions is 0 or -1, so every test would pass
# without checking anything. It can be switched from 0 to 1 here, but -1 can only be changed in php.ini or on the
# command line.
if (ini_get('zend.assertions') !== '1' && @ini_set('zend.assertions', '1') === false)
{
    echo "zend.assertions must be 1 for the tests to check anything. Run: php -d zend.assertions=1 " . __FILE__ . "\n";
    exit(1);
}

ini_set('assert.exception', '1');

$smoke = new SmokeTest();
$testFiles = glob(__DIR__ . '/tests/*Test.php');
sort($testFiles);

foreach ($testFiles as $testFile)
{
    require $testFile;
}

$failures = $smoke->getFailures();
printf("PHP %s: %d passed, %d failed\n", PHP_VERSION, $smoke->getNumPassed(), count($failures));

foreach ($failures as $failure)
{
    echo "  FAIL {$failure}\n";
}

exit(count($failures) === 0 ? 0 : 1);
