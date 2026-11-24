<?php

declare(strict_types=1);

use HeliomarPM\LinqPHP\LinqPHP;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WhereRealWorldTest extends TestCase
{
    /**
     * @return array<string, array{0: array<array-key, mixed>}>
     */
    public static function invalidWhereConditionsProvider(): array
    {
        return [
            'empty nested tuple' => [[[]]],
            'single element tuple' => [[['status']]],
            'four element tuple' => [[['status', '=', 'ativo', 'extra']]],
            'scalar inside condition list' => [[['status', '=', 'ativo'], 'invalid']],
            'non-string field name' => [[[123, '=', 'ativo']]],
            'between with scalar' => [['total', 'between', 100]],
            'between with one bound' => [['total', 'between', [100]]],
            'between with three bounds' => [['total', 'between', [10, 20, 30]]],
            'between with associative bounds' => [['total', 'between', ['min' => 10, 'max' => 20]]],
            'not between with invalid bounds' => [['total', 'not between', []]],
            'unsupported operator' => [['status', 'like', '%ativo%']],
        ];
    }

    public function testWhereOnEmptyCollectionReturnsEmptyList(): void
    {
        $this->assertSame([], LinqPHP::from([])->where(['status', '=', 'concluido'])->toArray());
        $this->assertSame([], LinqPHP::from([])->where(['status' => 'concluido'])->toArray());
        $this->assertSame([], LinqPHP::from([])->where(static fn(array $r): bool => true)->toArray());
        $this->assertSame([], LinqPHP::from([])->whereIn('id', [1, 2])->toArray());
        $this->assertSame([], LinqPHP::from([])->whereNull('coupon')->toArray());
    }

    public function testWhereWithEmptyConditionsArrayIsNoOp(): void
    {
        $orders = $this->makeOrdersDataset();

        $result = LinqPHP::from($orders)->where([])->toArray();

        $this->assertSame($orders, $result);
    }

    public function testWherePreservesOriginalRowValuesWithoutMutatingCase(): void
    {
        $orders = $this->makeOrdersDataset();

        $result = LinqPHP::from($orders)
            ->where(['customer', '=', 'maria ávila'])
            ->toArray();

        $this->assertCount(1, $result);
        $this->assertSame('MARIA ÁVILA', $result[0]['customer']);
    }

    public function testWhereResultIsAlwaysContiguousList(): void
    {
        $orders = $this->makeOrdersDataset();

        $result = LinqPHP::from($orders)
            ->where(['status', '=', 'concluido'])
            ->toArray();

        $this->assertTrue(array_is_list($result));
        $this->assertSame([1, 4, 5], array_column($result, 'id'));
    }

    public function testWhereLooseVsStrictEqualityWithPdoNumericStringsAndFalsyValues(): void
    {
        $orders = $this->makeOrdersDataset();

        // Loose (=): '2' == 2 casa id=1 e id=5
        $looseQty = LinqPHP::from($orders)->where(['qty', '=', 2])->toArray();
        $this->assertSame([1, 5], array_column($looseQty, 'id'));

        // Strict (===): apenas id=5 tem int 2; id=1 tem string '2'
        $strictIntQty = LinqPHP::from($orders)->where(['qty', '===', 2])->toArray();
        $this->assertSame([5], array_column($strictIntQty, 'id'));

        $strictStrQty = LinqPHP::from($orders)->where(['qty', '===', '2'])->toArray();
        $this->assertSame([1], array_column($strictStrQty, 'id'));

        // Strict (!==) com 0 não confunde com null
        $strictNotZero = LinqPHP::from($orders)->where(['discount', '!==', 0])->toArray();
        $this->assertSame([2, 3, 4], array_column($strictNotZero, 'id'));
    }

    public function testWhereStrictOperatorsInsideMultiConditionPreserveCaseWhileLooseRemainsCaseInsensitive(): void
    {
        $orders = $this->makeOrdersDataset();

        $result = LinqPHP::from($orders)
            ->where([
                ['code', '===', 'PED-001'],
                ['customer', 'contains', 'joão'],
            ])
            ->toArray();

        $this->assertSame([1], array_column($result, 'id'));

        $mismatch = LinqPHP::from($orders)
            ->where([
                ['code', '===', 'ped-001'],
                ['customer', 'contains', 'joão'],
            ])
            ->toArray();

        $this->assertSame([], $mismatch);
    }

    public function testWhereRelationalOperatorsWithNegativeZeroAndIsoDates(): void
    {
        $orders = $this->makeOrdersDataset();

        $negative = LinqPHP::from($orders)->where(['total', '<', 0])->toArray();
        $this->assertSame([3], array_column($negative, 'id'));

        $nonPositive = LinqPHP::from($orders)->where(['total', '<=', 0])->toArray();
        $this->assertSame([2, 3], array_column($nonPositive, 'id'));

        $q1Orders = LinqPHP::from($orders)
            ->whereBetween('created_at', '2026-01-01', '2026-03-31')
            ->toArray();
        $this->assertSame([1, 2, 3, 4], array_column($q1Orders, 'id'));
    }

    public function testWhereBetweenAndNotBetweenHandleExactBoundsAndNullValues(): void
    {
        $orders = $this->makeOrdersDataset();

        // Fronteiras inclusivas exatas (0 e 15); id=2 tem discount=null e deve ser excluído
        $between = LinqPHP::from($orders)->where(['discount', 'between', [0, 15]])->toArray();
        $this->assertSame([1, 3, 4, 5], array_column($between, 'id'));

        // not between [0, 10] inclui null (id=2) e > 10 (id=4)
        $notBetween = LinqPHP::from($orders)->where(['discount', 'not between', [0, 10]])->toArray();
        $this->assertSame([2, 4], array_column($notBetween, 'id'));
    }

    public function testWhereIsNullAndIsNotNullDistinguishNullAndMissingFromEmptyStringZeroAndFalse(): void
    {
        $orders = $this->makeOrdersDataset();

        // coupon: id=1 (null), id=2 (''), id=3 ('DESC10'), id=4 (ausente), id=5 ('FRETEGRATIS')
        $nullCoupons2Tuple = LinqPHP::from($orders)->where(['coupon', 'is null'])->toArray();
        $this->assertSame([1, 4], array_column($nullCoupons2Tuple, 'id'));

        $nullCoupons3Tuple = LinqPHP::from($orders)->where(['coupon', ' IS NULL ', null])->toArray();
        $this->assertSame([1, 4], array_column($nullCoupons3Tuple, 'id'));

        $notNullCoupons = LinqPHP::from($orders)->where(['coupon', 'IS NOT NULL'])->toArray();
        $this->assertSame([2, 3, 5], array_column($notNullCoupons, 'id'));

        // discount: id=1 (0), id=2 (null), id=5 (0) -> 0 NÃO é null
        $this->assertSame([2], array_column(LinqPHP::from($orders)->whereNull('discount')->toArray(), 'id'));
        $this->assertSame([1, 3, 4, 5], array_column(LinqPHP::from($orders)->whereNotNull('discount')->toArray(), 'id'));

        // vip: false NÃO é null
        $this->assertSame([], LinqPHP::from($orders)->whereNull('vip')->toArray());
        $this->assertCount(5, LinqPHP::from($orders)->whereNotNull('vip')->toArray());
    }

    public function testWhereInAndNotInWithEmptyListFloatsNullsAndCaseSensitivity(): void
    {
        $orders = $this->makeOrdersDataset();

        // Lista vazia
        $this->assertSame([], LinqPHP::from($orders)->whereIn('id', [])->toArray());
        $this->assertCount(5, LinqPHP::from($orders)->whereNotIn('id', [])->toArray());

        // Floats (usa fallback não-flippable)
        $byTotal = LinqPHP::from($orders)->whereIn('total', [150.50, -25.00])->toArray();
        $this->assertSame([1, 3, 5], array_column($byTotal, 'id'));

        // Null na lista (usa fallback não-flippable)
        $nullOrEmpty = LinqPHP::from($orders)->whereIn('coupon', [null, ''])->toArray();
        $this->assertSame([1, 2, 4], array_column($nullOrEmpty, 'id'));

        // Case-sensitive vs case-insensitive em whereIn
        $ci = LinqPHP::from($orders)->whereIn('code', ['ped-001', 'PED-002'])->toArray();
        $this->assertSame([1, 2], array_column($ci, 'id'));

        $cs = LinqPHP::from($orders)->whereIn('code', ['ped-001', 'PED-002'], caseSensitive: true)->toArray();
        $this->assertSame([], $cs);

        $csExact = LinqPHP::from($orders)->whereIn('code', ['PED-001', 'ped-002'], caseSensitive: true)->toArray();
        $this->assertSame([1, 2], array_column($csExact, 'id'));
    }

    public function testWhereStringOperatorsWithNonStringValuesAndUtf8(): void
    {
        $orders = $this->makeOrdersDataset();

        // Campo com null/ausente não lança erro em startswith/endswith/contains
        $startsDesc = LinqPHP::from($orders)->where(['coupon', 'startswith', 'desc'])->toArray();
        $this->assertSame([3], array_column($startsDesc, 'id'));

        $endsGratis = LinqPHP::from($orders)->where(['coupon', 'endswith', 'GRATIS'])->toArray();
        $this->assertSame([5], array_column($endsGratis, 'id'));

        // Acentuação UTF-8
        $containsAccent = LinqPHP::from($orders)->where(['customer', 'contains', 'gonçalves'])->toArray();
        $this->assertSame([3], array_column($containsAccent, 'id'));

        // Operador numérico em campo string/int com operadores em caixa mista e espaços
        $mixedOp = LinqPHP::from($orders)->where(['code', ' StartsWith ', 'PED-'])->toArray();
        $this->assertSame([1, 2, 3, 5], array_column($mixedOp, 'id'));
    }

    public function testWhereSupportsTwoElementTupleWithFalsyValues(): void
    {
        $orders = $this->makeOrdersDataset();

        $zeroDiscount = LinqPHP::from($orders)->where(['discount', 0])->toArray();
        $this->assertSame([1, 2, 5], array_column($zeroDiscount, 'id')); // 0 == null em igualdade ampla '='

        $falseVip = LinqPHP::from($orders)->where(['vip', false])->toArray();
        $this->assertSame([2, 3, 5], array_column($falseVip, 'id'));

        $nullCoupon = LinqPHP::from($orders)->where(['coupon', null])->toArray();
        $this->assertSame([1, 2, 4], array_column($nullCoupon, 'id')); // '' == null em '='
    }

    public function testWhereSupportsAssociativeMapSingleAndMultipleKeys(): void
    {
        $orders = $this->makeOrdersDataset();

        $singleMap = LinqPHP::from($orders)->where(['vip' => true])->toArray();
        $this->assertSame([1, 4], array_column($singleMap, 'id'));

        $multiMap = LinqPHP::from($orders)->where([
            'status' => 'CONCLUIDO',
            'vip' => true,
        ])->toArray();
        $this->assertSame([1, 4], array_column($multiMap, 'id'));

        $multiMapCaseSensitive = LinqPHP::from($orders)->where([
            'status' => 'CONCLUIDO',
            'vip' => true,
        ], caseSensitive: true)->toArray();
        $this->assertSame([], $multiMapCaseSensitive);
    }

    public function testWhereSupportsMixedTuplesShortTuplesNullOpsClosuresAndInvokableObjects(): void
    {
        $orders = $this->makeOrdersDataset();

        $invokable = new class () {
            /** @param array<string, mixed> $row */
            public function __invoke(array $row): bool
            {
                return (float)$row['total'] >= 150.0;
            }
        };

        $result = LinqPHP::from($orders)
            ->where([
                ['status', 'concluido'],
                ['coupon', 'is not null'],
                ['total', '>=', 100.0],
                static fn(array $r): bool => $r['vip'] === false,
                $invokable,
            ])
            ->toArray();

        $this->assertSame([5], array_column($result, 'id'));
    }

    public function testChainedFluentWhereShortcutsComposeCorrectly(): void
    {
        $orders = $this->makeOrdersDataset();

        $result = LinqPHP::from($orders)
            ->where(['status' => 'concluido'])
            ->whereBetween('total', 100.0, 400.0)
            ->whereNotIn('id', [5])
            ->whereNull('coupon')
            ->toArray();

        $this->assertSame([1, 4], array_column($result, 'id'));
    }

    /**
     * @param array<array-key, mixed> $invalidConditions
     */
    #[DataProvider('invalidWhereConditionsProvider')]
    public function testWhereThrowsInvalidArgumentExceptionOnMalformedConditions(array $invalidConditions): void
    {
        $this->expectException(InvalidArgumentException::class);

        LinqPHP::from($this->makeOrdersDataset())->where($invalidConditions);
    }
    /**
     * @return list<array<string, mixed>>
     */
    private function makeOrdersDataset(): array
    {
        return [
            ['id' => 1, 'code' => 'PED-001', 'customer' => 'João Silva', 'status' => 'concluido', 'total' => 150.50, 'qty' => '2', 'discount' => 0, 'vip' => true, 'coupon' => null, 'created_at' => '2026-01-10'],
            ['id' => 2, 'code' => 'ped-002', 'customer' => 'MARIA ÁVILA', 'status' => 'pendente', 'total' => 0.0, 'qty' => 0, 'discount' => null, 'vip' => false, 'coupon' => '', 'created_at' => '2026-02-15'],
            ['id' => 3, 'code' => 'PED-003', 'customer' => 'André Gonçalves', 'status' => 'cancelado', 'total' => -25.00, 'qty' => 1, 'discount' => 10, 'vip' => false, 'coupon' => 'DESC10', 'created_at' => '2026-03-01'],
            ['id' => 4, 'code' => 'EXT-004', 'customer' => 'Ana Paula', 'status' => 'concluido', 'total' => 320.00, 'qty' => 5, 'discount' => 15, 'vip' => true, 'created_at' => '2026-03-20'], // coupon ausente
            ['id' => 5, 'code' => 'PED-005', 'customer' => 'Carlos Eduardo', 'status' => 'concluido', 'total' => 150.50, 'qty' => 2, 'discount' => 0, 'vip' => false, 'coupon' => 'FRETEGRATIS', 'created_at' => '2026-04-05'],
        ];
    }
}
