<?php

declare(strict_types=1);

use HeliomarPM\LinqPHP\LinqPHP;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GroupByRealWorldTest extends TestCase
{
    /**
     * @return array<string, array{0: string}>
     */
    public static function unsupportedAggregationProvider(): array
    {
        return [
            'portuguese soma' => ['soma'],
            'average typo' => ['average'],
            'median' => ['median'],
            'empty op' => [''],
        ];
    }

    public function testGroupByOnEmptyCollectionReturnsEmptyList(): void
    {
        $this->assertSame([], LinqPHP::from([])->groupBy(['uf'])->toArray());
        $this->assertSame([], LinqPHP::from([])->groupBy([], ['sum' => ['amount']])->toArray());
        $this->assertSame([], LinqPHP::from([])->groupBy(['region', 'uf'], ['avg' => ['amount' => 'media']])->toArray());
    }

    public function testGroupByGlobalTotalizerWithAllAggregationsAndAliases(): void
    {
        $result = LinqPHP::from($this->makeSalesDataset())
            ->groupBy([], [
                'sum' => ['qty' => 'total_itens', 'amount' => 'faturamento_liquido'],
                'count' => ['id' => 'total_pedidos'],
                'max' => ['amount' => 'maior_venda', 'date' => 'ultima_data'],
                'min' => ['amount' => 'menor_venda', 'date' => 'primeira_data'],
                'avg' => ['amount' => 'ticket_medio'],
            ])
            ->toArray();

        $this->assertCount(1, $result);
        $this->assertSame(10.0, $result[0]['total_itens']);
        $this->assertSame(651.0, $result[0]['faturamento_liquido']);
        $this->assertSame(5, $result[0]['total_pedidos']);
        $this->assertSame(400.0, $result[0]['maior_venda']);
        $this->assertSame(-50.0, $result[0]['menor_venda']);
        $this->assertSame('2026-02-20', $result[0]['ultima_data']);
        $this->assertSame('2026-01-05', $result[0]['primeira_data']);
        $this->assertEqualsWithDelta(130.2, $result[0]['ticket_medio'], 0.0001);
    }

    public function testGroupByGlobalDefaultAggregationsWithoutCustomOps(): void
    {
        $data = [
            ['label' => 'alpha', 'qty' => 2, 'val' => 10.5],
            ['label' => 'zebra', 'qty' => 3, 'val' => 20.5],
        ];

        $result = LinqPHP::from($data)->groupBy([])->toArray();

        $this->assertCount(1, $result);
        $this->assertSame('zebra', $result[0]['label']);
        $this->assertSame(5.0, $result[0]['qty']);
        $this->assertSame(31.0, $result[0]['val']);
    }

    public function testGroupBySingleKeyWithPdoNumericStringsNegativesAndZeros(): void
    {
        $result = LinqPHP::from($this->makeSalesDataset())
            ->groupBy(['uf'], [
                'sum' => ['qty' => 'itens', 'amount' => 'total'],
                'min' => ['amount' => 'min_val'],
                'max' => ['amount' => 'max_val'],
                'avg' => ['amount' => 'avg_val'],
                'count' => ['*' => 'qtd_registros'],
            ])
            ->toArray();

        $this->assertCount(3, $result);
        $this->assertTrue(array_is_list($result));

        // SP (preserva ordem de primeira aparição)
        $this->assertSame('SP', $result[0]['uf']);
        $this->assertSame(5.0, $result[0]['itens']);
        $this->assertSame(301.0, $result[0]['total']);
        $this->assertSame(100.5, $result[0]['min_val']);
        $this->assertSame(200.5, $result[0]['max_val']);
        $this->assertSame(150.5, $result[0]['avg_val']);
        $this->assertSame(2, $result[0]['qtd_registros']);

        // MG (valor negativo)
        $this->assertSame('MG', $result[1]['uf']);
        $this->assertSame(-50.0, $result[1]['total']);
        $this->assertSame(-50.0, $result[1]['min_val']);
        $this->assertSame(-50.0, $result[1]['max_val']);
        $this->assertSame(-50.0, $result[1]['avg_val']);
        $this->assertSame(1, $result[1]['qtd_registros']);

        // BA (valor 0.00 preservado como mínimo real)
        $this->assertSame('BA', $result[2]['uf']);
        $this->assertSame(4.0, $result[2]['itens']);
        $this->assertSame(400.0, $result[2]['total']);
        $this->assertSame(0.0, $result[2]['min_val']);
        $this->assertSame(400.0, $result[2]['max_val']);
        $this->assertSame(200.0, $result[2]['avg_val']);
        $this->assertSame(2, $result[2]['qtd_registros']);
    }

    public function testGroupBySupportsCaseInsensitiveOperationNames(): void
    {
        $data = [
            ['g' => 'A', 'v' => 10],
            ['g' => 'A', 'v' => 30],
        ];

        $result = LinqPHP::from($data)
            ->groupBy(['g'], [
                'SUM' => ['v' => 'soma'],
                'Avg' => ['v' => 'media'],
                'COUNT' => ['v' => 'contagem'],
                'Min' => ['v' => 'minimo'],
                'mAx' => ['v' => 'maximo'],
            ])
            ->toArray();

        $this->assertSame(40.0, $result[0]['soma']);
        $this->assertSame(20.0, $result[0]['media']);
        $this->assertSame(2, $result[0]['contagem']);
        $this->assertSame(10, $result[0]['minimo']);
        $this->assertSame(30, $result[0]['maximo']);
    }

    public function testGroupByHybridAliasedAndUnaliasedFieldsOnSameColumn(): void
    {
        $data = [
            ['g' => 'A', 'v' => 10],
            ['g' => 'A', 'v' => 20],
        ];

        // 'v' aparece uma vez sem alias (sum) e uma vez com alias (avg => media_v):
        // o campo sem alias não precisa de sufixo _(sum) porque não há outro 'v' sem alias
        $result = LinqPHP::from($data)
            ->groupBy(['g'], [
                'sum' => ['v'],
                'avg' => ['v' => 'media_v'],
            ])
            ->toArray();

        $this->assertSame(30.0, $result[0]['v']);
        $this->assertSame(15.0, $result[0]['media_v']);
    }

    public function testGroupByMultiKeyThreeFieldsAndNullEmptyFalseDistinction(): void
    {
        $data = [
            ['a' => null, 'b' => 'x', 'c' => 1, 'v' => 10],
            ['a' => '', 'b' => 'x', 'c' => 1, 'v' => 20],
            ['a' => false, 'b' => 'x', 'c' => 1, 'v' => 40],
            ['a' => true, 'b' => 'x', 'c' => 1, 'v' => 80],
            ['a' => 1, 'b' => 'x', 'c' => 1, 'v' => 160],
            ['a' => null, 'b' => 'x', 'c' => 1, 'v' => 5],
        ];

        $result = LinqPHP::from($data)
            ->groupBy(['a', 'b', 'c'], ['sum' => ['v' => 'total']])
            ->toArray();

        $this->assertCount(5, $result);
        $this->assertNull($result[0]['a']);
        $this->assertSame(15.0, $result[0]['total']);
        $this->assertSame('', $result[1]['a']);
        $this->assertSame(20.0, $result[1]['total']);
        $this->assertFalse($result[2]['a']);
        $this->assertSame(40.0, $result[2]['total']);
        $this->assertTrue($result[3]['a']);
        $this->assertSame(80.0, $result[3]['total']);
        $this->assertSame(1, $result[4]['a']);
        $this->assertSame(160.0, $result[4]['total']);
    }

    public function testGroupByMinAndMaxWithNullValuesMixedInGroup(): void
    {
        $data = [
            ['g' => 'A', 'val' => 20],
            ['g' => 'A', 'val' => null],
            ['g' => 'A', 'val' => 5],
            ['g' => 'B', 'val' => null],
            ['g' => 'B', 'val' => 12],
        ];

        $result = LinqPHP::from($data)
            ->groupBy(['g'], [
                'min' => ['val' => 'min_val'],
                'max' => ['val' => 'max_val'],
            ])
            ->toArray();

        $this->assertSame(5, $result[0]['min_val']);
        $this->assertSame(20, $result[0]['max_val']);
        $this->assertSame(12, $result[1]['max_val']);
        // No grupo B, primeiro item é null e o segundo é 12 (isset retorna false para null, então 12 assume)
        $this->assertSame(12, $result[1]['min_val']);
    }

    public function testGroupByFullRealWorldPipelineWithJoinComputedSelectHavingOrderAndPage(): void
    {
        $products = [
            ['pid' => 1, 'category' => 'Insumo', 'unit_price' => 100.0],
            ['pid' => 2, 'category' => 'Peça', 'unit_price' => 50.0],
            ['pid' => 3, 'category' => 'Equipamento', 'unit_price' => 1000.0],
        ];

        $sales = [
            ['sid' => 1, 'product_id' => 1, 'qty' => 3, 'status' => 'concluido'],
            ['sid' => 2, 'product_id' => 1, 'qty' => 2, 'status' => 'concluido'],
            ['sid' => 3, 'product_id' => 2, 'qty' => 4, 'status' => 'concluido'],
            ['sid' => 4, 'product_id' => 3, 'qty' => 1, 'status' => 'cancelado'],
            ['sid' => 5, 'product_id' => 3, 'qty' => 2, 'status' => 'concluido'],
        ];

        $report = LinqPHP::from($sales)
            ->where(['status' => 'concluido'])
            ->innerJoin($products, ['product_id' => 'pid'])
            ->select([
                'category',
                'qty',
                'revenue' => static fn(array $r): float => $r['qty'] * $r['unit_price'],
            ])
            ->groupBy(['category'], [
                'sum' => ['qty' => 'total_qty', 'revenue' => 'total_revenue'],
                'count' => ['category' => 'orders'],
            ])
            // Simula HAVING total_revenue >= 300
            ->where(['total_revenue', '>=', 300.0])
            ->orderByDescending('total_revenue')
            ->page(1, 2)
            ->toArray();

        $this->assertCount(2, $report);
        $this->assertSame('Equipamento', $report[0]['category']);
        $this->assertSame(2000.0, $report[0]['total_revenue']);
        $this->assertSame(1, $report[0]['orders']);
        $this->assertSame('Insumo', $report[1]['category']);
        $this->assertSame(500.0, $report[1]['total_revenue']);
        $this->assertSame(5.0, $report[1]['total_qty']);
        $this->assertSame(2, $report[1]['orders']);
    }

    public function testGroupByAfterLeftJoinGroupsOrphanNullRowsSeparately(): void
    {
        $sales = [
            ['id' => 1, 'product_id' => 10, 'qty' => 2],
            ['id' => 2, 'product_id' => 999, 'qty' => 5], // órfão
            ['id' => 3, 'product_id' => 888, 'qty' => 3], // órfão
        ];
        $products = [
            ['id_prod' => 10, 'category' => 'Insumo'],
        ];

        $result = LinqPHP::from($sales)
            ->leftJoin($products, ['product_id' => 'id_prod'])
            ->groupBy(['category'], [
                'sum' => ['qty' => 'total_qty'],
                'count' => ['id' => 'vendas'],
            ])
            ->toArray();

        $this->assertCount(2, $result);
        $this->assertSame('Insumo', $result[0]['category']);
        $this->assertSame(2.0, $result[0]['total_qty']);
        $this->assertSame(1, $result[0]['vendas']);

        $this->assertNull($result[1]['category']);
        $this->assertSame(8.0, $result[1]['total_qty']);
        $this->assertSame(2, $result[1]['vendas']);
    }

    #[DataProvider('unsupportedAggregationProvider')]
    public function testGroupByThrowsInvalidArgumentExceptionForUnsupportedOperations(string $operation): void
    {
        $this->expectException(InvalidArgumentException::class);

        LinqPHP::from($this->makeSalesDataset())->groupBy(['uf'], [$operation => ['amount']]);
    }
    /**
     * @return list<array<string, mixed>>
     */
    private function makeSalesDataset(): array
    {
        return [
            ['id' => 1, 'region' => 'Sudeste', 'uf' => 'SP', 'channel' => 'online', 'qty' => '2', 'amount' => 100.50, 'discount' => 0.0, 'date' => '2026-01-10'],
            ['id' => 2, 'region' => 'Sudeste', 'uf' => 'SP', 'channel' => 'loja', 'qty' => 3, 'amount' => 200.50, 'discount' => 10.0, 'date' => '2026-01-15'],
            ['id' => 3, 'region' => 'Sudeste', 'uf' => 'MG', 'channel' => 'online', 'qty' => 1, 'amount' => -50.00, 'discount' => 0.0, 'date' => '2026-01-05'],
            ['id' => 4, 'region' => 'Nordeste', 'uf' => 'BA', 'channel' => 'online', 'qty' => 4, 'amount' => 400.00, 'discount' => 25.0, 'date' => '2026-02-01'],
            ['id' => 5, 'region' => 'Nordeste', 'uf' => 'BA', 'channel' => 'online', 'qty' => 0, 'amount' => 0.00, 'discount' => null, 'date' => '2026-02-20'],
        ];
    }
}
