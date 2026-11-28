<?php

declare(strict_types=1);

namespace Tests\Unit;

use HeliomarPM\LinqPHP\JoinType;
use HeliomarPM\LinqPHP\LinqPHP;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class StringFieldShorthandTest extends TestCase
{
    public function testSelectAcceptsSingleStringField(): void
    {
        $data = [
            ['id' => 1, 'name' => 'Ana', 'age' => 25],
            ['id' => 2, 'name' => 'Bruno', 'age' => 30],
        ];

        $this->assertSame(
            [['name' => 'Ana'], ['name' => 'Bruno']],
            LinqPHP::from($data)->select('name')->toArray()
        );
    }

    public function testSelectSingleStringRespectsStrictMode(): void
    {
        $data = [['id' => 1, 'name' => 'Ana']];

        $this->assertSame(
            [['name' => 'Ana']],
            LinqPHP::from($data)->select('name', strict: true)->toArray()
        );

        $this->expectException(InvalidArgumentException::class);
        LinqPHP::from($data)->select('missing', strict: true);
    }

    public function testSelectSingleStringDoesNotInvokeGlobalPhpFunction(): void
    {
        $data = [
            ['id' => 1, 'count' => 42],
            ['id' => 2, 'count' => 7],
        ];

        $this->assertSame(
            [['count' => 42], ['count' => 7]],
            LinqPHP::from($data)->select('count')->toArray()
        );
    }

    public function testGroupByAcceptsSingleStringFieldAndStringAggregationFields(): void
    {
        $data = [
            ['status' => 'paid', 'amount' => 10],
            ['status' => 'paid', 'amount' => 25],
            ['status' => 'open', 'amount' => 5],
        ];

        $default = LinqPHP::from($data)->groupBy('status')->toArray();
        $this->assertSame(
            [
                ['status' => 'paid', 'amount' => 35.0],
                ['status' => 'open', 'amount' => 5.0],
            ],
            $default
        );

        $aggregated = LinqPHP::from($data)
            ->groupBy('status', ['sum' => 'amount', 'count' => '*'])
            ->toArray();

        $this->assertSame(
            [
                ['status' => 'paid', 'amount' => 35.0, '*' => 2],
                ['status' => 'open', 'amount' => 5.0, '*' => 1],
            ],
            $aggregated
        );

        $this->assertSame(
            LinqPHP::from($data)->groupBy(['status'], ['sum' => ['amount'], 'count' => ['*']])->toArray(),
            $aggregated
        );
    }

    public function testGroupByStringAggregationRespectsStrictMode(): void
    {
        $this->expectException(InvalidArgumentException::class);

        LinqPHP::from([['status' => 'paid', 'amount' => '10']])
            ->groupBy('status', ['sum' => 'amount'], strict: true);
    }

    public function testJoinVariantsAcceptSingleStringRelatedField(): void
    {
        $left = [
            ['id' => 1, 'name' => 'Ana'],
            ['id' => 2, 'name' => 'Bruno'],
        ];
        $right = [
            ['id' => 1, 'role' => 'admin'],
            ['id' => 3, 'role' => 'guest'],
        ];

        $this->assertSame(
            LinqPHP::from($left)->join($right, JoinType::INNER, ['id'])->toArray(),
            LinqPHP::from($left)->join($right, JoinType::INNER, 'id')->toArray()
        );
        $this->assertSame(
            LinqPHP::from($left)->innerJoin($right, ['id'])->toArray(),
            LinqPHP::from($left)->innerJoin($right, 'id')->toArray()
        );
        $this->assertSame(
            LinqPHP::from($left)->leftJoin($right, ['id'])->toArray(),
            LinqPHP::from($left)->leftJoin($right, 'id')->toArray()
        );
        $this->assertSame(
            LinqPHP::from($left)->rightJoin($right, ['id'])->toArray(),
            LinqPHP::from($left)->rightJoin($right, 'id')->toArray()
        );
        $this->assertSame(
            LinqPHP::from($left)->fullJoin($right, ['id'])->toArray(),
            LinqPHP::from($left)->fullJoin($right, 'id')->toArray()
        );
    }

    public function testOrderByAcceptsSingleStringFieldAndProtectsGlobalFunctionNames(): void
    {
        $data = [
            ['id' => 1, 'age' => 35, 'count' => 30],
            ['id' => 2, 'age' => 20, 'count' => 10],
            ['id' => 3, 'age' => 28, 'count' => 20],
        ];

        $this->assertSame(
            [20, 28, 35],
            array_column(LinqPHP::from($data)->orderBy('age')->toArray(), 'age')
        );

        $this->assertSame(
            [10, 20, 30],
            array_column(LinqPHP::from($data)->orderBy('count')->toArray(), 'count')
        );

        $this->expectException(InvalidArgumentException::class);
        LinqPHP::from($data)->orderBy('missing');
    }
}
