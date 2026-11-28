<?php

declare(strict_types=1);

use HeliomarPM\LinqPHP\LinqPHP;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ScalarAggregationsTest extends TestCase
{
    private array $products = [
        ['id' => 1, 'name' => 'Notebook', 'category' => 'tech', 'price' => 3500.00, 'qty' => 5],
        ['id' => 2, 'name' => 'Mouse',    'category' => 'tech', 'price' => 150.50,  'qty' => 20],
        ['id' => 3, 'name' => 'Cadeira',  'category' => 'home', 'price' => 1200.00, 'qty' => 2],
        ['id' => 4, 'name' => 'Teclado',  'category' => 'tech', 'price' => 350.00,  'qty' => 10],
        ['id' => 5, 'name' => 'Luminaria','category' => 'home', 'price' => 90.00,   'qty' => 0],
    ];

    public static function strictModes(): array
    {
        return [
            'permissive mode' => [false],
            'strict mode' => [true],
        ];
    }

    public static function invalidScalarInputs(): array
    {
        $invalidRows = [
            'missing field' => [['other' => 1]],
            'non-numeric value' => [['val' => 'invalid']],
            'NAN value' => [['val' => NAN]],
            'positive infinity' => [['val' => INF]],
            'negative infinity' => [['val' => -INF]],
        ];

        $cases = [];
        foreach ($invalidRows as $label => $rows) {
            $cases["{$label}, permissive mode"] = [$rows, false];
            $cases["{$label}, strict mode"] = [$rows, true];
        }

        return $cases;
    }

    public static function numericClosureCases(): array
    {
        return [
            'sum, permissive mode' => ['sum', false],
            'sum, strict mode' => ['sum', true],
            'avg, permissive mode' => ['avg', false],
            'avg, strict mode' => ['avg', true],
        ];
    }

    public static function scalarOperations(): array
    {
        return [
            'sum' => ['sum'],
            'avg' => ['avg'],
        ];
    }

    public static function invalidClosureResults(): array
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
                $cases["{$operation}, {$label}"] = [$operation, $value];
            }
        }

        return $cases;
    }

    public function testCountWithoutPredicateReturnsTotalItems(): void
    {
        $count = LinqPHP::from($this->products)->count();
        $this->assertSame(5, $count);
    }

    public function testCountWithPredicateFiltersMatchingItems(): void
    {
        $techCount = LinqPHP::from($this->products)->count(fn($p) => $p['category'] === 'tech');
        $this->assertSame(3, $techCount);

        $outOfStock = LinqPHP::from($this->products)->count(fn($p) => $p['qty'] === 0);
        $this->assertSame(1, $outOfStock);
    }

    public function testCountOnEmptyCollection(): void
    {
        $this->assertSame(0, LinqPHP::from([])->count());
        $this->assertSame(0, LinqPHP::from([])->count(fn($x) => true));
    }

    public function testSumByFieldName(): void
    {
        $totalQty = LinqPHP::from($this->products)->sum('qty');
        $this->assertSame(37, $totalQty);

        $totalPrice = LinqPHP::from($this->products)->sum('price');
        $this->assertEquals(5290.50, $totalPrice);
    }

    public function testSumWithCallableProjection(): void
    {
        // Valor total em estoque = sum(qty * price)
        $totalStockValue = LinqPHP::from($this->products)->sum(fn($p) => $p['qty'] * $p['price']);
        // 5*3500 (17500) + 20*150.5 (3010) + 2*1200 (2400) + 10*350 (3500) + 0*90 (0) = 26410.0
        $this->assertEquals(26410.0, $totalStockValue);
    }

    public function testSumOnEmptyCollectionReturnsZero(): void
    {
        $this->assertSame(0, LinqPHP::from([])->sum('price'));
        $this->assertSame(0, LinqPHP::from([])->sum(fn($x) => $x['price']));
    }

    public function testSumTreatsNullAsZeroAndAcceptsNumericStringsByDefault(): void
    {
        $data = [
            ['val' => 10],
            ['val' => null],
            ['val' => '5'],
            ['val' => 25],
        ];

        $this->assertEquals(40, LinqPHP::from($data)->sum('val'));
    }

    public function testSumTreatsNullAsZeroInStrictMode(): void
    {
        $data = [
            ['val' => 10],
            ['val' => null],
            ['val' => 2.5],
        ];

        $this->assertSame(12.5, LinqPHP::from($data)->sum('val', strict: true));
    }

    public function testSumRejectsNumericStringsInStrictMode(): void
    {
        $this->expectException(InvalidArgumentException::class);

        LinqPHP::from([['val' => '5']])->sum('val', strict: true);
    }

    public function testAvgAcceptsNumericStringsByDefault(): void
    {
        $this->assertSame(3.0, LinqPHP::from([
            ['val' => '2'],
            ['val' => '4'],
        ])->avg('val'));
    }

    public function testAvgRejectsNumericStringsInStrictMode(): void
    {
        $this->expectException(InvalidArgumentException::class);

        LinqPHP::from([['val' => '5']])->avg('val', strict: true);
    }

    #[DataProvider('strictModes')]
    public function testAvgDiscardsNullInBothModes(bool $strict): void
    {
        $data = [
            ['val' => 10],
            ['val' => null],
            ['val' => 20],
        ];

        $this->assertSame(15.0, LinqPHP::from($data)->avg('val', strict: $strict));
    }

    #[DataProvider('strictModes')]
    public function testAvgReturnsNullWhenEveryValueIsNull(bool $strict): void
    {
        $this->assertNull(LinqPHP::from([['val' => null]])->avg('val', strict: $strict));
    }

    #[DataProvider('invalidScalarInputs')]
    public function testSumRejectsMissingAndInvalidValuesInBothModes(array $rows, bool $strict): void
    {
        $this->expectException(InvalidArgumentException::class);

        LinqPHP::from($rows)->sum('val', strict: $strict);
    }

    #[DataProvider('invalidScalarInputs')]
    public function testAvgRejectsMissingAndInvalidValuesInBothModes(array $rows, bool $strict): void
    {
        $this->expectException(InvalidArgumentException::class);

        LinqPHP::from($rows)->avg('val', strict: $strict);
    }

    public function testMinRejectsMissingField(): void
    {
        $this->expectException(InvalidArgumentException::class);

        LinqPHP::from([['other' => 1]])->min('val');
    }

    public function testMaxRejectsMissingField(): void
    {
        $this->expectException(InvalidArgumentException::class);

        LinqPHP::from([['other' => 1]])->max('val');
    }

    public function testSumClosureTreatsNullAsZero(): void
    {
        $this->assertSame(0, LinqPHP::from([['val' => null]])->sum(fn(array $row) => $row['val']));
    }

    public function testAvgClosureDiscardsNull(): void
    {
        $this->assertSame(10.0, LinqPHP::from([
            ['val' => 10],
            ['val' => null],
        ])->avg(fn(array $row) => $row['val']));
    }

    #[DataProvider('invalidClosureResults')]
    public function testScalarAggregationClosuresRejectInvalidResults(string $operation, mixed $value): void
    {
        $this->expectException(InvalidArgumentException::class);

        $collection = LinqPHP::from([['val' => $value]]);
        if ($operation === 'sum') {
            $collection->sum(fn(array $row) => $row['val']);
            return;
        }

        $collection->avg(fn(array $row) => $row['val']);
    }

    #[DataProvider('numericClosureCases')]
    public function testClosuresAcceptNumericStringsOnlyInPermissiveMode(string $operation, bool $strict): void
    {
        if ($strict) {
            $this->expectException(InvalidArgumentException::class);
        }

        $collection = LinqPHP::from([['val' => '5']]);
        $result = $operation === 'sum'
            ? $collection->sum(fn(array $row) => $row['val'], strict: $strict)
            : $collection->avg(fn(array $row) => $row['val'], strict: $strict);

        if (!$strict) {
            $this->assertEquals($operation === 'sum' ? 5 : 5.0, $result);
        }
    }

    #[DataProvider('scalarOperations')]
    public function testScalarAggregationClosuresPropagateExceptions(string $operation): void
    {
        $this->expectException(DomainException::class);

        $collection = LinqPHP::from([['val' => 1]]);
        if ($operation === 'sum') {
            $collection->sum(fn(array $row) => throw new DomainException('closure failure'));
            return;
        }

        $collection->avg(fn(array $row) => throw new DomainException('closure failure'));
    }

    public function testMinAndMaxPreserveExistingBehaviorForPresentNullValues(): void
    {
        $data = [
            ['val' => 4],
            ['val' => null],
        ];

        $this->assertSame(4, LinqPHP::from($data)->min('val'));
        $this->assertSame(4, LinqPHP::from($data)->max('val'));
    }

    #[DataProvider('strictModes')]
    public function testEmptyScalarAggregationsPreserveResults(bool $strict): void
    {
        $empty = LinqPHP::from([]);

        $this->assertSame(0, $empty->sum('val', strict: $strict));
        $this->assertNull($empty->avg('val', strict: $strict));
        $this->assertNull($empty->min('val'));
        $this->assertNull($empty->max('val'));
    }

    public function testAvgByFieldName(): void
    {
        $avgPrice = LinqPHP::from($this->products)->avg('price');
        // 5290.50 / 5 = 1058.10
        $this->assertEquals(1058.10, $avgPrice);
    }

    public function testAvgWithCallable(): void
    {
        $data = [
            ['score1' => 8, 'score2' => 10],
            ['score1' => 6, 'score2' => 8],
        ];

        $avgMean = LinqPHP::from($data)->avg(fn($row) => ($row['score1'] + $row['score2']) / 2);
        // (9 + 7) / 2 = 8.0
        $this->assertEquals(8.0, $avgMean);
    }

    public function testAvgOnEmptyCollectionReturnsNull(): void
    {
        $this->assertNull(LinqPHP::from([])->avg('price'));
    }

    public function testMinByFieldName(): void
    {
        $minPrice = LinqPHP::from($this->products)->min('price');
        $this->assertEquals(90.00, $minPrice);

        $minQty = LinqPHP::from($this->products)->min('qty');
        $this->assertSame(0, $minQty);
    }

    public function testMinWithCallable(): void
    {
        $minStockValue = LinqPHP::from($this->products)->min(fn($p) => $p['qty'] * $p['price']);
        $this->assertEquals(0.0, $minStockValue);
    }

    public function testMinOnEmptyCollectionReturnsNull(): void
    {
        $this->assertNull(LinqPHP::from([])->min('price'));
    }

    public function testMaxByFieldName(): void
    {
        $maxPrice = LinqPHP::from($this->products)->max('price');
        $this->assertEquals(3500.00, $maxPrice);

        $maxQty = LinqPHP::from($this->products)->max('qty');
        $this->assertSame(20, $maxQty);
    }

    public function testMaxWithCallable(): void
    {
        $maxStockValue = LinqPHP::from($this->products)->max(fn($p) => $p['qty'] * $p['price']);
        $this->assertEquals(17500.0, $maxStockValue);
    }

    public function testMaxOnEmptyCollectionReturnsNull(): void
    {
        $this->assertNull(LinqPHP::from([])->max('price'));
    }

    public function testChainingWithWhereFilter(): void
    {
        $techTotalPrice = LinqPHP::from($this->products)
            ->where(['category', '=', 'tech'])
            ->sum('price');

        // 3500 + 150.5 + 350 = 4000.50
        $this->assertEquals(4000.50, $techTotalPrice);

        $homeCount = LinqPHP::from($this->products)
            ->where(fn($p) => $p['category'] === 'home')
            ->count();

        $this->assertSame(2, $homeCount);
    }

    public function testScalarAggregationsTreatPhpFunctionNamesAsColumnNames(): void
    {
        $data = [
            ['count' => 10, 'min' => 5, 'max' => 100],
            ['count' => 25, 'min' => 2, 'max' => 250],
        ];

        $this->assertSame(35, LinqPHP::from($data)->sum('count'));
        $this->assertSame(2, LinqPHP::from($data)->min('min'));
        $this->assertSame(250, LinqPHP::from($data)->max('max'));
        $this->assertSame(17.5, LinqPHP::from($data)->avg('count'));
    }

    public function testSumAndAvgRejectNumericStringOverflowInPermissiveMode(): void
    {
        $this->expectException(InvalidArgumentException::class);
        LinqPHP::from([['val' => '1e999']])->sum('val');
    }

    public function testAvgRejectsNumericStringOverflowInPermissiveMode(): void
    {
        $this->expectException(InvalidArgumentException::class);
        LinqPHP::from([['val' => '1e999']])->avg('val');
    }

    #[DataProvider('strictModes')]
    public function testSumAndAvgRejectCancellingInfinitiesInBothModes(bool $strict): void
    {
        $this->expectException(InvalidArgumentException::class);
        LinqPHP::from([['val' => INF], ['val' => -INF]])->sum('val', strict: $strict);
    }

    public function testGroupByNumericStringsWithSumAndAvgInPermissiveAndStrictModes(): void
    {
        $data = [
            ['g' => 'A', 'v' => '10.5'],
            ['g' => 'A', 'v' => '4.5'],
        ];

        $result = LinqPHP::from($data)
            ->groupBy('g', ['sum' => ['v' => 'total'], 'avg' => ['v' => 'media']])
            ->toArray();

        $this->assertSame(15.0, $result[0]['total']);
        $this->assertSame(7.5, $result[0]['media']);

        $this->expectException(InvalidArgumentException::class);
        LinqPHP::from($data)->groupBy('g', ['sum' => ['v' => 'total']], strict: true);
    }
}
