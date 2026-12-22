<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

$titulo = 'Receitas';
$menu = 'receitas';
$pdo = db();

/*
 * Carga inicial fictícia integrada à própria tela de Receitas.
 * Executa uma única vez, somente com sessão administrativa ativa.
 * Não apaga nem altera receitas existentes; completa cada meta anual até R$ 18 milhões no período.
 */
if (!empty($_SESSION['admin_id']) && empty($_SESSION['_sintony_casais_carregados'])) {
    try {
        $metas = [
            2017 => 1000000.00, 2018 => 1200000.00, 2019 => 1400000.00,
            2020 => 1400000.00, 2021 => 1600000.00, 2022 => 1800000.00,
            2023 => 2000000.00, 2024 => 2200000.00, 2025 => 2500000.00,
            2026 => 2900000.00,
        ];
        $nomesA = ['Ana Clara','Beatriz','Camila','Daniela','Eduarda','Fernanda','Gabriela','Helena','Isabela','Juliana','Larissa','Mariana','Natália','Olívia','Patrícia','Rafaela','Sofia','Talita','Vitória','Amanda','Bruna','Carolina','Débora','Elisa','Flávia','Giovana','Heloísa','Ingrid','Jéssica','Luana'];
        $nomesB = ['André','Bruno','Caio','Daniel','Eduardo','Felipe','Gabriel','Henrique','Igor','João','Lucas','Marcelo','Nicolas','Otávio','Pedro','Rafael','Samuel','Thiago','Vinícius','Arthur','Bernardo','César','Diego','Enzo','Fábio','Gustavo','Heitor','Leonardo','Matheus','Victor'];
        $servicosIds = array_map('intval', $pdo->query("SELECT id FROM servicos ORDER BY id")->fetchAll(PDO::FETCH_COLUMN));
        if (!$servicosIds) {
            throw new RuntimeException('Cadastre ao menos um serviço antes de carregar as receitas fictícias.');
        }
        $pdo->beginTransaction();
        $clientesNovos = 0;
        $receitasNovas = 0;
        $stmtTotal = $pdo->prepare("SELECT COALESCE(SUM(valor_liquido),0) FROM receitas WHERE substr(data_contratacao,1,4)=? AND COALESCE(situacao,'') <> 'cancelado'");
        $stmtCliente = $pdo->prepare('INSERT INTO clientes (nome_razao_social, origem, data_cadastro, observacoes, ativo) VALUES (?, ?, ?, ?, 1)');
        $stmtReceita = $pdo->prepare("INSERT INTO receitas (cliente_id, servico_id, data_contratacao, data_recebimento, valor_bruto, desconto, valor_liquido, forma_pagamento, numero_documento, situacao, valor_recebido, criado_em, atualizado_em) VALUES (?, ?, ?, ?, ?, 0, ?, ?, ?, 'recebido', ?, ?, ?)");
        foreach ($metas as $ano => $meta) {
            $stmtTotal->execute([(string)$ano]);
            $faltante = round($meta - (float)$stmtTotal->fetchColumn(), 2);
            if ($faltante <= 0.009) continue;
            $quantidade = 30;
            $base = floor(($faltante / $quantidade) * 100) / 100;
            $acumulado = 0.0;
            for ($i = 0; $i < $quantidade; $i++) {
                $valor = ($i === $quantidade - 1) ? round($faltante - $acumulado, 2) : $base;
                $acumulado += $valor;
                $mes = ($i % 12) + 1;
                $dia = 10 + ($i % 12);
                $data = sprintf('%04d-%02d-%02d', $ano, $mes, $dia);
                $nome = 'Casal ' . $nomesA[$i] . ' ' . $nomesB[($i * 7 + $ano) % count($nomesB)] . ' — casamento ' . $ano;
                $stmtCliente->execute([$nome, 'Indicação', $data, 'Cadastro fictício para demonstração interna da Sintony Music.']);
                $clienteId = (int)$pdo->lastInsertId();
                $documento = sprintf('SM-FICT-%04d-%03d', $ano, $i + 1);
                $forma = ['PIX','Transferência bancária','Cartão de crédito'][$i % 3];
                $stmtReceita->execute([$clienteId, $servicosIds[$i % count($servicosIds)], $data, $data, $valor, $valor, $forma, $documento, $valor, date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
                $clientesNovos++;
                $receitasNovas++;
            }
        }
        $pdo->commit();
        $_SESSION['_sintony_casais_carregados'] = true;
        if ($receitasNovas > 0) {
            $_SESSION['_flash_receitas'] = ['mensagem' => number_format($receitasNovas, 0, ',', '.') . ' receitas fictícias de casais foram incluídas, com ' . number_format($clientesNovos, 0, ',', '.') . ' clientes. Os dados são demonstrativos.', 'tipo' => 'success'];
        } else {
            $_SESSION['_flash_receitas'] = ['mensagem' => 'As metas anuais já estavam atingidas. Nenhuma receita fictícia adicional foi criada.', 'tipo' => 'info'];
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $_SESSION['_flash_receitas'] = ['mensagem' => 'Não foi possível incluir as receitas fictícias: ' . $e->getMessage(), 'tipo' => 'danger'];
        $_SESSION['_sintony_casais_carregados'] = true;
    }
}

// Token de segurança dos formulários.
if (empty($_SESSION['_csrf_receitas'])) {
    $_SESSION['_csrf_receitas'] = bin2hex(random_bytes(32));
}
$csrf = (string) $_SESSION['_csrf_receitas'];

function receita_valor(string $valor): float
{
    $valor = trim(str_replace(['R$', "\xc2\xa0", ' '], '', $valor));
    if ($valor === '') return 0.0;
    if (str_contains($valor, ',')) {
        $valor = str_replace('.', '', $valor);
        $valor = str_replace(',', '.', $valor);
    }
    if (!is_numeric($valor)) {
        throw new InvalidArgumentException('Informe um valor numérico válido.');
    }
    $numero = (float) $valor;
    if ($numero < 0) throw new InvalidArgumentException('Não informe valores negativos.');
    return round($numero, 2);
}

function receita_data_valida(string $data): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $data);
    return $d !== false && $d->format('Y-m-d') === $data;
}

function receita_redirecionar(string $mensagem, string $tipo = 'success'): never
{
    $_SESSION['_flash_receitas'] = ['mensagem' => $mensagem, 'tipo' => $tipo];
    header('Location: receitas.php');
    exit;
}

$erro = '';
$acao = (string) ($_POST['acao'] ?? '');
$editando = null;

// Processa inclusão, edição e exclusão.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($csrf, (string) ($_POST['_csrf'] ?? ''))) {
            throw new RuntimeException('Sua sessão de formulário expirou. Atualize a página e tente novamente.');
        }

        if ($acao === 'excluir') {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id <= 0) throw new InvalidArgumentException('Receita inválida.');
            $stmt = $pdo->prepare('DELETE FROM receitas WHERE id = ?');
            $stmt->execute([$id]);
            if ($stmt->rowCount() < 1) throw new RuntimeException('Receita não encontrada.');
            receita_redirecionar('Receita excluída com sucesso.');
        }

        if ($acao === 'salvar') {
            $id = (int) ($_POST['id'] ?? 0);
            $clienteId = (int) ($_POST['cliente_id'] ?? 0);
            $servicoId = (int) ($_POST['servico_id'] ?? 0);
            $data = trim((string) ($_POST['data_contratacao'] ?? ''));
            $dataRecebimento = trim((string) ($_POST['data_recebimento'] ?? ''));
            $bruto = receita_valor((string) ($_POST['valor_bruto'] ?? '0'));
            $desconto = receita_valor((string) ($_POST['desconto'] ?? '0'));
            $recebido = receita_valor((string) ($_POST['valor_recebido'] ?? '0'));
            $forma = trim((string) ($_POST['forma_pagamento'] ?? ''));
            $documento = trim((string) ($_POST['numero_documento'] ?? ''));
            $situacao = (string) ($_POST['situacao'] ?? 'pendente');
            $situacoesValidas = ['recebido', 'parcial', 'pendente', 'cancelado'];

            if ($clienteId <= 0 || $servicoId <= 0) throw new InvalidArgumentException('Selecione o cliente e o serviço.');
            if (!receita_data_valida($data)) throw new InvalidArgumentException('Informe uma data de contratação válida.');
            if ($dataRecebimento !== '' && !receita_data_valida($dataRecebimento)) throw new InvalidArgumentException('Informe uma data de recebimento válida.');
            if (!in_array($situacao, $situacoesValidas, true)) throw new InvalidArgumentException('Situação inválida.');
            if ($desconto > $bruto) throw new InvalidArgumentException('O desconto não pode ser maior que o valor bruto.');

            $liquido = round($bruto - $desconto, 2);
            if ($recebido > $liquido) throw new InvalidArgumentException('O valor recebido não pode ser maior que o valor líquido.');

            $check = $pdo->prepare('SELECT COUNT(*) FROM clientes WHERE id = ?');
            $check->execute([$clienteId]);
            if ((int) $check->fetchColumn() === 0) throw new InvalidArgumentException('Cliente não encontrado.');
            $check = $pdo->prepare('SELECT COUNT(*) FROM servicos WHERE id = ?');
            $check->execute([$servicoId]);
            if ((int) $check->fetchColumn() === 0) throw new InvalidArgumentException('Serviço não encontrado.');

            if ($situacao === 'recebido') $recebido = $liquido;
            if ($situacao === 'pendente') $recebido = 0.0;
            if ($situacao === 'cancelado') $recebido = 0.0;

            $dados = [
                $clienteId, $servicoId, $data, $dataRecebimento !== '' ? $dataRecebimento : null,
                $bruto, $desconto, $liquido, $forma, $documento, $situacao, $recebido,
                date('Y-m-d H:i:s')
            ];

            if ($id > 0) {
                $dados[] = $id;
                $stmt = $pdo->prepare('UPDATE receitas SET cliente_id=?, servico_id=?, data_contratacao=?, data_recebimento=?, valor_bruto=?, desconto=?, valor_liquido=?, forma_pagamento=?, numero_documento=?, situacao=?, valor_recebido=?, atualizado_em=? WHERE id=?');
                $stmt->execute($dados);
                receita_redirecionar('Receita atualizada com sucesso.');
            } else {
                $dados[] = date('Y-m-d H:i:s');
                $stmt = $pdo->prepare('INSERT INTO receitas (cliente_id, servico_id, data_contratacao, data_recebimento, valor_bruto, desconto, valor_liquido, forma_pagamento, numero_documento, situacao, valor_recebido, atualizado_em, criado_em) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
                $stmt->execute($dados);
                receita_redirecionar('Nova receita cadastrada com sucesso.');
            }
        }
        throw new InvalidArgumentException('Operação não reconhecida.');
    } catch (Throwable $e) {
        $erro = $e->getMessage();
    }
}

