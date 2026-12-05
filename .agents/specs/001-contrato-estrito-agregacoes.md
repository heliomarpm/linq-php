---
id: 001
titulo: Contrato estrito e benchmarks das agregações numéricas
status: aprovada
versao: 0.3.0
atualizado: 2026-11-26
depende-de: []
substitui: null
substituida-por: null
---

# Spec 001: Contrato estrito e benchmarks das agregações numéricas

## 1. Visão geral

**Objetivo:** permitir que consumidores optem por exigir tipos numéricos nativos em `sum()`/`avg()`, rejeitar sempre chaves ausentes e dados não numéricos, e medir o custo/benefício com benchmarks reproduzíveis. Resultados legados são preservados para valores não nulos válidos, com semântica de `null` definida por operação.

**Dentro do escopo:**

- Preservar o parâmetro `strict` existente de `select()`.
- Adicionar `strict: false` opcional a `sum()`, `avg()` e `groupBy()`.
- Definir o contrato de entradas numéricas e valores `null` para `sum()` e `avg()`.
- Fazer `sum()`, `avg()`, `min()`, `max()` e agregações por campo de `groupBy()` falharem para chaves inexistentes.
- Cobrir comportamento legado, modo estrito, falhas e coleções vazias com testes.
- Fortalecer os benchmarks para comparar métodos e workloads antes/depois, incluindo os dois modos das agregações.

**Fora do escopo:**

- Tornar o modo estrito padrão nesta mudança.
- Adicionar parâmetro `strict` a `min()`, `max()` ou `count()`.
- Alterar algoritmos por suspeita, sem evidência medida.
- Redesenhar a arquitetura de execução; isso só será reconsiderado se otimizações localizadas não atenderem aos objetivos.

## 2. Casos de uso

- Um consumidor com dados validados previamente mantém as chamadas atuais e o comportamento legado.
- Um consumidor que exige valores nativos ativa `strict: true` em `sum()`/`avg()` e recebe erro para tipos não numéricos ou chaves ausentes.
- A equipe compara custos e regressões nos workloads representativos antes de otimizar um caminho.

## 3. Requisitos

### Funcionais

- **RF-01 (MUST):** `sum()` e `avg()` MUST aceitar um argumento booleano opcional `strict`, ao final da assinatura, com padrão `false`.
- **RF-02 (MUST):** `groupBy()` MUST aceitar um argumento booleano opcional `strict`, ao final da assinatura, com padrão `false`; esse parâmetro MUST controlar somente `sum` e `avg` explicitamente configurados. Quando `aggregations` estiver vazia, o caminho automático atual MUST permanecer inalterado.
- **RF-03 (MUST):** `sum()` e `avg()` MUST aceitar `int` e `float` finitos em ambos os modos; com `strict: false`, MUST também aceitar valores reconhecidos por `is_numeric()`, inclusive strings numéricas; com `strict: true`, MUST rejeitar strings numéricas. `double` é sinônimo de `float`; objetos decimais externos não são aceitos.
- **RF-04 (MUST):** chaves ausentes e valores não numéricos em `sum()` e `avg()` MUST lançar `InvalidArgumentException` em ambos os modos. `NAN` e infinitos MUST ser rejeitados em ambos os modos.
- **RF-05 (MUST):** `sum()` MUST tratar `null` como contribuição zero em ambos os modos; `avg()` MUST descartar valores `null` do numerador e do divisor em ambos os modos.
- **RF-06 (MUST):** `min()` e `max()` MUST permanecer sem parâmetro `strict` e MUST lançar `InvalidArgumentException` quando a chave solicitada não existir; para chaves presentes, o comportamento atual de comparação MUST ser preservado.
- **RF-07 (MUST):** agregações por campo em `groupBy()` MUST lançar `InvalidArgumentException` para chaves ausentes, independentemente do tipo de agregação ou de `strict`. O modo estrito MUST validar tipos somente para `sum` e `avg`; `min`, `max` e `count` MUST manter o comportamento atual para chaves presentes.
- **RF-08 (MUST):** o método público `count()` MUST manter sua assinatura e comportamento atuais; ele não recebe nome de campo. Agregações `count` em `groupBy()` MUST lançar `InvalidArgumentException` se o campo solicitado não existir.
- **RF-09 (MUST):** chamadas existentes sem `strict` MUST preservar seus resultados, exceto pelas mudanças intencionais: chaves ausentes e valores inválidos em `sum()`/`avg()` geram erros, e `avg()` deixa de incluir `null` no divisor.
- **RF-10 (MUST):** coleções vazias MUST preservar os contratos atuais: `sum()` retorna `0`; `avg()`, `min()` e `max()` retornam `null`.
- **RF-11 (MUST):** parâmetros opcionais MUST preservar chamadas existentes sem argumentos posicionais novos.
- **RF-12 (MUST):** a assinatura e o comportamento atual de `select()` com seu parâmetro opcional `strict` MUST permanecer inalterados.

