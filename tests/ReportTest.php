<?php

namespace Asynit\Tests;

use Amp\Process\Process;

use function Amp\ByteStream\buffer;

/**
 * PHPUnit's loggers track the running test in a single slot: interleaved tests must not see each other's.
 */
class ReportTest extends \PHPUnit\Framework\TestCase
{
    public function test_junit_report_attributes_each_outcome_to_its_test()
    {
        [$outcomes, $output] = $this->runFixture('InterleavedOutcomesTest', concurrency: 2);

        $this->assertSame([
            'test_errors_in_set_up_once_a_slot_frees' => 'error',
            'test_fails_while_another_test_runs' => 'failure',
            'test_passes_after_another_test_failed' => 'success',
        ], $outcomes, $output);
    }

    public function test_every_data_set_is_run_and_reported()
    {
        [$outcomes, $output] = $this->runFixture('DataProviderOutcomesTest', concurrency: 10);

        $this->assertSame([
            'test_all_data_sets_fail with data set #0' => 'failure',
            'test_all_data_sets_fail with data set #1' => 'failure',
            'test_is_skipped_when_no_data_set_passes' => 'skipped',
            'test_one_data_set_fails with data set "failing"' => 'failure',
            'test_one_data_set_fails with data set "fast"' => 'success',
            'test_one_data_set_fails with data set "slow"' => 'success',
            'test_receives_its_data_before_the_dependency with data set #0' => 'success',
            'test_receives_its_data_before_the_dependency with data set #1' => 'success',
            'test_runs_with_the_value_of_the_last_passing_data_set' => 'success',
        ], $outcomes, $output);
    }

    /**
     * @return array{array<string, string>, string} the outcome of each test, and what the run printed
     */
    private function runFixture(string $fixture, int $concurrency): array
    {
        $report = tempnam(sys_get_temp_dir(), 'asynit');

        try {
            $process = Process::start(
                [
                    \PHP_BINARY,
                    __DIR__.'/../bin/asynit',
                    '--no-configuration',
                    '--bootstrap', __DIR__.'/../vendor/autoload.php',
                    '--log-junit', $report,
                    __DIR__."/Fixtures/{$fixture}.php",
                ],
                environment: ['ASYNIT_CONCURRENCY' => (string) $concurrency] + getenv(),
            );
            $output = buffer($process->getStdout());
            $process->join();

            $outcomes = [];

            foreach (simplexml_load_file($report)->xpath('//testcase') as $testCase) {
                $outcomes[(string) $testCase['name']] = match (true) {
                    isset($testCase->failure) => 'failure',
                    isset($testCase->error) => 'error',
                    isset($testCase->skipped) => 'skipped',
                    default => 'success',
                };
            }

            ksort($outcomes);

            return [$outcomes, $output];
        } finally {
            unlink($report);
        }
    }
}
