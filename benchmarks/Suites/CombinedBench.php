<?php

namespace Benchmarks\Suites;

use Benchmarks\BenchmarkSuite;
use HeliomarPM\LinqPHP\LinqPHP;

class CombinedBench extends BenchmarkSuite
{
    public function name(): string
    {
        return 'Combination(where->groupBy->orderBy->select)';
    }

    public function run(array $data): void
    {
        [$sales] = $data;
        LinqPHP::from($sales)
            ->where(['value', '>', 40])
            ->groupBy(
                ['status'],
                [
                    'sum' => ['value'],
                    'avg' => ['value'],
                ]
            )
            ->orderByKey('status')
            ->select(['id', 'status', 'value'])
            ->toArray();
    }
}
