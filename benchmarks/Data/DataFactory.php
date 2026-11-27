<?php

declare(strict_types=1);

namespace Benchmarks\Data;

class DataFactory
{
    /**
     * @return array{list<array<string, mixed>>, list<array<string, mixed>>}
     */
    public static function generate(int $size): array
    {
        $products = [];
        $sales = [];

        // 1. Gera tabela de Produtos (10% do tamanho total para simular um catálogo realista)
        $qtdProdutos = max(1, (int)($size / 10));
        for ($i = 0; $i < $qtdProdutos; $i++) {
            $products[] = [
                'id' => $i,
                'name' => 'Produto ' . $i,
                'category' => 'Categoria ' . (($i % 5) + 1),
                'cost' => 10 + (($i * 73) % 991),
            ];
        }

        // 2. Gera tabela principal de Vendas e tabela para Distinct
        for ($i = 0; $i < $size; $i++) {
            $sales[] = [
                'id' => $i,
                'product_id' => $i % $qtdProdutos,
                'value' => ((($i * 97) % 991) + 10) / 10,
                'status' => ['concluido', 'pendente', 'cancelado'][$i % 3],
                'nullable' => $i % 5 === 0 ? null : 'presente',
            ];
        }

        return [$sales, $products];
    }

    /**
     * @return array{list<array<string, mixed>>, list<array<string, mixed>>}
     */
    public static function generateJoinData(int $size): array
    {
        $students = [];
        $courses = [];

        $courseCount = max(10, (int)($size / 100));

        for ($i = 1; $i <= $courseCount; $i++) {
            $courses[] = [
                'id' => $i,
                'title' => "Course {$i}",
                'category' => 'cat_' . ($i % 5),
            ];
        }

        for ($i = 1; $i <= $size; $i++) {
            $students[] = [
                'id' => $i,
                'name' => "Student {$i}",
                'course_id' => (($i - 1) % ($courseCount + 3)) + 1,
                'score' => ($i * 37) % 101,
            ];
        }

        return [$students, $courses];
    }

}
