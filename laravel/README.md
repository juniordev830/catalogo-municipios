# catalogo-municipios — API Laravel 13

Conversão tipada de filtros HTTP, paginação, exportações CSV e GeoJSON. Esta interface local de consulta é complementar à CLI, não uma API oficial do IBGE.

## Instalar e executar

Requer PHP 8.3 ou 8.4, extensões do Laravel e Composer 2. A dependência é `laravel/framework:^13.0`; o `composer.lock` registra a resolução revisada. A aplicação PHP original continua independente.

```sh
cd laravel
composer install --no-interaction --prefer-dist
composer validate --no-check-publish
composer audit
php artisan route:list --json
composer test
php artisan serve --host=127.0.0.1 --port=8000
```

Copie `.env.example` para `.env` somente em instalação nova. Não versione esse arquivo nem segredos. `CACHE_STORE=file` é o padrão para manter o contador de requisições entre chamadas. O diretório `storage/framework/cache/data` precisa ser gravável. `CACHE_STORE=array` é reservado aos testes em processo único; ele não limita chamadas entre processos web.

## Contrato HTTP

| Método | Rota | Uso |
|---|---|---|
| GET | `/api/municipios` | Busca com `uf`, `ufs`, `termo`, `codigo_ibge`, `ibge`, `populacao`, `coordenadas`, `cadastro`, `bbox`, `min_pop`, `max_pop`, `sort`, `order`, `limit`, `offset`, `latitude`, `longitude`, `raio_km` |
| GET | `/api/municipios/estatisticas` | Estatísticas do catálogo local |
| GET | `/api/municipios/exportar/csv` | Mesmos filtros e paginação; CSV com proteção de fórmulas do domínio |
| GET | `/api/municipios/exportar/geojson` | Mesmos filtros; coordenadas em longitude/latitude |

`CatalogRequest` valida e converte os parâmetros numéricos de URL antes de chamar `Municipios\Catalog`. A CLI mantém a validação estrita original. `CatalogController` reutiliza busca e exportação existentes. Por padrão, o catálogo é o JSON fictício em `examples/catalogo.json`, não uma base nacional atualizada. Para consultar o cache do IBGE, execute o atualizador documentado no README da raiz e configure MUNICIPIOS_CATALOG_PATH com o caminho absoluto local do cache. Reinicie o servidor (e limpe configuração em cache se necessário). A configuração não é um parâmetro HTTP; a API nunca atualiza nem consulta o IBGE diretamente.

Os filtros da tabela são o contrato HTTP e reutilizam as mesmas regras da CLI. Use `ufs=RN,PB` ou `uf=RN`, nunca ambos; `codigo_ibge` é uma string de sete dígitos. `ibge` e `populacao` aceitam `presente|ausente`; `coordenadas` aceita `presentes|ausentes`; `cadastro` aceita `completo|incompleto`; `bbox` contém oeste,sul,leste,norte. Filtros inválidos retornam 422. Os formatos de contagem e códigos exclusivos continuam disponíveis na CLI. Os códigos IBGE presentes nos resultados JSON continuam sendo strings. GeoJSON, por padrão, pagina exclusivamente registros que possuem latitude e longitude, antes de aplicar limite e deslocamento, como na CLI; se `coordenadas=ausentes` for explicitamente solicitado, não há pontos a exportar. Registros sem coordenadas ainda aparecem em JSON e CSV.

Exemplo: `curl 'http://127.0.0.1:8000/api/municipios?uf=RN&limit=1&offset=0'`.


Quando o catálogo do servidor não permite representar a população somada
como inteiro, `/api/municipios/estatisticas` retorna HTTP 500 com um erro
JSON sem detalhes internos. As consultas por município não dependem da soma.

## Arquitetura e limites

`bootstrap/app.php` registra rotas, respostas JSON de erro e limite de 60 chamadas por minuto por IP. Respostas 429 incluem `Retry-After`. `config/filesystems.php` desativa rotas de upload/download desnecessárias. As rotas desta API não usam Eloquent, sessões, filas, banco ou armazenamento de uploads, pois essas funções não são necessárias ao escopo. As classes do domínio são reutilizadas por autoload do Composer, sem copiar regras.

Entradas inválidas retornam 422, formato não suportado 415 e corpos acima do limite 413 nos endpoints JSON. Erros inesperados não devem expor stack traces: mantenha `APP_DEBUG=false`. Não há CORS personalizado para integrar uma SPA pública. Use o servidor em loopback; publicação exige uma decisão separada sobre identidade de usuários, autorização, TLS, proxy confiável e operação.

## Verificação

`composer test` executa smoke tests e regressões diretamente pelo kernel HTTP. As regressões cobrem casos válidos e inválidos, proteção de saída, limites, 429 e ausência das rotas de armazenamento. Exceções do executor encerram o processo com código 1. O workflow `Laravel API` instala dependências pelo lock, executa auditoria, lista rotas e roda os testes em PHP 8.3 e 8.4. A suíte original da raiz continua no workflow existente.

O bootstrap mínimo usa um executor HTTP independente; `composer test` é o comando de teste deste módulo. Não há PHPUnit nem comando `artisan test` instalado aqui.

O Composer resolve as dependências com `config.platform.php=8.3.0` para manter o lock instalável em PHP 8.3 e 8.4. Não use `--ignore-platform-reqs` para contornar incompatibilidades.

O catálogo local da API usa o mesmo limite de 5 MB da CLI e aceita BOM UTF-8. Se estiver ausente, ilegível, grande demais ou inválido, consulta, exportação e estatísticas respondem HTTP 500 com uma mensagem estável em JSON, sem detalhes do caminho ou conteúdo do arquivo. Os filtros inválidos continuam retornando 422 quando o catálogo está disponível.