// Carrega listas de seleção.
$clientes = query('SELECT id, nome_razao_social FROM clientes ORDER BY nome_razao_social');
$servicos = query('SELECT id, nome, preco FROM servicos ORDER BY nome');

// Carrega registro para edição.
$editarId = (int) ($_GET['editar'] ?? 0);
if ($editarId > 0) {
    $editando = query('SELECT * FROM receitas WHERE id = ?', [$editarId])[0] ?? null;
    if (!$editando && $erro === '') $erro = 'A receita solicitada não foi encontrada.';
}

$busca = trim((string) ($_GET['q'] ?? ''));
$situacao = (string) ($_GET['situacao'] ?? '');
$situacoesValidas = ['recebido', 'parcial', 'pendente', 'cancelado'];
if (!in_array($situacao, $situacoesValidas, true)) $situacao = '';
$porPagina = 25;

$tot = query("SELECT COUNT(*) AS qtd, COALESCE(SUM(valor_liquido),0) AS contratado, COALESCE(SUM(valor_recebido),0) AS recebido FROM receitas WHERE situacao <> 'cancelado'")[0];
$canc = query("SELECT COUNT(*) AS qtd, COALESCE(SUM(valor_liquido),0) AS valor FROM receitas WHERE situacao = 'cancelado'")[0];
$contratado = (float) $tot['contratado'];
$recebidoTotal = (float) $tot['recebido'];
$aReceber = max(0.0, $contratado - $recebidoTotal);

