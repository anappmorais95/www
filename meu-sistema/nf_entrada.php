<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

$pdo = db();

$erro = '';
$sucesso = '';

function nf_h($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

// --------------------------------------------------
// CADASTRO DE NOTA FISCAL
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $numero = trim((string) ($_POST['numero'] ?? ''));
        $serie = trim((string) ($_POST['serie'] ?? '1'));
        $dataEmissao = trim((string) ($_POST['data_emissao'] ?? ''));
        $dataEntrada = trim((string) ($_POST['data_entrada'] ?? ''));
        $fornecedorId = (int) ($_POST['fornecedor_id'] ?? 0);
        $formaPagamento = trim((string) ($_POST['forma_pagamento'] ?? ''));
        $observacoes = trim((string) ($_POST['observacoes'] ?? ''));

        $produtos = $_POST['produto'] ?? [];
        $quantidades = $_POST['quantidade'] ?? [];
        $valores = $_POST['valor_unitario'] ?? [];
        $descontos = $_POST['desconto'] ?? [];
        $impostos = $_POST['imposto'] ?? [];

        if ($numero === '' || $dataEmissao === '' || $fornecedorId <= 0) {
            throw new RuntimeException(
                'Preencha o número, a data de emissão e o fornecedor.'
            );
        }

        $stmt = $pdo->prepare(
            'SELECT id FROM fornecedores WHERE id = ? AND ativo = 1'
        );
        $stmt->execute([$fornecedorId]);

        if (!$stmt->fetchColumn()) {
            throw new RuntimeException('Fornecedor inválido ou inativo.');
        }

        $itens = [];
        $valorTotal = 0;

        foreach ($produtos as $i => $produto) {
            $produto = trim((string) $produto);

            if ($produto === '') {
                continue;
            }

            $quantidade = (float) ($quantidades[$i] ?? 0);
            $valorUnitario = (float) ($valores[$i] ?? 0);
            $desconto = (float) ($descontos[$i] ?? 0);
            $imposto = (float) ($impostos[$i] ?? 0);

            if (
                $quantidade <= 0 ||
                $valorUnitario < 0 ||
                $desconto < 0 ||
                $imposto < 0
            ) {
                throw new RuntimeException(
                    'Verifique as quantidades e os valores dos itens.'
                );
            }

            $subtotal = $quantidade * $valorUnitario;

            if ($desconto > $subtotal) {
                throw new RuntimeException(
                    'O desconto não pode ser maior que o subtotal do item.'
                );
            }

            $totalItem = round(
                $subtotal - $desconto + $imposto,
                2
            );

            $itens[] = [
                'produto' => $produto,
                'quantidade' => $quantidade,
                'valor_unitario' => $valorUnitario,
                'desconto' => $desconto,
                'imposto' => $imposto,
                'valor_total' => $totalItem
            ];

            $valorTotal += $totalItem;
        }

        if (count($itens) === 0) {
            throw new RuntimeException(
                'Adicione pelo menos um produto à nota fiscal.'
            );
        }

        $pdo->beginTransaction();

        $stmt = $pdo->prepare("
            INSERT INTO nf_entrada (
                numero,
                serie,
                data_emissao,
                data_entrada,
                fornecedor_id,
                valor_total,
                forma_pagamento,
                observacoes,
                simulada,
                criado_em
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?)
        ");

        $stmt->execute([
            $numero,
            $serie,
            $dataEmissao,
            $dataEntrada !== '' ? $dataEntrada : null,
            $fornecedorId,
            round($valorTotal, 2),
            $formaPagamento,
            trim($observacoes . ' | DOCUMENTO SIMULADO PARA DEMONSTRAÇÃO.'),
            date('Y-m-d H:i:s')
        ]);

        $notaId = (int) $pdo->lastInsertId();

        $stmtItem = $pdo->prepare("
            INSERT INTO nf_itens (
                nf_entrada_id,
                produto,
                quantidade,
                valor_unitario,
                desconto,
                imposto,
                valor_total
            ) VALUES (?, ?, ?, ?, ?, ?, ?)
        ");

        foreach ($itens as $item) {
            $stmtItem->execute([
                $notaId,
                $item['produto'],
                $item['quantidade'],
                $item['valor_unitario'],
                $item['desconto'],
                $item['imposto'],
                $item['valor_total']
            ]);
        }

        $pdo->commit();

        header('Location: nf_entrada.php?sucesso=1');
        exit;

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $erro = $e->getMessage();
    }
}

if (isset($_GET['sucesso'])) {
    $sucesso = 'Nota fiscal cadastrada com sucesso!';
}

// --------------------------------------------------
// FORNECEDORES
// --------------------------------------------------

$fornecedores = $pdo->query("
    SELECT id, razao_social, nome_fantasia
    FROM fornecedores
    WHERE ativo = 1
    ORDER BY razao_social
")->fetchAll(PDO::FETCH_ASSOC);

// --------------------------------------------------
// FILTROS
// --------------------------------------------------

$busca = trim((string) ($_GET['busca'] ?? ''));
$dataInicio = trim((string) ($_GET['data_inicio'] ?? ''));
$dataFim = trim((string) ($_GET['data_fim'] ?? ''));

$where = [];
$params = [];

if ($busca !== '') {
    $where[] = "(
        nf.numero LIKE :busca1
        OR f.razao_social LIKE :busca2
        OR f.nome_fantasia LIKE :busca3
    )";

    foreach (['busca1', 'busca2', 'busca3'] as $chave) {
        $params[$chave] = '%' . $busca . '%';
    }
}

if ($dataInicio !== '') {
    $where[] = 'nf.data_emissao >= :data_inicio';
    $params['data_inicio'] = $dataInicio;
}

if ($dataFim !== '') {
    $where[] = 'nf.data_emissao <= :data_fim';
    $params['data_fim'] = $dataFim;
}

$sqlWhere = $where
    ? 'WHERE ' . implode(' AND ', $where)
    : '';

$stmt = $pdo->prepare("
    SELECT
        nf.*,
        f.razao_social,
        f.nome_fantasia,
        COUNT(ni.id) AS quantidade_itens
    FROM nf_entrada nf
    LEFT JOIN fornecedores f ON f.id = nf.fornecedor_id
    LEFT JOIN nf_itens ni ON ni.nf_entrada_id = nf.id
    $sqlWhere
    GROUP BY nf.id
    ORDER BY nf.data_emissao DESC, nf.id DESC
");

$stmt->execute($params);
$notas = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalNotas = count($notas);
$totalCompras = array_sum(
    array_map(
        static fn($nota) => (float) $nota['valor_total'],
        $notas
    )
);

$notaDetalhe = null;
$itensDetalhe = [];

if (isset($_GET['ver'])) {
    $id = (int) $_GET['ver'];

    $stmt = $pdo->prepare("
        SELECT nf.*, f.razao_social, f.nome_fantasia, f.cnpj
        FROM nf_entrada nf
        LEFT JOIN fornecedores f ON f.id = nf.fornecedor_id
        WHERE nf.id = ?
    ");

    $stmt->execute([$id]);
    $notaDetalhe = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($notaDetalhe) {
        $stmt = $pdo->prepare("
            SELECT *
            FROM nf_itens
            WHERE nf_entrada_id = ?
            ORDER BY id
        ");

        $stmt->execute([$id]);
        $itensDetalhe = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

$titulo = 'Notas Fiscais de Entrada';
$menu = 'nf_entrada';

require_once __DIR__ . '/layout.php';
?>

<style>
.nf-stat {
    background: #fff;
    border: 1px solid #e8eaf0;
    border-radius: 12px;
    padding: 20px;
    height: 100%;
}
.nf-stat small {
    color: #777;
}
.nf-stat h3 {
    margin: 8px 0 0;
    font-weight: 700;
}
.nf-table th {
    white-space: nowrap;
    font-size: 13px;
}
.nf-table td {
    vertical-align: middle;
}
.nf-form-card {
    background: #fff;
    border: 1px solid #e8eaf0;
    border-radius: 12px;
    padding: 22px;
}
.item-row input {
    min-width: 85px;
}
</style>

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h2 class="mb-1">Notas Fiscais de Entrada</h2>
        <p class="text-muted mb-0">
            Controle de compras e documentos fiscais de fornecedores.
        </p>
    </div>

    <button class="btn btn-primary" type="button"
        data-bs-toggle="collapse" data-bs-target="#formNota">
        <i class="bi bi-plus-lg"></i> Nova nota fiscal
    </button>
</div>

<?php if ($sucesso): ?>
    <div class="alert alert-success">
        <?= nf_h($sucesso) ?>
    </div>
<?php endif; ?>

<?php if ($erro): ?>
    <div class="alert alert-danger">
        <?= nf_h($erro) ?>
    </div>
<?php endif; ?>

<?php if (isset($_GET['ver']) && !$notaDetalhe): ?>
    <div class="alert alert-warning">
        Nota fiscal não encontrada.
    </div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <div class="col-md-6">
        <div class="nf-stat">
            <small>Notas encontradas</small>
            <h3><?= number_format($totalNotas, 0, ',', '.') ?></h3>
        </div>
    </div>

    <div class="col-md-6">
        <div class="nf-stat">
            <small>Valor total das notas encontradas</small>
            <h3>
                R$ <?= number_format($totalCompras, 2, ',', '.') ?>
            </h3>
        </div>
    </div>
</div>

<div class="collapse mb-4" id="formNota">
    <div class="nf-form-card">
        <h5 class="mb-3">Cadastrar nota fiscal de entrada</h5>

        <div class="alert alert-warning">
            Documento simulado para controle interno e testes. Não possui validade fiscal.
        </div>

        <form method="POST">
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">Número *</label>
                    <input type="text" name="numero" class="form-control"
                        required>
                </div>

                <div class="col-md-2">
                    <label class="form-label">Série</label>
                    <input type="text" name="serie" class="form-control"
                        value="1">
                </div>

                <div class="col-md-3">
                    <label class="form-label">Data de emissão *</label>
                    <input type="date" name="data_emissao"
                        class="form-control" required>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Data de entrada</label>
                    <input type="date" name="data_entrada"
                        class="form-control">
                </div>

                <div class="col-md-7">
                    <label class="form-label">Fornecedor *</label>
                    <select name="fornecedor_id" class="form-select" required>
                        <option value="">Selecione um fornecedor</option>
                        <?php foreach ($fornecedores as $f): ?>
                            <option value="<?= (int) $f['id'] ?>">
                                <?= nf_h($f['razao_social']) ?>
                                <?php if ($f['nome_fantasia']): ?>
                                    — <?= nf_h($f['nome_fantasia']) ?>
                                <?php endif; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-5">
                    <label class="form-label">Forma de pagamento</label>
                    <select name="forma_pagamento" class="form-select">
                        <option value="">Não informado</option>
                        <option>PIX</option>
                        <option>Transferência bancária</option>
                        <option>Boleto bancário</option>
                        <option>Cartão de crédito</option>
                        <option>Dinheiro</option>
                    </select>
                </div>

                <div class="col-12">
                    <hr>
                    <h6>Produtos e serviços</h6>
                    <div class="table-responsive">
                        <table class="table table-bordered align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>Produto / serviço</th>
                                    <th>Quantidade</th>
                                    <th>Valor unitário (R$)</th>
                                    <th>Desconto (R$)</th>
                                    <th>Imposto (R$)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php for ($i = 0; $i < 8; $i++): ?>
                                    <tr class="item-row">
                                        <td>
                                            <input type="text"
                                                name="produto[]"
                                                class="form-control"
                                                placeholder="Ex.: Microfone profissional">
                                        </td>
                                        <td>
                                            <input type="number"
                                                name="quantidade[]"
                                                class="form-control"
                                                min="0.01" step="0.01"
                                                value="1">
                                        </td>
                                        <td>
                                            <input type="number"
                                                name="valor_unitario[]"
                                                class="form-control"
                                                min="0" step="0.01"
                                                value="0">
                                        </td>
                                        <td>
                                            <input type="number"
                                                name="desconto[]"
                                                class="form-control"
                                                min="0" step="0.01"
                                                value="0">
                                        </td>
                                        <td>
                                            <input type="number"
                                                name="imposto[]"
                                                class="form-control"
                                                min="0" step="0.01"
                                                value="0">
                                        </td>
                                    </tr>
                                <?php endfor; ?>
                            </tbody>
                        </table>
                    </div>
                    <small class="text-muted">
                        Preencha somente as linhas dos produtos que deseja cadastrar.
                    </small>
                </div>

                <div class="col-12">
                    <label class="form-label">Observações</label>
                    <textarea name="observacoes" class="form-control"
                        rows="3"></textarea>
                </div>

                <div class="col-12">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-save"></i> Salvar nota fiscal
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<?php if ($notaDetalhe): ?>

    <div class="nf-form-card mb-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5>Detalhes da nota fiscal</h5>
            <a href="nf_entrada.php" class="btn btn-outline-secondary btn-sm">
                Voltar
            </a>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <small class="text-muted">Número</small>
                <div><?= nf_h($notaDetalhe['numero']) ?></div>
            </div>
            <div class="col-md-3">
                <small class="text-muted">Série</small>
                <div><?= nf_h($notaDetalhe['serie']) ?></div>
            </div>
            <div class="col-md-3">
                <small class="text-muted">Emissão</small>
                <div>
                    <?= date('d/m/Y', strtotime($notaDetalhe['data_emissao'])) ?>
                </div>
            </div>
            <div class="col-md-3">
                <small class="text-muted">Fornecedor</small>
                <div><?= nf_h($notaDetalhe['razao_social'] ?? 'Não informado') ?></div>
            </div>
        </div>

        <div class="alert alert-warning">
            <?= !empty($notaDetalhe['simulada'])
                ? 'Documento simulado — sem validade fiscal.'
                : 'Documento não identificado como simulado.' ?>
        </div>

        <div class="table-responsive">
            <table class="table table-bordered nf-table">
                <thead class="table-light">
                    <tr>
                        <th>Produto / serviço</th>
                        <th>Quantidade</th>
                        <th>Valor unitário</th>
                        <th>Desconto</th>
                        <th>Imposto</th>
                        <th>Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($itensDetalhe as $item): ?>
                        <tr>
                            <td><?= nf_h($item['produto']) ?></td>
                            <td><?= nf_h($item['quantidade']) ?></td>
                            <td>R$ <?= number_format((float) $item['valor_unitario'], 2, ',', '.') ?></td>
                            <td>R$ <?= number_format((float) $item['desconto'], 2, ',', '.') ?></td>
                            <td>R$ <?= number_format((float) $item['imposto'], 2, ',', '.') ?></td>
                            <td>
                                <strong>
                                    R$ <?= number_format((float) $item['valor_total'], 2, ',', '.') ?>
                                </strong>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <th colspan="5" class="text-end">Total da nota</th>
                        <th>
                            R$ <?= number_format((float) $notaDetalhe['valor_total'], 2, ',', '.') ?>
                        </th>
                    </tr>
                </tfoot>
            </table>
        </div>

        <p class="mb-0">
            <strong>Observações:</strong>
            <?= nl2br(nf_h($notaDetalhe['observacoes'] ?? '')) ?>
        </p>
    </div>

<?php else: ?>

    <div class="nf-form-card">
        <h5 class="mb-3">Consultar notas fiscais</h5>

        <form method="GET" class="row g-3 mb-4">
            <div class="col-md-5">
                <label class="form-label">Número ou fornecedor</label>
                <input type="text" name="busca" class="form-control"
                    value="<?= nf_h($busca) ?>"
                    placeholder="Digite para pesquisar...">
            </div>

            <div class="col-md-3">
                <label class="form-label">Emissão a partir de</label>
                <input type="date" name="data_inicio" class="form-control"
                    value="<?= nf_h($dataInicio) ?>">
            </div>

            <div class="col-md-3">
                <label class="form-label">Emissão até</label>
                <input type="date" name="data_fim" class="form-control"
                    value="<?= nf_h($dataFim) ?>">
            </div>

            <div class="col-md-1 d-flex align-items-end">
                <button class="btn btn-primary w-100" type="submit"
                    title="Pesquisar">
                    <i class="bi bi-search"></i>
                </button>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-hover nf-table">
                <thead class="table-light">
                    <tr>
                        <th>Número</th>
                        <th>Emissão</th>
                        <th>Fornecedor</th>
                        <th>Itens</th>
                        <th>Pagamento</th>
                        <th>Valor total</th>
                        <th>Documento</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$notas): ?>
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">
                                Nenhuma nota fiscal encontrada.
                            </td>
                        </tr>
                    <?php endif; ?>

                    <?php foreach ($notas as $nota): ?>
                        <tr>
                            <td><?= nf_h($nota['numero']) ?></td>
                            <td>
                                <?= date('d/m/Y', strtotime($nota['data_emissao'])) ?>
                            </td>
                            <td>
                                <?= nf_h(
                                    $nota['nome_fantasia']
                                    ?: ($nota['razao_social'] ?? 'Não informado')
                                ) ?>
                            </td>
                            <td><?= (int) $nota['quantidade_itens'] ?></td>
                            <td><?= nf_h($nota['forma_pagamento']) ?></td>
                            <td>
                                <strong>
                                    R$ <?= number_format((float) $nota['valor_total'], 2, ',', '.') ?>
                                </strong>
                            </td>
                            <td>
                                <?php if ((int) $nota['simulada'] === 1): ?>
                                    <span class="badge bg-warning text-dark">
                                        Simulada
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">
                                        Não identificada
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="nf_entrada.php?ver=<?= (int) $nota['id'] ?>"
                                    class="btn btn-sm btn-outline-primary"
                                    title="Visualizar nota">
                                    <i class="bi bi-eye"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="text-muted small">
            Exibindo <?= $totalNotas ?> nota(s) correspondente(s) à pesquisa.
        </div>
    </div>

<?php endif; ?>

</div><!-- page-content -->

<footer class="text-center text-muted py-3 small">
    Sintony Music — Gestão Financeira
</footer>

</div><!-- main -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>