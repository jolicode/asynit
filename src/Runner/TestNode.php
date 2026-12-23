<?php

namespace Asynit\Runner;

use PHPUnit\Framework\TestCase;

/**
 * A test in the dependency graph, together with the little scheduling state asynit needs on top of what
 * PHPUnit already tracks on the test case itself.
 *
 * @internal
 */
final class TestNode
{
    public const CLONE_NONE = 'none';
    public const CLONE_SHALLOW = 'shallow';
    public const CLONE_DEEP = 'deep';

    /** @var array<array{node: TestNode, skipIfFailed: bool, clone: self::CLONE_*}> */
    private array $children = [];

    /** @var TestNode[] */
    private array $parents = [];

    /** @var array<int, mixed> values produced by the parents, keyed by the object id of the parent node */
    private array $arguments = [];

    private bool $scheduled = false;

    private bool $completed = false;

    private bool $passed = false;

    /**
     * @param bool $isReported whether PHPUnit collected this test, as opposed to asynit adding it only because
     *                         something depends on it
     */
    public function __construct(
        private readonly TestCase $test,
        private readonly bool $isReported,
    ) {
    }

    public function test(): TestCase
    {
        return $this->test;
    }

    public function isReported(): bool
    {
        return $this->isReported;
    }

    /**
     * Names the test method, so it is shared by all the data sets of a test using a data provider.
     */
    public function identifier(): string
    {
        return DependencyGraph::identify($this->test::class, $this->test->name());
    }

    public function reflectionMethod(): \ReflectionMethod
    {
        return new \ReflectionMethod($this->test, $this->test->name());
    }

    public function isCompleted(): bool
    {
        return $this->completed;
    }

    public function canBeRun(): bool
    {
        if ($this->scheduled || $this->completed) {
            return false;
        }

        foreach ($this->parents as $parent) {
            if (!$parent->completed) {
                return false;
            }
        }

        return true;
    }

    public function markAsScheduled(): void
    {
        $this->scheduled = true;
    }

    public function complete(bool $passed, mixed $result): void
    {
        $this->completed = true;
        $this->passed = $passed;

        if (!$passed) {
            return;
        }

        foreach ($this->children as $child) {
            $child['node']->arguments[spl_object_id($this)] = self::handOver($result, $child['clone']);
        }
    }

    /**
     * Completes the node without running it, and cascades to whatever depended on it.
     *
     * @return TestNode[] the nodes that were skipped, this one included
     */
    public function skip(): array
    {
        if ($this->completed) {
            return [];
        }

        $this->completed = true;
        $skipped = [$this];

        foreach ($this->children as $child) {
            $skipped = array_merge($skipped, $child['node']->skip());
        }

        return $skipped;
    }

    /**
     * @param self::CLONE_* $clone
     */
    private static function handOver(mixed $result, string $clone): mixed
    {
        if (self::CLONE_DEEP === $clone) {
            $deepCopy = new \DeepCopy\DeepCopy();
            $deepCopy->skipUncloneable(false);

            return $deepCopy->copy($result);
        }

        if (self::CLONE_SHALLOW === $clone && is_object($result)) {
            return clone $result;
        }

        return $result;
    }

    /**
     * As in PHPUnit, one passing data set is enough to satisfy a dependency on a test using a data provider.
     *
     * @return TestNode[] the children that asked to be skipped when this node fails
     */
    public function childrenToSkipOnFailure(): array
    {
        $children = [];

        foreach ($this->children as $child) {
            if ($child['skipIfFailed'] && !$child['node']->canBeSatisfiedBy($this->identifier())) {
                $children[] = $child['node'];
            }
        }

        return $children;
    }

    private function canBeSatisfiedBy(string $identifier): bool
    {
        foreach ($this->parents as $parent) {
            if ($identifier === $parent->identifier() && (!$parent->completed || $parent->passed)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param self::CLONE_* $clone how the produced value is handed over, for PHPUnit's UsingDeepClone and
     *                             UsingShallowClone dependency variants
     */
    public function addParent(self $parent, bool $skipIfFailed, string $clone = self::CLONE_NONE): void
    {
        $this->parents[] = $parent;
        $parent->children[] = ['node' => $this, 'skipIfFailed' => $skipIfFailed, 'clone' => $clone];
    }

    /** @return TestNode[] */
    public function parents(): array
    {
        return $this->parents;
    }

    /**
     * Values produced by the parents, in parent declaration order. PHPUnit passes array_values() of this to
     * the test method, so the keys only identify the producer.
     *
     * A producer using a data provider hands over a single value, the one of its last data set that passed.
     *
     * @return array<string, mixed>
     */
    public function arguments(): array
    {
        $arguments = [];

        foreach ($this->parents as $parent) {
            $key = spl_object_id($parent);

            if (array_key_exists($key, $this->arguments)) {
                $arguments[$parent->identifier()] = $this->arguments[$key];
            }
        }

        return $arguments;
    }
}
