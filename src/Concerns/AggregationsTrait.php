<?php

declare(strict_types=1);

namespace HeliomarPM\LinqPHP\Concerns;

use InvalidArgumentException;
use OverflowException;
use UnderflowException;

/**
 * @internal Métodos terminais de busca, contagem e agregação numérica.
 */
trait AggregationsTrait
{
    /**
     * Retorna o primeiro elemento da coleção, ou um valor padrão caso a coleção esteja vazia
     * ou nenhum elemento satisfaça o predicado fornecido.
     *
     * @param (callable(array<string, mixed>): bool)|null $predicate Função opcional para testar cada elemento.
     * @param mixed $default Valor retornado caso nenhum elemento corresponda. Padrão é null.
     * @return mixed O primeiro item correspondente ou o valor padrão.
     *
     * * Exemplo de uso:
     * ```php
     * // Retorna o primeiro item ou null se vazio:
     * $primeiro = LinqPHP::from($users)->firstOrDefault();
     *
     * // Retorna o primeiro item que satisfaz o predicado:
     * $user = LinqPHP::from($users)->firstOrDefault(fn($u) => $u['id'] === 10);
     *
     * // Com valor padrão customizado quando não encontrar:
     * $user = LinqPHP::from($users)->firstOrDefault(fn($u) => $u['id'] === 999, default: ['id' => 0]);
     * ```
     */
    public function firstOrDefault(?callable $predicate = null, mixed $default = null): mixed
    {
        if ($predicate === null) {
            $firstKey = array_key_first($this->data);
            return $firstKey !== null ? $this->data[$firstKey] : $default;
        }

        foreach ($this->data as $item) {
            if ($predicate($item)) {
                return $item;
            }
        }

        return $default;
    }

    /**
     * Retorna o primeiro elemento da coleção ou que satisfaça o predicado.
     *
     * @param (callable(array<string, mixed>): bool)|null $predicate Função opcional para testar cada elemento.
     * @return mixed O primeiro item correspondente.
     * @throws UnderflowException Quando a coleção está vazia ou nenhum item corresponde.
     *
     * Exemplo de uso:
     * ```php
     * $primeiro = LinqPHP::from($users)->first();
     * $admin    = LinqPHP::from($users)->first(fn(array $u): bool => $u['role'] === 'admin');
     * ```
     */
    public function first(?callable $predicate = null): mixed
    {
        foreach ($this->data as $item) {
            if ($predicate === null || $predicate($item)) {
                return $item;
            }
        }

        throw new UnderflowException(
            $predicate === null
            ? LinqInternal::ERR_COLLECTION_EMPTY
            : LinqInternal::ERR_PREDICATE_NO_MATCH
        );
    }

    /**
     * Retorna o último elemento da coleção ou que satisfaça o predicado.
     *
     * @param (callable(array<string, mixed>): bool)|null $predicate Função opcional para testar cada elemento.
     * @return mixed O último item correspondente.
     * @throws UnderflowException Quando a coleção está vazia ou nenhum item corresponde.
     *
     * Exemplo de uso:
     * ```php
     * $ultimo      = LinqPHP::from($users)->last();
     * $ultimoAtivo = LinqPHP::from($users)->last(fn(array $u): bool => $u['status'] === 'active');
     * ```
     */
    public function last(?callable $predicate = null): mixed
    {
        $count = count($this->data);
        if ($count === 0) {
            throw new UnderflowException(LinqInternal::ERR_COLLECTION_EMPTY);
        }

        if ($predicate === null) {
            return $this->data[$count - 1];
        }

        for ($i = $count - 1; $i >= 0; $i--) {
            $item = $this->data[$i];
            if ($predicate($item)) {
                return $item;
            }
        }

        throw new UnderflowException(LinqInternal::ERR_PREDICATE_NO_MATCH);
    }

    /**
     * Retorna o último elemento da coleção, ou um valor padrão se nenhum item corresponder.
     *
     * @param (callable(array<string, mixed>): bool)|null $predicate Função opcional para testar cada elemento.
     * @param mixed $default Valor retornado quando não houver correspondência. Padrão é null.
     * @return mixed O último item correspondente ou o valor padrão.
     *
     * Exemplo de uso:
     * ```php
     * $ultimo = LinqPHP::from($users)->lastOrDefault(
     *     fn(array $u): bool => $u['status'] === 'active',
     *     default: ['id' => 0, 'name' => 'Visitante']
     * );
     * ```
     */
    public function lastOrDefault(?callable $predicate = null, mixed $default = null): mixed
    {
        $count = count($this->data);
        if ($predicate === null) {
            return $count > 0 ? $this->data[$count - 1] : $default;
        }

        for ($i = $count - 1; $i >= 0; $i--) {
            $item = $this->data[$i];
            if ($predicate($item)) {
                return $item;
            }
        }

        return $default;
    }

