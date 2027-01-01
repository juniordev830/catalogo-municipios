# Catálogo de Municípios

**Navegação** · [Requisitos](#requisitos) · [Compatibilidade](#compatibilidade) · [Estrutura do JSON](#estrutura-do-json) · [Código e estudo](docs/ENGENHARIA_REVERSA.md)

Ferramenta offline em PHP para consultar registros municipais com filtros, paginação, estatísticas, raio geográfico e exportação CSV/GeoJSON. As consultas são offline; uma atualização explícita pode baixar o catálogo público oficial do IBGE sem modificar dados de origem e **não apresenta o conjunto de exemplo como base oficial do IBGE**.

## Arquitetura em um mapa

```mermaid
flowchart TD
    subgraph fontes["Leitura local"]
        ibge("API oficial IBGE")
        refresh("Atualização opcional<br/>atualizar-ibge.php")
        guard("Validação e comparação<br/>de códigos e datas")
        cache("Cache local validado<br/>ibge-municipios.json")
        local("Arquivo JSON ou stdin<br/>src/CatalogFile.php")
        exemplo("Catálogo fictício padrão<br/>examples/catalogo.json")
    end
    subgraph interfaces["Entradas da aplicação"]
        cli("CLI de consulta<br/>catalog.php")
        api("API Laravel opcional<br/>CatalogController.php")
    end
    subgraph dominio["Regras compartilhadas"]
        catalogo("Validação, filtros, estatísticas, cobertura e faixas<br/>src/Catalog.php")
    end
    subgraph saidas["Canais de saída"]
        terminal("JSON (inclui resumos), CSV ou GeoJSON<br/>catalog.php · stdout")
        http("JSON, CSV ou GeoJSON<br/>CatalogController.php · HTTP")
    end
    refresh -->|HTTPS explícito| ibge
    refresh -->|valida resposta| guard
    cache -->|códigos e data anteriores| guard
    guard -->|substituição atômica se válida| cache
    cache -->|arquivo escolhido| local
    cli -->|lê dados locais| local
    api -->|leitura limitada| local
    local -->|fonte padrão da API| exemplo
    cli -->|aplica consulta| catalogo
    api -->|aplica consulta| catalogo
    cli -->|escreve resultado| terminal
    api -->|responde à rota| http

    sourcePackage("Fontes permitidas + fixtures sintéticas")
    packageCheck("Manifesto SHA-256 e verificação ZIP<br/>scripts/package_cli.py")
    sourcePackage --> packageCheck
    packageCheck -->|"Publicação local exclusiva"| candidateZip("ZIP candidato")

    classDef dados fill:#DCECFB,stroke:#587B9A,color:#172C42
    classDef entrada fill:#DDF2E6,stroke:#498467,color:#193B2C
    classDef regra fill:#FBE8D7,stroke:#A07146,color:#462D1A
    classDef saida fill:#F7DFE8,stroke:#9B6280,color:#43243A
    class local,exemplo dados
    class cli,api entrada
    class catalogo regra
    class terminal,http saida
    style fontes fill:#F0F7FD,stroke:#587B9A,color:#172C42,rx:12,ry:12
    style interfaces fill:#EFF8F2,stroke:#498467,color:#193B2C,rx:12,ry:12
    style dominio fill:#FFF4E8,stroke:#A07146,color:#462D1A,rx:12,ry:12
    style saidas fill:#FDF1F5,stroke:#9B6280,color:#43243A,rx:12,ry:12
```

Também no código: [rotas HTTP](laravel/routes/api.php),
[controlador Laravel](laravel/app/Http/Controllers/CatalogController.php) e
[catálogo fictício](examples/catalogo.json). A CLI não depende do Laravel.

A [CLI](catalog.php) carrega arquivos ou a entrada padrão por
[CatalogFile.php](src/CatalogFile.php). A [API Laravel](laravel/README.md) é
opcional, usa o catálogo fictício por padrão e reaproveita as
[regras de consulta](src/Catalog.php). A [CLI original](main.php) continua
disponível. Nenhum desses fluxos consulta o IBGE durante buscas.

## Escopo da versão local

Consulta offline de catálogos JSON fornecidos pelo operador, com validação, busca, filtros, paginação, estatísticas e exportação. A API opcional oferece um subconjunto dos filtros da CLI. O atualizador opcional consulta a API oficial do IBGE e mantém um cache JSON datado; nenhuma consulta offline exige acesso à rede.

## Atualização oficial e consulta offline

Fonte: [IBGE — API de Localidades v1](https://servicodados.ibge.gov.br/api/docs/localidades?versao=1), endpoint [municípios](https://servicodados.ibge.gov.br/api/v1/localidades/municipios). O atualizador recupera nomes, códigos municipais e UFs pela hierarquia geográfica atual. Não fornece população nem coordenadas (campos nulos); o dia em UTC de recuperação aparece em atualizado_em, não uma presumida data de revisão territorial do IBGE. Preserve a atribuição e consulte as condições da fonte antes de redistribuir; este projeto não redistribui a base oficial nem declara licença sobre esses dados. Os [termos gerais do IBGE](https://www.ibge.gov.br/acesso-informacao/acoes-e-programas/politica-de-privacidade.html) não substituem a confirmação de condições aplicáveis ao conjunto específico. O repositório não tem um arquivo de licença de software; exposição pública do código não equivale a autorização de redistribuição comercial ([orientação do GitHub](https://docs.github.com/pt/repositories/managing-your-repositorys-settings-and-features/customizing-your-repository/licensing-a-repository)).

    mkdir -m 700 -p "$HOME/.cache/municipios-ibge"
    php atualizar-ibge.php "$HOME/.cache/municipios-ibge"
    php catalog.php "$HOME/.cache/municipios-ibge/ibge-municipios.json" --uf=RN --termo=Natal

Requer extensão PHP cURL com certificados CA válidos para atualizar; as buscas só exigem PHP. A URL HTTPS é fixa, sem redirecionamentos, com limite de 5 MB e timeout total de 20 s (conexão 5 s). A atualização é sob demanda: não há renovação automática, nem envio de consultas ou dados pessoais ao IBGE. Uma origem inválida, resposta vazia ou obviamente parcial, duplicidade ou falha de rede mantém o cache anterior intacto. Se uma resposta válida omitir códigos já presentes ou se a data de recuperação retroceder, a atualização também é recusada, sem sobrescrever o cache. Uma redução territorial legítima deve ser confirmada na fonte: preserve o cache anterior e faça uma atualização em outro diretório privado para comparar antes da substituição manual. O mínimo de 5.000 registros e cobertura das 27 UFs são verificações de sanidade, não garantia de completude oficial. O diretório deve ser privado e existente, sem links simbólicos; use filesystem local com bloqueio e rename atômico. O arquivo gerado tem modo 0600. A API opcional pode ler esse mesmo arquivo, configurando MUNICIPIOS_CATALOG_PATH com o caminho absoluto no servidor; o exemplo fictício continua padrão. Não altere o catálogo de exemplo; não versione o cache gerado.

## Requisitos

CLI: PHP 8.3 ou superior, sem Composer e sem dependências externas. A API opcional requer Composer e as extensões descritas no [guia Laravel](laravel/README.md).

## Candidato de distribuição local 0.1.0 (CLI)

A receita gera um ZIP determinístico somente com os arquivos da CLI, exemplos
sintéticos conferidos por hash, [guia de uso](docs/USO_CANDIDATO.md) e
manifesto SHA-256. Não inclui cache real, segredos, `vendor/` ou API Laravel,
nem baixa dependências ou publica arquivos. O ZIP é gravado em diretório
temporário privado no mesmo sistema de arquivos e publicado somente após
ser fechado, por link físico exclusivo, sem sobrescrever destino concorrente.
Use pasta pai confiável e sistema de arquivos com suporte a links físicos; uma
interrupção abrupta pode deixar temporários e não há garantia de durabilidade
após perda de energia.

```sh
mkdir -p build
python3 scripts/package_cli.py build/catalogo-municipios-0.1.0.zip
python3 tests/test_package.py
python3 scripts/benchmark_cli.py
```

O teste cria dois ZIPs idênticos, recusa sobrescrita e mudança de fixture,
verifica ausência de ZIP parcial e preservação de destino concorrente,
confere exclusão de arquivos não autorizados, valida hashes e executa consultas
JSON/CSV/GeoJSON na pasta extraída. Não é autorização de distribuição comercial:
a licença autoral e condições dos dados específicos ainda não foram resolvidas.

Medição local de referência (24/12/2026, Linux x86-64, PHP 8.4.27):
consulta CSV de até 100 linhas, com leitura, validação, filtro e ordenação
de catálogo sintético. Mede tempo de processo e captura da saída, duas
execuções de aquecimento e dez amostras seriais; não mede concorrência,
nem garante SLA.

| Registros | Bytes | Mediana (ms) | Máx. (ms) |
| ---: | ---: | ---: | ---: |
| 100 | 7.953 | 14,00 | 15,32 |
| 1.000 | 80.855 | 18,31 | 28,09 |
| 10.000 | 827.857 | 90,92 | 115,88 |

A API Laravel continua independente desse candidato, com seu próprio CI.

## Compatibilidade

A CLI original permanece inalterada:

```sh
php main.php examples/catalogo.json RN Natal
php main.php --self-test
```

A nova CLI aceita filtros opcionais:

```sh
php catalog.php examples/catalogo.json --uf=RN --termo=natal
php catalog.php examples/catalogo.json --sort=nome --order=desc --limit=10 --offset=0
php catalog.php examples/catalogo.json --min-pop=100000 --max-pop=1000000
php catalog.php examples/catalogo-com-coordenadas.json --latitude=-5.79 --longitude=-35.21 --raio-km=30 --sort=distancia
php catalog.php examples/catalogo.json --format=stats
php catalog.php examples/catalogo.json --format=csv
php catalog.php examples/catalogo-com-coordenadas.json --format=geojson
```

O exemplo de raio encontra somente o ponto fictício A, a 0 km do centro. O exemplo GeoJSON sem filtro exporta os dois pontos. Os nomes, IDs e coordenadas desse arquivo são fictícios e não servem para navegação.

`--format=stats` resume o catálogo completo. Para evitar totais enganosos, não pode ser combinado com filtros, ordenação ou paginação. Use `--format=json` para obter o total de uma consulta filtrada.
Se a soma das populações conhecidas ultrapassar o limite inteiro do PHP,
`stats` retorna erro em vez de publicar um total aproximado. As consultas
por município continuam disponíveis.

Se o catálogo já contém a coluna `codigo_ibge`, use
`php catalog.php catalogo.json --codigo-ibge=2408102` para buscar pelo código
exato de sete dígitos. O filtro pode ser combinado com UF, população e raio.
Se o código não existir no catálogo, o resultado fica vazio. O filtro não
valida o código junto ao IBGE nem atualiza a base.

Para localizar municípios com o código IBGE ainda não informado, use
`php catalog.php catalogo.json --uf=RN --ibge=ausente --format=csv`.
Use `--ibge=presente` para selecionar apenas registros com código informado.
O filtro se combina com UF e os demais filtros e é aplicado antes da paginação.
Combiná-lo como `ausente` com um `--codigo-ibge` exato não retorna registros.
A opção não consulta o IBGE nem pode ser combinada com `--format=stats`.

Para identificar registros que precisam de correção antes de montar um mapa,
use `php catalog.php examples/catalogo.json --uf=RN --coordenadas=ausentes --format=csv`.
Use `--coordenadas=presentes` para obter só os registros com latitude e longitude,
inclusive quando uma delas for zero. O filtro se combina com os demais e é
aplicado antes da paginação. Para inspecionar registros sem coordenadas, use JSON
ou CSV: GeoJSON e consultas por raio continuam excluindo esses registros.
Na CLI, GeoJSON pagina apenas os municípios que podem virar pontos, a menos
que você peça explicitamente `--coordenadas=ausentes` (nenhum ponto é emitido).
Assim, registros sem localização não consomem vagas na página GeoJSON padrão.

Para localizar dados populacionais a completar, use
`php catalog.php examples/catalogo.json --uf=RN --populacao=ausente --format=csv`.
`--populacao=presente` seleciona os registros com população informada, inclusive zero.
O filtro ocorre antes da paginação; combinar `ausente` com `--min-pop` ou
`--max-pop` não retorna registros, pois valores desconhecidos não satisfazem limites numéricos.

Para encontrar registros que precisam de preenchimento, use
`--cadastro=incompleto` para selecionar municípios sem código IBGE, população
ou coordenadas. `--cadastro=completo` exige os três; população e coordenadas
iguais a zero contam como informadas. O filtro se combina com os demais
antes da paginação e não verifica se os dados são oficiais. Use JSON ou CSV
para incluir registros sem coordenadas ou `--format=contagem` para só contá-los.

Para exportar os pontos dentro da área visível de um mapa, use
`php catalog.php examples/catalogo-com-coordenadas.json --bbox=-36,-6,-35,-5 --format=geojson`.
A ordem é longitude oeste, latitude sul, longitude leste, latitude norte,
em graus decimais com ponto. Os limites são inclusivos e registros sem
coordenadas ficam de fora. A opção pode ser combinada com os demais filtros e
é aplicada antes da paginação. Use uma caixa com oeste menor ou igual a leste;
não há travessia do antimeridiano. Também funciona em JSON e CSV. O arquivo
de exemplo básico (`examples/catalogo.json`) não tem coordenadas.

Para contar os municípios de uma consulta sem listar os registros, use
`php catalog.php examples/catalogo.json --coordenadas=presentes --format=contagem`.
O JSON inclui apenas `total` e `quantidade_por_uf`, calculados antes de aplicar
`--limit` e `--offset`. Para as estatísticas do catálogo inteiro, use `--format=stats`.

Use `-` no lugar do arquivo para encadear o catálogo sem gravar um JSON temporário:
`cat examples/catalogo.json | php catalog.php - --uf=RN --format=contagem`.
A entrada padrão usa o mesmo limite de 5 MB e as mesmas validações do arquivo.
Para consultar um arquivo realmente chamado `-`, informe o caminho `./-`.

Para avaliar a qualidade do cadastro filtrado, use
`php catalog.php examples/catalogo.json --uf=RN --format=cobertura`.
O JSON contém o total e, por UF, as contagens de municípios com código IBGE,
população, coordenadas e todos os três campos. Zero é um valor presente;
campo nulo é ausente. O resumo considera todos os resultados antes da paginação,
não lista registros e não modifica a origem. Não é uma confirmação de validade
ou atualização dos dados perante o IBGE.

Para comparar o porte dos municípios da seleção, use
`php catalog.php examples/catalogo.json --uf=RN --format=faixas-populacao`.
O resultado contém o total e as contagens por UF nas faixas ilustrativas
de 0–9.999, 10.000–99.999, 100.000–999.999, 1 milhão ou mais, e sem dado.
São contagens de registros, não estimativas populacionais, nem classes oficiais do IBGE.
Os limites são inclusivos, zero pertence à primeira faixa e nulo fica separado.
Os filtros valem para todo o catálogo validado; paginação e ordenação não alteram
os totais. Não lista municípios nem soma populações, evitando estouro dessa soma.
UFs sem resultados não aparecem; cada UF selecionada inclui faixas com zero.
A operação é local e não altera o arquivo.

Para integrar com outro script, `--format=codigos-ibge` retorna só o total,
a paginação e a lista de códigos como texto. Registros sem código são excluídos
antes da paginação, e `--ibge=ausente` não é compatível com esse formato.

```bash
printf '%s\n' '{"fonte":"Exemplo fictício","atualizado_em":"2026-11-08","municipios":[{"id":1,"nome":"Município fictício","uf":"RN","codigo_ibge":"0000001"}]}' |
  php catalog.php - --uf=RN --format=codigos-ibge
```

A consulta retorna `total: 1` e `codigos_ibge: ["0000001"]`. O código é
demonstrativo, não um identificador oficial.

O resultado vai para stdout. Redirecione para um arquivo somente se desejar salvar: `php catalog.php examples/catalogo.json --format=csv > municipios.csv`.

As duas CLIs aceitam arquivos JSON de até 5.000.000 bytes, contando o BOM UTF-8 quando presente. Arquivos maiores são recusados antes da interpretação do JSON.

## Estrutura do JSON

O arquivo deve conter `fonte` (identificação textual), `atualizado_em` (data real em AAAA-MM-DD) e `municipios` (lista). Cada município precisa de `id` (inteiro positivo único), `nome` (texto) e `uf` (uma das 27 siglas brasileiras).

São opcionais: `populacao` (inteiro não negativo), `latitude` e `longitude` (sempre juntas), e `codigo_ibge` (string de sete dígitos). Valores ausentes permanecem `null`; o aplicativo não inventa dados. Dados reais devem trazer a fonte, a data de referência e condições de uso.

## Funcionalidades

- Busca por nome sem diferenciar maiúsculas e acentos portugueses.
- Filtros por UF, população mínima e máxima.
- Ordenação por nome, UF, ID, população ou distância, com paginação estável. A distância é arredondada só na saída, não na ordenação.
- Busca em raio por fórmula de Haversine (distância aproximada em quilômetros), somente para registros com coordenadas.
- Estatísticas sobre cobertura de população, coordenadas e quantidades por UF.
- Exportação CSV com neutralização de células que poderiam ser interpretadas como fórmulas.
- Exportação GeoJSON com pontos na ordem correta longitude/latitude, omitindo registros sem coordenadas.

O exemplo usa IDs sintéticos e não representa uma base oficial. O exemplo não consulta o IBGE. O atualizador opcional cria um cache JSON separado; não há SQLite. A busca ignora maiúsculas e os acentos comuns em português (por exemplo, `sao goncalo` encontra `São Gonçalo`). Na CLI moderna, os acentos comuns também são reconhecidos quando o texto contém uma letra seguida de uma marca Unicode. A grafia do catálogo continua intacta; veja os [critérios de busca](docs/specs/busca-acentos-decompostos.md).

A API PHP expõe `Municipios\Catalog::validate()`, `search()`, `statistics()`, `csv()` e `geojson()`.

Use `php catalog.php --help` para consultar as opções sem abrir um catálogo.

## Testes e CI

```sh
php -l main.php
php -l catalog.php
php -l src/Catalog.php
php -l tests/test_catalog.php
php main.php --self-test
php tests/test_catalog.php
```

O GitHub Actions executa análise de sintaxe, o autoteste original e a suíte do catálogo. A suíte cobre validações, filtros, ordenação, distâncias, exportação, neutralização de fórmulas e a CLI.

## Limitações

Não é uma base geográfica oficial, não faz geocodificação, não fornece fronteiras municipais e não implementa consulta por polígono. O cálculo de distância é aproximado e não representa distância rodoviária. O limite por consulta é 1000 registros, com no máximo 100000 registros carregados no catálogo. Não há dependência de serviços externos.

Licença: ainda não definida.

## Roteiro de qualidade

Consulte o [guia de validação e manutenção](docs/GUIA_DE_VALIDACAO.md) para reproduzir testes, entender as limitações e revisar mudanças com segurança.

O campo opcional `codigo_ibge`, quando presente, é único dentro do catálogo para impedir que duas cidades compartilhem o mesmo identificador oficial. Exportações GeoJSON agora incluem `Feature.id` igual ao ID do município, facilitando a seleção e o rastreamento de pontos em visualizadores GIS.

## Código e roteiro de estudo

Como testaria uma consulta por raio próximo do limite do filtro? O [guia de engenharia reversa](docs/ENGENHARIA_REVERSA.md) reúne o mapa dos módulos e uma pergunta técnica baseada no projeto.

Mantido por [João Junior](https://github.com/juniordev830).

## Integração Laravel 13

Conversão tipada de filtros HTTP, inclusive lista de UFs, código IBGE, cobertura de campos e retângulo geográfico, com paginação e exportações CSV e GeoJSON. [Instalação, endpoints, autenticação e testes](laravel/README.md). A integração está na branch principal; a CLI independente não precisa do Laravel.

Use `--ufs=RN,PB` para consultar vários estados de uma vez. O filtro ignora
diferenças de maiúsculas e siglas repetidas e é aplicado antes da paginação.
Funciona com JSON, CSV, GeoJSON e contagem. Use `--uf` ou `--ufs`, não ambos.

A API Laravel reutiliza a leitura limitada a 5 MB da CLI, aceita BOM UTF-8 e retorna erro HTTP 500 genérico se o catálogo do servidor estiver ilegível, ausente ou inválido. Filtros inválidos em catálogo disponível retornam 422. Consulte [o guia da API](laravel/README.md).

## Verificação do pacote candidato antes da extração

Execute na árvore do projeto: `python scripts/package_cli.py --verify caminho.zip`. A validação não extrai arquivos: confere lista exata, membros regulares, limite de 2 MB, manifesto SHA-256 e fixtures sintéticas aprovadas. Não comprova autoria ou autenticidade: obtenha o pacote de fonte confiável.