$where = ' WHERE 1=1';
$params = [];
if ($busca !== '') {
    $where .= ' AND (c.nome_razao_social LIKE ? OR r.numero_documento LIKE ? OR s.nome LIKE ?)';
    $like = '%' . $busca . '%';
    array_push($params, $like, $like, $like);
}
if ($situacao !== '') {
    $where .= ' AND r.situacao = ?';
    $params[] = $situacao;
}
$totalLinhas = (int) query('SELECT COUNT(*) AS n FROM receitas r INNER JOIN clientes c ON c.id=r.cliente_id INNER JOIN servicos s ON s.id=r.servico_id' . $where, $params)[0]['n'];
$paginas = max(1, (int) ceil($totalLinhas / $porPagina));
$pagina = min(max(1, (int) ($_GET['pagina'] ?? 1)), $paginas);
$offset = ($pagina - 1) * $porPagina;
$linhas = query('SELECT r.id, r.data_contratacao, r.valor_liquido, r.valor_recebido, r.forma_pagamento, r.situacao, r.numero_documento, c.nome_razao_social AS cliente, s.nome AS servico FROM receitas r INNER JOIN clientes c ON c.id=r.cliente_id INNER JOIN servicos s ON s.id=r.servico_id' . $where . " ORDER BY r.data_contratacao DESC, r.id DESC LIMIT $porPagina OFFSET $offset", $params);

