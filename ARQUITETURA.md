# Arquitetura proposta — Catálogo de Municípios

## Objetivo

Consulta de municípios e hierarquias territoriais com busca e cache.

## Escolha técnica

Aplicação de consulta com separação entre fonte territorial, cache e busca.

Stack proposta: PHP, Symfony e SQLite.

## Conceitos de domínio a detalhar

- Município
- UnidadeFederativa
- Atualização

## Responsabilidades

| Camada | Responsabilidade |
| --- | --- |
| Entrada e interface | Receber dados, mostrar validações e apresentar o resultado |
| Casos de uso | Coordenar cada operação do escopo inicial |
| Domínio | Definir regras, invariantes e transformações sem depender da interface |
| Adaptadores | Isolar arquivos, persistência e serviços externos quando forem adicionados |

A estrutura de código será ajustada às convenções de PHP; estas camadas descrevem responsabilidades e não impõem uma quantidade fixa de pastas.

## Entregas por etapas

1. Escrever um cenário de uso com entrada e resultado esperado.
2. Implementar a menor operação útil e tratar entrada inválida.
3. Concluir os demais itens do escopo inicial.
4. Adicionar persistência ou integração somente onde o fluxo precisar.
5. Registrar instalação, execução, validação e limitações.

## Escopo funcional

- [ ] Consultar dados do IBGE
- [ ] Buscar municípios por nome e UF
- [ ] Manter cache com data de atualização

## Dados e integrações

Não há serviços externos conectados nem dados reais neste pacote. Exemplos devem ser fictícios. Projetos que consultarem fontes públicas devem registrar a fonte, a data e as condições de uso junto dos dados importados.

## Estado de validação

A especificação foi preparada. Compilação e testes da aplicação ainda não se aplicam porque o código não foi implementado.

## API Laravel complementar

Conversão tipada de filtros HTTP, paginação, exportações CSV e GeoJSON. Consulte [a arquitetura e o contrato da API](laravel/README.md). O domínio e a interface original foram preservados. Novas alterações estão em branch própria e dependem de aprovação antes de merge.
