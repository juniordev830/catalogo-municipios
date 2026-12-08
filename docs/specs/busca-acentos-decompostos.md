# Buscar nomes com acentos Unicode decompostos

Um nome visualmente igual pode chegar com letras acentuadas em caracteres
únicos ou em pares de letra e marca. A consulta deve tratar as duas
representações da mesma forma, inclusive na ordenação.

## Critérios de aceitação

- A busca moderna aceita termos com ou sem acentos comuns do português,
  inclusive marcas combinantes da grafia decomposta.
- Nomes equivalentes continuam desempatando por ID ao ordenar por nome.
- JSON, CSV e GeoJSON mantêm a grafia original dos registros. A base e a
  CLI legada não são modificadas; não há nova dependência ou consulta externa.