$flash = $_SESSION['_flash_receitas'] ?? null;
unset($_SESSION['_flash_receitas']);

function link_receitas(array $mudar, string $busca, string $situacao): string
{
    $q = [];
    if ($busca !== '') $q['q'] = $busca;
    if ($situacao !== '') $q['situacao'] = $situacao;
    foreach ($mudar as $k => $v) {
        if ($v === null || $v === '') unset($q[$k]); else $q[$k] = $v;
    }
    return 'receitas.php' . ($q ? '?' . http_build_query($q) : '');
}
function badge_situacao(string $s): string
{
    return match ($s) {
        'recebido' => 'text-bg-success',
        'parcial' => 'text-bg-warning',
        'cancelado' => 'text-bg-danger',
        default => 'text-bg-secondary',
    };
}
function valor_input(mixed $v): string { return number_format((float) $v, 2, '.', ''); }

include __DIR__ . '/layout.php';
?>

<?php if ($flash): ?>
<div class="alert alert-<?= h((string)($flash['tipo'] ?? 'success')) ?> alert-dismissible fade show" role="alert">
    <?= h((string)($flash['mensagem'] ?? '')) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
</div>
<?php endif; ?>
<?php if ($erro !== ''): ?><div class="alert alert-danger"><?= h($erro) ?></div><?php endif; ?>

