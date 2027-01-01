# Catálogo de Municípios — candidato CLI 0.1.0

Este candidato local contém código PHP, dois exemplos sintéticos e este guia.
Não inclui a API Laravel, dependências Composer, credenciais, dados IBGE ou
cache de atualização. Não é uma distribuição comercial autorizada: o
proprietário ainda não declarou uma licença do código. Nenhum arquivo será
publicado automaticamente.

## Instalação e uso

Antes de extrair, na árvore do projeto execute `python scripts/package_cli.py --verify caminho.zip`. O verificador lê somente arquivos ZIP regulares de até 2 MB, confere nomes exatos e únicos, CRC, SHA-256 e fixtures aprovadas, sem extrair. Não substitui a verificação de procedência do arquivo. Extraia em um diretório novo. Requer PHP CLI 8.3+ (64 bits), sem Composer.
No Linux, confira os hashes no diretório extraído com `sha256sum -c SHA256SUMS`.
O manifesto verifica integridade, não autenticidade criptográfica do produtor.
O ZIP é publicado completo por link físico exclusivo após gravação em
diretório temporário privado (arquivo modo 0600 em POSIX). Requer pasta
pai confiável e suporte a links físicos; interrupção abrupta pode deixar
temporários e não há garantia de durabilidade após perda de energia.

```sh
php main.php --self-test
php catalog.php --help
php catalog.php examples/catalogo.json --uf=RN --termo=natal
php catalog.php examples/catalogo.json --uf=RN --format=csv
php catalog.php examples/catalogo.json --uf=RN --format=cobertura
php catalog.php examples/catalogo.json --uf=RN --format=faixas-populacao
php catalog.php examples/catalogo-com-coordenadas.json --format=geojson
```

As faixas populacionais são ilustrativas e agregam por UF (incluem zero e ausência separadamente), após filtros e antes de paginação. Não representam classes oficiais do IBGE.

A cobertura conta, por UF, os campos presentes e os cadastros completos na seleção filtrada, antes de paginar; não implica validação oficial dos dados.

As consultas não acessam a rede nem alteram o catálogo de entrada. A saída vai
para stdout; erros são informados em stderr com código não zero. Os exemplos
não são dados oficiais. O arquivo de entrada é JSON com `fonte`,
`atualizado_em` (AAAA-MM-DD) e `municipios` (lista de objetos contendo
`id` inteiro positivo único, `nome` e `uf`); campos opcionais
`codigo_ibge` (7 dígitos em string), `populacao` (inteiro não negativo) e
`latitude`/`longitude` (juntas). Ausências são null. O limite de entrada
é 5 MB e a paginação limita a consulta a 1.000 registros.

## Dados externos e limites

O atualizador opcional requer cURL e certificados CA válidos. Consulte os
[documentos da API de Localidades](https://servicodados.ibge.gov.br/api/docs/localidades?versao=1)
e os direitos específicos da fonte antes de qualquer redistribuição.

```sh
mkdir -m 700 -p "$HOME/.cache/municipios-ibge"
php atualizar-ibge.php "$HOME/.cache/municipios-ibge"
php catalog.php "$HOME/.cache/municipios-ibge/ibge-municipios.json" --uf=RN
```

Dados oficiais são recuperados apenas por esse comando explícito. O cache
fica fora do pacote. O diretório privado existente deve estar em filesystem
local, sem links simbólicos. A atualização inválida deixa o cache anterior
intacto; preserve backup antes de comparar mudanças territoriais. A fonte
e a data UTC de recuperação constam no cache, que não contém população nem
coordenadas oficiais. Distâncias são aproximações, não rotas rodoviárias.

O [Plano de Dados Abertos IBGE 2024–2025](https://www.ibge.gov.br/np_download/novoportal/documentos_institucionais/Plano_de_Dados_Abertos_IBGE_2024_2025.pdf)
descreve o acesso por APIs. A disponibilidade pública não é, por si,
confirmação dos direitos de comercialização do conjunto específico.
Preserve atribuição e não comercialize/redistribua a base sem verificar
as condições aplicáveis. O candidato contém somente fixtures sintéticas.

## Atualização e reversão

Extraia uma nova versão em outra pasta e valide os hashes e o autoteste.
Conserve a versão anterior; caso a nova falhe, volte a executar a CLI da
versão anterior. Mantenha os catálogos do operador em diretório separado;
não substitua dados do usuário ao atualizar o software. O PHP é fornecido
pelo ambiente do usuário, não pelo pacote.
