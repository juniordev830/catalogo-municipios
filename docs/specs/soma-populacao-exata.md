# Soma populacional sem arredondamento

O campo `populacao_somada_dos_registros` representa uma contagem exata.
Somar valores inteiros no PHP não deve promover o total para ponto flutuante.

- A soma igual a `PHP_INT_MAX` ainda é aceita e sai como inteiro JSON.
- Uma soma maior é recusada com diagnóstico da população somada. Na CLI
  `--format=stats`, o código é 2 e stdout continua vazio.
- O catálogo em si continua válido: consultas por município e outras
  exportações não dependem da soma. População ausente continua ignorada.
- No Laravel, o catálogo pertence ao servidor. Se a soma excede o limite,
  a rota de estatísticas retorna HTTP 500 com JSON de erro estável, sem detalhes
  internos. A rota de consulta continua respondendo normalmente.
