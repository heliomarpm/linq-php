<div id="top" align="center">
<h1>
  <img src="./logo.png" alt="LinqPHP" width="228" />

  <a href="https://navto.me/heliomarpm" target="_blank"><img src="https://navto.me/assets/navigatetome-brand.png" width="32"/></a>
  ![CI Status](https://github.com/heliomarpm/linq-php/actions/workflows/ci.yml/badge.svg?branch=main)
  [![SonarQube][url-sonarqube-bagde]][url-sonarqube]
  [![CodeFactor][url-codefactor-badge]][url-codefactor]
  [![Packagist Version][url-packagist-badge]][url-packagist][![Packagist Downloads][url-packagist-downloads-badge]][url-packagist]
</h1>

<div class="badges">

  [![GitHub Sponsors][url-github-sponsors-badge]][url-github-sponsors]
  [![PayPal][url-paypal-badge]][url-paypal]
  [![Ko-fi][url-kofi-badge]][url-kofi]
  [![Liberapay][url-liberapay-badge]][url-liberapay]
  
</div>
</div>

LinqPHP é uma biblioteca leve, de alta performance e sem dependências externas para manipulação de coleções de dados (`arrays`) em PHP, inspirada na sintaxe do LINQ (Language Integrated Query).

Permite filtrar, agrupar, ordenar e unir arrays multidimensionais de forma fluida e elegante, sendo ideal para processamento de relatórios, formatação de dados para APIs e refatoração de sistemas legados.

> 🚀 **[Experimente o Laboratório Interativo Online](https://linq-php.vercel.app/)**  
> Teste cenários reais de consultas, relacionamentos e transformações em tempo real.

## Quando usar LinqPHP ou PHP nativo

O LinqPHP trabalha com coleções já carregadas em memória. Ele é útil quando você quer organizar sequências de filtros, junções, ordenações, agrupamentos e projeções em um pipeline fluente, tornando transformações compostas mais fáceis de ler e manter.

Prefira PHP nativo quando a transformação for pequena e uma função como `array_filter()`, `array_map()` ou um `foreach` deixar a intenção mais direta. Em trechos sensíveis a desempenho, compare alternativas com dados representativos e meça na aplicação real: o resultado varia conforme o volume, o formato dos dados e as operações. O benchmark da demo é uma referência para os cenários apresentados, não uma garantia de desempenho em produção.

Se os dados ainda estão no banco, mantenha no SQL os filtros e operações que fazem sentido executar lá, em vez de carregar tudo para processar em memória. O LinqPHP complementa esse fluxo quando você precisa continuar, em PHP, a transformação de uma ou mais coleções do PHP.

### Volume de dados e memória

- **Faixa ideal padrão:** dezenas a centenas de milhares de registros *in-memory* (até ~1 milhão de registros com `memory_limit=1G`, variando conforme a quantidade de colunas e o encadeamento).
- **Para volumes maiores:**
  - Aplique `where()` e `select()` **antes** de `join()` ou `groupBy()` para reduzir linhas e colunas o quanto antes.
  - Ajuste o `memory_limit` do PHP (ex.: `php -d memory_limit=2G`) quando precisar materializar coleções acima de ~500k–1M de registros simultâneos.
  - Em cenários com múltiplos milhões de registros ou ETL contínuo, processe em lotes na origem (paginação ou streaming do banco/arquivo) passando cada lote para o `LinqPHP`.

### Benchmark

<!-- TODO: regenerar com `composer bench` e atualizar a imagem após as mudanças -->
<img src="./bench-v2.4.0.png" alt="Benchmark" width="100%" />

## Requisitos

- PHP 8.1 ou superior.

## Instalação

Você pode instalar o pacote via Composer:

```bash
composer require heliomarpm/linq-php
```

## Como usar

A classe LinqPHP utiliza uma interface fluida (method chaining). Os **operadores intermediários** (filtragem, projeção, junções, conjuntos, agrupamento, ordenação e paginação) retornam a própria instância, permitindo encadear múltiplas transformações. Os **operadores terminais** (`toArray`, `toObject`, `first`, `count`, `sum`, `pluck`, `indexBy`, `chunk` etc.) encerram a cadeia e retornam o resultado.

### Referência rápida da API (46 métodos públicos)

| Categoria | Métodos |
| --- | --- |
| **Inicialização** | `__construct()`, `from()` |
| **Filtragem** | `where()`, `whereIn()`, `whereNotIn()`, `whereBetween()`, `whereNull()`, `whereNotNull()` |
| **Projeção e Unicidade** | `select()`, `distinct()` |
| **Junções** | `join()`, `innerJoin()`, `leftJoin()`, `rightJoin()`, `fullJoin()` |
| **Conjuntos** | `unionAll()`, `except()`, `intersect()` |
| **Agrupamento** | `groupBy()` |
| **Ordenação** | `orderBy()`, `orderByKey()`, `orderByDescending()` |
| **Paginação e Fatiamento** | `skip()`, `take()`, `page()`, `chunk()` |
| **Extração e Indexação** | `toArray()`, `toObject()`, `indexBy()`, `pluck()`, `first()`, `firstOrDefault()`, `last()`, `lastOrDefault()`, `single()`, `singleOrDefault()` |
| **Verificação e Agregação** | `any()`, `all()`, `count()`, `countNotNull()`, `sum()`, `avg()`, `min()`, `max()` |
| **Interfaces PHP** | `getIterator()` (`IteratorAggregate`), `jsonSerialize()` (`JsonSerializable`) |

### Inicialização

```php
require 'vendor/autoload.php';

use HeliomarPM\LinqPHP\LinqPHP;

$data = [
  ['id' => 1, 'name' => 'John', 'age' => 25, 'status' => 'active', 'city' => 'London'],
  ['id' => 2, 'name' => 'Jane', 'age' => 30, 'status' => 'pending', 'city' => 'New York'],
  ['id' => 3, 'name' => 'John', 'age' => 35, 'status' => 'inactive', 'city' => 'Paris'],
];

$linq = LinqPHP::from($data);
// ou instanciando diretamente:
$linq = new LinqPHP($data);

```

#### 💡 Dica (Uso Opcional): Consultando dados do Banco de Dados com DbPHP

Para extrair dados do MySQL, SQLite ou PostgreSQL com alta performance, zero dependências e telemetria nativa, utilize a biblioteca parceira [heliomarpm/db-php](https://github.com/heliomarpm/db-php) ([Demo interativa](https://db-php.vercel.app/)):

```bash
composer require heliomarpm/db-php
```

O método `->linq()` do **DbPHP** integra-se perfeitamente ao **LinqPHP**, permitindo encadear filtros e transformações em memória direto da query SQL:

```php
use HeliomarPM\DbPHP\DB;

// Consulta o banco e continua o pipeline diretamente no LinqPHP via ->linq():
$ativos = DB::query("SELECT id, nome, limite_credito, status FROM clientes WHERE status = :status", ["status" => "ativo"])
    ->linq()
    ->where(fn($c) => $c['limite_credito'] > 1000)
    ->orderByKey('nome')
    ->toArray();
```

---

### `where()` - Filtragem de Dados

Aceita condições estruturadas no formato `['campo', 'operador', $valor]`, tuplas curtas `['campo', $valor]`, mapas associativos `['campo' => $valor]` ou funções anônimas (`closures`).

- **Combinação `AND` (padrão):** um array com múltiplas condições/closures é sempre combinado com **`AND`** (com curto-circuito).
- **Combinação `OR` e `AND` + `OR`:** use uma closure com `||` (sozinha ou combinada com tuplas no mesmo array `where([...])`).

#### Operadores Suportados

| Categoria | Operador | Exemplo | Descrição |
| --- | --- | --- | --- |
| **Igualdade** | `=`, `==` | `['status', '=', 'active']` | Igualdade ampla (`==`) |
| | `===` | `['codigo', '===', 0]` | Igualdade estrita de tipo e valor (`===`) |
| **Desigualdade** | `!=`, `<>` | `['status', '!=', 'inactive']` | Desigualdade ampla (`!=` ou `<>`) |
| | `!==` | `['codigo', '!==', '0']` | Desigualdade estrita de tipo e valor (`!==`) |
| **Relacionais** | `>`, `>=` | `['age', '>=', 18]` | Maior que, maior ou igual a |
| | `<`, `<=` | `['price', '<=', 100.0]` | Menor que, menor ou igual a |
| **Intervalos** | `between` | `['price', 'between', [50.0, 150.0]]` | Intervalo fechado inclusivo (`min <= x && x <= max`) |
| | `not between` | `['price', 'not between', [10.0, 50.0]]` | Fora do intervalo especificado (`x < min | | x > max`) |
| **Listas / Sets** | `in` | `['role', 'in', ['admin', 'manager']]` | Pertence à lista (otimizado com **hashmap O(1)**) |
| | `not in` | `['role', 'not in', ['banned', 'guest']]` | Não pertence à lista (**hashmap O(1)** negado) |
| **Nulos** | `is null` | `['deleted_at', 'is null']` | Campo ausente ou `null` |
| | `is not null` | `['email', 'is not null']` | Campo preenchido (não nulo) |
| **Texto / Strings** | `startswith` | `['sku', 'startswith', 'PROD-']` | Inicia com o prefixo informado |
| | `endswith` | `['email', 'endswith', '@empresa.com']` | Termina com o sufixo informado |
| | `contains` | `['title', 'contains', 'relatório']` | Contém a substring informada |

> [!TIP]
> **Performance O(1) em `in` e `not in`**:
> Listas passadas para `in` e `not in` são indexadas em hashmap via `array_flip` durante a normalização da query. Em vez de varreduras lineares $O(M)$ do `in_array`, a checagem é feita em tempo constante $O(1)$ via `isset()` com preservação estrita de tipo.

```php
// 1. Filtro simples por igualdade ou comparador numérico
$result = LinqPHP::from($data)
    ->where(['age', '>', 25])
    ->toArray();

// 2. Intervalo numérico (between / not between) e listas (in / not in)
$result = LinqPHP::from($data)
    ->where([
        ['price', 'between', [50.0, 200.0]],
        ['status', 'not in', ['cancelado', 'devolvido']],
        ['role', 'in', ['admin', 'supervisor']]
    ])
    ->toArray();

// 3. Desigualdade e busca textual
$result = LinqPHP::from($data)
    ->where([
        ['status', '!=', 'inativo'],
        ['name', 'startswith', 'J']
    ])
    ->toArray();

// 4. Comparação sensível a maiúsculas/minúsculas (caseSensitive: true)
$result = LinqPHP::from($data)
    ->where(['sku', 'startswith', 'PROD-A'], caseSensitive: true)
    ->toArray();

// 5. Usando Closures para regras dinâmicas, OR e AND + OR na mesma chamada
$orOnly = LinqPHP::from($data)
    ->where(fn($item) => $item['status'] === 'active' || $item['age'] >= 30)
    ->toArray();

$andComOr = LinqPHP::from($data)
    ->where([
        ['age', '>=', 18],
        fn($item) => $item['status'] === 'active' || $item['city'] === 'London',
    ])
    ->toArray();

// 6. Atalhos ergonômicos (tupla curta, mapa associativo e métodos dedicados)
$result = LinqPHP::from($data)
    ->where(['status', 'active']) // tupla curta equivalente a ['status', '=', 'active']
    ->where(['status' => 'active', 'city' => 'London'])
    ->whereIn('role', ['admin', 'manager'])
    ->whereNotIn('status', ['inactive', 'banned'])
    ->whereBetween('age', 18, 40)
    ->whereNull('deleted_at')
    ->whereNotNull('email')
    ->toArray();
```

### `select()` e `distinct()` - Projeção de Dados

Selecione apenas as colunas desejadas, renomeie campos utilizando aliases ou misture ambos com a projeção híbrida.

```php
// 1. Seleção simples de colunas
$result = LinqPHP::from($data)
    ->select(['name', 'status'])
    ->toArray();

// 1.1. Coluna única: basta informar o nome
$nomes = LinqPHP::from($data)
    ->select('name')
    ->toArray();

// 2. Seleção com Aliases (renomeação de colunas)
$result = LinqPHP::from($data)
    ->select([
        'id'   => 'codigo',
        'name' => 'nome_completo',
        'city' => 'cidade'
    ])
    ->toArray();

// 3. Projeção Híbrida com aliases e campos calculados via closure
$result = LinqPHP::from($data)
    ->select([
        'id',                                           // mantém como 'id'
        'name'  => 'nome_completo',                     // renomeia para 'nome_completo'
        'faixa' => fn($r) => $r['age'] >= 30 ? 'Sênior' : 'Pleno', // coluna calculada
    ])
    ->toArray();

// 3.1. Projeção completa da linha via closure
$result = LinqPHP::from($data)
    ->select(fn($r) => ['label' => "{$r['id']} - {$r['name']}"])
    ->toArray();

// 4. Retorna registros únicos por coluna (O(1), sem serialize)
$result = LinqPHP::from($data)
    ->distinct('name')
    ->toArray();

// 5. Retorna registros únicos por closure projetora
$result = LinqPHP::from($data)
    ->distinct(fn($item) => $item['category'] . '|' . $item['status'])
    ->toArray();

// 6. Deduplicação integral do registro (legado — usa serialize())
$result = LinqPHP::from($data)
    ->select(['name'])
    ->distinct()
    ->toArray();
```

> [!TIP]
> **Performance e Modo Estrito (`strict`)**:
>
> - **Caminhos otimizados**: Em seleções por lista de colunas (`['name', 'status']`), o LinqPHP usa caminhos especializados para 1 a 4 colunas, sem o custo de resolver aliases ou closures por linha.
> - **Preservação de Ordem**: As colunas no array de saída seguem rigorosamente a ordem em que foram declaradas no `select()`.
> - **Modo Estrito**: Por padrão (`strict: false`), campos inexistentes na fonte são preenchidos com `null`. Ao usar `select(['campo1', 'campo2'], strict: true)`, uma `InvalidArgumentException` será lançada caso alguma chave não exista no registro.
> - **`distinct(string)` evita `serialize()`**: Ao passar uma coluna escalar, o valor da coluna (`int` ou `string`) é usado diretamente como chave de hashmap, o que reduz tempo e memória em relação à deduplicação integral do registro.

### `join()` - União Relacional

Faça uniões relacionais entre arrays multidimensionais como se estivesse em um banco de dados relacional. Suporta os 4 tipos de join via métodos dedicados e expressivos (`innerJoin`, `leftJoin`, `rightJoin`, `fullJoin`) ou pelo método genérico `join()` com o enum nativo `JoinType`:

- `innerJoin()` ou `JoinType::INNER`: Retorna apenas os registros com correspondência em ambas as coleções.
- `leftJoin()` ou `JoinType::LEFT`: Retorna todos os registros da esquerda e os correspondentes da direita (ou `null`).
- `rightJoin()` ou `JoinType::RIGHT`: Retorna todos os registros da direita e os correspondentes da esquerda (ou `null`).
- `fullJoin()` ou `JoinType::FULL`: Retorna todos os registros de ambos os lados, preenchendo lacunas com `null`.

```php
$users = [
    ['id' => 1, 'name' => 'John', 'course_id' => 10],
    ['id' => 2, 'name' => 'Jane', 'course_id' => 20],
];

$courses = [
    ['id_course' => 10, 'course_name' => 'PHP 8'],
    ['id_course' => 20, 'course_name' => 'Clean Code'],
];

// Métodos diretos e fluidos (dispensam a importação de JoinType)
$result = LinqPHP::from($users)
    ->innerJoin($courses, ['course_id' => 'id_course'])
    ->toArray();

$result = LinqPHP::from($users)
    ->leftJoin($courses, ['course_id' => 'id_course'])
    ->toArray();

$result = LinqPHP::from($users)
    ->rightJoin($courses, ['course_id' => 'id_course'])
    ->toArray();

$result = LinqPHP::from($users)
    ->fullJoin($courses, ['course_id' => 'id_course'])
    ->toArray();

// Quando o campo tem o mesmo nome nas duas coleções, basta informar o nome
$result = LinqPHP::from($pedidos)
    ->innerJoin($clientes, 'cliente_id')
    ->toArray();

// Joins Múltiplos encadeados (Join Triplo)
$result = LinqPHP::from($vendas)
    ->innerJoin($produtos, ['produto_id' => 'id_produto'])
    ->leftJoin($clientes, ['cliente_id' => 'id_cliente'])
    ->toArray();

// Método genérico com o enum JoinType (ideal para tipos de join dinâmicos)
use HeliomarPM\LinqPHP\JoinType;

$result = LinqPHP::from($users)
    ->join($courses, JoinType::INNER, ['course_id' => 'id_course'])
    ->toArray();
```

### `unionAll()` - Concatenação de Coleções

Consolida múltiplos arrays em uma única coleção, preenchendo automaticamente com `null` colunas ausentes em registros heterogêneos.

```php
$produtosRegulares = [
    ['id' => 1, 'nome' => 'Filamento PLA', 'preco' => 90.0]
];

$produtosOutlet = [
    ['id' => 2, 'nome' => 'Resina 3D', 'desconto' => 0.2] // coluna 'preco' ausente
];

$result = LinqPHP::from($produtosRegulares)
    ->unionAll($produtosOutlet)
    ->toArray();
```

### `groupBy()` - Agrupamento e Agregação

Agrupe dados e calcule `sum`, `count`, `avg`, `min` e `max`. Os campos de saída podem ser renomeados com aliases no formato `['campo_origem' => 'alias']`.

```php
$vendas = [
    ['vendedor' => 'João',  'valor' => 100, 'desconto' => 10],
    ['vendedor' => 'Maria', 'valor' => 200, 'desconto' => null],
    ['vendedor' => 'João',  'valor' => 150, 'desconto' => null],
];

// Agrupa por vendedor e soma os valores (suporta string única e aliases ['origem' => 'alias'])
$result = LinqPHP::from($vendas)
    ->groupBy(['vendedor'], [
        'sum'   => ['valor' => 'total_vendido'],
        'avg'   => ['valor' => 'ticket_medio'],
        'count' => ['*' => 'qtd_vendas', 'desconto' => 'qtd_com_desconto'],
    ])
    ->toArray();

// [
//   ['vendedor' => 'João',  'total_vendido' => 250.0, 'ticket_medio' => 125.0, 'qtd_vendas' => 2, 'qtd_com_desconto' => 1],
//   ['vendedor' => 'Maria', 'total_vendido' => 200.0, 'ticket_medio' => 200.0, 'qtd_vendas' => 1, 'qtd_com_desconto' => 0],
// ]
```

**Atalhos:** com um único campo de grupo, a string basta (`groupBy('vendedor', [...])`). Em uma agregação sem alias, o campo também pode ser uma string: `'sum' => 'valor'` equivale a `'sum' => ['valor']` e mantém o nome `valor` na saída.

**Tratamento de `null` (alinhado ao SQL):**

| Agregação | Comportamento com `null` |
| --- | --- |
| `sum`, `avg`, `min`, `max` | `null` é ignorado. Um grupo sem valores válidos retorna `null` em `avg`, `min` e `max`, e `0.0` em `sum` |
| `count('*')` | Conta todas as linhas do grupo |
| `count('campo')` | Conta apenas as linhas em que o campo **não é `null`** (equivale a `COUNT(campo)`) |

**Regras adicionais:**

- Campo ausente na linha lança `InvalidArgumentException` (exceto em `count('*')`).
- O mesmo campo em duas operações, sem alias, recebe o sufixo da operação na saída (`valor_(sum)`, `valor_(max)`). Use aliases para nomes explícitos.
- `sum` e `avg` aceitam strings numéricas (`'10'`, `'2.5'`). Com `strict: true`, aceitam somente `int` e `float`.
- Totais de `sum` e `avg` que estouram para `INF` ou `NAN` lançam `InvalidArgumentException`.
- Se ocorrer uma exceção, a coleção permanece como estava antes da chamada.
- `groupBy([], [...])` (sem campos de grupo) produz uma única linha com os agregados globais.

```php
// strict: true rejeita strings numéricas em sum/avg
$result = LinqPHP::from($vendas)
    ->groupBy(['vendedor'], ['sum' => ['valor' => 'total']], strict: true)
    ->toArray();
```

#### `groupBy()` sem agregações

Quando nenhuma agregação é informada, cada coluna que não é chave de grupo é tratada **pelo tipo PHP do valor**, e nunca pelo conteúdo da string:

| Valor da coluna | Resultado no grupo |
| --- | --- |
| `int` ou `float` | Soma (sempre `float`) |
| Qualquer outro tipo, inclusive strings numéricas | Maior valor do grupo, preservando o valor original |
| `null` | Ignorado (a coluna aparece como `null` se não houver outro valor) |

Assim, documentos como CPF e CEP (`'01310100'`) mantêm os zeros à esquerda, em vez de serem somados como número. Uma coluna que mistura números reais e valores não numéricos lança `InvalidArgumentException`, e somas que resultam em `INF` ou `NAN` também. Para controle total (`count`, `avg`, `min`), informe as agregações.

### `orderBy()` e `orderByKey()` - Ordenação

Ordene por uma chave simples ou função (`orderByKey`), ou por múltiplos critérios com direções independentes (`orderBy`). Suporta **nomes de campos**, **closures de valores calculados** (`fn($x) => ...`) e **funções comparadoras customizadas estilo `usort`** (`fn($a, $b) => ...`).

```php
// 1. Ordenação simples por chave usando booleano ($descending: true) ou orderByDescending()
$result = LinqPHP::from($data)
    ->orderByKey('age', true) // ou ->orderByDescending('age')
    ->toArray();

// 2. Ordenação simples por chave com string (retrocompatível)
$result = LinqPHP::from($data)
    ->orderByKey('age', 'desc')
    ->toArray();

// 3. Ordenação por valor calculado via Closure (expressão customizada)
$result = LinqPHP::from($produtos)
    ->orderByKey(fn($p) => $p['preco'] * $p['quantidade'], descending: true)
    ->toArray();

// 4. Ordenação por comparador customizado estilo usort (2 parâmetros)
$result = LinqPHP::from($data)
    ->orderByKey(fn($a, $b) => strcmp($a['name'], $b['name']))
    ->toArray();

// 5. Ordenação multi-critério com strings ('asc' / 'desc')
$result = LinqPHP::from($data)
    ->orderBy(['name' => 'asc', 'age' => 'desc'])
    ->toArray();

// 6. Ordenação multi-critério com booleanos expressivos (false = ASC, true = DESC)
$result = LinqPHP::from($data)
    ->orderBy(['name' => false, 'age' => true])
    ->toArray();

// 7. Lista simples de campos (todos ASC por padrão)
$result = LinqPHP::from($data)
    ->orderBy(['name', 'age'])
    ->toArray();

// 8. Multi-critério combinando campos físicos e closures calculadas
$result = LinqPHP::from($vendas)
    ->orderBy([
        'categoria' => false,                              // ASC pelo campo 'categoria'
        [fn($v) => $v['valor'] * $v['desconto'], 'desc'], // DESC pelo valor do desconto calculado
    ])
    ->toArray();

// 9. Campo único com orderBy(): atalho para orderByKey('age')
$result = LinqPHP::from($data)
    ->orderBy('age')
    ->toArray();
```

> [!IMPORTANT]
> **Ciclo de Vida em Memória e Encadeamento com `select()` e Aliases**:
>
> O LinqPHP opera por **mutação in-memory** a cada chamada da cadeia fluente. Quando você utiliza o `select()` renomeando colunas para aliases, os nomes originais **são substituídos** nos dados internos:
>
> 1. **Boa Prática — Ordenar antes da projeção**:
>    Ordene seus dados pela chave física de origem antes de renomeá-los para a saída:
>
>    ```php
>    $result = LinqPHP::from($vendas)
>        ->where(['status', '=', 'concluido'])
>        ->orderByKey('id_venda', 'asc') // ✅ Ordena pela chave original
>        ->select(['id_venda' => 'Código Venda', 'valor' => 'Total'])
>        ->toArray();
>    ```
>
> 2. **Ordenando após a projeção**:
>    Se chamar o `orderBy` após o `select()`, você deve referenciar o **alias gerado**, pois o nome antigo não existe mais no registro:
>
>    ```php
>    $result = LinqPHP::from($vendas)
>        ->select(['id_venda' => 'Código Venda', 'valor' => 'Total'])
>        ->orderByKey('Código Venda', 'asc') // ✅ Ordena pelo alias criado no select
>        ->toArray();
>    ```
>
> Caso tente ordenar por uma chave inexistente (como tentar usar `'id_venda'` após ele ter sido transformado em `'Código Venda'`), o LinqPHP disparará uma `InvalidArgumentException("This field does not exist for sorting.")`.

### `skip()` e `take()` - Paginação

Combine `skip()` com `take()` para ignorar os itens anteriores e limitar a página atual. O offset negativo é inválido e lança `InvalidArgumentException`.

```php
$pagina = 2;
$itensPorPagina = 10;

$resultado = LinqPHP::from($vendas)
    ->where(['status', '=', 'concluido'])
    ->orderByKey('id_venda')
    ->page($pagina, $itensPorPagina) // atalho para ->skip(($pagina - 1) * $itensPorPagina)->take($itensPorPagina)
    ->toArray();
```

`skip()` reindexa os itens restantes e pode ser usado sozinho; quando o offset ultrapassa o tamanho da coleção, retorna uma lista vazia.

### Extração de Resultados (`toArray`, `toObject`, `first`, `firstOrDefault`, `last`, `lastOrDefault`, `any`, `all` e Agregações Escalares)

No final da cadeia fluente, invoque um método de saída terminal para extrair os dados processados ou calcular métricas pontuais com ultra-performance:

```php
$linq = LinqPHP::from($data)->where(['age', '>', 20]);

// 1. toArray() - Retorna o array tradicional processado
$array = $linq->toArray();

// 2. toObject() - Retorna um stdClass com telemetria embutida (tempo e memória)
$obj = $linq->toObject();
echo $obj->count;       // Quantidade de registros resultantes
echo $obj->elapsedTime; // Tempo total gasto na operação em segundos
echo $obj->memoryUsed;  // Consumo de memória formatado (ex: 18.00 MB)
print_r($obj->data);    // Coleção de dados processados

// 3. firstOrDefault() - Retorna o primeiro elemento correspondente (com early-return) ou valor padrão
$primeiro = LinqPHP::from($data)->firstOrDefault(); // primeiro item ou null se vazio

// Com predicado (avalia e interrompe no primeiro match sem iterar o array inteiro):
$usuario = LinqPHP::from($data)->firstOrDefault(fn($item) => $item['id'] === 10);

// Com valor padrão customizado quando não encontrar:
$usuario = LinqPHP::from($data)->firstOrDefault(
    fn($item) => $item['id'] === 999,
    default: ['id' => 0, 'name' => 'Visitante']
);

// first() retorna o primeiro item ou lança UnderflowException se não houver correspondência:
$usuario = LinqPHP::from($data)->first(fn($item) => $item['id'] === 10);

// last() retorna o último item correspondente ou lança UnderflowException se não encontrar:
$ultimoUsuario = LinqPHP::from($data)->last(fn($item) => $item['status'] === 'active');

// lastOrDefault() oferece um retorno alternativo para coleções vazias ou sem correspondência:
$ultimoUsuario = LinqPHP::from($data)->lastOrDefault(
    fn($item) => $item['status'] === 'active',
    default: ['id' => 0, 'name' => 'Visitante']
);

// any() interrompe ao encontrar o primeiro item correspondente:
$haUsuarioAtivo = LinqPHP::from($data)->any(fn($item) => $item['status'] === 'active');

// all() interrompe ao encontrar o primeiro item que não corresponde; em coleção vazia, retorna true:
$todosAtivos = LinqPHP::from($data)->all(fn($item) => $item['status'] === 'active');

// pluck() retorna os valores de uma coluna em uma lista:
$nomes = LinqPHP::from($data)->pluck('name');
//output: ['John', 'Jane', 'Bob']

// Informe uma segunda coluna para indexar os valores:
$nomesPorId = LinqPHP::from($data)->pluck('name', 'id');
//output: [1 => 'John', 2 => 'Jane', 3 => 'Bob']

// 4. Agregações Escalares Rápidas (sum, avg, min, max, count, countNotNull)
// Extração direta de métricas sem a necessidade de passar pela máquina de agrupamento:
$totalVendas    = LinqPHP::from($vendas)->count();
$vendasPagas    = LinqPHP::from($vendas)->count(fn($v) => $v['status'] === 'concluido');
$totalItens     = LinqPHP::from($vendas)->where(['status', '=', 'concluido'])->sum('qtd');
$ticketMedio    = LinqPHP::from($produtos)->avg('preco');
$menorPreco     = LinqPHP::from($produtos)->min('preco');
$maiorEstoque   = LinqPHP::from($produtos)->max('estoque');

// Suportam também closures dinâmicas calculadas:
$faturamento    = LinqPHP::from($itens)->sum(fn($i) => $i['qtd'] * $i['preco']);

// Valores null são ignorados em sum, avg, min e max (como no LINQ com tipos nullable e no SQL).
// min, max e avg retornam null em coleção vazia ou sem valores válidos; sum retorna 0.
// sum e avg aceitam strings numéricas; strict: true aceita somente int e float.
$total          = LinqPHP::from($itens)->sum('qtd', strict: true);

// Totais que estouram para INF/NAN lançam InvalidArgumentException:
// LinqPHP::from([['v' => 1e308], ['v' => 1e308]])->sum('v'); // lança exceção

// count() conta todos os elementos; countNotNull() conta somente os valores não nulos
// de um campo (equivale a COUNT(campo) do SQL) e não altera a coleção:
$comEmail       = LinqPHP::from($users)->countNotNull('email');

// 5. Operadores complementares (single, singleOrDefault, indexBy, chunk, except, intersect)
$unico          = LinqPHP::from($data)->single(fn($u) => $u['id'] === 1);
$unicoOuPadrao  = LinqPHP::from($data)->singleOrDefault(fn($u) => $u['id'] === 999, default: null);
$mapaPorId      = LinqPHP::from($data)->indexBy('id');
$lotes          = LinqPHP::from($data)->chunk(50);
$exclusivo      = LinqPHP::from($a)->except($b, 'id')->toArray();
$comuns         = LinqPHP::from($a)->intersect($b, 'id')->toArray();

// 6. Integração nativa PHP (Countable, IteratorAggregate::getIterator, JsonSerializable::jsonSerialize)
$consulta = LinqPHP::from($data)->where(['status', 'active']);
$total    = count($consulta);
$json     = json_encode($consulta); // aciona $consulta->jsonSerialize()
foreach ($consulta as $item) {      // aciona $consulta->getIterator()
    // iteração direta sem precisar chamar toArray()
}
```

---

## Diferenças em relação ao LINQ do C #

O LinqPHP se inspira na sintaxe do LINQ, mas adapta alguns comportamentos ao PHP e ao uso com arrays em memória:

| Aspecto | LINQ (C#) | LinqPHP |
| --- | --- | --- |
| **Execução** | Adiada (*lazy*) e imutável | Imediata. Cada operador intermediário altera a coleção interna e devolve a mesma instância |
| **Coleção vazia** | `Max`, `Min` e `Average` lançam `InvalidOperationException` (tipos não nullable) | `min`, `max` e `avg` retornam `null`; `sum` retorna `0` |
| **Valores `null`** | `Sum`, `Average`, `Max` e `Min` ignoram `null` em tipos nullable | Igual: ignoram `null`. `count()` conta elementos; `countNotNull('campo')` conta valores não nulos |
| **`groupBy`** | Retorna `IGrouping` com os elementos de cada grupo | Retorna linhas agregadas (estilo SQL), calculadas por `sum`, `count`, `avg`, `min` e `max` |
| **Overflow em somas** | `Sum` de inteiros lança `OverflowException` | `int` é promovido a `float` pelo PHP; totais que resultam em `INF` ou `NAN` lançam `InvalidArgumentException` |
| **Exceções** | `InvalidOperationException` | `UnderflowException`, `OverflowException` e `InvalidArgumentException` |

---

## 🧪 Laboratório Interativo (Demo)

O projeto inclui uma interface web completa para experimentação e simulação de queries LINQ em tempo real, com dados de e-commerce e editor interativo de código:

```bash
composer start
# Acesse http://localhost:8002 no seu navegador
```

Na demo interativa você pode simular cenários avançados como Join Triplo, Union All, agregações com GroupBy e testar expressões customizadas com telemetria instantânea de memória e tempo de execução.

---

## 🛠️ Desenvolvimento e Testes

O código-fonte principal encontra-se na pasta `src/`. O projeto utiliza PHPStan, Laravel Pint e PHPUnit para análise estática, formatação e testes unitários.

Comandos disponíveis via Composer:

```bash
# Executa a suíte de testes unitários
composer test

# Executa testes com saída detalhada
composer test:v

# Executa benchmarks de performance do projeto
composer bench

# Executa benchmarks formais com PHPBench e relatório agregado
composer perform

# Executa análise estática de tipos (PHPStan nível 8)
composer lint

# Valida conformidade com PSR-12 (Laravel Pint)
composer format

# Corrige automaticamente estilo de código
composer format:fix

# Executa testes e benchmarks do projeto
composer qa
```

`composer bench` usa fixtures determinísticas em múltiplos volumes de linhas (500 até 1.000.000). O relatório exibe todas as operações da API pública (`API::*`) e as suítes compostas em uma tabela: cada linha representa um cenário e cada coluna um tamanho de dataset, exibindo o tempo de execução em milissegundos (`ms`) e o pico de memória alocada (`mb`). Para executar diretamente pelo PHP:

```bash
php -d xdebug.mode=off ./benchmarks/run.php
```

O benchmark customizado desativa o Xdebug para reduzir a interferência na medição. `composer perform` não altera essa configuração; se o Xdebug estiver ativo, desative-o no ambiente antes de executar o PHPBench:

```powershell
$env:XDEBUG_MODE = 'off'
composer perform
```

Em shells compatíveis com Bash, use:

```bash
XDEBUG_MODE=off composer perform
```

---

## 🤝 Contribuições e suporte

Existem várias formas de contribuir:

- ⭐ Marcar o repositório com uma estrela
- 🐞 Relatar bugs
- 💡 Sugerir funcionalidades ou novas stacks
- 🧾 Melhorar a documentação
- 📢 Compartilhar o projeto

Para propor uma melhoria ou contribuição, veja o [Guia de Contribuição](https://github.com/heliomarpm/linq-php/blob/main/docs/CONTRIBUTING.md).\
Se precisar de ajuda ou encontrou um problema, consulte o [Suporte](https://github.com/heliomarpm/linq-php/blob/main/docs/SUPPORT.md) ou abra uma [Issue](https://github.com/heliomarpm/linq-php/issues). Leia também o [Código de Conduta](https://github.com/heliomarpm/linq-php/blob/main/docs/CODE_OF_CONDUCT.md).

Obrigado a todos que já contribuíram:

[![Contribuidores](https://contrib.rocks/image?repo=heliomarpm/linq-php)](https://github.com/heliomarpm/linq-php/graphs/contributors)

###### Criado com [contrib.rocks](https://contrib.rocks/image?repo=heliomarpm/linq-php)

## 💵 Apoie o Projeto

Se você gosta do projeto, considere fazer uma doação ao desenvolvedor via GitHub Sponsors, Ko-fi, PayPal ou Liberapay — a escolha é sua. 😉

[![GitHub Sponsors][url-github-sponsors-badge]][url-github-sponsors]
[![PayPal][url-paypal-badge]][url-paypal]
[![Ko-fi][url-kofi-badge]][url-kofi]
[![Liberapay][url-liberapay-badge]][url-liberapay]

## 📝 Licença

Distribuído sob a licença [MIT](https://github.com/heliomarpm/linq-php/blob/main/LICENSE) © [Heliomar P. Marques](https://github.com/heliomarpm).\
Sinta-se livre para utilizar, customizar e estender estas habilidades nos seus ambientes de desenvolvimento. [🔝](#top)

---
<!-- Sponsor badges -->
[url-github-sponsors]: https://github.com/sponsors/heliomarpm
[url-github-sponsors-badge]: https://img.shields.io/badge/GitHub%20-Sponsor-1C1E26?style=for-the-badge&labelColor=1C1E26&color=db61a2
[url-kofi]: https://ko-fi.com/heliomarpm
[url-kofi-badge]: https://img.shields.io/badge/kofi-1C1E26?style=for-the-badge&labelColor=1C1E26&color=ff5f5f
[url-liberapay]: https://liberapay.com/heliomarpm
[url-liberapay-badge]: https://img.shields.io/badge/liberapay-1C1E26?style=for-the-badge&labelColor=1C1E26&color=f6c915
[url-paypal]: https://bit.ly/paypal-sponsor-heliomarpm
[url-paypal-badge]: https://img.shields.io/badge/donate%20on-paypal-1C1E26?style=for-the-badge&labelColor=1C1E26&color=0475fe

<!-- Packagist badges -->
[url-packagist]: https://packagist.org/packages/heliomarpm/linq-php
[url-packagist-badge]: https://img.shields.io/packagist/v/heliomarpm/linq-php
[url-packagist-downloads-badge]: https://img.shields.io/packagist/dt/heliomarpm/linq-php

<!-- other badges -->
[url-codefactor]: https://www.codefactor.io/repository/github/heliomarpm/linq-php
[url-codefactor-badge]: https://www.codefactor.io/repository/github/heliomarpm/linq-php/badge
[url-sonarqube-bagde]:https://sonarcloud.io/api/project_badges/measure?project=heliomarpm_linq-php&metric=alert_status
[url-sonarqube]:https://sonarcloud.io/summary/new_code?id=heliomarpm_linq-php

[![SonarQube Cloud](https://sonarcloud.io/images/project_badges/sonarcloud-light.svg)](https://sonarcloud.io/summary/new_code?id=heliomarpm_linq-php)