    /**
     * Retorna o único elemento da coleção (ou que satisfaça o predicado), lançando exceção se houver 0 ou mais de 1.
     *
     * @param (callable(array<string, mixed>): bool)|null $predicate Função opcional para testar cada elemento.
     * @return mixed O único item correspondente.
     * @throws UnderflowException Quando a coleção está vazia ou nenhum item corresponde.
     * @throws OverflowException Quando mais de um item corresponde.
     *
     * Exemplo de uso:
     * ```php
     * $usuario = LinqPHP::from($users)->single(fn(array $u): bool => $u['id'] === 10);
     * ```
     */
    public function single(?callable $predicate = null): mixed
    {
        $found = false;
        $match = null;

        if ($predicate === null) {
            $count = count($this->data);
            if ($count === 0) {
                throw new UnderflowException(LinqInternal::ERR_COLLECTION_EMPTY);
            }
            if ($count > 1) {
                throw new OverflowException('A coleção contém mais de um elemento.');
            }
            return $this->data[0];
        }

        foreach ($this->data as $item) {
            if ($predicate($item)) {
                if ($found) {
                    throw new OverflowException('Mais de um elemento da coleção satisfaz o predicado.');
                }
                $match = $item;
                $found = true;
            }
        }

        if (!$found) {
            throw new UnderflowException(LinqInternal::ERR_PREDICATE_NO_MATCH);
        }

        return $match;
    }

    /**
     * Retorna o único elemento correspondente, ou um valor padrão se não houver correspondência.
     * Lança OverflowException caso mais de um elemento corresponda.
     *
     * @param (callable(array<string, mixed>): bool)|null $predicate Função opcional para testar cada elemento.
     * @param mixed $default Valor retornado quando nenhum item corresponder.
     * @return mixed O único item correspondente ou $default.
     * @throws OverflowException Quando mais de um item corresponde.
     *
     * Exemplo de uso:
     * ```php
     * $usuario = LinqPHP::from($users)->singleOrDefault(
     *     fn(array $u): bool => $u['email'] === 'admin@empresa.com',
     *     default: null
     * );
     * ```
     */
    public function singleOrDefault(?callable $predicate = null, mixed $default = null): mixed
    {
        if ($predicate === null) {
            $count = count($this->data);
            if ($count === 0) {
                return $default;
            }
            if ($count > 1) {
                throw new OverflowException('A coleção contém mais de um elemento.');
            }
            return $this->data[0];
        }

        $found = false;
        $match = null;

        foreach ($this->data as $item) {
            if ($predicate($item)) {
                if ($found) {
                    throw new OverflowException('Mais de um elemento da coleção satisfaz o predicado.');
                }
                $match = $item;
                $found = true;
            }
        }

        return $found ? $match : $default;
    }

