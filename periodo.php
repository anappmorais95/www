<?php
declare(strict_types=1);
require_once __DIR__ . '/functions.php';
function dataGet(string $k, string $padrao): string {
    $v = $_GET[$k] ?? '';
    return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : $padrao;
}
$de = dataGet('de', date('Y-01-01'));
$ate = dataGet('ate', date('Y-12-31'));
function filtroPeriodo(string $de, string $ate): void { ?>
<style>@media print{.sidebar,.navbar-top,footer,.no-print{display:none!important}.main{margin-left:0!important}}</style>
<form class="row g-2 mb-3 no-print">
  <div class="col-auto"><input type="date" name="de" value="<?= esc($de) ?>" class="form-control"></div>
  <div class="col-auto"><input type="date" name="ate" value="<?= esc($ate) ?>" class="form-control"></div>
  <div class="col-auto"><button class="btn btn-gold">Filtrar</button>
  <button type="button" class="btn btn-outline-dark" onclick="window.print()">Imprimir</button></div>
</form>
<p class="small text-muted">Período: <?= formatDate($de) ?> a <?= formatDate($ate) ?></p>
<?php }
function tabela(string $titulo, array $cab, array $linhas): void { ?>
<div class="card"><div class="card-header"><?= esc($titulo) ?></div><div class="table-responsive">
<table class="table table-sm table-hover mb-0"><thead><tr><?php foreach ($cab as $i => $c): ?><th class="<?= $i ? 'text-end' : '' ?>"><?= esc($c) ?></th><?php endforeach ?></tr></thead><tbody>
<?php foreach ($linhas as $l): ?><tr><?php foreach ($l as $i => $v): ?><td class="<?= $i ? 'text-end' : '' ?>"><?= esc(is_float($v) ? formatMoney($v) : $v) ?></td><?php endforeach ?></tr><?php endforeach ?>
<?php if (!$linhas): ?><tr><td colspan="<?= count($cab) ?>" class="text-muted">Sem movimento.</td></tr><?php endif ?>
</tbody></table></div></div>
<?php }