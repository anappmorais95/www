<?php
declare(strict_types=1);
require_once __DIR__ . '/periodo.php';
$titulo = 'DRE - Sintony Music'; $menu = 'dre';
$rows = query("SELECT p.tipo, p.nome, SUM(li.credito - li.debito) v FROM plano_contas p
 JOIN lancamento_itens li ON li.conta_id = p.id JOIN lancamentos_contabeis lc ON lc.id = li.lancamento_id
 WHERE p.tipo IN ('Receitas','Custos','Despesas') AND lc.data BETWEEN ? AND ? GROUP BY p.id ORDER BY p.codigo", [$de, $ate]);
$linhas = []; $res = 0.0;
foreach (['Receitas' => 'Receitas', 'Custos' => '(-) Custos', 'Despesas' => '(-) Despesas'] as $tipo => $rot) {
    $grupo = array_filter($rows, fn($r) => $r['tipo'] === $tipo);
    $total = (float) array_sum(array_column($grupo, 'v'));
    $linhas[] = [mb_strtoupper($rot), $total];
    foreach ($grupo as $r) $linhas[] = ['— ' . $r['nome'], (float) $r['v']];
    $res += $total;
}
$linhas[] = [$res >= 0 ? 'LUCRO DO PERÍODO' : 'PREJUÍZO DO PERÍODO', $res];
include __DIR__ . '/layout.php';
filtroPeriodo($de, $ate);
tabela('Demonstração do Resultado', ['Descrição', 'Valor'], $linhas);
include __DIR__ . '/layout_end.php';