    /**
     * Verifica se a coleção possui algum elemento correspondente.
     *
     * @param (callable(array<string, mixed>): bool)|null $predicate Função opcional para testar cada elemento.
     * @return bool True quando algum elemento corresponder; sem predicado, indica se a coleção não está vazia.
     *
     * Exemplo de uso:
     * ```php
     * $temAdmin = LinqPHP::from($users)->any(fn(array $u): bool => $u['role'] === 'admin');
     * ```
     */
    public function any(?callable $predicate = null): bool
    {
        if ($predicate === null) {
            return $this->data !== [];
        }

        foreach ($this->data as $item) {
            if ($predicate($item)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Verifica se todos os elementos da coleção satisfazem o predicado.
     *
     * @param callable(array<string, mixed>): bool $predicate Função para testar cada elemento.
     * @return bool False ao encontrar o primeiro elemento que não corresponder; true para coleção vazia.
     *
     * Exemplo de uso:
     * ```php
     * $todosAtivos = LinqPHP::from($users)->all(fn(array $u): bool => $u['status'] === 'active');
     * ```
     */
    public function all(callable $predicate): bool
    {
        foreach ($this->data as $item) {
            if (!$predicate($item)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Retorna o número de elementos na coleção, opcionalmente filtrados por um predicado.
     *
     * @param (callable(array<string, mixed>): bool)|null $predicate Função opcional para contar apenas itens correspondentes.
     * @return int O número de itens.
     *
     * * Exemplo de uso:
     * ```php
     * $total = LinqPHP::from($vendas)->count();
     * $concluidas = LinqPHP::from($vendas)->count(fn($v) => $v['status'] === 'concluido');
     * ```
     */
    public function count(?callable $predicate = null): int
    {
        if ($predicate === null) {
            return count($this->data);
        }

        $c = 0;
        foreach ($this->data as $item) {
            if ($predicate($item)) {
                $c++;
            }
        }

        return $c;
    }

    /**
     * Conta os registros em que o campo informado não é null (equivale a `COUNT(campo)` do SQL).
     * Não altera a coleção. Para contar todos os registros, use `count()`.
     *
     * @param string $field Nome do campo a verificar.
     * @return int Quantidade de registros com valor não nulo.
     * @throws InvalidArgumentException Quando o campo não existe no registro.
     *
     * Exemplo de uso:
     * ```php
     * $comEmail = LinqPHP::from($users)->countNotNull('email');
     * ```
     */
    public function countNotNull(string $field): int
    {
        $c = 0;

        foreach ($this->data as $item) {
            if (($item[$field] ?? null) !== null) {
                $c++;
            } elseif (!array_key_exists($field, $item)) {
                throw new InvalidArgumentException("Missing field '{$field}' in countNotNull aggregation.");
            }
        }

        return $c;
    }

    /**
     * Calcula a soma numérica de uma coluna ou valor projetado por uma função.
     *
     * @param string|(callable(array<string, mixed>): mixed) $field Nome da coluna ou closure que retorna o valor numérico.
     * @param bool $strict Quando true, aceita apenas `int` e `float` finitos (rejeita strings numéricas).
     * @return int|float O total somado (retorna 0 para coleção vazia).
     * @throws InvalidArgumentException Quando o campo está ausente ou o valor é não numérico / não finito.
     *
     * * Exemplo de uso:
     * ```php
     * $totalQtd = LinqPHP::from($itens)->sum('qtd');
     * $totalFaturado = LinqPHP::from($itens)->sum(fn($i) => $i['qtd'] * $i['preco'], strict: true);
     * ```
     */
    public function sum(string|callable $field, bool $strict = false): int|float
    {
        if ($this->data === []) {
            return 0;
        }

        return LinqInternal::isCallableObjectOrArray($field)
            ? $this->sumWithCallable($field, $strict)
            : $this->sumByField($field, $strict);
    }

    /**
     * Calcula a média aritmética de uma coluna ou valor projetado por uma função, descartando valores null.
     *
     * @param string|(callable(array<string, mixed>): mixed) $field Nome da coluna ou closure que retorna o valor numérico.
     * @param bool $strict Quando true, aceita apenas `int` e `float` finitos (rejeita strings numéricas).
     * @return float|null A média aritmética ou null caso a coleção esteja vazia ou todos os valores sejam null.
     * @throws InvalidArgumentException Quando o campo está ausente ou o valor é não numérico / não finito.
     *
     * * Exemplo de uso:
     * ```php
     * $ticketMedio = LinqPHP::from($vendas)->avg('valor');
     * ```
     */
    public function avg(string|callable $field, bool $strict = false): ?float
    {
        if ($this->data === []) {
            return null;
        }

        return LinqInternal::isCallableObjectOrArray($field)
            ? $this->avgWithCallable($field, $strict)
            : $this->avgByField($field, $strict);
    }

    /**
     * Retorna o menor valor de uma coluna ou calculado por uma função.
     *
     * @param string|(callable(array<string, mixed>): mixed) $field Nome da coluna ou closure de projeção.
     * @return mixed O menor valor encontrado, ou null caso a coleção esteja vazia.
     * @throws InvalidArgumentException Quando o campo informado não existe no registro.
     *
     * * Exemplo de uso:
     * ```php
     * $menorPreco = LinqPHP::from($produtos)->min('preco');
     * ```
     */
    public function min(string|callable $field): mixed
    {
        if ($this->data === []) {
            return null;
        }

        return LinqInternal::isCallableObjectOrArray($field)
            ? $this->minWithCallable($field)
            : $this->minByField($field);
    }

    /**
     * Retorna o maior valor de uma coluna ou calculado por uma função.
     *
     * @param string|(callable(array<string, mixed>): mixed) $field Nome da coluna ou closure de projeção.
     * @return mixed O maior valor encontrado, ou null caso a coleção esteja vazia.
     * @throws InvalidArgumentException Quando o campo informado não existe no registro.
     *
     * * Exemplo de uso:
     * ```php
     * $maiorPreco = LinqPHP::from($produtos)->max('preco');
     * ```
     */
    public function max(string|callable $field): mixed
    {
        if ($this->data === []) {
            return null;
        }

        return LinqInternal::isCallableObjectOrArray($field)
            ? $this->maxWithCallable($field)
            : $this->maxByField($field);
    }

    private function sumWithCallable(callable $field, bool $strict): int|float
    {
        $total = 0;

        foreach ($this->data as $item) {
            $v = $field($item);
            if (is_int($v) || is_float($v)) {
                $total += $v;
            } elseif (!$strict && is_string($v) && is_numeric($v)) {
                $total += $v + 0;
            } elseif ($v !== null) {
                throw new InvalidArgumentException('Invalid non-numeric value in sum.');
            }
        }

        if (is_float($total) && !is_finite($total)) {
            throw new InvalidArgumentException("sum field 'closure' produced a non-finite result.");
        }

        return $total;
    }

    private function sumByField(string $name, bool $strict): int|float
    {
        $total = 0;

        foreach ($this->data as $item) {
            $v = $item[$name] ?? null;
            if (is_int($v) || is_float($v)) {
                $total += $v;
            } elseif (!$strict && is_string($v) && is_numeric($v)) {
                $total += $v + 0;
            } elseif ($v === null) {
                if (!array_key_exists($name, $item)) {
                    throw new InvalidArgumentException("Missing field '{$name}' in sum aggregation.");
                }
            } else {
                throw new InvalidArgumentException("Invalid non-numeric value in sum for field '{$name}'.");
            }
        }

        if (is_float($total) && !is_finite($total)) {
            throw new InvalidArgumentException("sum field '{$name}' produced a non-finite result.");
        }

        return $total;
    }

    private function avgWithCallable(callable $field, bool $strict): ?float
    {
        $total = 0;
        $n = 0;

        foreach ($this->data as $item) {
            $v = $field($item);
            if (is_int($v) || is_float($v)) {
                $total += $v;
                $n++;
            } elseif (!$strict && is_string($v) && is_numeric($v)) {
                $total += $v + 0;
                $n++;
            } elseif ($v !== null) {
                throw new InvalidArgumentException('Invalid non-numeric value in avg.');
            }
        }

        if (is_float($total) && !is_finite($total)) {
            throw new InvalidArgumentException("avg field 'closure' produced a non-finite result.");
        }

        return $n > 0 ? (float)($total / $n) : null;
    }

    private function avgByField(string $name, bool $strict): ?float
    {
        $total = 0;
        $n = 0;

        foreach ($this->data as $item) {
            $v = $item[$name] ?? null;
            if (is_int($v) || is_float($v)) {
                $total += $v;
                $n++;
            } elseif (!$strict && is_string($v) && is_numeric($v)) {
                $total += $v + 0;
                $n++;
            } elseif ($v === null) {
                if (!array_key_exists($name, $item)) {
                    throw new InvalidArgumentException("Missing field '{$name}' in avg aggregation.");
                }
            } else {
                throw new InvalidArgumentException("Invalid non-numeric value in avg for field '{$name}'.");
            }
        }

        if (is_float($total) && !is_finite($total)) {
            throw new InvalidArgumentException("avg field '{$name}' produced a non-finite result.");
        }

        return $n > 0 ? (float)($total / $n) : null;
    }

    private function minWithCallable(callable $field): mixed
    {
        $min = null;

        foreach ($this->data as $item) {
            $v = $field($item);
            if ($v !== null && ($min === null || $v < $min)) {
                $min = $v;
            }
        }

        return $min;
    }

    private function minByField(string $name): mixed
    {
        $min = null;

        foreach ($this->data as $item) {
            $v = $item[$name] ?? null;
            if ($v === null) {
                if (!array_key_exists($name, $item)) {
                    throw new InvalidArgumentException("Missing field '{$name}' in min aggregation.");
                }
                continue;
            }
            if ($min === null || $v < $min) {
                $min = $v;
            }
        }

        return $min;
    }

    private function maxWithCallable(callable $field): mixed
    {
        $max = null;

        foreach ($this->data as $item) {
            $v = $field($item);
            if ($v !== null && ($max === null || $v > $max)) {
                $max = $v;
            }
        }

        return $max;
    }

    private function maxByField(string $name): mixed
    {
        $max = null;

        foreach ($this->data as $item) {
            $v = $item[$name] ?? null;
            if ($v === null) {
                if (!array_key_exists($name, $item)) {
                    throw new InvalidArgumentException("Missing field '{$name}' in max aggregation.");
                }
                continue;
            }
            if ($max === null || $v > $max) {
                $max = $v;
            }
        }

        return $max;
    }
}
