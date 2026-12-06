# Ordenação geográfica sem arredondamento antecipado

Quando a consulta usa `sort=distancia`, ordenar pelo valor calculado antes
de arredondar. Duas distâncias com a mesma apresentação em quilômetros
não são necessariamente iguais. Usar o ID em ordem crescente só para
empates reais, tanto na ordem crescente quanto na decrescente.

Manter o cálculo do raio, o campo `distancia_km` com duas casas no cálculo
de apresentação e a paginação. O contrato é o mesmo na CLI e na API Laravel,
que chamam o núcleo compartilhado.