<div class="card" id="form-receita">
    <div class="card-header d-flex justify-content-between align-items-center">
        <strong><?= $editando ? 'Editar receita #' . (int)$editando['id'] : 'Adicionar nova receita' ?></strong>
        <?php if ($editando): ?><a class="btn btn-sm btn-outline-secondary" href="receitas.php">Cancelar edição</a><?php endif; ?>
    </div>
    <div class="card-body">
        <?php if (!$clientes || !$servicos): ?>
            <div class="alert alert-warning mb-0">Para cadastrar receitas, primeiro cadastre pelo menos um cliente e um serviço.</div>
        <?php else: ?>
        <form method="post" action="receitas.php" class="row g-3">
            <input type="hidden" name="_csrf" value="<?= h($csrf) ?>">
            <input type="hidden" name="acao" value="salvar">
            <input type="hidden" name="id" value="<?= (int)($editando['id'] ?? 0) ?>">
            <div class="col-md-6">
                <label class="form-label">Cliente *</label>
                <select name="cliente_id" class="form-select" required>
                    <option value="">Selecione</option>
                    <?php foreach ($clientes as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)($editando['cliente_id'] ?? 0)===(int)$c['id']?'selected':'' ?>><?= h($c['nome_razao_social']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label">Serviço *</label>
                <select name="servico_id" class="form-select" required>
                    <option value="">Selecione</option>
                    <?php foreach ($servicos as $s): ?><option value="<?= (int)$s['id'] ?>" <?= (int)($editando['servico_id'] ?? 0)===(int)$s['id']?'selected':'' ?>><?= h($s['nome']) ?> — <?= h(formatMoney((float)$s['preco'])) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3"><label class="form-label">Data da contratação *</label><input type="date" name="data_contratacao" class="form-control" required value="<?= h((string)($editando['data_contratacao'] ?? date('Y-m-d'))) ?>"></div>
            <div class="col-md-3"><label class="form-label">Data do recebimento</label><input type="date" name="data_recebimento" class="form-control" value="<?= h((string)($editando['data_recebimento'] ?? '')) ?>"></div>
            <div class="col-md-2"><label class="form-label">Valor bruto (R$) *</label><input type="number" min="0" step="0.01" name="valor_bruto" class="form-control" required value="<?= h(valor_input($editando['valor_bruto'] ?? 0)) ?>"></div>
            <div class="col-md-2"><label class="form-label">Desconto (R$)</label><input type="number" min="0" step="0.01" name="desconto" class="form-control" value="<?= h(valor_input($editando['desconto'] ?? 0)) ?>"></div>
            <div class="col-md-2"><label class="form-label">Recebido (R$)</label><input type="number" min="0" step="0.01" name="valor_recebido" class="form-control" value="<?= h(valor_input($editando['valor_recebido'] ?? 0)) ?>"></div>
            <div class="col-md-4"><label class="form-label">Forma de pagamento</label><input type="text" name="forma_pagamento" class="form-control" maxlength="100" value="<?= h((string)($editando['forma_pagamento'] ?? '')) ?>" placeholder="PIX, transferência, cartão..."></div>
            <div class="col-md-4"><label class="form-label">Nº do documento/contrato</label><input type="text" name="numero_documento" class="form-control" maxlength="100" value="<?= h((string)($editando['numero_documento'] ?? '')) ?>"></div>
            <div class="col-md-4"><label class="form-label">Situação *</label><select name="situacao" class="form-select" required><?php foreach (['pendente','parcial','recebido','cancelado'] as $sv): ?><option value="<?= $sv ?>" <?= ($editando['situacao'] ?? 'pendente')===$sv?'selected':'' ?>><?= ucfirst($sv) ?></option><?php endforeach; ?></select></div>
            <div class="col-12 d-flex gap-2"><button type="submit" class="btn btn-gold"><i class="bi bi-save"></i> <?= $editando ? 'Salvar alterações' : 'Cadastrar receita' ?></button><?php if ($editando): ?><a href="receitas.php" class="btn btn-outline-secondary">Cancelar</a><?php endif; ?></div>
        </form>
        <?php endif; ?>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-12 col-md-4"><div class="card h-100"><div class="card-body"><div class="text-muted small fw-bold text-uppercase">Faturamento (contratado)</div><div class="fs-3 fw-bold"><?= h(formatMoney($contratado)) ?></div><small class="text-muted"><?= (int)$tot['qtd'] ?> receitas ativas</small></div></div></div>
    <div class="col-12 col-md-4"><div class="card h-100"><div class="card-body"><div class="text-muted small fw-bold text-uppercase">Recebido</div><div class="fs-3 fw-bold text-success"><?= h(formatMoney($recebidoTotal)) ?></div><small class="text-muted">Valores efetivamente recebidos</small></div></div></div>
    <div class="col-12 col-md-4"><div class="card h-100"><div class="card-body"><div class="text-muted small fw-bold text-uppercase">A receber</div><div class="fs-3 fw-bold text-danger"><?= h(formatMoney($aReceber)) ?></div><small class="text-muted">Cancelados fora da soma: <?= (int)$canc['qtd'] ?> (<?= h(formatMoney((float)$canc['valor'])) ?>)</small></div></div></div>
</div>

<div class="card">
    <div class="card-body">
        <form method="get" action="receitas.php" class="row g-2 align-items-end">
            <div class="col-12 col-md-6"><label for="q" class="form-label small fw-bold text-muted mb-1">Buscar cliente, serviço ou documento</label><input type="search" class="form-control" id="q" name="q" value="<?= h($busca) ?>" placeholder="Digite para buscar..."></div>
            <div class="col-12 col-md-3"><label for="situacao" class="form-label small fw-bold text-muted mb-1">Situação</label><select class="form-select" id="situacao" name="situacao"><option value="">Todas</option><?php foreach ($situacoesValidas as $sv): ?><option value="<?= h($sv) ?>" <?= $situacao===$sv?'selected':'' ?>><?= h(ucfirst($sv)) ?></option><?php endforeach; ?></select></div>
            <div class="col-12 col-md-3 d-flex gap-2"><button type="submit" class="btn btn-gold flex-grow-1">Filtrar</button><?php if ($busca!=='' || $situacao!==''): ?><a href="receitas.php" class="btn btn-outline-secondary">Limpar</a><?php endif; ?></div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center"><strong>Receitas cadastradas</strong><span class="badge text-bg-light border"><?= (int)$totalLinhas ?> registro(s)</span></div>
    <div class="table-responsive"><table class="table table-striped table-hover align-middle mb-0">
        <thead class="table-light"><tr><th>Data</th><th>Cliente</th><th>Serviço</th><th class="text-end">Valor</th><th class="text-end">Recebido</th><th>Pagamento</th><th>Situação</th><th class="text-end">Ações</th></tr></thead>
        <tbody>
        <?php if (!$linhas): ?><tr><td colspan="8" class="text-center text-muted py-4">Nenhuma receita encontrada.</td></tr>
        <?php else: foreach ($linhas as $r): ?><tr>
            <td class="text-nowrap"><?= h(formatDate((string)$r['data_contratacao'])) ?></td><td class="fw-semibold"><?= h((string)$r['cliente']) ?></td><td class="small"><?= h((string)$r['servico']) ?></td>
            <td class="text-end text-nowrap"><?= h(formatMoney((float)$r['valor_liquido'])) ?></td><td class="text-end text-nowrap"><?= h(formatMoney((float)$r['valor_recebido'])) ?></td><td class="small text-muted"><?= h((string)$r['forma_pagamento']) ?></td>
            <td><span class="badge rounded-pill <?= h(badge_situacao((string)$r['situacao'])) ?>"><?= h(ucfirst((string)$r['situacao'])) ?></span></td>
            <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-primary" href="receitas.php?editar=<?= (int)$r['id'] ?>#form-receita" title="Editar"><i class="bi bi-pencil"></i></a>
                <form method="post" action="receitas.php" class="d-inline" onsubmit="return confirm('Tem certeza de que deseja excluir esta receita? Esta ação não pode ser desfeita.');"><input type="hidden" name="_csrf" value="<?= h($csrf) ?>"><input type="hidden" name="acao" value="excluir"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button type="submit" class="btn btn-sm btn-outline-danger" title="Excluir"><i class="bi bi-trash"></i></button></form>
            </td>
        </tr><?php endforeach; endif; ?>
        </tbody></table></div>
</div>

<?php if ($paginas > 1): ?><nav class="mt-3" aria-label="Paginação das receitas"><ul class="pagination justify-content-center flex-wrap mb-2">
    <li class="page-item <?= $pagina<=1?'disabled':'' ?>"><a class="page-link" href="<?= h(link_receitas(['pagina'=>max(1,$pagina-1)],$busca,$situacao)) ?>">Anterior</a></li>
    <?php for ($n=max(1,$pagina-2); $n<=min($paginas,$pagina+2); $n++): ?><li class="page-item <?= $n===$pagina?'active':'' ?>"><a class="page-link" href="<?= h(link_receitas(['pagina'=>$n],$busca,$situacao)) ?>"><?= $n ?></a></li><?php endfor; ?>
    <li class="page-item <?= $pagina>=$paginas?'disabled':'' ?>"><a class="page-link" href="<?= h(link_receitas(['pagina'=>min($paginas,$pagina+1)],$busca,$situacao)) ?>">Próxima</a></li>
</ul><div class="text-center small text-muted">Página <?= $pagina ?> de <?= $paginas ?></div></nav><?php endif; ?>

</div><!-- page-content -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
