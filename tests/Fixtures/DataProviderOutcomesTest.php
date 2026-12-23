<?php

namespace Asynit\Tests\Fixtures;

use Asynit\Attribute\Depend;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;

use function Amp\delay;

/**
 * Run by ReportTest, not by the suite: some data sets fail on purpose.
 */
class DataProviderOutcomesTest extends \PHPUnit\Framework\TestCase
{
    public static function provideDelays(): iterable
    {
        yield 'slow' => [0.2, true];
        yield 'fast' => [0.1, true];
        yield 'failing' => [0.0, false];
    }

    #[DataProvider('provideDelays')]
    public function test_one_data_set_fails(float $delay, bool $passes)
    {
        delay($delay);
        $this->assertTrue($passes);

        return $this->dataName();
    }

    #[Depend('test_one_data_set_fails')]
    public function test_runs_with_the_value_of_the_last_passing_data_set($dataName)
    {
        $this->assertSame('fast', $dataName);
    }

    #[TestWith([1])]
    #[TestWith([2])]
    public function test_all_data_sets_fail(int $value)
    {
        $this->assertSame(0, $value);
    }

    #[Depend('test_all_data_sets_fail')]
    public function test_is_skipped_when_no_data_set_passes()
    {
        $this->assertTrue(true);
    }

    #[TestWith(['a'])]
    #[TestWith(['b'])]
    #[Depend('test_one_data_set_fails')]
    public function test_receives_its_data_before_the_dependency(string $value, string $dataName)
    {
        $this->assertContains($value, ['a', 'b']);
        $this->assertSame('fast', $dataName);
    }
}
