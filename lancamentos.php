<?php
declare(strict_types=1);
require_once __DIR__ . '/periodo.php';
$titulo = 'Lançamentos - Sintony Music'; $menu = 'lancamentos'; $erro = '';

function contaId(string $codigo): int {
    $id = (int) (query('SELECT id FROM plano_contas WHERE codigo = ?', [$codigo])[0]['id'] ?? 0);
    if (!$id) throw new RuntimeException("Conta $codigo não existe no Plano de Contas.");
    return $id;
}
function lancar(string $data, string $hist, int $d, int $c, float $v, ?string $ref = null, ?int $refId = null, string $doc = ''): void {
    lancamentoContabil(['data' => $data, 'historico' => $hist, 'documento' => $doc,
        'referencia_tabela' => $ref, 'referencia_id' => $refId,
        'itens' => [['conta_id' => $d, 'debito' => $v], ['conta_id' => $c, 'credito' => $v]]]);
}
function importar(): int {
    $banco = contaId('1.1.02'); $receber = contaId('1.2.01'); $pagar = contaId('2.1.01');
    $receita = contaId('4.1.01'); $operac = contaId('6.1.01'); $admin = contaId('6.1.02');
    $feito = [];
    foreach (query('SELECT lc.referencia_tabela t, lc.referencia_id i, SUM(li.debito) v FROM lancamentos_contabeis lc JOIN lancamento_itens li ON li.lancamento_id = lc.id WHERE lc.referencia_id IS NOT NULL GROUP BY 1,2') as $r) $feito[$r['t']][$r['i']] = (float) $r['v'];
    $n = 0; db()->beginTransaction();
    try {
        foreach (query("SELECT * FROM receitas WHERE COALESCE(situacao,'') <> 'cancelado'") as $r) {
            $id = (int) $r['id']; $data = substr($r['data_contratacao'], 0, 10);
            if (!isset($feito['receitas'][$id]) && $r['valor_liquido'] > 0) {
                lancar($data, "Receita #$id", $receber, $receita, (float) $r['valor_liquido'], 'receitas', $id); $n++;
            }
            $falta = round((float) $r['valor_recebido'] - ($feito['receitas_receb'][$id] ?? 0), 2);
            if ($falta > 0) {
                lancar(substr($r['data_recebimento'] ?: $data, 0, 10), "Recebimento da receita #$id", $banco, $receber, $falta, 'receitas_receb', $id); $n++;
            }
        }
        foreach (query("SELECT * FROM despesas WHERE valor > 0 AND COALESCE(situacao,'') <> 'cancelado'") as $r) {
            $id = (int) $r['id']; $data = substr($r['data_despesa'], 0, 10);
            if (!isset($feito['despesas'][$id])) {
                $conta = $r['categoria'] === 'Salários e encargos' ? $admin : $operac;
                lancar($data, $r['descricao'] ?: "Despesa #$id", $conta, $pagar, (float) $r['valor'], 'despesas', $id); $n++;
            }
            if ($r['situacao'] === 'pago' && !isset($feito['despesas_pag'][$id])) {
                lancar(substr($r['data_pagamento'] ?: $data, 0, 10), "Pagamento da despesa #$id", $pagar, $banco, (float) $r['valor'], 'despesas_pag', $id); $n++;
            }
        }
        db()->commit();
    } catch (Throwable $e) { db()->rollBack(); throw $e; }
    return $n;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!csrf_check($_POST['_csrf'] ?? null)) throw new RuntimeException('Sessão expirada. Recarregue a página.');
        $acao = $_POST['acao'] ?? '';
        if ($acao === 'importar') {
            flash('ok', importar() . ' lançamento(s) gerado(s).');
        } elseif ($acao === 'estornar') {
            estornarLancamento((int) $_POST['id'], 'Estorno manual', date('Y-m-d'));
            flash('ok', 'Lançamento estornado.');
        } else {
            $v = numero_ou_null((string) $_POST['valor']); $d = (int) $_POST['debito']; $c = (int) $_POST['credito'];
            if (!$v || $v <= 0) throw new RuntimeException('Informe um valor maior que zero.');
            if ($d === $c) throw new RuntimeException('Débito e crédito precisam ser contas diferentes.');
            lancar((string) $_POST['data'], trim($_POST['historico']), $d, $c, $v, null, null, trim($_POST['documento']));
            flash('ok', 'Lançamento salvo.');
        }
        sintony_redirect('lancamentos.php');
    } catch (Throwable $e) { $erro = $e->getMessage(); }
}
$contas = query('SELECT id, codigo, nome FROM plano_contas ORDER BY codigo');
$lista = query("SELECT lc.id, lc.data, lc.historico,
  MAX(CASE WHEN li.debito > 0 THEN p.nome END) deb, MAX(CASE WHEN li.credito > 0 THEN p.nome END) cred, SUM(li.debito) valor
  FROM lancamentos_contabeis lc JOIN lancamento_itens li ON li.lancamento_id = lc.id JOIN plano_contas p ON p.id = li.conta_id
  WHERE lc.data BETWEEN ? AND ? GROUP BY lc.id ORDER BY lc.data DESC, lc.id DESC LIMIT 200", [$de, $ate]);
$ok = get_flash('ok');
include __DIR__ . '/layout.php';
?>
<?php if ($ok): ?><div class="alert alert-success"><?= esc($ok) ?></div><?php endif ?>
<?php if ($erro): ?><div class="alert alert-danger"><?= esc($erro) ?></div><?php endif ?>
<form method="post" class="card card-body no-print"><?= csrf_field() ?>
<div class="row g-2">
  <div class="col-md-3"><label class="form-label">Data</label><input type="date" name="data" value="<?= date('Y-m-d') ?>" class="form-control" required></div>
  <div class="col-md-6"><label class="form-label">Histórico</label><input name="historico" class="form-control" required></div>
  <div class="col-md-3"><label class="form-label">Documento</label><input name="documento" class="form-control"></div>
  <?php foreach (['debito' => 'Conta débito', 'credito' => 'Conta crédito'] as $k => $rot): ?>
  <div class="col-md-4"><label class="form-label"><?= $rot ?></label><select name="<?= $k ?>" class="form-select" required><option value="">Selecione</option>
  <?php foreach ($contas as $c): ?><option value="<?= (int) $c['id'] ?>"><?= esc($c['codigo'] . ' ' . $c['nome']) ?></option><?php endforeach ?></select></div>
  <?php endforeach ?>
  <div class="col-md-4"><label class="form-label">Valor (R$)</label><input type="number" step="0.01" min="0.01" name="valor" class="form-control" required></div>
</div><div class="mt-3"><button class="btn btn-gold" name="acao" value="salvar">Salvar lançamento</button></div></form>
<form method="post" class="mb-3 no-print" onsubmit="return confirm('Gerar lançamentos a partir de Receitas e Despesas?')"><?= csrf_field() ?>
<button class="btn btn-outline-dark" name="acao" value="importar">Importar Receitas e Despesas</button></form>
<?php filtroPeriodo($de, $ate) ?>
<div class="card table-responsive"><table class="table table-sm mb-0"><tr><th>Data</th><th>Histórico</th><th>Débito</th><th>Crédito</th><th class="text-end">Valor</th><th></th></tr>
<?php foreach ($lista as $l): ?><tr><td><?= formatDate($l['data']) ?></td><td><?= esc($l['historico']) ?></td><td><?= esc($l['deb']) ?></td><td><?= esc($l['cred']) ?></td><td class="text-end"><?= formatMoney((float) $l['valor']) ?></td>
<td class="no-print"><form method="post" onsubmit="return confirm('Estornar este lançamento?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $l['id'] ?>"><button class="btn btn-sm btn-outline-danger" name="acao" value="estornar">Estornar</button></form></td></tr><?php endforeach ?>
</table></div><p class="small text-muted">Mostra até 200 lançamentos do período.</p>
<?php include __DIR__ . '/layout_end.php';