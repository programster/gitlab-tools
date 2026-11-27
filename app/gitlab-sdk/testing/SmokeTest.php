<?php

/*
 * A small test runner for the smoke tests in testing/tests/. Each test is a named callback, which fails if it throws
 * (including a failed assert()) or raises a warning, notice or deprecation.
 */

declare(strict_types = 1);

namespace Programster\GitlabSdk\Testing;


final class SmokeTest
{
    private int $m_numPassed = 0;

    /** @var string[] */
    private array $m_failures = [];

    /** @var string[] */
    private array $m_warnings = [];


    public function __construct()
    {
        error_reporting(-1);

        $recordWarning = function (int $errorNumber, string $message, string $file, int $line) : bool {
            if (error_reporting() & $errorNumber)
            {
                $this->m_warnings[] = "[E{$errorNumber}] {$message} @ " . basename($file) . ":{$line}";
            }

            return true;
        };

        set_error_handler($recordWarning);
    }


    /**
     * Run one test, recording it as failed if it throws, or raises any warnings or deprecations.
     * @param string $label - the name of the test, shown if it fails.
     * @param callable $test - the test to run.
     * @return void
     */
    public function run(string $label, callable $test) : void
    {
        $numWarningsBefore = count($this->m_warnings);
        $error = "";

        try
        {
            $test();
        }
        catch (\Throwable $e)
        {
            $location = basename($e->getFile()) . ":" . $e->getLine();
            $error = get_class($e) . ": " . $e->getMessage() . " @ {$location}";
        }

        $newWarnings = array_slice($this->m_warnings, $numWarningsBefore);

        if ($error === "" && count($newWarnings) === 0)
        {
            $this->m_numPassed++;
        }
        else
        {
            $this->m_failures[] = trim("{$label}: {$error} " . implode(" | ", $newWarnings));
        }
    }


    /**
     * Assert that a callback throws a specific type of exception, and get it, so the test can check it further.
     * @template T of \Throwable
     * @param class-string<T> $exceptionClass - the class of exception that should be thrown.
     * @param callable $callback - the code that should throw it.
     * @return T - the exception.
     * @throws \AssertionError - if nothing, or something else, is thrown.
     */
    public static function assertThrows(string $exceptionClass, callable $callback) : \Throwable
    {
        $thrown = null;

        try
        {
            $callback();
        }
        catch (\Throwable $e)
        {
            $thrown = $e;
        }

        if (!($thrown instanceof $exceptionClass))
        {
            $actual = ($thrown === null) ? "nothing" : get_class($thrown) . " (" . $thrown->getMessage() . ")";
            throw new \AssertionError("Expected {$exceptionClass} to be thrown, but got {$actual}.");
        }

        return $thrown;
    }


    # Accessors
    public function getNumPassed() : int { return $this->m_numPassed; }

    /** @return string[] */
    public function getFailures() : array { return $this->m_failures; }
}