### Não funcionais

- **RNF-01 (MUST):** benchmarks MUST cobrir os 45 métodos públicos do inventário comparativo anterior (30 em comum e 15 exclusivos da versão local), usando dados determinísticos e reportando a versão do PHP, configuração de Xdebug/OPcache, volume, mediana e dispersão das amostras. Comparações sem equivalente direto MUST ser identificadas como contextuais.
- **RNF-02 (MUST):** a avaliação de performance MUST priorizar o ganho líquido e repetível em workloads representativos; regressões por operação MUST ser apresentadas, não ocultadas por um total agregado.
- **RNF-03 (MUST):** sem pesos de workload confirmados, a avaliação MUST reportar resultados por cenário e MUST NOT alegar ganho global ponderado.
- **RNF-04 (SHOULD):** a distinção entre tipos nativos e strings numéricas MUST ser aplicada somente conforme o modo (`strict`); validações comuns de chave, valor não numérico e finitude MUST ocorrer nos dois modos.

## 4. Contrato da API

As operações devem permitir chamadas nomeadas, mantendo os parâmetros existentes:

```php
LinqPHP::from($rows)->sum('value', strict: true);
LinqPHP::from($rows)->avg('value', strict: true);
LinqPHP::from($rows)->min('value');
LinqPHP::from($rows)->max('value');
LinqPHP::from($rows)->groupBy(['group'], ['sum' => ['value'], 'avg' => ['value']], strict: true);
```

`sum()` e `avg()` aceitam o parâmetro opcional `strict`, com padrão `false`. `strict: false` aceita `int`, `float` e valores reconhecidos por `is_numeric()`, inclusive strings numéricas; `strict: true` aceita apenas `int` e `float` finitos. `double` é sinônimo de `float`; PHP não tem tipo nativo `decimal` e objetos decimais externos não são aceitos. Valores `null` contribuem com zero em `sum()` e são descartados em `avg()`, em ambos os modos. Chaves ausentes em qualquer agregação por campo geram `InvalidArgumentException`; valores não numéricos e floats não finitos em `sum()`/`avg()` também geram essa exceção, sempre. Em `sum()`/`avg()`, a mensagem deve identificar a operação e o campo quando aplicável, sem incluir o conteúdo da linha.

`min()` e `max()` não recebem `strict`; ambos lançam `InvalidArgumentException` para chave ausente e preservam o comportamento atual para valores de chaves existentes. `groupBy()` recebe `strict` ao final; ele controla o tipo aceito por `sum` e `avg` explicitamente configurados, mas não muda `min`, `max` ou `count`. Se `aggregations` estiver vazia, o caminho automático atual permanece inalterado. Qualquer agregação por campo explicitamente configurada em `groupBy()` falha para chave ausente. O método público `count()` continua contando linhas, opcionalmente com predicado.

## 5. Modelo de dados

Não há persistência nem alteração de esquema. A entrada permanece uma lista in-memory de linhas associativas, conforme [DATA.md](../../.agents/DATA.md). O modo estrito valida apenas os campos usados pelas agregações numéricas, não todos os campos da linha.

## 6. Regras e casos limite

- `sum()` e `avg()` sempre rejeitam chave ausente, valor não numérico e float não finito. No modo permissivo aceitam strings numéricas reconhecidas por `is_numeric()`; no modo estrito aceitam somente valores nativos `int` e `float` finitos.
- `sum()` trata cada valor `null` como zero. `avg()` ignora cada valor `null` no numerador e no divisor; se não houver valores não nulos, retorna `null`.
- Uma closure fornecida a `sum()` ou `avg()` está sujeita às mesmas regras de tipo e nulabilidade: retorno `null` segue a semântica da operação; retorno não numérico ou não finito gera `InvalidArgumentException`.
- Exceções lançadas pela closure devem propagar; não devem ser capturadas nem substituídas por valores padrão.
- `min()` e `max()` não têm parâmetro `strict`; uma chave ausente sempre gera `InvalidArgumentException`. Para valores presentes, inclusive `null`, mantém-se o comportamento atual.
- Em `groupBy()`, `strict` controla a validação de tipo para `sum` e `avg`; chaves ausentes são erro em `sum`, `avg`, `min`, `max` e `count`, independentemente de `strict`. `count()` escalar permanece inalterado.
- Quando `groupBy()` é chamado sem agregações explícitas, `strict` não altera o caminho automático atual.
- O legado é preservado para entradas válidas, exceto pelas mudanças intencionais: `avg()` descarta `null`, e `sum()`/`avg()` falham para chaves ausentes e valores inválidos.
- A mudança do padrão para estrito fica fora desta implementação e só pode ser considerada para uma versão major.

