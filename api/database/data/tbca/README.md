# TBCA — cache local (não versionado)

Tabela Brasileira de Composição de Alimentos, versão 7.3. Universidade de São Paulo (USP), Food Research Center (FoRC). São Paulo, 2025.
https://www.tbca.net.br

Uso pessoal, para calcular a ingestão no NutriFlow. Os arquivos `catalog.json` e `foods.jsonl` ficam só nesta máquina e não entram no git.

```bash
docker compose -p nutriflow exec api php artisan tbca:import
```

A importação baixa a base "Composição de Alimentos (Em Medidas Caseiras)". Valores continuam por 100 g. Traço (`tr`) e `NA` ficam ausentes. Medidas em mililitros não são importadas, porque a referência é em gramas.

Enquanto esse cache não existir, a busca usa a TACO. Depois da importação, a busca usa só a TBCA. Alimentos da TACO já usados em receitas continuam acessíveis pelo vínculo antigo.

Citação: Tabela Brasileira de Composição de Alimentos (TBCA). Universidade de São Paulo (USP). Food Research Center (FoRC). Versão 7.3. São Paulo, 2025. http://www.tbca.net.br
