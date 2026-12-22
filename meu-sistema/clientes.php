<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

$titulo = 'Clientes';
$menu = 'clientes';
$erro = '';

$campos = [
    'nome_razao_social' => ['Nome / Razão social', 'text', 6],
    'cpf_cnpj' => ['CPF / CNPJ', 'text', 3],
    'telefone' => ['Telefone', 'text', 3],
    'email' => ['E-mail', 'email', 4],
    'endereco' => ['Endereço', 'text', 5],
    'cidade' => ['Cidade', 'text', 3],
    'origem' => ['Como conheceu', 'text', 4],
    'observacoes' => ['Observações', 'text', 8],
];

// Cadastro novo (?novo=1) ou edição (?editar=ID)
$editarId = (int) ($_GET['editar'] ?? 0);
$form = null;
if ($editarId > 0) {
    $form = query('SELECT * FROM clientes WHERE id = ?', [$editarId])[0] ?? null;
    if (!$form) {
        $erro = 'Cliente não encontrado.';
    }
} elseif (isset($_GET['novo'])) {
    $form = [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'excluir') {
    try {
        if (!csrf_check($_POST['_csrf'] ?? null)) {
            throw new RuntimeException('Sessão expirada. Recarregue a página.');
        }
        $id = (int) ($_POST['id'] ?? 0);
        if ((int) query('SELECT COUNT(*) AS n FROM receitas WHERE cliente_id = ?', [$id])[0]['n'] > 0) {
            throw new RuntimeException('Este cliente tem receitas vinculadas (inclusive canceladas) e não pode ser excluído.');
        }
        execute('DELETE FROM clientes WHERE id = ?', [$id]);
        flash('ok', 'Cliente excluído.');
        sintony_redirect('clientes.php');
    } catch (Throwable $e) {
        $erro = $e->getMessage();
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $dados = [];
    foreach ($campos as $campo => $def) {
        $dados[$campo] = trim((string) ($_POST[$campo] ?? ''));
    }

    try {
        if (!csrf_check($_POST['_csrf'] ?? null)) {
            throw new RuntimeException('Sessão expirada. Recarregue a página.');
        }
        if ($dados['nome_razao_social'] === '') {
            throw new RuntimeException('Informe o nome do cliente.');
        }
        if ($dados['email'] !== '' && !filter_var($dados['email'], FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('E-mail inválido.');
        }

        if ($editarId > 0) {
            $sets = implode(', ', array_map(fn($c) => "$c = ?", array_keys($dados)));
            execute("UPDATE clientes SET $sets WHERE id = ?", [...array_values($dados), $editarId]);
            flash('ok', 'Cliente atualizado.');
        } else {
            $dados['data_cadastro'] = date('Y-m-d');
            $colunas = implode(', ', array_keys($dados));
            $marcas = implode(', ', array_fill(0, count($dados), '?'));
            execute("INSERT INTO clientes ($colunas) VALUES ($marcas)", array_values($dados));
            $salvoId = (int) db()->lastInsertId();
            flash('ok', 'Cliente cadastrado.');
        }

        // Volta para a lista completa, com o cliente salvo no topo
        sintony_redirect('clientes.php?destaque=' . ($editarId > 0 ? $editarId : $salvoId));
    } catch (Throwable $e) {
        $erro = $e->getMessage();
        $form = $dados;
    }
}

$mensagem = get_flash('ok');
$busca = trim((string) ($_GET['q'] ?? ''));
$porPagina = 25;
$destaque = (int) ($_GET['destaque'] ?? 0);

$where = ' WHERE 1 = 1';
$params = [];

if ($busca !== '') {
    $where .= ' AND (c.nome_razao_social LIKE ? OR c.telefone LIKE ? OR c.email LIKE ? OR c.cidade LIKE ?)';
    $like = '%' . $busca . '%';
    $params = [$like, $like, $like, $like];
}

$totalLinhas = (int) query("SELECT COUNT(*) AS n FROM clientes c {$where}", $params)[0]['n'];

$paginas = max(1, (int) ceil($totalLinhas / $porPagina));
$pagina = min(max(1, (int) ($_GET['pagina'] ?? 1)), $paginas);
$offset = ($pagina - 1) * $porPagina;

$clientes = query(
    "SELECT c.id, c.nome_razao_social, c.telefone, c.email, c.cidade, c.origem,
            (SELECT COUNT(*) FROM receitas r
              WHERE r.cliente_id = c.id AND r.situacao <> 'cancelado') AS qtd_receitas,
            (SELECT COALESCE(SUM(r.valor_liquido), 0) FROM receitas r
              WHERE r.cliente_id = c.id AND r.situacao <> 'cancelado') AS total_receitas
       FROM clientes c
       {$where}
      ORDER BY (c.id = {$destaque}) DESC, c.nome_razao_social COLLATE NOCASE ASC
      LIMIT {$porPagina} OFFSET {$offset}",
    $params
);

function link_clientes(int $pagina, string $busca): string
{
    $q = ['pagina' => $pagina];
    if ($busca !== '') {
        $q['q'] = $busca;
    }
    return 'clientes.php?' . http_build_query($q);
}

include __DIR__ . '/layout.php';
?>

<?php if ($mensagem): ?>
    <div class="alert alert-success"><?= h($mensagem) ?></div>
<?php endif; ?>
<?php if ($erro !== ''): ?>
    <div class="alert alert-danger"><?= h($erro) ?></div>
<?php endif; ?>

<?php if ($form !== null): ?>
<div class="card">
    <div class="card-header"><?= $editarId > 0 ? 'Editar cliente' : 'Novo cliente' ?></div>
    <div class="card-body">
        <form method="post" class="row g-3" autocomplete="off">
            <?= csrf_field() ?>
            <?php foreach ($campos as $campo => [$rotulo, $tipo, $largura]): ?>
                <div class="col-md-<?= $largura ?>">
                    <label class="form-label" for="<?= $campo ?>"><?= $rotulo ?></label>
                    <input type="<?= $tipo ?>" class="form-control" id="<?= $campo ?>" name="<?= $campo ?>" autocomplete="off"
                           value="<?= esc($form[$campo] ?? '') ?>" <?= $campo === 'nome_razao_social' ? 'required autofocus' : '' ?>>
                </div>
            <?php endforeach; ?>
            <div class="col-12 d-flex gap-2">
                <button type="submit" class="btn btn-gold">Salvar</button>
                <a href="clientes.php" class="btn btn-outline-secondary">Cancelar</a>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-body">
        <form method="get" action="clientes.php" class="row g-2 align-items-end">
            <div class="col-12 col-md-9">
                <label for="q" class="form-label small fw-bold text-muted mb-1">Buscar por nome, telefone, e-mail ou cidade</label>
                <input type="search" class="form-control" id="q" name="q" value="<?= h($busca) ?>" placeholder="Ex.: Fernanda, Guarapari...">
            </div>
            <div class="col-12 col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-gold flex-grow-1">Buscar</button>
                <?php if ($busca !== ''): ?>
                    <a href="clientes.php" class="btn btn-outline-secondary">Limpar</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <div>
            <strong>Clientes</strong>
            <span class="badge text-bg-light border ms-2"><?= $totalLinhas ?> cliente(s)</span>
        </div>
        <a class="btn btn-sm btn-gold" href="clientes.php?novo=1">
            <i class="bi bi-plus-lg"></i> Novo cliente
        </a>
    </div>

    <div class="table-responsive">
        <table class="table table-striped table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Cliente</th><th>Contato</th><th>Cidade</th><th>Como conheceu</th>
                    <th class="text-center">Receitas</th><th class="text-end">Total</th><th class="text-end">Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$clientes): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">Nenhum cliente encontrado.</td></tr>
                <?php endif; ?>
                <?php foreach ($clientes as $c): ?>
                    <tr class="<?= (int) $c['id'] === $destaque ? 'table-warning' : '' ?>">
                        <td class="fw-semibold"><?= h((string) $c['nome_razao_social']) ?></td>
                        <td>
                            <div class="small"><?= h((string) $c['telefone']) ?></div>
                            <div class="small text-muted"><?= h((string) $c['email']) ?></div>
                        </td>
                        <td class="small text-muted"><?= h((string) $c['cidade']) ?></td>
                        <td class="small text-muted"><?= h((string) $c['origem']) ?></td>
                        <td class="text-center"><span class="badge rounded-pill text-bg-light border"><?= (int) $c['qtd_receitas'] ?></span></td>
                        <td class="text-end text-nowrap"><?= h(formatMoney((float) $c['total_receitas'])) ?></td>
                        <td class="text-end text-nowrap">
                            <a class="btn btn-sm btn-outline-primary" href="clientes.php?editar=<?= (int) $c['id'] ?>">
                                <i class="bi bi-pencil"></i> Editar
                            </a>
                            <form method="post" action="clientes.php" class="d-inline"
                                  onsubmit="return confirm('Excluir este cliente?')">
                                <?= csrf_field() ?>
                                <input type="hidden" name="acao" value="excluir">
                                <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger">
                                    <i class="bi bi-trash"></i> Excluir
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($paginas > 1): ?>
    <nav class="mt-3" aria-label="Paginação dos clientes">
        <ul class="pagination justify-content-center flex-wrap mb-2">
            <li class="page-item <?= $pagina <= 1 ? 'disabled' : '' ?>">
                <a class="page-link" href="<?= h(link_clientes(max(1, $pagina - 1), $busca)) ?>">Anterior</a>
            </li>
            <?php for ($n = max(1, $pagina - 2); $n <= min($paginas, $pagina + 2); $n++): ?>
                <li class="page-item <?= $n === $pagina ? 'active' : '' ?>">
                    <a class="page-link" href="<?= h(link_clientes($n, $busca)) ?>"><?= $n ?></a>
                </li>
            <?php endfor; ?>
            <li class="page-item <?= $pagina >= $paginas ? 'disabled' : '' ?>">
                <a class="page-link" href="<?= h(link_clientes(min($paginas, $pagina + 1), $busca)) ?>">Próxima</a>
            </li>
        </ul>
        <div class="text-center small text-muted">Página <?= $pagina ?> de <?= $paginas ?></div>
    </nav>
<?php endif; ?>

</div><!-- page-content -->

<footer>
    Sintony Music - Sistema de Gestão Financeira e Contábil
    | Apresentações Musicais
</footer>

</div><!-- main -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>