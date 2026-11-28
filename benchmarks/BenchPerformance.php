<?php

declare(strict_types=1);

namespace HeliomarPM\LinqPHP\Benchmark;

use Generator;
use HeliomarPM\LinqPHP\JoinType;
use HeliomarPM\LinqPHP\LinqPHP;

class BenchPerformance
{
    private array $vendas;
    private array $vendasString;
    private array $produtos;
    private array $dadosParaDistinct;

    /**
     * Este método roda antes de cada benchmark, recebendo os parâmetros do provedor.
     */
    public function setUp(array $params): void
    {
        $tamanho = $params['tamanho'];
        $this->vendas = [];
        $this->vendasString = [];
        $this->produtos = [];
        $this->dadosParaDistinct = [];

        $statusOptions = ['concluido', 'pendente', 'cancelado'];

        // 1. Gera tabela de Produtos (10% do tamanho total para simular um catálogo realista)
        $qtdProdutos = max(1, (int) ($tamanho / 10));
        for ($i = 0; $i < $qtdProdutos; $i++) {
            $this->produtos[] = [
                'id_produto' => $i,
                'nome_produto' => 'Produto ' . $i,
                'categoria' => 'Categoria ' . (($i % 5) + 1),
            ];
        }

        // 2. Gera tabela principal de Vendas e tabela para Distinct
        for ($i = 0; $i < $tamanho; $i++) {
            $produto_id = $i % $qtdProdutos;
            $status = $statusOptions[$i % count($statusOptions)];
            $valor = ((($i * 97) % 991) + 10) / 10;

            $this->vendas[] = [
                'id_venda' => $i,
                'produto_id' => $produto_id,
                'valor' => $valor,
                'status' => $status,
            ];

            $this->vendasString[] = [
                'id_venda' => $i,
                'produto_id' => $produto_id,
                'valor' => (string) $valor,
                'status' => $status,
            ];

            // Array com altíssima repetição (ótimo para testar o distinct)
            $this->dadosParaDistinct[] = [
                'produto_id' => $produto_id,
                'status' => $status,
            ];
        }
    }

    /**
     * Define os cenários de carga de dados.
     * O PHPBench vai rodar todos os métodos de teste para CADA um desses tamanhos.
     */
    public function provideDataSizes(): Generator
    {
        yield '10k_registros' => ['tamanho' => 10000];
        yield '50k_registros' => ['tamanho' => 50000];
    }

    /**
     * @ParamProviders({"provideDataSizes"})
     * @BeforeMethods({"setUp"})
     * @Revs(10)
     * @Iterations(3)
     */
    public function benchWhereSimples(array $params): void
    {
        LinqPHP::from($this->vendas)
            ->where(['status', '=', 'concluido'])
            ->toArray();
    }

    /**
     * @ParamProviders({"provideDataSizes"})
     * @BeforeMethods({"setUp"})
     * @Revs(10)
     * @Iterations(3)
     */
    public function benchAgrupamento(array $params): void
    {
        LinqPHP::from($this->vendas)
            ->groupBy(['produto_id'], [
                'sum' => ['valor'],
                'count' => ['id_venda'],
            ])
            ->toArray();
    }

    /**
     * @ParamProviders({"provideDataSizes"})
     * @BeforeMethods({"setUp"})
     * @Revs(10)
     * @Iterations(3)
     */
    public function benchInnerJoin(array $params): void
    {
        LinqPHP::from($this->vendas)
            ->join($this->produtos, JoinType::INNER, ['produto_id' => 'id_produto'])
            ->toArray();
    }

    /**
     * @ParamProviders({"provideDataSizes"})
     * @BeforeMethods({"setUp"})
     * @Revs(10)
     * @Iterations(3)
     */
    public function benchDistinct(array $params): void
    {
        LinqPHP::from($this->dadosParaDistinct)
            ->distinct()
            ->toArray();
    }

    /**
     * @ParamProviders({"provideDataSizes"})
     * @BeforeMethods({"setUp"})
     * @Revs(10)
     * @Iterations(3)
     */
    public function benchSumPermissive(array $params): void
    {
        LinqPHP::from($this->vendas)->sum('valor', strict: false);
    }

    /**
     * @ParamProviders({"provideDataSizes"})
     * @BeforeMethods({"setUp"})
     * @Revs(10)
     * @Iterations(3)
     */
    public function benchSumStrict(array $params): void
    {
        LinqPHP::from($this->vendas)->sum('valor', strict: true);
    }

    /**
     * @ParamProviders({"provideDataSizes"})
     * @BeforeMethods({"setUp"})
     * @Revs(10)
     * @Iterations(3)
     */
    public function benchSumPermissiveStrings(array $params): void
    {
        LinqPHP::from($this->vendasString)->sum('valor', strict: false);
    }

    /**
     * @ParamProviders({"provideDataSizes"})
     * @BeforeMethods({"setUp"})
     * @Revs(10)
     * @Iterations(3)
     */
    public function benchAvgPermissive(array $params): void
    {
        LinqPHP::from($this->vendas)->avg('valor', strict: false);
    }

    /**
     * @ParamProviders({"provideDataSizes"})
     * @BeforeMethods({"setUp"})
     * @Revs(10)
     * @Iterations(3)
     */
    public function benchAvgStrict(array $params): void
    {
        LinqPHP::from($this->vendas)->avg('valor', strict: true);
    }

    /**
     * @ParamProviders({"provideDataSizes"})
     * @BeforeMethods({"setUp"})
     * @Revs(10)
     * @Iterations(3)
     */
    public function benchAgrupamentoPermissive(array $params): void
    {
        LinqPHP::from($this->vendas)
            ->groupBy(['produto_id'], [
                'sum' => ['valor'],
                'avg' => ['valor' => 'media'],
                'count' => ['id_venda'],
            ], strict: false)
            ->toArray();
    }

    /**
     * @ParamProviders({"provideDataSizes"})
     * @BeforeMethods({"setUp"})
     * @Revs(10)
     * @Iterations(3)
     */
    public function benchAgrupamentoStrict(array $params): void
    {
        LinqPHP::from($this->vendas)
            ->groupBy(['produto_id'], [
                'sum' => ['valor'],
                'avg' => ['valor' => 'media'],
                'count' => ['id_venda'],
            ], strict: true)
            ->toArray();
    }
}
