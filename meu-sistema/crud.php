<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

$tabelas = require __DIR__ . '/crud_config.php';

// Normaliza o parâmetro recebido pela URL e remove pontos acidentais no final.
$tabela = isset($_GET['t']) && is_string($_GET['t'])
    ? trim($_GET['t'])
    : 'servicos';
$tabela = rtrim($tabela, '.');

if (!isset($tabelas[$tabela])) {
    http_response_code(404);
    exit('Cadastro não encontrado.');
}

$cfg     = $tabelas[$tabela];
$titulo  = $cfg['titulo'] . ' - Sintony Music';
$menu    = $cfg['menu'];
$pdo     = db();
$urlBase = 'crud.php?t=' . urlencode($tabela);

// Colunas realmente existentes no banco (SQLite)
$tabelaOk     = tabela_existe($tabela);
$colunasBanco = $tabelaOk ? colunas_tabela($tabela) : [];
$camposBanco  = array_values(array_filter(
    array_keys($cfg['campos']),
    fn(string $c): bool => in_array($c, $colunasBanco, true)
));

// Listas suspensas (campos "ref")
$refs = [];
foreach ($camposBanco as $c) {
    if (($cfg['campos'][$c]['tipo'] ?? '') === 'ref') {
        try {
            $refs[$c] = array_column(query($cfg['campos'][$c]['ref_sql']), 'rotulo', 'id');
        } catch (Throwable $e) {
            $refs[$c] = [];
        }
    }
}

/** HTML (já escapado) de uma célula da listagem. */
function crud_celula(string $campo, array $def, array $linha, array $refs): string
{
    $v    = $linha[$campo] ?? null;
    $tipo = $def['tipo'] ?? 'text';

    if ($v === null || $v === '') {
        return '<span class="text-muted">—</span>';
    }

    switch ($tipo) {
        case 'money':
            return esc(formatMoney((float) $v));
        case 'date':
            return esc(formatDate((string) $v));
        case 'ref':
            return esc($refs[$campo][$v] ?? ('#' . $v));
        case 'textarea':
            return esc(mb_strimwidth((string) $v, 0, 60, '…'));
        case 'select':
            $rotulo = $def['opcoes'][(string) $v] ?? (string) $v;
            if (in_array($campo, ['ativo', 'status', 'situacao'], true)) {
                $ativo = in_array((string) $v, ['1', 'ativo'], true);
                return '<span class="badge ' . ($ativo ? 'bg-success' : 'bg-secondary') . '">'
                    . esc($rotulo) . '</span>';
            }
            return esc($rotulo);
        default:
            return esc($v);
    }
}

$erro     = '';
$registro = [];
$editando = false;

