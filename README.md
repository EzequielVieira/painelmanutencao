# Painel de Manutenção

Plugin para GLPI 11 que compara, por equipamento, as **preventivas** (chamados gerados por chamados recorrentes) com as **corretivas** (os demais chamados).

## O que mostra

- **Indicadores:** aderência, planejadas, executadas, não executadas/violadas e corretivas.
- **Gráficos** por semana ou mês: situação das preventivas e preventivas x corretivas.
- **Tabela** por equipamento ou por tipo, dos piores resultados para os melhores. Clique no título da coluna para ordenar.
- **Página de cada equipamento**, com todos os chamados do período e as próximas preventivas.

Os filtros são período, tipo e equipamentos. O endereço guarda os filtros: salve nos favoritos a visão que você usa.

## Instalação

Requer GLPI 11.0 e PHP 8.2. Testado no GLPI 11.0.6 e no 11.0.14.

1. Extraia a pasta `painelmanutencao` em `plugins/` do GLPI.
2. Em **Configurar > Plug-ins**, clique em **Instalar** e depois em **Ativar**.
3. Abra **Assistência > Painel de Manutenção**.

As preventivas criadas antes da instalação também entram, desde que o histórico dos chamados recorrentes não tenha sido expurgado.

## Antes de usar: vincule os equipamentos

O painel só sabe de qual equipamento é a preventiva se ele estiver vinculado. Em **Assistência > Chamados recorrentes**, abra o recorrente e adicione os equipamentos na aba **Itens**. O campo **Criar um chamado por elemento vinculado** decide se sai um chamado para cada um ou um só para todos; o painel trata os dois casos.

Chamado sem equipamento fica fora da conta, e o painel avisa quantos são. Dá para somá-los na configuração.

## Como os números são calculados

| Indicador | Regra |
|---|---|
| Planejadas | Preventivas com data planejada no período, inclusive as que os recorrentes ativos ainda vão gerar |
| Executadas | Preventivas solucionadas ou fechadas, no prazo ou não |
| Não executadas | Preventivas em aberto com o prazo vencido |
| Violadas | Não executadas mais as executadas fora do prazo |
| Aderência | Executadas no prazo ÷ (executadas + não executadas) |
| Corretivas | Chamados abertos no período que não vieram de um recorrente |

- **Prazo:** o "tempo para solução" do chamado. Sem ele, a data planejada mais os dias de tolerância.
- **Pendente:** como no GLPI, o "tempo para solução" não corre com o chamado pendente.
- **Mais de um equipamento:** o chamado conta uma vez em cada um.

## Configuração

Em **Configurar**, no próprio painel. Vale sempre a regra mais específica: equipamento, depois tipo, depois geral.

| Regra | Geral | Tipo | Equipamento |
|---|---|---|---|
| Tolerância, em dias (padrão: 7) | x | x | x |
| Meta de aderência (padrão: 90%) | x | x | x |
| Mostrar ou ocultar | | x | x |
| Contar só incidentes como corretiva | x | | |
| Somar chamados sem equipamento | x | | |
| Período ao abrir o painel | x | | |

Para acompanhar só alguns equipamentos de um tipo, oculte o tipo e mostre cada um deles.

## Permissões

- **Ver o painel:** direito de leitura em **Estatísticas** no perfil. Só entram chamados das entidades ativas do usuário.
- **Configurar:** direito de alterar a configuração geral do GLPI.

## Data errada no GLPI 11.0.6

No GLPI 11.0.6, o recorrente que cria um chamado por elemento vinculado grava certo só a data do primeiro chamado. Os outros saem com a data da próxima ocorrência. O painel corrige isso nos cálculos, sem alterar os chamados. No 11.0.14 o GLPI já grava certo.

## Licença

GPL-3.0-or-later
