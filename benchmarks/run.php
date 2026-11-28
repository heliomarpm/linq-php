<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Benchmarks\BenchmarkRunner;
use Benchmarks\Suites;
use HeliomarPM\LinqPHP\JoinType;
use HeliomarPM\LinqPHP\LinqPHP;

$runner = new BenchmarkRunner();

$suites = [
    'API::__construct' => static fn(array $d) => new LinqPHP($d[0]),
    'API::from' => static fn(array $d) => LinqPHP::from($d[0]),
    'API::unionAll' => static fn(array $d) => LinqPHP::from($d[0])->unionAll($d[1])->toArray(),
    'API::join' => static fn(array $d) => LinqPHP::from($d[0])->join($d[1], JoinType::INNER, ['product_id' => 'id'])->toArray(),
    'API::leftJoin' => static fn(array $d) => LinqPHP::from($d[0])->leftJoin($d[1], ['product_id' => 'id'])->toArray(),
    'API::rightJoin' => static fn(array $d) => LinqPHP::from($d[0])->rightJoin($d[1], ['product_id' => 'id'])->toArray(),
    'API::fullJoin' => static fn(array $d) => LinqPHP::from($d[0])->fullJoin($d[1], ['product_id' => 'id'])->toArray(),
    'API::innerJoin' => static fn(array $d) => LinqPHP::from($d[0])->innerJoin($d[1], ['product_id' => 'id'])->toArray(),
    'API::where' => static fn(array $d) => LinqPHP::from($d[0])->where(['value', '>', 50])->toArray(),
    'API::whereIn' => static fn(array $d) => LinqPHP::from($d[0])->whereIn('status', ['concluido', 'pendente'])->toArray(),
    'API::whereNotIn' => static fn(array $d) => LinqPHP::from($d[0])->whereNotIn('status', ['cancelado'])->toArray(),
    'API::whereBetween' => static fn(array $d) => LinqPHP::from($d[0])->whereBetween('value', 20, 80)->toArray(),
    'API::whereNull' => static fn(array $d) => LinqPHP::from($d[0])->whereNull('nullable')->toArray(),
    'API::whereNotNull' => static fn(array $d) => LinqPHP::from($d[0])->whereNotNull('nullable')->toArray(),
    'API::groupBy' => static fn(array $d) => LinqPHP::from($d[0])->groupBy(['status'])->toArray(),
    'API::select' => static fn(array $d) => LinqPHP::from($d[0])->select(['id', 'status', 'value'])->toArray(),
    'API::distinct' => static fn(array $d) => LinqPHP::from($d[0])->distinct('product_id')->toArray(),
    'API::take' => static fn(array $d) => LinqPHP::from($d[0])->take(100)->toArray(),
    'API::skip' => static fn(array $d) => LinqPHP::from($d[0])->skip(100)->toArray(),
    'API::page' => static fn(array $d) => LinqPHP::from($d[0])->page(2, 100)->toArray(),
    'API::except' => static fn(array $d) => LinqPHP::from($d[0])->except($d[0], 'id')->toArray(),
    'API::intersect' => static fn(array $d) => LinqPHP::from($d[0])->intersect($d[0], 'id')->toArray(),
    'API::orderByKey' => static fn(array $d) => LinqPHP::from($d[0])->orderByKey('value', true)->toArray(),
    'API::orderByDescending' => static fn(array $d) => LinqPHP::from($d[0])->orderByDescending('value')->toArray(),
    'API::orderBy' => static fn(array $d) => LinqPHP::from($d[0])->orderBy(['value' => 'desc'])->toArray(),
    'API::toArray' => static fn(array $d) => LinqPHP::from($d[0])->toArray(),
    'API::getIterator' => static fn(array $d) => iterator_to_array(LinqPHP::from($d[0])->getIterator()),
    'API::jsonSerialize' => static fn(array $d) => LinqPHP::from($d[0])->jsonSerialize(),
    'API::indexBy' => static fn(array $d) => LinqPHP::from($d[0])->indexBy('id'),
    'API::chunk' => static fn(array $d) => LinqPHP::from($d[0])->chunk(100),
    'API::pluck' => static fn(array $d) => LinqPHP::from($d[0])->pluck('value', 'id'),
    'API::toObject' => static fn(array $d) => LinqPHP::from($d[0])->toObject(),
    'API::firstOrDefault' => static fn(array $d) => LinqPHP::from($d[0])->firstOrDefault(),
    'API::first' => static fn(array $d) => LinqPHP::from($d[0])->first(),
    'API::last' => static fn(array $d) => LinqPHP::from($d[0])->last(),
    'API::lastOrDefault' => static fn(array $d) => LinqPHP::from($d[0])->lastOrDefault(),
    'API::single' => static fn(array $d) => LinqPHP::from($d[0])->single(static fn(array $row): bool => $row['id'] === 0),
    'API::singleOrDefault' => static fn(array $d) => LinqPHP::from($d[0])->singleOrDefault(static fn(array $row): bool => $row['id'] === 0),
    'API::any' => static fn(array $d) => LinqPHP::from($d[0])->any(static fn(array $row): bool => $row['value'] > 50),
    'API::all' => static fn(array $d) => LinqPHP::from($d[0])->all(static fn(array $row): bool => $row['id'] >= 0),
    'API::count' => static fn(array $d) => LinqPHP::from($d[0])->count(),
    'API::countNotNull' => static fn(array $d) => LinqPHP::from($d[0])->countNotNull('nullable'),
    'API::sum' => static fn(array $d) => LinqPHP::from($d[0])->sum('value'),
    'API::sum (strict)' => static fn(array $d) => LinqPHP::from($d[0])->sum('value', strict: true),
    'API::avg' => static fn(array $d) => LinqPHP::from($d[0])->avg('value'),
    'API::avg (strict)' => static fn(array $d) => LinqPHP::from($d[0])->avg('value', strict: true),
    'API::min' => static fn(array $d) => LinqPHP::from($d[0])->min('value'),
    'API::max' => static fn(array $d) => LinqPHP::from($d[0])->max('value'),
    'GroupBy sum+avg (permissive)' => static fn(array $d) => LinqPHP::from($d[0])->groupBy('status', ['sum' => ['value' => 's'], 'avg' => ['value' => 'a']], strict: false)->toArray(),
    'GroupBy sum+avg (strict)' => static fn(array $d) => LinqPHP::from($d[0])->groupBy('status', ['sum' => ['value' => 's'], 'avg' => ['value' => 'a']], strict: true)->toArray(),
    new Suites\SelectDistinctBench(),
    new Suites\AggregateCountBench(),
    new Suites\AggregateSumBench(),
    new Suites\AggregateMaxBench(),
    new Suites\AggregateMinBench(),
    new Suites\AggregateAvgBench(),
    new Suites\AggregateBench(),
    new Suites\CombinedBench(),
];

$sizes = [1_000, 10_000, 100_000, 250_000, 500_000, 1_000_000];
$runner->run($suites, $sizes);

// $options = getopt('', ['report:']);
// $reportPath = $options['report'] ?? null;
// if ($reportPath !== null && (!is_string($reportPath) || $reportPath === '')) {
//     throw new RuntimeException('O caminho do relatório deve ser uma string não vazia.');
// }

// $report = $runner->run($suites, $sizes);

// if ($reportPath !== null) {
//     $reportDirectory = dirname($reportPath);
//     if (!is_dir($reportDirectory) && !mkdir($reportDirectory, 0777, true) && !is_dir($reportDirectory)) {
//         throw new RuntimeException("Não foi possível criar o diretório do relatório: {$reportDirectory}");
//     }

//     $json = json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
//     if (file_put_contents($reportPath, $json . PHP_EOL) === false) {
//         throw new RuntimeException("Não foi possível gravar o relatório: {$reportPath}");
//     }

//     echo PHP_EOL . "Relatório salvo em {$reportPath}" . PHP_EOL;
// }
