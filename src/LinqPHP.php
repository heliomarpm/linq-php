<?php

declare(strict_types=1);

namespace HeliomarPM\LinqPHP;

use ArrayIterator;
use Closure;
use Countable;
use InvalidArgumentException;
use IteratorAggregate;
use JsonSerializable;
use stdClass;
use Traversable;

/**
 * @implements IteratorAggregate<int, array<string, mixed>>
 */
class LinqPHP implements Countable, IteratorAggregate, JsonSerializable
{
    use Concerns\AggregationsTrait;
    use Concerns\FilteringTrait;
    use Concerns\GroupingTrait;
    use Concerns\JoiningTrait;
    use Concerns\OrderingTrait;
    use Concerns\ProjectionTrait;

    private const AGG_SUM = 0;
    private const AGG_COUNT = 1;
    private const AGG_MAX = 2;
    private const AGG_MIN = 3;
    private const AGG_AVG = 4;
    private const AGG_COUNT_ALL = 5;
    private const OP_IS_NULL = 'is null';
    private const OP_IS_NOT_NULL = 'is not null';
    private const OP_NOT_IN = 'not in';
    private const ERR_SELECT_STRICT_MISSING = 'Select strict mode error. Missing keys: ';
    private const ERR_SORT_FIELD_MISSING = 'This field does not exist for sorting.';
    private const ERR_COLLECTION_EMPTY = 'A coleção está vazia.';
    private const ERR_PREDICATE_NO_MATCH = 'Nenhum elemento da coleção satisfaz o predicado.';

    private static ?bool $hasMbString = null;

    /** @var list<array<string, mixed>> */
    private array $data;
    private readonly float $startTime;
    private readonly int $startMemory;

    /**
     * Inicializa uma nova instância da classe com a coleção fornecida.
     *
     * @param list<array<string, mixed>> $data Coleção inicial de registros associativos.
     *
     * Exemplo de uso:
     * ```php
     * $linq = new LinqPHP([
     *     ['id' => 1, 'name' => 'John'],
     *     ['id' => 2, 'name' => 'Jane'],
     * ]);
     * ```
     */
    public function __construct(array $data)
    {
        $this->startTime = microtime(true);
        $this->startMemory = memory_get_usage(false);
        $this->setData($data);
    }

    /**
     * Cria uma nova instância da classe usando os dados fornecidos.
     *
     * @param list<array<string, mixed>> $data Os dados para inicializar o objeto.
     * @return LinqPHP O objeto recém-criado.
     *
     * * Exemplo de uso:
     *
     * ```php
     * $data = [
     *     ['id' => 1, 'name' => 'John'],
     *     ['id' => 2, 'name' => 'Jane'],
     * ];
     *
     * $linq = LinqPHP::from($data);
     *
     * Resultado: [
     *     ['id' => 1, 'name' => 'John'],
     *     ['id' => 2, 'name' => 'Jane'],
     * ]
     * ```
     */
    public static function from(array $data): self
    {
        return new self($data);
    }

    /**
     * Retorna a coleção processada como uma lista de arrays associativos.
     *
     * @return list<array<string, mixed>>
     *
     * Exemplo de uso:
     * ```php
     * $dados = LinqPHP::from($users)
     *     ->where(['status', 'active'])
     *     ->toArray();
     * ```
     */
    public function toArray(): array
    {
        return $this->data;
    }

    /**
     * Permite iterar diretamente sobre a instância com `foreach ($linq as $item)`.
     *
     * @return Traversable<int, array<string, mixed>>
     *
     * Exemplo de uso:
     * ```php
     * $consulta = LinqPHP::from($users)->where(['status', 'active']);
     * foreach ($consulta as $item) {
     *     // iteração direta via IteratorAggregate
     * }
     * ```
     */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->data);
    }

    /**
     * Permite serializar diretamente a instância com `json_encode($linq)`.
     *
     * @return list<array<string, mixed>>
     *
     * Exemplo de uso:
     * ```php
     * $json = json_encode(LinqPHP::from($users)->where(['status', 'active']));
     * ```
     */
    public function jsonSerialize(): array
    {
        return $this->data;
    }

    /**
     * Converte o objeto atual em um objeto stdClass.
     *
     * @return stdClass {elapsedTime: string, memoryUsed: string, count: int, data: list<array<string, mixed>>} O objeto convertido.
     *
     * * Exemplo de saída:
     * ```php
     * $result = LinqPHP::from($data)->toObject();
     * echo $result->elapsedTime; // Output: 0.016000
     * echo $result->memoryUsed; // Output: 12.50 MD
     * echo $result->count; // Output: 10_000
     * echo $result->data; // Output: list<array<string, mixed>>
     * ```
     */
    public function toObject(): stdClass
    {
        $statistic = $this->statisticUsage();

        $result = new stdClass();
        $result->elapsedTime = $statistic['elapsedTime'];
        $result->memoryUsed = $statistic['memoryUsed'];
        $result->count = count($this->data);
        $result->data = $this->data;

        /** @deprecated use $result->data instead */
        $result->rows = $this->data;

        return $result;
    }

    /**
     * @param list<array<string, mixed>> $data
     */
    protected function setData(array $data, string $context = 'setData'): void
    {
        $this->data = $this->assertJsonCollection($data, $context);
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function assertJsonCollection(mixed $data, string $context = ''): array
    {
        if (!is_array($data)) {
            throw new InvalidArgumentException($context . ' deve ser um array');
        }

        if (!array_is_list($data)) {
            throw new InvalidArgumentException($context . ' deve ser um array indexado (lista)');
        }

        return $data;
    }

    /**
     * @param list<array<string, mixed>>|non-empty-array<string, mixed> $data
     * @return list<array<string, mixed>>
     */
    private function normalizeCollection(array $data): array
    {
        // Caso venha um único objeto, converte em lista
        if (!array_is_list($data)) {
            $row = [];
            foreach ($data as $key => $value) {
                if (!is_string($key)) {
                    throw new InvalidArgumentException('A collection row must use string keys.');
                }
                $row[$key] = $value;
            }
            return [$row];
        }
        return $data;
    }

    /**
     * Verifica se o valor é um callable explícito (Closure, objeto invocável ou array callable),
     * excluindo strings para evitar execução acidental de funções globais PHP em nomes de coluna.
     *
     * @phpstan-assert-if-true callable $value
     */
    private function isCallableObjectOrArray(mixed $value): bool
    {
        return $value instanceof Closure || (!is_string($value) && is_callable($value));
    }

    /**
     * Codifica um valor escalar/nulo para chave de hashmap sem colisão entre null, '' e false.
     */
    private function encodeHashKey(mixed $value): int|string
    {
        if (is_int($value) || is_string($value)) {
            return $value;
        }

        return match (true) {
            $value === null => "\0N",
            $value === false => "\0F",
            $value === true => "\0T",
            is_float($value) => (string)$value,
            default => serialize($value),
        };
    }

    private function toLower(string $str): string
    {
        self::$hasMbString ??= function_exists('mb_strtolower');

        return self::$hasMbString ? mb_strtolower($str, 'UTF-8') : strtolower($str);
    }

    /**
     * @return array{elapsedTime: string, memoryUsed: string}
     */
    private function statisticUsage(): array
    {
        $endTime = microtime(true);
        $memoryBytes = max(0, memory_get_peak_usage(false) - $this->startMemory);

        return [
            'elapsedTime' => number_format($endTime - $this->startTime, 6),
            'memoryUsed' => sprintf('%5.2f MB', $memoryBytes / 1024 / 1024),
        ];
    }
}
