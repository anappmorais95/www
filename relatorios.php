<?php
declare(strict_types=1);
require_once __DIR__ . '/periodo.php';
$titulo = 'Relatórios - Sintony Music'; $menu = 'relatorios';
$p = [$de, $ate];
$serv = array_map(fn($r) => [$r['n'], (int) $r['q'], (float) $r['v']], query("SELECT s.nome n, COUNT(*) q, SUM(r.valor_liquido) v FROM receitas r JOIN servicos s ON s.id = r.servico_id WHERE COALESCE(r.situacao,'') <> 'cancelado' AND r.data_contratacao BETWEEN ? AND ? GROUP BY s.id ORDER BY v DESC", $p));
$desp = array_map(fn($r) => [$r['n'], (float) $r['v']], query("SELECT COALESCE(categoria,'Sem categoria') n, SUM(valor) v FROM despesas WHERE COALESCE(situacao,'') <> 'cancelado' AND data_despesa BETWEEN ? AND ? GROUP BY 1 ORDER BY v DESC", $p));
$fluxo = array_map(fn($r) => [$r['m'], (float) $r['e'], (float) $r['s'], (float) ($r['e'] - $r['s'])], query("SELECT substr(lc.data,1,7) m, SUM(li.debito) e, SUM(li.credito) s FROM lancamento_itens li JOIN lancamentos_contabeis lc ON lc.id = li.lancamento_id JOIN plano_contas c ON c.id = li.conta_id WHERE c.codigo IN ('1.1.01','1.1.02') AND lc.data BETWEEN ? AND ? GROUP BY 1 ORDER BY 1", $p));
include __DIR__ . '/layout.php';
filtroPeriodo($de, $ate);
tabela('Receitas por serviço', ['Serviço', 'Qtde', 'Valor'], $serv);
tabela('Despesas por categoria', ['Categoria', 'Valor'], $desp);
tabela('Fluxo de caixa mensal (Caixa e Bancos)', ['Mês', 'Entradas', 'Saídas', 'Saldo do mês'], $fluxo);
include __DIR__ . '/layout_end.php';