<?php

declare(strict_types=1);

use HeliomarPM\LinqPHP\LinqPHP;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GroupByTest extends TestCase
{
    public static function numericAggregationOperations(): array
    {
        return [
            'sum' => ['sum'],
            'avg' => ['avg'],
        ];
    }

    public static function strictModes(): array
    {
        return [
            'permissive mode' => [false],
            'strict mode' => [true],
        ];
    }

    public static function missingAggregationFields(): array
    {
        return [
            'sum' => ['sum'],
            'avg' => ['avg'],
            'min' => ['min'],
            'max' => ['max'],
            'count' => ['count'],
        ];
    }

    public static function invalidNumericAggregations(): array
    {
        $invalidValues = [
            'non-numeric' => 'invalid',
            'NAN' => NAN,
            'positive infinity' => INF,
            'negative infinity' => -INF,
        ];
        $cases = [];

        foreach (['sum', 'avg'] as $operation) {
            foreach ($invalidValues as $label => $value) {
                foreach ([false, true] as $strict) {
                    $mode = $strict ? 'strict' : 'permissive';
                    $cases["{$operation}, {$label}, {$mode}"] = [$operation, $value, $strict];
                }
            }
        }

        return $cases;
    }
    public function testGroupBySum()
    {
        $data = [
            ['category' => 'A', 'value' => 10],
            ['category' => 'A', 'value' => 20],
            ['category' => 'B', 'value' => 5],
        ];

        $result = LinqPHP::from($data)
            ->groupBy(['category'], ['sum' => ['value']])
            ->toArray();

        $this->assertCount(2, $result);
        $this->assertEquals(30, $result[0]['value']);
    }

    public function testGroupByDefaultAggregations()
    {
        $data = [
            ['id' => 1, 'name' => 'John', 'age' => 25],
            ['id' => 2, 'name' => 'Jane', 'age' => 30],
            ['id' => 3, 'name' => 'John', 'age' => 35],
        ];
        $groupKey = 'John';

        $result = LinqPHP::from($data)
            ->groupBy(['name'], [])
            ->toArray();

        $this->assertEquals($groupKey, $result[0]['name']);
        $this->assertEquals(60, $result[0]['age']);
    }

    public function testGroupByCustomAggregations()
    {
        $data = [
            ['category' => 'A', 'value' => 10],
            ['category' => 'A', 'value' => 20],
            ['category' => 'B', 'value' => 5],
        ];

        $result = LinqPHP::from($data)
            ->groupBy(['category'], [
                'sum' => ['value' => 'total'],
                'count' => ['*' => 'qtd'],
                'max' => ['value' => 'maior'],
            ])
            ->toArray();

        $this->assertCount(2, $result);
        $this->assertSame(
            ['category' => 'A', 'total' => 30.0, 'qtd' => 2, 'maior' => 20],
            $result[0]
        );
        $this->assertSame(
            ['category' => 'B', 'total' => 5.0, 'qtd' => 1, 'maior' => 5],
            $result[1]
        );
    }

    public function testGroupByWithSum()
    {
        $data = [
            ['g' => 'A', 'v1' => 10, 'v2' => 5],
            ['g' => 'A', 'v1' => 30, 'v2' => 15],
            ['g' => 'B', 'v1' => 20, 'v2' => 7],
        ];

        $result = LinqPHP::from($data)
            ->groupBy(['g'], [
                'sum' => ['v1'],
            ])
            ->toArray();

        $this->assertCount(2, $result);
        $this->assertEquals(40.0, $result[0]['v1']);
    }

    public function testGroupByWithMax()
    {
        $data = [
            ['g' => 'A', 'v1' => 10, 'v2' => 5],
            ['g' => 'A', 'v1' => 30, 'v2' => 15],
            ['g' => 'B', 'v1' => 20, 'v2' => 7],
        ];

        $result = LinqPHP::from($data)
            ->groupBy(['g'], [
                'max' => ['v2'],
            ])
            ->toArray();

        $this->assertCount(2, $result);
        $this->assertEquals(15, $result[0]['v2']);
    }

    public function testGroupByWithMin()
    {
        $data = [
            ['g' => 'A', 'v1' => 10, 'v2' => 5],
            ['g' => 'A', 'v1' => 30, 'v2' => 15],
            ['g' => 'B', 'v1' => 20, 'v2' => 7],
        ];

        $result = LinqPHP::from($data)
            ->groupBy(['g'], [
                'min' => ['v2'],
            ])
            ->toArray();

        $this->assertCount(2, $result);
        $this->assertEquals(5, $result[0]['v2']);
    }

    public function testGroupByWithAvg()
    {
        $data = [
            ['g' => 'A', 'v1' => 10, 'v2' => 5],
            ['g' => 'A', 'v1' => 30, 'v2' => 15],
            ['g' => 'B', 'v1' => 20, 'v2' => 7],
        ];

        $result = LinqPHP::from($data)
            ->groupBy(['g'], [
                'avg' => ['v1'],
            ])
            ->toArray();

        $this->assertCount(2, $result);
        $this->assertEquals(20.0, $result[0]['v1']);
    }

    public function testGroupByWithMultipleAggregationsAndAvg()
    {
        $data = [
            ['g' => 'A', 'v1' => 10, 'v2' => 5],
            ['g' => 'A', 'v1' => 30, 'v2' => 15],
            ['g' => 'B', 'v1' => 20, 'v2' => 7],
        ];

        $result = LinqPHP::from($data)
            ->groupBy(['g'], [
                'sum' => ['v1'],
                'max' => ['v2'],
                'min' => ['v2'],
                'avg' => ['v1'],
            ])
            ->toArray();

        $this->assertCount(2, $result);
        $this->assertEquals(40.0, $result[0]['v1_(sum)']);
        $this->assertEquals(15, $result[0]['v2_(max)']);
        $this->assertEquals(5, $result[0]['v2_(min)']);
        $this->assertEquals(20.0, $result[0]['v1_(avg)']);
    }

    public function testGroupByMultiKeyWithoutCollisionOnUnderscore()
    {
        $data = [
            ['uf' => 'SP_CENTRO', 'regiao' => 'SUL', 'valor' => 100],
            ['uf' => 'SP', 'regiao' => 'CENTRO_SUL', 'valor' => 200],
            ['uf' => 'SP_CENTRO', 'regiao' => 'SUL', 'valor' => 50],
        ];

        $result = LinqPHP::from($data)
            ->groupBy(['uf', 'regiao'], ['sum' => ['valor']])
            ->toArray();

        $this->assertCount(2, $result);
        $this->assertEquals('SP_CENTRO', $result[0]['uf']);
        $this->assertEquals('SUL', $result[0]['regiao']);
        $this->assertEquals(150, $result[0]['valor']);

        $this->assertEquals('SP', $result[1]['uf']);
        $this->assertEquals('CENTRO_SUL', $result[1]['regiao']);
        $this->assertEquals(200, $result[1]['valor']);
    }

    public function testGroupByMultiKeyWithDifferentKeyOrdersInItems()
    {
        $data = [
            ['uf' => 'SP', 'tipo' => 'PJ', 'valor' => 100],
            ['tipo' => 'PJ', 'uf' => 'SP', 'valor' => 200],
        ];

        $result = LinqPHP::from($data)
            ->groupBy(['uf', 'tipo'], ['sum' => ['valor']])
            ->toArray();

        $this->assertCount(1, $result);
        $this->assertEquals('SP', $result[0]['uf']);
        $this->assertEquals('PJ', $result[0]['tipo']);
        $this->assertEquals(300, $result[0]['valor']);
    }

    public function testGroupByMultiKeyWithMissingFieldsInSomeItems()
    {
        $data = [
            ['uf' => 'SP', 'tipo' => 'PJ', 'valor' => 100],
            ['uf' => 'SP', 'valor' => 50], // tipo is null/missing
            ['tipo' => 'PJ', 'valor' => 25], // uf is null/missing
        ];

        $result = LinqPHP::from($data)
            ->groupBy(['uf', 'tipo'], ['sum' => ['valor']])
            ->toArray();

        $this->assertCount(3, $result);
    }

    public function testGroupBySupportsAggregationAliases(): void
    {
        $data = [
            ['categoria' => 'A', 'qtd' => 2, 'preco' => 10.0],
            ['categoria' => 'A', 'qtd' => 3, 'preco' => 20.0],
            ['categoria' => 'B', 'qtd' => 5, 'preco' => 30.0],
        ];

        $result = LinqPHP::from($data)
            ->groupBy(['categoria'], [
                'sum' => ['qtd' => 'total_qtd'],
                'avg' => ['preco' => 'preco_medio'],
                'count' => ['categoria' => 'total_itens'],
            ])
            ->toArray();

        $this->assertCount(2, $result);
        $this->assertSame(5.0, $result[0]['total_qtd']);
        $this->assertSame(15.0, $result[0]['preco_medio']);
        $this->assertSame(2, $result[0]['total_itens']);
        $this->assertSame(5.0, $result[1]['total_qtd']);
        $this->assertSame(30.0, $result[1]['preco_medio']);
        $this->assertSame(1, $result[1]['total_itens']);
    }

    public function testGroupByThrowsOnUnsupportedAggregationOperation(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported aggregation operation: median');

        LinqPHP::from([['g' => 'A', 'v' => 1]])->groupBy(['g'], ['median' => ['v']]);
    }

    public function testGroupByDistinguishesNullEmptyStringAndFalseKeys(): void
    {
        $data = [
            ['tag' => null, 'v' => 1],
            ['tag' => '', 'v' => 2],
            ['tag' => false, 'v' => 4],
            ['tag' => null, 'v' => 8],
        ];

        $result = LinqPHP::from($data)
            ->groupBy(['tag'], ['sum' => ['v']])
            ->toArray();

        $this->assertCount(3, $result);
        $this->assertNull($result[0]['tag']);
        $this->assertSame(9.0, $result[0]['v']);
        $this->assertSame('', $result[1]['tag']);
        $this->assertSame(2.0, $result[1]['v']);
        $this->assertFalse($result[2]['tag']);
        $this->assertSame(4.0, $result[2]['v']);
    }

    public function testGroupByStrictAcceptsNumericStringsInPermissiveMode(): void
    {
        $data = [
            ['g' => 'A', 'v' => '2'],
            ['g' => 'A', 'v' => '4'],
        ];

        $result = LinqPHP::from($data)
            ->groupBy(['g'], [
                'sum' => ['v' => 'total'],
                'avg' => ['v' => 'mean'],
            ], strict: false)
            ->toArray();

        $this->assertSame(6.0, $result[0]['total']);
        $this->assertSame(3.0, $result[0]['mean']);
    }

    #[DataProvider('numericAggregationOperations')]
    public function testGroupByStrictRejectsNumericStringsForSumAndAvg(string $operation): void
    {
        $this->expectException(InvalidArgumentException::class);

        LinqPHP::from([['g' => 'A', 'v' => '2']])
            ->groupBy(['g'], [$operation => ['v']], strict: true);
    }

    public function testGroupByStrictDoesNotValidateMinMaxOrCountValues(): void
    {
        $data = [
            ['g' => 'A', 'min_value' => 'alpha', 'max_value' => 'omega', 'count_value' => 'first'],
            ['g' => 'A', 'min_value' => 'beta', 'max_value' => 'delta', 'count_value' => 'second'],
        ];

        $result = LinqPHP::from($data)
            ->groupBy(['g'], [
                'min' => ['min_value'],
                'max' => ['max_value'],
                'count' => ['count_value'],
            ], strict: true)
            ->toArray();

        $this->assertSame('alpha', $result[0]['min_value']);
        $this->assertSame('omega', $result[0]['max_value']);
        $this->assertSame(2, $result[0]['count_value']);
    }

    #[DataProvider('strictModes')]
    public function testGroupByNullSemanticsForSumAndAvg(bool $strict): void
    {
        $data = [
            ['g' => 'A', 'v' => 10],
            ['g' => 'A', 'v' => null],
            ['g' => 'A', 'v' => 20],
        ];

        $result = LinqPHP::from($data)
            ->groupBy(['g'], [
                'sum' => ['v' => 'total'],
                'avg' => ['v' => 'mean'],
            ], strict: $strict)
            ->toArray();

        $this->assertSame(30.0, $result[0]['total']);
        $this->assertSame(15.0, $result[0]['mean']);
    }

    #[DataProvider('strictModes')]
    public function testGroupByAvgReturnsNullWhenEveryValueIsNull(bool $strict): void
    {
        $result = LinqPHP::from([
            ['g' => 'A', 'v' => null],
        ])
            ->groupBy(['g'], ['avg' => ['v' => 'mean']], strict: $strict)
            ->toArray();

        $this->assertNull($result[0]['mean']);
    }

    #[DataProvider('strictModes')]
    public function testGroupByStrictPreservesAutomaticAggregations(bool $strict): void
    {
        $data = [
            ['g' => 'A', 'value' => 10, 'name' => 'first'],
            ['g' => 'A', 'value' => 20, 'name' => 'second'],
            ['g' => 'B', 'value' => 5, 'name' => 'third'],
        ];

        $expected = LinqPHP::from($data)->groupBy(['g'], [])->toArray();
        $actual = LinqPHP::from($data)->groupBy(['g'], [], strict: $strict)->toArray();

        $this->assertSame($expected, $actual);
    }

    #[DataProvider('missingAggregationFields')]
    public function testGroupByRejectsMissingFieldsForEveryAggregation(string $operation): void
    {
        $data = [
            ['g' => 'A', 'v' => 1],
            ['g' => 'A'],
        ];

        $this->expectException(InvalidArgumentException::class);

        LinqPHP::from($data)->groupBy(['g'], [$operation => ['missing']]);
    }

    #[DataProvider('invalidNumericAggregations')]
    public function testGroupByRejectsInvalidNumericValuesForSumAndAvg(
        string $operation,
        mixed $value,
        bool $strict
    ): void {
        $this->expectException(InvalidArgumentException::class);

        LinqPHP::from([['g' => 'A', 'v' => $value]])
            ->groupBy(['g'], [$operation => ['v']], strict: $strict);
    }
}
