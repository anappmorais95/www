<?php
declare(strict_types=1);
require_once __DIR__ . '/periodo.php';
$titulo = 'Balancete - Sintony Music'; $menu = 'balancete';
$rows = query("SELECT p.codigo, p.nome,
 COALESCE(SUM(CASE WHEN lc.data < ? THEN li.debito - li.credito END),0) ant,
 COALESCE(SUM(CASE WHEN lc.data BETWEEN ? AND ? THEN li.debito END),0) deb,
 COALESCE(SUM(CASE WHEN lc.data BETWEEN ? AND ? THEN li.credito END),0) cred
 FROM plano_contas p JOIN lancamento_itens li ON li.conta_id = p.id JOIN lancamentos_contabeis lc ON lc.id = li.lancamento_id
 GROUP BY p.id ORDER BY p.codigo", [$de, $de, $ate, $de, $ate]);
$dc = fn(float $v): string => formatMoney(abs($v)) . (abs($v) < 0.005 ? '' : ($v > 0 ? ' D' : ' C'));
$linhas = []; $td = 0.0; $tc = 0.0;
foreach ($rows as $r) {
    $td += $r['deb']; $tc += $r['cred'];
    $linhas[] = [$r['codigo'] . ' ' . $r['nome'], $dc((float) $r['ant']), (float) $r['deb'], (float) $r['cred'], $dc($r['ant'] + $r['deb'] - $r['cred'])];
}
if ($linhas) $linhas[] = ['TOTAL', '', $td, $tc, ''];
include __DIR__ . '/layout.php';
filtroPeriodo($de, $ate);
tabela('Balancete de verificação', ['Conta', 'Saldo anterior', 'Débitos', 'Créditos', 'Saldo final'], $linhas);
include __DIR__ . '/layout_end.php';