// ----------------------------------------------------------------------------
// POST: salvar / excluir
// ----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $tabelaOk) {
    $acao = (string) ($_POST['acao'] ?? 'salvar');
    $id   = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: null;

    try {
        if (!csrf_check($_POST['_csrf'] ?? null)) {
            throw new RuntimeException('Sessão expirada. Recarregue a página e tente novamente.');
        }

        if ($acao === 'excluir') {
            if (!$id) {
                throw new RuntimeException('Registro inválido.');
            }

            try {
                $pdo->prepare("DELETE FROM \"$tabela\" WHERE id = ?")->execute([$id]);
            } catch (PDOException $e) {
                throw new RuntimeException('Não foi possível excluir: o registro está sendo utilizado em outro cadastro.');
            }

            flash('ok', 'Registro excluído com sucesso!');
            redirect($urlBase);
        }

        // ---- salvar ----
        if (!$camposBanco) {
            throw new RuntimeException('Nenhuma coluna compatível foi encontrada na tabela.');
        }

        // Registro atual (ao editar): permite manter valores antigos em listas suspensas
        $atual = [];
        if ($id) {
            $stAtual = $pdo->prepare("SELECT * FROM \"$tabela\" WHERE id = ?");
            $stAtual->execute([$id]);
            $atual = $stAtual->fetch() ?: [];
        }

        $dados = [];

        foreach ($camposBanco as $campo) {
            $def   = $cfg['campos'][$campo];
            $tipo  = $def['tipo'];
            $bruto = trim((string) ($_POST[$campo] ?? ''));

            if ($bruto === '') {
                if (!empty($def['obrigatorio'])) {
                    throw new RuntimeException('Preencha o campo ' . $def['label'] . '.');
                }
                if (array_key_exists('padrao', $def)) {
                    $dados[$campo] = $def['padrao'];
                } elseif ($id) {
                    $dados[$campo] = null;   // ao editar, permite limpar o campo
                }
                // ao inserir sem padrão: a coluna fica de fora e vale o DEFAULT do banco
                continue;
            }

            switch ($tipo) {
                case 'money':
                case 'number':
                    $n = numero_ou_null($bruto);
                    if ($n === null || $n < 0) {
                        throw new RuntimeException('Informe um valor numérico válido em ' . $def['label'] . '.');
                    }
                    $dados[$campo] = $n;
                    break;

                case 'email':
                    if (!filter_var($bruto, FILTER_VALIDATE_EMAIL)) {
                        throw new RuntimeException('E-mail inválido.');
                    }
                    $dados[$campo] = $bruto;
                    break;

                              case 'date':
                    $dt = DateTime::createFromFormat('Y-m-d', $bruto);
                    if (!$dt || $dt->format('Y-m-d') !== $bruto) {
                        throw new RuntimeException('Data inválida em ' . $def['label'] . '.');
                    }
                    $dados[$campo] = $bruto;
                    break;

                case 'select':
                    $valorAntigo = $id && isset($atual[$campo]) && (string) $atual[$campo] === $bruto;
                    if (!array_key_exists($bruto, $def['opcoes']) && !$valorAntigo) {
                        throw new RuntimeException('Opção inválida em ' . $def['label'] . '.');
                    }
                    $dados[$campo] = $bruto;
                    break;

                case 'ref':
                    $rid = filter_var($bruto, FILTER_VALIDATE_INT);
                    if ($rid === false || !isset($refs[$campo][$rid])) {
                        throw new RuntimeException('Seleção inválida em ' . $def['label'] . '.');
                    }
                    $dados[$campo] = $rid;
                    break;

                default:
                    $dados[$campo] = $bruto;
            }
        }

        if (!$dados) {
            throw new RuntimeException('Preencha ao menos um campo.');
        }

        if ($id) {
            $partes = array_map(fn(string $c): string => "\"$c\" = ?", array_keys($dados));
            $sql    = "UPDATE \"$tabela\" SET " . implode(', ', $partes) . ' WHERE id = ?';
            $pdo->prepare($sql)->execute([...array_values($dados), $id]);
            flash('ok', 'Registro atualizado com sucesso!');
        } else {
            $cols = '"' . implode('", "', array_keys($dados)) . '"';
            $marc = implode(', ', array_fill(0, count($dados), '?'));
            $pdo->prepare("INSERT INTO \"$tabela\" ($cols) VALUES ($marc)")->execute(array_values($dados));
            flash('ok', 'Registro cadastrado com sucesso!');
        }

        // Post/Redirect/Get: F5 não duplica o cadastro
        redirect($urlBase);

    } catch (PDOException $e) {
        error_log('[CRUD ' . $tabela . '] ' . $e->getMessage());
        $msg = $e->getMessage();

        if (str_contains($msg, 'UNIQUE')) {
            $detalhe = 'já existe um registro com esse valor único.';
        } elseif (str_contains($msg, 'NOT NULL')) {
            $detalhe = 'campo obrigatório no banco sem valor (' . $msg . ')';
        } elseif (str_contains($msg, 'FOREIGN KEY')) {
            $detalhe = 'vínculo inválido (' . $msg . ')';
        } else {
            $detalhe = $msg;
        }

        $erro     = 'Não foi possível salvar: ' . $detalhe;
        $registro = $_POST;
        $editando = !empty($_POST['id']);
    } catch (Throwable $e) {
        $erro     = $e->getMessage();
        $registro = $_POST;   // mantém o que foi digitado
        $editando = !empty($_POST['id']);
    }
}

// ----------------------------------------------------------------------------
// GET: editar
// ----------------------------------------------------------------------------
if ($erro === '' && $tabelaOk && isset($_GET['editar'])) {
    $idEd = filter_input(INPUT_GET, 'editar', FILTER_VALIDATE_INT);

    if ($idEd) {
        $stmt     = $pdo->prepare("SELECT * FROM \"$tabela\" WHERE id = ?");
        $stmt->execute([$idEd]);
        $registro = $stmt->fetch() ?: [];
        $editando = !empty($registro);
    }
}

