<?php

declare(strict_types=1);

namespace HeliomarPM\LinqPHP\Tests;

use HeliomarPM\LinqPHP\JoinType;
use HeliomarPM\LinqPHP\LinqPHP;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Testes de agregações: sum, avg, min, max, countNotNull, groupBy (explícito e padrão).
 * Compatível com PHPUnit 9, 10 e 11 (sem attributes nem data providers).
 */
final class AggregationTest extends TestCase
{
    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /** @return list<array<string, mixed>> */
    private function sales(): array
    {
        return [
            ['seller' => 'ana', 'total' => 100, 'qty' => 2, 'discount' => 5, 'email' => 'a@x'],
            ['seller' => 'ana', 'total' => 50.5, 'qty' => null, 'discount' => null, 'email' => null],
            ['seller' => 'bob', 'total' => null, 'qty' => 4, 'discount' => null, 'email' => 'b@x'],
            ['seller' => 'bob', 'total' => null, 'qty' => null, 'discount' => null, 'email' => null],
        ];
    }

    /** @param list<array<string, mixed>> $rows */
    private function indexBy(array $rows, string $key): array
    {
        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row[$key]] = $row;
        }
        return $out;
    }

    private function col(string $field, array $values): array
    {
        return array_map(static fn($v) => [$field => $v], $values);
    }

    // ------------------------------------------------------------------
    // sum()
    // ------------------------------------------------------------------

    public function testSumOfIntsReturnsInt(): void
    {
        $this->assertSame(6, LinqPHP::from($this->col('v', [1, 2, 3]))->sum('v'));
    }

    public function testSumOfMixedIntAndFloatReturnsFloat(): void
    {
        $this->assertSame(3.5, LinqPHP::from($this->col('v', [1, 2.5]))->sum('v'));
    }

    public function testSumIgnoresNullValues(): void
    {
        $this->assertSame(4, LinqPHP::from($this->col('v', [1, null, 3]))->sum('v'));
    }

    public function testSumOfEmptyCollectionReturnsZero(): void
    {
        $this->assertSame(0, LinqPHP::from([])->sum('v'));
    }

    public function testSumWithClosure(): void
    {
        $rows = [['q' => 2, 'p' => 10], ['q' => 3, 'p' => 5]];
        $this->assertSame(35, LinqPHP::from($rows)->sum(fn(array $r) => $r['q'] * $r['p']));
    }

    public function testSumAcceptsNumericStringsWhenNotStrict(): void
    {
        $this->assertSame(12.5, LinqPHP::from($this->col('v', ['10', '2.5']))->sum('v'));
    }

    public function testSumStrictRejectsNumericStrings(): void
    {
        $this->expectException(InvalidArgumentException::class);
        LinqPHP::from($this->col('v', ['10']))->sum('v', true);
    }

    public function testSumNonNumericStringThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        LinqPHP::from($this->col('v', [1, 'abc']))->sum('v');
    }

    public function testSumBooleanThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        LinqPHP::from($this->col('v', [true]))->sum('v');
    }

    public function testSumMissingFieldThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches("/Missing field 'x'/");
        LinqPHP::from($this->col('v', [1]))->sum('x');
    }

    public function testSumFloatOverflowThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/non-finite/');
        LinqPHP::from($this->col('v', [1e308, 1e308]))->sum('v');
    }

    public function testSumInfiniteInputThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        LinqPHP::from($this->col('v', [1.0, INF]))->sum('v');
    }

    public function testSumNanInputThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        LinqPHP::from($this->col('v', [1.0, NAN]))->sum('v');
    }

    public function testSumNumericStringThatOverflowsToInfinityThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        LinqPHP::from($this->col('v', ['1e999']))->sum('v');
    }

    public function testSumIntOverflowPromotesToFloatWithoutError(): void
    {
        $result = LinqPHP::from($this->col('v', [PHP_INT_MAX, 1]))->sum('v');
        $this->assertIsFloat($result);
        $this->assertTrue(is_finite($result));
    }

    // ------------------------------------------------------------------
    // avg()
    // ------------------------------------------------------------------

    public function testAvgIgnoresNullInTheDenominator(): void
    {
        $this->assertSame(15.0, LinqPHP::from($this->col('v', [10, null, 20]))->avg('v'));
    }

    public function testAvgAlwaysReturnsFloat(): void
    {
        $this->assertSame(3.0, LinqPHP::from($this->col('v', [2, 4]))->avg('v'));
    }

    public function testAvgOfAllNullReturnsNull(): void
    {
        $this->assertNull(LinqPHP::from($this->col('v', [null, null]))->avg('v'));
    }

    public function testAvgOfEmptyCollectionReturnsNull(): void
    {
        $this->assertNull(LinqPHP::from([])->avg('v'));
    }

    public function testAvgAcceptsNumericStringsWhenNotStrict(): void
    {
        $this->assertSame(15.0, LinqPHP::from($this->col('v', ['10', '20']))->avg('v'));
    }

    public function testAvgStrictRejectsNumericStrings(): void
    {
        $this->expectException(InvalidArgumentException::class);
        LinqPHP::from($this->col('v', ['10']))->avg('v', true);
    }

    public function testAvgMissingFieldThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        LinqPHP::from($this->col('v', [1]))->avg('x');
    }

    public function testAvgOverflowThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/non-finite/');
        LinqPHP::from($this->col('v', [1.7e308, 1.7e308]))->avg('v');
    }

    public function testAvgWithClosure(): void
    {
        $this->assertSame(
            5.0,
            LinqPHP::from($this->col('v', [2, 8]))->avg(fn(array $r) => $r['v'])
        );
    }

    // ------------------------------------------------------------------
    // min() / max()
    // ------------------------------------------------------------------

    public function testMaxAndMinIgnoreNulls(): void
    {
        $linq = LinqPHP::from($this->col('v', [3, null, 7]));
        $this->assertSame(7, $linq->max('v'));
        $this->assertSame(3, $linq->min('v'));
    }

    public function testMaxAndMinWithNegativesAndNull(): void
    {
        $linq = LinqPHP::from($this->col('v', [-5, null, -2]));
        $this->assertSame(-2, $linq->max('v'));
        $this->assertSame(-5, $linq->min('v'));
    }

    public function testMaxAndMinWithZeroAndNull(): void
    {
        $linq = LinqPHP::from($this->col('v', [0, null]));
        $this->assertSame(0, $linq->max('v'));
        $this->assertSame(0, $linq->min('v'));
    }

    public function testMaxAndMinOfAllNullReturnNull(): void
    {
        $linq = LinqPHP::from($this->col('v', [null, null]));
        $this->assertNull($linq->max('v'));
        $this->assertNull($linq->min('v'));
    }

    public function testMaxAndMinOfEmptyCollectionReturnNull(): void
    {
        $this->assertNull(LinqPHP::from([])->max('v'));
        $this->assertNull(LinqPHP::from([])->min('v'));
    }

    public function testMaxAndMinWithStrings(): void
    {
        $linq = LinqPHP::from($this->col('v', ['b', 'a', 'c']));
        $this->assertSame('c', $linq->max('v'));
        $this->assertSame('a', $linq->min('v'));
    }

    public function testMaxAndMinWithClosure(): void
    {
        $linq = LinqPHP::from($this->col('v', [3, 9, 5]));
        $this->assertSame(18, $linq->max(fn(array $r) => $r['v'] * 2));
        $this->assertSame(6, $linq->min(fn(array $r) => $r['v'] * 2));
    }

    public function testMaxMissingFieldThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches("/Missing field 'x'/");
        LinqPHP::from($this->col('v', [1]))->max('x');
    }

    public function testMinMissingFieldThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches("/Missing field 'x'/");
        LinqPHP::from($this->col('v', [1]))->min('x');
    }

    // ------------------------------------------------------------------
    // countNotNull()
    // ------------------------------------------------------------------

    public function testCountNotNullCountsOnlyNonNullValues(): void
    {
        $this->assertSame(2, LinqPHP::from($this->col('v', [1, null, 'x', null]))->countNotNull('v'));
    }

    public function testCountNotNullCountsFalsyButNonNullValues(): void
    {
        $this->assertSame(4, LinqPHP::from($this->col('v', [0, '', false, 0.0]))->countNotNull('v'));
    }

    public function testCountNotNullOfEmptyCollectionIsZero(): void
    {
        $this->assertSame(0, LinqPHP::from([])->countNotNull('v'));
    }

    public function testCountNotNullMissingFieldThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        LinqPHP::from($this->col('v', [1]))->countNotNull('x');
    }

    public function testCountNotNullDoesNotMutateTheCollection(): void
    {
        $linq = LinqPHP::from($this->col('v', [1, null, 3]));
        $linq->countNotNull('v');
        $this->assertCount(3, $linq->toArray());
    }

    // ------------------------------------------------------------------
    // groupBy() com agregações: fast-path (1 chave + 1 soma)
    // ------------------------------------------------------------------

    public function testGroupBySingleKeySingleSum(): void
    {
        $result = LinqPHP::from($this->sales())
            ->groupBy(['seller'], ['sum' => ['total' => 'soma']])
            ->toArray();

        $this->assertSame(
            [
                ['seller' => 'ana', 'soma' => 150.5],
                ['seller' => 'bob', 'soma' => 0.0],
            ],
            $result
        );
    }

    public function testGroupBySingleSumAcceptsNumericStringsWhenNotStrict(): void
    {
        $rows = [['g' => 'a', 'v' => '10'], ['g' => 'a', 'v' => '2.5']];
        $result = LinqPHP::from($rows)->groupBy(['g'], ['sum' => ['v' => 's']])->toArray();
        $this->assertSame([['g' => 'a', 's' => 12.5]], $result);
    }

    public function testGroupBySingleSumStrictRejectsNumericStrings(): void
    {
        $this->expectException(InvalidArgumentException::class);
        LinqPHP::from([['g' => 'a', 'v' => '10']])->groupBy(['g'], ['sum' => ['v' => 's']], true);
    }

    public function testGroupBySingleSumNonNumericThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        LinqPHP::from([['g' => 'a', 'v' => 'abc']])->groupBy(['g'], ['sum' => ['v' => 's']]);
    }

    public function testGroupBySingleSumMissingFieldThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches("/Missing field 'v'/");
        LinqPHP::from([['g' => 'a']])->groupBy(['g'], ['sum' => ['v' => 's']]);
    }

    public function testGroupBySingleSumOverflowThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/non-finite/');
        LinqPHP::from([['g' => 'a', 'v' => 1e308], ['g' => 'a', 'v' => 1e308]])
            ->groupBy(['g'], ['sum' => ['v' => 's']]);
    }

    public function testGroupByFailureLeavesTheCollectionUntouched(): void
    {
        $rows = [['g' => 'a', 'v' => 1], ['g' => 'a', 'v' => 'abc']];
        $linq = LinqPHP::from($rows);

        try {
            $linq->groupBy(['g'], ['sum' => ['v' => 's']]);
            $this->fail('Era esperada InvalidArgumentException.');
        } catch (InvalidArgumentException) {
            $this->assertSame($rows, $linq->toArray());
        }
    }

    public function testGroupByCustomPathFailureLeavesTheCollectionUntouched(): void
    {
        $rows = [['g' => 'a', 'v' => 1], ['g' => 'a', 'v' => 'abc']];
        $linq = LinqPHP::from($rows);

        try {
            $linq->groupBy(['g'], ['sum' => ['v' => 's'], 'count' => ['*' => 'n']]);
            $this->fail('Era esperada InvalidArgumentException.');
        } catch (InvalidArgumentException) {
            $this->assertSame($rows, $linq->toArray());
        }
    }

    // ------------------------------------------------------------------
    // groupBy() com agregações: count (semântica SQL)
    // ------------------------------------------------------------------

    public function testGroupByCountStarCountsAllRows(): void
    {
        $result = $this->indexBy(
            LinqPHP::from($this->sales())->groupBy(['seller'], ['count' => ['*' => 'n']])->toArray(),
            'seller'
        );

        $this->assertSame(2, $result['ana']['n']);
        $this->assertSame(2, $result['bob']['n']);
    }

    public function testGroupByCountFieldIgnoresNulls(): void
    {
        $result = $this->indexBy(
            LinqPHP::from($this->sales())
                ->groupBy(['seller'], ['count' => ['*' => 'n', 'email' => 'com_email', 'discount' => 'com_desc']])
                ->toArray(),
            'seller'
        );

        $this->assertSame(2, $result['ana']['n']);
        $this->assertSame(1, $result['ana']['com_email']);
        $this->assertSame(1, $result['ana']['com_desc']);
        $this->assertSame(2, $result['bob']['n']);
        $this->assertSame(1, $result['bob']['com_email']);
    }

    public function testGroupByCountFieldOfAllNullGroupIsZeroNotNull(): void
    {
        $result = $this->indexBy(
            LinqPHP::from($this->sales())->groupBy(['seller'], ['count' => ['discount' => 'com_desc']])->toArray(),
            'seller'
        );

        $this->assertSame(0, $result['bob']['com_desc']);
    }

    public function testGroupByCountStarDoesNotRequireAnyField(): void
    {
        $rows = [['g' => 'a'], ['g' => 'a'], ['g' => 'b']];
        $result = $this->indexBy(
            LinqPHP::from($rows)->groupBy(['g'], ['count' => ['*' => 'n']])->toArray(),
            'g'
        );

        $this->assertSame(2, $result['a']['n']);
        $this->assertSame(1, $result['b']['n']);
    }

    public function testGroupByCountFieldMissingThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches("/Missing field 'nope'/");
        LinqPHP::from($this->sales())->groupBy(['seller'], ['count' => ['nope' => 'n']]);
    }

    // ------------------------------------------------------------------
    // groupBy() com agregações: avg / min / max
    // ------------------------------------------------------------------

    public function testGroupByAvgIgnoresNullsAndAllNullGroupIsNull(): void
    {
        $rows = [
            ['g' => 'a', 'v' => 10],
            ['g' => 'a', 'v' => null],
            ['g' => 'a', 'v' => 20],
            ['g' => 'b', 'v' => null],
        ];
        $result = $this->indexBy(
            LinqPHP::from($rows)->groupBy(['g'], ['avg' => ['v' => 'media'], 'count' => ['*' => 'n']])->toArray(),
            'g'
        );

        $this->assertSame(15.0, $result['a']['media']);
        $this->assertNull($result['b']['media']);
        $this->assertArrayHasKey('media', $result['b']);
    }

    public function testGroupByAvgStrictRejectsNumericStrings(): void
    {
        $this->expectException(InvalidArgumentException::class);
        LinqPHP::from([['g' => 'a', 'v' => '10']])
            ->groupBy(['g'], ['avg' => ['v' => 'm'], 'count' => ['*' => 'n']], true);
    }

    public function testGroupByAvgOverflowThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/non-finite/');
        LinqPHP::from([['g' => 'a', 'v' => 1.7e308], ['g' => 'a', 'v' => 1.7e308]])
            ->groupBy(['g'], ['avg' => ['v' => 'm']]);
    }

    public function testGroupByMaxAndMinIgnoreNulls(): void
    {
        $result = $this->indexBy(
            LinqPHP::from($this->sales())
                ->groupBy(['seller'], ['max' => ['total' => 'maior'], 'min' => ['total' => 'menor']])
                ->toArray(),
            'seller'
        );

        $this->assertSame(100, $result['ana']['maior']);
        $this->assertSame(50.5, $result['ana']['menor']);
        $this->assertNull($result['bob']['maior']);
        $this->assertNull($result['bob']['menor']);
    }

    public function testGroupByMaxMinWithNegativesZeroAndNull(): void
    {
        $rows = [
            ['g' => 'neg', 'v' => -5],
            ['g' => 'neg', 'v' => null],
            ['g' => 'neg', 'v' => -2],
            ['g' => 'zero', 'v' => 0],
            ['g' => 'zero', 'v' => null],
        ];
        $result = $this->indexBy(
            LinqPHP::from($rows)->groupBy(['g'], ['max' => ['v' => 'mx'], 'min' => ['v' => 'mn']])->toArray(),
            'g'
        );

        $this->assertSame(-2, $result['neg']['mx']);
        $this->assertSame(-5, $result['neg']['mn']);
        $this->assertSame(0, $result['zero']['mx']);
        $this->assertSame(0, $result['zero']['mn']);
    }

    public function testGroupByMultipleAggregationsOnSingleKey(): void
    {
        $result = $this->indexBy(
            LinqPHP::from($this->sales())
                ->groupBy(['seller'], [
                    'sum' => ['total' => 'soma'],
                    'avg' => ['qty' => 'media_qty'],
                    'count' => ['*' => 'n'],
                    'max' => ['total' => 'maior'],
                ])
                ->toArray(),
            'seller'
        );

        $this->assertSame(150.5, $result['ana']['soma']);
        $this->assertSame(2.0, $result['ana']['media_qty']);
        $this->assertSame(2, $result['ana']['n']);
        $this->assertSame(100, $result['ana']['maior']);
        $this->assertSame(0.0, $result['bob']['soma']);
        $this->assertSame(4.0, $result['bob']['media_qty']);
    }

    public function testGroupBySumOverflowThrowsOnCustomPath(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/non-finite/');
        LinqPHP::from([['g' => 'a', 'v' => 1e308], ['g' => 'a', 'v' => 1e308]])
            ->groupBy(['g'], ['sum' => ['v' => 's'], 'count' => ['*' => 'n']]);
    }

    // ------------------------------------------------------------------
    // groupBy(): aliases, validações e chaves de grupo
    // ------------------------------------------------------------------

    public function testGroupByDuplicatedUnaliasedFieldsGetOperationSuffix(): void
    {
        $result = LinqPHP::from([['g' => 'a', 'v' => 3], ['g' => 'a', 'v' => 9]])
            ->groupBy(['g'], ['sum' => ['v'], 'max' => ['v']])
            ->toArray();

        $this->assertSame([['g' => 'a', 'v_(sum)' => 12.0, 'v_(max)' => 9]], $result);
    }

    public function testGroupByUnaliasedSingleFieldKeepsItsName(): void
    {
        $result = LinqPHP::from([['g' => 'a', 'v' => 3], ['g' => 'a', 'v' => 9]])
            ->groupBy(['g'], ['max' => ['v']])
            ->toArray();

        $this->assertSame([['g' => 'a', 'v' => 9]], $result);
    }

    public function testGroupByUnsupportedOperationThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/Unsupported aggregation operation: median/');
        LinqPHP::from($this->sales())->groupBy(['seller'], ['median' => ['total' => 'm']]);
    }

    public function testGroupByOperationNameIsCaseInsensitive(): void
    {
        $result = LinqPHP::from([['g' => 'a', 'v' => 2], ['g' => 'a', 'v' => 3]])
            ->groupBy(['g'], ['SUM' => ['v' => 's']])
            ->toArray();

        $this->assertSame([['g' => 'a', 's' => 5.0]], $result);
    }

    public function testGroupByOnEmptyCollectionReturnsEmpty(): void
    {
        $this->assertSame([], LinqPHP::from([])->groupBy(['g'], ['sum' => ['v' => 's']])->toArray());
        $this->assertSame([], LinqPHP::from([])->groupBy(['g'])->toArray());
    }

    public function testGroupByNullAndEmptyStringAreDistinctGroups(): void
    {
        $rows = [['g' => null, 'v' => 1], ['g' => '', 'v' => 2], ['g' => null, 'v' => 4]];
        $result = LinqPHP::from($rows)->groupBy(['g'], ['sum' => ['v' => 's']])->toArray();

        $this->assertSame(
            [['g' => null, 's' => 5.0], ['g' => '', 's' => 2.0]],
            $result
        );
    }

    public function testGroupByMultipleKeysKeepsNullAndEmptyStringApart(): void
    {
        $rows = [
            ['a' => 'x', 'b' => null, 'v' => 1],
            ['a' => 'x', 'b' => '', 'v' => 2],
            ['a' => 'x', 'b' => null, 'v' => 4],
        ];
        $result = LinqPHP::from($rows)->groupBy(['a', 'b'], ['sum' => ['v' => 's']])->toArray();

        $this->assertSame(
            [
                ['a' => 'x', 'b' => null, 's' => 5.0],
                ['a' => 'x', 'b' => '', 's' => 2.0],
            ],
            $result
        );
    }

    public function testGroupByWithoutGroupingFieldsProducesGlobalAggregate(): void
    {
        $result = LinqPHP::from($this->sales())
            ->groupBy([], ['sum' => ['total' => 't'], 'count' => ['*' => 'n'], 'max' => ['qty' => 'mx']])
            ->toArray();

        $this->assertSame([['t' => 150.5, 'n' => 4, 'mx' => 4]], $result);
    }

    // ------------------------------------------------------------------
    // groupBy() sem agregações (regra por tipo PHP)
    // ------------------------------------------------------------------

    public function testDefaultGroupBySumsIntAndFloatColumns(): void
    {
        $rows = [
            ['dept' => 'a', 'v' => 1, 'w' => 1.5],
            ['dept' => 'a', 'v' => 2, 'w' => 1.0],
            ['dept' => 'b', 'v' => 5, 'w' => 0.5],
        ];
        $result = LinqPHP::from($rows)->groupBy(['dept'])->toArray();

        $this->assertSame(
            [
                ['dept' => 'a', 'v' => 3.0, 'w' => 2.5],
                ['dept' => 'b', 'v' => 5.0, 'w' => 0.5],
            ],
            $result
        );
    }

    public function testDefaultGroupByDoesNotTouchGroupingKeys(): void
    {
        $rows = [['dept' => 7, 'v' => 1], ['dept' => 7, 'v' => 2]];
        $result = LinqPHP::from($rows)->groupBy(['dept'])->toArray();

        $this->assertSame([['dept' => 7, 'v' => 3.0]], $result);
    }

    public function testDefaultGroupByKeepsUnformattedCpfIntact(): void
    {
        $rows = [
            ['dept' => 'a', 'cpf' => '01310100'],
            ['dept' => 'a', 'cpf' => '01310100'],
        ];
        $result = LinqPHP::from($rows)->groupBy(['dept'])->toArray();

        $this->assertCount(1, $result);
        $this->assertSame('01310100', $result[0]['cpf']);
    }

    public function testDefaultGroupByPicksGreatestNumericStringPreservingLeadingZeros(): void
    {
        $rows = [
            ['dept' => 'a', 'cep' => '00000010'],
            ['dept' => 'a', 'cep' => '00000002'],
        ];
        $result = LinqPHP::from($rows)->groupBy(['dept'])->toArray();

        $this->assertSame('00000010', $result[0]['cep']);
    }

    public function testDefaultGroupByMixingFormattedAndUnformattedStringsDoesNotThrow(): void
    {
        $rows = [
            ['dept' => 'a', 'cpf' => '01310100'],
            ['dept' => 'a', 'cpf' => '013.101-00'],
        ];
        $result = LinqPHP::from($rows)->groupBy(['dept'])->toArray();

        $this->assertContains($result[0]['cpf'], ['01310100', '013.101-00']);
    }

    public function testDefaultGroupByNumberThenStringInSameColumnThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches("/column 'v' mixes/");
        LinqPHP::from([['g' => 'a', 'v' => 5], ['g' => 'a', 'v' => 'abc']])->groupBy(['g']);
    }

    public function testDefaultGroupByStringThenNumberInSameColumnThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches("/column 'v' mixes/");
        LinqPHP::from([['g' => 'a', 'v' => 'abc'], ['g' => 'a', 'v' => 5]])->groupBy(['g']);
    }

    public function testDefaultGroupByMixedColumnsInDifferentGroupsDoNotConflict(): void
    {
        $rows = [['g' => 'a', 'v' => 5], ['g' => 'b', 'v' => 'abc']];
        $result = $this->indexBy(LinqPHP::from($rows)->groupBy(['g'])->toArray(), 'g');

        $this->assertSame(5.0, $result['a']['v']);
        $this->assertSame('abc', $result['b']['v']);
    }

    public function testDefaultGroupByAllNullColumnStaysNullAndPresent(): void
    {
        $rows = [['g' => 'a', 'v' => null], ['g' => 'a', 'v' => null]];
        $result = LinqPHP::from($rows)->groupBy(['g'])->toArray();

        $this->assertArrayHasKey('v', $result[0]);
        $this->assertNull($result[0]['v']);
    }

    public function testDefaultGroupByNullBeforeAndAfterNumbersIsIgnored(): void
    {
        $rows = [
            ['g' => 'a', 'v' => null],
            ['g' => 'a', 'v' => 5],
            ['g' => 'a', 'v' => null],
            ['g' => 'b', 'v' => 7],
            ['g' => 'b', 'v' => null],
        ];
        $result = $this->indexBy(LinqPHP::from($rows)->groupBy(['g'])->toArray(), 'g');

        $this->assertSame(5.0, $result['a']['v']);
        $this->assertSame(7.0, $result['b']['v']);
    }

    public function testDefaultGroupByNullBeforeStringKeepsTheString(): void
    {
        $rows = [['g' => 'a', 'v' => null], ['g' => 'a', 'v' => 'abc']];
        $result = LinqPHP::from($rows)->groupBy(['g'])->toArray();

        $this->assertSame('abc', $result[0]['v']);
    }

    public function testDefaultGroupBySumOverflowThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/non-finite/');
        LinqPHP::from([['g' => 'a', 'v' => 1e308], ['g' => 'a', 'v' => 1e308]])->groupBy(['g']);
    }

    public function testDefaultGroupByWithoutGroupingFieldsReturnsSingleRow(): void
    {
        $rows = [['v' => 1, 'w' => 'x'], ['v' => 2, 'w' => 'z'], ['v' => 3, 'w' => 'y']];
        $result = LinqPHP::from($rows)->groupBy([])->toArray();

        $this->assertSame([['v' => 6.0, 'w' => 'z']], $result);
    }

    public function testDefaultGroupByMultipleKeys(): void
    {
        $rows = [
            ['a' => 'x', 'b' => 1, 'v' => 1],
            ['a' => 'x', 'b' => 1, 'v' => 2],
            ['a' => 'x', 'b' => 2, 'v' => 10],
        ];
        $result = LinqPHP::from($rows)->groupBy(['a', 'b'])->toArray();

        $this->assertSame(
            [
                ['a' => 'x', 'b' => 1, 'v' => 3.0],
                ['a' => 'x', 'b' => 2, 'v' => 10.0],
            ],
            $result
        );
    }

    // ------------------------------------------------------------------
    // groupBy(): contadores internos do avg (não podem vazar no resultado)
    // ------------------------------------------------------------------

    public function testGroupByMultipleAvgFieldsKeepIndependentCounters(): void
    {
        $rows = [
            ['g' => 'a', 'x' => 10, 'y' => null],
            ['g' => 'a', 'x' => 20, 'y' => 4],
            ['g' => 'a', 'x' => null, 'y' => 8],
            ['g' => 'b', 'x' => null, 'y' => null],
        ];
        $result = LinqPHP::from($rows)->groupBy(['g'], ['avg' => ['x' => 'mx', 'y' => 'my']])->toArray();

        $this->assertSame(
            [
                ['g' => 'a', 'mx' => 15.0, 'my' => 6.0],
                ['g' => 'b', 'mx' => null, 'my' => null],
            ],
            $result
        );
    }

    public function testGroupByAvgDoesNotLeakInternalCounterKeys(): void
    {
        $rows = [
            ['a' => 'x', 'b' => 1, 'v' => 2],
            ['a' => 'x', 'b' => 1, 'v' => 4],
            ['a' => 'y', 'b' => 2, 'v' => 6],
        ];

        // chave composta
        $composite = LinqPHP::from($rows)->groupBy(['a', 'b'], ['avg' => ['v' => 'm'], 'count' => ['*' => 'n']])->toArray();
        foreach ($composite as $row) {
            $this->assertSame(['a', 'b', 'm', 'n'], array_keys($row));
        }

        // sem campos de grupo
        $global = LinqPHP::from($rows)->groupBy([], ['avg' => ['v' => 'm'], 'count' => ['*' => 'n']])->toArray();
        $this->assertSame([['m' => 4.0, 'n' => 3]], $global);

        // chave única
        $single = LinqPHP::from($rows)->groupBy(['a'], ['avg' => ['v' => 'm'], 'count' => ['*' => 'n']])->toArray();
        $this->assertSame([['a' => 'x', 'm' => 3.0, 'n' => 2], ['a' => 'y', 'm' => 6.0, 'n' => 1]], $single);
    }

    public function testGroupByAvgAcceptsNumericStringsWhenNotStrict(): void
    {
        $rows = [['g' => 'a', 'v' => '10'], ['g' => 'a', 'v' => '20']];
        $result = LinqPHP::from($rows)->groupBy(['g'], ['avg' => ['v' => 'm'], 'count' => ['*' => 'n']])->toArray();

        $this->assertSame([['g' => 'a', 'm' => 15.0, 'n' => 2]], $result);
    }

    public function testGroupByAvgNonNumericValueThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        LinqPHP::from([['g' => 'a', 'v' => 'abc']])->groupBy(['g'], ['avg' => ['v' => 'm']]);
    }

    public function testGroupByAvgWithManyGroupsKeepsCountsPerGroup(): void
    {
        $rows = [];
        for ($i = 0; $i < 300; $i++) {
            $rows[] = ['g' => $i % 3, 'v' => $i % 3 === 0 ? null : 10 * ($i % 3)];
        }
        $result = $this->indexBy(
            LinqPHP::from($rows)->groupBy(['g'], ['avg' => ['v' => 'm'], 'count' => ['v' => 'n']])->toArray(),
            'g'
        );

        $this->assertNull($result['0']['m']);
        $this->assertSame(0, $result['0']['n']);
        $this->assertSame(10.0, $result['1']['m']);
        $this->assertSame(100, $result['1']['n']);
        $this->assertSame(20.0, $result['2']['m']);
        $this->assertSame(100, $result['2']['n']);
    }

    // ------------------------------------------------------------------
    // Atalhos com string: groupBy, select, orderBy e joins
    // ------------------------------------------------------------------

    public function testGroupByAcceptsASingleFieldAsString(): void
    {
        $result = LinqPHP::from($this->sales())->groupBy('seller', ['sum' => ['total' => 'soma']])->toArray();

        $this->assertSame(
            [['seller' => 'ana', 'soma' => 150.5], ['seller' => 'bob', 'soma' => 0.0]],
            $result
        );
    }

    public function testGroupByStringFieldOnTheCustomPath(): void
    {
        $result = LinqPHP::from($this->sales())
            ->groupBy('seller', ['sum' => ['total' => 's'], 'count' => ['*' => 'n']])
            ->toArray();

        $this->assertSame(
            [['seller' => 'ana', 's' => 150.5, 'n' => 2], ['seller' => 'bob', 's' => 0.0, 'n' => 2]],
            $result
        );
    }

    public function testDefaultGroupByAcceptsASingleFieldAsString(): void
    {
        $rows = [['dept' => 'a', 'v' => 1], ['dept' => 'a', 'v' => 2]];

        $this->assertSame([['dept' => 'a', 'v' => 3.0]], LinqPHP::from($rows)->groupBy('dept')->toArray());
    }

    public function testGroupByAggregationsAcceptAFieldNameAsString(): void
    {
        $rows = [['g' => 'a', 'v' => 2, 'q' => 5], ['g' => 'a', 'v' => 3, 'q' => 9]];
        $result = LinqPHP::from($rows)->groupBy('g', ['sum' => 'v', 'max' => 'q'])->toArray();

        $this->assertSame([['g' => 'a', 'v' => 5.0, 'q' => 9]], $result);
    }

    public function testGroupByCountStarGivenAsString(): void
    {
        $rows = [['g' => 'a'], ['g' => 'a'], ['g' => 'b']];
        $result = LinqPHP::from($rows)->groupBy('g', ['count' => '*'])->toArray();

        $this->assertSame([['g' => 'a', '*' => 2], ['g' => 'b', '*' => 1]], $result);
    }

    public function testSelectAcceptsASingleColumnName(): void
    {
        $rows = [['id' => 1, 'name' => 'a', 'x' => 9], ['id' => 2, 'name' => 'b', 'x' => 8]];

        $this->assertSame([['name' => 'a'], ['name' => 'b']], LinqPHP::from($rows)->select('name')->toArray());
    }

    public function testSelectSingleMissingColumnIsNullWhenNotStrict(): void
    {
        $result = LinqPHP::from([['id' => 1], ['id' => 2]])->select('nope')->toArray();

        $this->assertSame([['nope' => null], ['nope' => null]], $result);
    }

    public function testSelectSingleMissingColumnThrowsWhenStrict(): void
    {
        $this->expectException(InvalidArgumentException::class);
        LinqPHP::from([['id' => 1]])->select('nope', strict: true);
    }

    public function testOrderByAcceptsASingleFieldName(): void
    {
        $rows = [['id' => 3], ['id' => 1], ['id' => 2]];
        $result = LinqPHP::from($rows)->orderBy('id')->toArray();

        $this->assertSame([['id' => 1], ['id' => 2], ['id' => 3]], $result);
    }

    public function testOrderByMissingFieldNameThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        LinqPHP::from([['id' => 1]])->orderBy('nope');
    }

    /** @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>} */
    private function joinFixtures(): array
    {
        return [
            [['id' => 1, 'n' => 'a'], ['id' => 2, 'n' => 'b']],
            [['id' => 1, 'x' => 10], ['id' => 3, 'x' => 30]],
        ];
    }

    public function testInnerJoinAcceptsASingleFieldName(): void
    {
        [$left, $right] = $this->joinFixtures();

        $this->assertSame(
            [['id' => 1, 'n' => 'a', 'x' => 10]],
            LinqPHP::from($left)->innerJoin($right, 'id')->toArray()
        );
    }

    public function testLeftJoinAcceptsASingleFieldName(): void
    {
        [$left, $right] = $this->joinFixtures();

        $this->assertSame(
            [['id' => 1, 'n' => 'a', 'x' => 10], ['id' => 2, 'n' => 'b', 'x' => null]],
            LinqPHP::from($left)->leftJoin($right, 'id')->toArray()
        );
    }

    public function testRightJoinAcceptsASingleFieldName(): void
    {
        [$left, $right] = $this->joinFixtures();

        $this->assertSame(
            [['id' => 1, 'n' => 'a', 'x' => 10], ['n' => null, 'id' => 3, 'x' => 30]],
            LinqPHP::from($left)->rightJoin($right, 'id')->toArray()
        );
    }

    public function testFullJoinAcceptsASingleFieldName(): void
    {
        [$left, $right] = $this->joinFixtures();

        $this->assertSame(
            [
                ['id' => 1, 'n' => 'a', 'x' => 10],
                ['id' => 2, 'n' => 'b', 'x' => null],
                ['n' => null, 'id' => 3, 'x' => 30],
            ],
            LinqPHP::from($left)->fullJoin($right, 'id')->toArray()
        );
    }

    public function testGenericJoinAcceptsAStringWithJoinType(): void
    {
        [$left, $right] = $this->joinFixtures();

        $this->assertSame(
            [['id' => 1, 'n' => 'a', 'x' => 10]],
            LinqPHP::from($left)->join($right, JoinType::INNER, 'id')->toArray()
        );
    }

    public function testJoinStringArrayAndMapFormsAreEquivalent(): void
    {
        [$left, $right] = $this->joinFixtures();

        $asString = LinqPHP::from($left)->leftJoin($right, 'id')->toArray();
        $asList = LinqPHP::from($left)->leftJoin($right, ['id'])->toArray();
        $asMap = LinqPHP::from($left)->leftJoin($right, ['id' => 'id'])->toArray();

        $this->assertSame($asString, $asList);
        $this->assertSame($asString, $asMap);
    }

    public function testJoinWithDifferentFieldNamesStillWorks(): void
    {
        $users = [['id' => 1, 'course_id' => 10]];
        $courses = [['id_course' => 10, 'name' => 'PHP']];

        $this->assertSame(
            [['id' => 1, 'course_id' => 10, 'id_course' => 10, 'name' => 'PHP']],
            LinqPHP::from($users)->innerJoin($courses, ['course_id' => 'id_course'])->toArray()
        );
    }
}