## 7. Critérios de aceite

- **CA-01 (RF-01, RF-02, RF-09, RF-11, RF-12):** Given chamadas existentes com valores válidos não nulos e sem `strict`, When executadas, Then compilam e preservam seus resultados, exceto pelas mudanças intencionais descritas em RF-09; `select()` mantém seu contrato atual.
- **CA-02 (RF-03):** Given uma string numérica, When `sum()` ou `avg()` executa sem `strict`, Then aceita o valor conforme `is_numeric()`; When executa com `strict: true`, Then lança `InvalidArgumentException`.
- **CA-03 (RF-03, RF-04):** Given valores `int` ou `float` finitos, When `sum()` ou `avg()` executa em qualquer modo, Then aceita os valores; Given `NAN`, infinito ou valor não numérico, When executa em qualquer modo, Then lança `InvalidArgumentException`.
- **CA-04 (RF-04, RF-06, RF-07):** Given uma chave solicitada ausente em `sum()`, `avg()`, `min()`, `max()` ou agregação por campo em `groupBy()`, When a operação é executada, Then lança `InvalidArgumentException`, independentemente de `strict`.
- **CA-05 (RF-05):** Given valores `null` em `sum()` e `avg()`, When executadas em qualquer modo, Then `sum()` conta cada `null` como zero e `avg()` os exclui do numerador e divisor; sem valores não nulos, `avg()` retorna `null`.
- **CA-06 (RF-05, RF-06, RF-08):** Given `groupBy()` com agregações `sum`, `avg`, `min`, `max` e `count`, When `strict` varia, Then o tipo só é validado para `sum`/`avg`, chaves ausentes falham em todas e a semântica de `count` para chaves existentes permanece.
- **CA-07 (RF-04, RF-06):** Given uma closure usada por `sum()` ou `avg()`, When retorna `null`, valor numérico válido, valor não numérico ou valor não finito, Then aplica-se a mesma regra da operação; exceções próprias da closure propagam.
- **CA-08 (RF-10):** Given coleção vazia, When `sum`, `avg`, `min` ou `max` executa, Then os resultados permanecem `0`, `null`, `null` e `null`, respectivamente.
- **CA-09 (RF-06):** Given uma chave presente com `null`, When `min()` ou `max()` executa, Then preserva o comportamento atual; Given chave ausente, Then lança `InvalidArgumentException`.
- **CA-10 (RF-08):** Given `count()` escalar, When chamado sem predicado ou com predicado, Then preserva a assinatura e a contagem atuais.
- **CA-11 (RNF-01, RNF-02, RNF-03):** Given o benchmark antes/depois, When executado, Then cobre o inventário de métodos públicos com fixtures determinísticas e medições repetidas, apresenta resultados por cenário e só apresenta agregado ponderado quando os pesos estiverem documentados.
- **CA-12 (RNF-04):** Given os modos permissivo e estrito, When o benchmark mede `sum()`/`avg()`, Then reporta os custos da validação comum e da distinção entre strings numéricas e tipos nativos separadamente.
- **CA-13 (RF-02):** Given `groupBy()` sem agregações explícitas, When `strict` é omitido ou ativado, Then o caminho automático atual produz o mesmo resultado.

## 8. Impacto no código existente

- `src/LinqPHP.php`: assinaturas e validação em agregações escalares e `groupBy()`.
- `tests/Unit/ScalarAggregationsTest.php` e `tests/Unit/GroupByTest.php`: caracterização do modo legado e cobertura do modo estrito.
- `benchmarks/`: fixtures determinísticas e medição repetível dos métodos públicos e workloads relevantes.
- `README.md`: documentação dos dois modos, exemplos e exceções.

O modo permissivo permanece o padrão. Parâmetros novos são acrescentados ao final das assinaturas para preservar chamadas existentes. A rejeição explícita de chaves ausentes e valores não numéricos em `sum()`/`avg()`, e a exclusão de `null` do divisor de `avg()`, são mudanças intencionais; não há migração de dados.