// ----------------------------------------------------------------------------
// Listagem com busca e paginação
// ----------------------------------------------------------------------------
$q          = trim((string) ($_GET['q'] ?? ''));
$pagina     = max(1, (int) ($_GET['p'] ?? 1));
$porPagina  = 20;
$registros  = [];
$total      = 0;
$paginas    = 1;

if ($tabelaOk) {
    $where  = '';
    $params = [];
    $colBusca = array_values(array_intersect($cfg['busca'] ?? [], $colunasBanco));

    if ($q !== '' && $colBusca) {
        $where  = 'WHERE ' . implode(' OR ', array_map(fn(string $c): string => "\"$c\" LIKE ?", $colBusca));
        $params = array_fill(0, count($colBusca), '%' . $q . '%');
    }

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM \"$tabela\" $where");
    $stmt->execute($params);
    $total   = (int) $stmt->fetchColumn();
    $paginas = max(1, (int) ceil($total / $porPagina));
    $pagina  = min($pagina, $paginas);

    $ordem = in_array($cfg['ordem'] ?? '', ['codigo ASC'], true) && in_array('codigo', $colunasBanco, true)
        ? 'codigo ASC' : 'id DESC';

    $stmt = $pdo->prepare(
        "SELECT * FROM \"$tabela\" $where ORDER BY $ordem LIMIT $porPagina OFFSET " . (($pagina - 1) * $porPagina)
    );
    $stmt->execute($params);
    $registros = $stmt->fetchAll();
}

$mensagem      = get_flash('ok');
$colunasLista  = array_values(array_filter(
    $cfg['colunas'],
    fn(string $c): bool => in_array($c, $camposBanco, true)
));
$urlPagina = fn(int $p): string => $urlBase . '&p=' . $p . ($q !== '' ? '&q=' . urlencode($q) : '');

include __DIR__ . '/layout.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4><?= esc($cfg['titulo']) ?></h4>
        <small class="text-muted">Gerenciamento de <?= esc(mb_strtolower($cfg['titulo'])) ?></small>
    </div>
    <span class="badge bg-dark"><?= $total ?> registro(s)</span>
</div>

<?php if ($mensagem): ?>
    <div class="alert alert-success alert-dismissible fade show">
        <?= esc($mensagem) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<?php if ($erro): ?>
    <div class="alert alert-danger"><?= esc($erro) ?></div>
<?php endif; ?>

<?php if (!$tabelaOk): ?>
    <div class="alert alert-warning">
        A tabela <code><?= esc($tabela) ?></code> ainda não existe no banco. Execute o <code>setup.php</code>.
    </div>
<?php else: ?>

