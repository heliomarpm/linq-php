<?php

declare(strict_types=1);

namespace Benchmarks;

/**
 * @phpstan-type BenchmarkData array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
 */
abstract class BenchmarkSuite
{
    abstract public function name(): string;

    /** @param BenchmarkData $data */
    abstract public function run(array $data): void;
}