## 9. Premissas, dependências, riscos e perguntas em aberto

- **Premissa:** `InvalidArgumentException` é a exceção de projeto para argumentos/dados incompatíveis, conforme [GUIDELINE.md](../../.agents/GUIDELINE.md).
- **Premissa:** são preservados os resultados de coleção vazia já existentes.
- **Premissa:** o piso PHP continua `>= 8.1` e não serão adicionadas dependências de produção.
- **Premissa:** benchmarks usam como ponto de partida os tamanhos atuais de 500 a 100.000 registros e sete amostras pareadas, como na avaliação comparativa anterior.
- **Premissa:** sem perfil de produção fornecido, cenários representativos declarados serão usados como proxy; resultados serão apresentados por cenário, sem alegar ganho global ponderado sem pesos confirmados.
- **Risco:** o modo permissivo aceita strings numéricas segundo `is_numeric()`, enquanto o estrito não; documentar essa diferença para evitar surpresas.
- **Risco:** erros para chaves ausentes e valores não numéricos em `sum()`/`avg()` podem interromper consumidores que dependiam dos fallbacks atuais; `avg()` também muda o resultado quando existem valores `null`. Esses impactos são intencionais e devem ser comunicados.
- **Risco:** validar tipos em loops pode elevar o custo no modo estrito; medir separadamente os modos e os workloads.

## 10. Plano de implementação

- **T-01:** tornar a matriz de benchmarks determinística e repetível; medir o baseline antes de mudar o core.
- **T-02:** acrescentar testes de caracterização do comportamento legado e testes do contrato estrito, incluindo erros.
- **T-03:** implementar o parâmetro estrito em `sum`, `avg` e `groupBy`; rejeitar chaves ausentes e valores não numéricos em `sum`/`avg` nos dois modos, sem alterar `min`, `max` ou `count` além de rejeitar chaves ausentes.
- **T-04:** executar testes, análise estática e benchmarks nos dois modos; registrar resultados por workload e operação.
- **T-05:** otimizar isoladamente apenas caminhos que o benchmark representativo confirmar como gargalos; repetir a validação funcional e de performance.
- **T-06:** avaliar os resultados e decidir se é necessário ampliar a auditoria de confiabilidade ou considerar um redesenho.

## 11. Rastreabilidade

| Requisito | Critério | Teste | Tarefa |
| :--- | :--- | :--- | :--- |
| RF-01, RF-02, RF-09, RF-11, RF-12 | CA-01, CA-02, CA-13 | `ScalarAggregationsTest`, `GroupByTest` | T-02, T-03 |
| RF-03, RF-04 | CA-02, CA-03, CA-04, CA-07 | `ScalarAggregationsTest` | T-02, T-03 |
| RF-05 | CA-05 | `ScalarAggregationsTest` | T-02, T-03 |
| RF-06, RF-07 | CA-04, CA-06, CA-09 | `ScalarAggregationsTest`, `GroupByTest` | T-02, T-03 |
| RF-08 | CA-06, CA-10 | `GroupByTest`, `ScalarAggregationsTest` | T-02, T-03 |
| RF-10 | CA-08 | `ScalarAggregationsTest` | T-02 |
| RNF-01, RNF-02, RNF-03 | CA-11 | benchmark repetível | T-01, T-04, T-05 |
| RNF-04 | CA-12 | benchmark repetível | T-01, T-04 |

## 12. Glossário

- **Modo permissivo:** chamada com `strict: false`; `sum()`/`avg()` aceitam `is_numeric()`, inclusive strings numéricas.
- **Modo estrito:** chamada com `strict: true`; `sum()`/`avg()` aceitam somente `int` e `float` finitos, além das regras especiais de `null`.

## 13. Histórico de alterações

| Versão | Data | Tipo | Resumo |
| :--- | :--- | :--- | :--- |
| 0.1.0 | 2026-11-26 | criação | Primeiro rascunho do contrato estrito e da validação de performance |
| 0.1.0 | 2026-11-26 | aprovação | Spec aprovada pelo usuário para decomposição em tarefas |
| 0.2.0 | 2026-11-26 | material | `null` aceito no modo estrito com semântica por operação; chaves ausentes e valores não nulos inválidos continuam gerando erro |
| 0.3.0 | 2026-11-26 | material | `strict` limitado a `sum`/`avg` e operações explícitas em `groupBy`; `null` tratado por operação; chaves ausentes e valores inválidos falham sempre; `avg()` descarta `null` também no modo permissivo |