<div class="card">
    <div class="card-header">
        <i class="bi bi-pencil-square"></i>
        <?= $editando ? 'Editar registro' : 'Novo cadastro' ?>
    </div>
    <div class="card-body">
        <form method="post" action="<?= esc($urlBase) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="acao" value="salvar">
            <input type="hidden" name="id" value="<?= esc($registro['id'] ?? '') ?>">

            <div class="row g-3">
                <?php foreach ($camposBanco as $campo): ?>
                    <?php
                    $def   = $cfg['campos'][$campo];
                    $valor = $registro[$campo] ?? ($editando ? '' : ($def['padrao'] ?? ''));
                    $col   = (int) ($def['largura'] ?? 6);
                    ?>
                    <div class="col-md-<?= $col ?>">
                        <label class="form-label" for="f_<?= esc($campo) ?>">
                            <?= esc($def['label']) ?>
                            <?php if (!empty($def['obrigatorio'])): ?><span class="text-danger">*</span><?php endif; ?>
                        </label>

                        <?php if ($def['tipo'] === 'textarea'): ?>
                            <textarea id="f_<?= esc($campo) ?>" name="<?= esc($campo) ?>"
                                      class="form-control" rows="3"><?= esc($valor) ?></textarea>

                        <?php elseif ($def['tipo'] === 'select'): ?>
                            <?php
                            // Se o registro tem um valor antigo fora da lista, mantém como opção
                            $opcoes = $def['opcoes'];
                            if ($valor !== '' && $valor !== null && !array_key_exists((string) $valor, $opcoes)) {
                                $opcoes = [(string) $valor => (string) $valor] + $opcoes;
                            }
                            ?>
                            <select id="f_<?= esc($campo) ?>" name="<?= esc($campo) ?>" class="form-select">
                                <?php foreach ($opcoes as $op => $rotulo): ?>
                                    <option value="<?= esc($op) ?>" <?= (string) $valor === (string) $op ? 'selected' : '' ?>>
                                        <?= esc($rotulo) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                        <?php elseif ($def['tipo'] === 'ref'): ?>
                            <select id="f_<?= esc($campo) ?>" name="<?= esc($campo) ?>" class="form-select">
                                <option value="">— selecione —</option>
                                <?php foreach ($refs[$campo] as $rid => $rotulo): ?>
                                    <option value="<?= (int) $rid ?>" <?= (string) $valor === (string) $rid ? 'selected' : '' ?>>
                                        <?= esc($rotulo) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                        <?php else: ?>
                            <?php
                            $tipoInput = match ($def['tipo']) {
                                'money', 'number' => 'number',
                                'email'           => 'email',
                                'date'            => 'date',
                                default           => 'text',
                            };
                            $step = $def['tipo'] === 'money' ? '0.01' : ($def['step'] ?? 'any');
                            ?>
                            <input id="f_<?= esc($campo) ?>" type="<?= $tipoInput ?>" name="<?= esc($campo) ?>"
                                   class="form-control" value="<?= esc($valor) ?>"
                                   <?= !empty($def['obrigatorio']) ? 'required' : '' ?>
                                   <?= $tipoInput === 'number' ? 'step="' . esc($step) . '" min="0"' : '' ?>>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="mt-4 d-flex gap-2">
                <button type="submit" class="btn btn-gold">
                    <i class="bi bi-check-circle"></i>
                    <?= $editando ? 'Atualizar' : 'Salvar cadastro' ?>
                </button>
                <?php if ($editando): ?>
                    <a href="<?= esc($urlBase) ?>" class="btn btn-outline-secondary">Cancelar</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<div class="card mt-4">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span><i class="bi bi-list-ul"></i> Registros cadastrados</span>

        <form method="get" class="d-flex gap-2">
            <input type="hidden" name="t" value="<?= esc($tabela) ?>">
            <input type="search" name="q" value="<?= esc($q) ?>" class="form-control form-control-sm"
                   placeholder="Buscar...">
            <button class="btn btn-sm btn-outline-dark"><i class="bi bi-search"></i></button>
            <?php if ($q !== ''): ?>
                <a href="<?= esc($urlBase) ?>" class="btn btn-sm btn-outline-secondary">Limpar</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>ID</th>
                        <?php foreach ($colunasLista as $coluna): ?>
                            <th><?= esc($cfg['campos'][$coluna]['label']) ?></th>
                        <?php endforeach; ?>
                        <th class="text-end">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$registros): ?>
                        <tr>
                            <td colspan="<?= count($colunasLista) + 2 ?>" class="text-center text-muted py-4">
                                Nenhum registro encontrado.
                            </td>
                        </tr>
                    <?php endif; ?>

                    <?php foreach ($registros as $linha): ?>
                        <tr>
                            <td><?= (int) $linha['id'] ?></td>
                            <?php foreach ($colunasLista as $coluna): ?>
                                <td><?= crud_celula($coluna, $cfg['campos'][$coluna], $linha, $refs) ?></td>
                            <?php endforeach; ?>
                            <td class="text-end text-nowrap">
                                <a href="<?= esc($urlBase) ?>&editar=<?= (int) $linha['id'] ?>"
                                   class="btn btn-sm btn-outline-primary" title="Editar">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <form method="post" action="<?= esc($urlBase) ?>" class="d-inline"
                                      onsubmit="return confirm('Deseja realmente excluir este registro?')">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="acao" value="excluir">
                                    <input type="hidden" name="id" value="<?= (int) $linha['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Excluir">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($paginas > 1): ?>
            <nav>
                <ul class="pagination pagination-sm justify-content-center mb-0">
                    <li class="page-item <?= $pagina <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= esc($urlPagina(max(1, $pagina - 1))) ?>">Anterior</a>
                    </li>
                    <li class="page-item disabled">
                        <span class="page-link">Página <?= $pagina ?> de <?= $paginas ?></span>
                    </li>
                    <li class="page-item <?= $pagina >= $paginas ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= esc($urlPagina(min($paginas, $pagina + 1))) ?>">Próxima</a>
                    </li>
                </ul>
            </nav>
        <?php endif; ?>
    </div>
</div>

<?php endif; ?>

<?php include __DIR__ . '/layout_end.php'; ?>