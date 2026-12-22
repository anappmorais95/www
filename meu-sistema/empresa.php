<?php
require __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

$titulo = 'Dados da Empresa';
$menu = 'empresa';

$mensagem = '';
$tipoMensagem = 'success';

// Busca os dados cadastrados
$dados = query('SELECT * FROM empresa LIMIT 1');
$empresaAtual = $dados[0] ?? ['nome' => 'Sintony Music'];

if (empty($_SESSION['csrf_empresa'])) {
    $_SESSION['csrf_empresa'] = bin2hex(random_bytes(32));
}

// Salvar cadastro
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['csrf_empresa'], $token)) {
        $mensagem = 'Sessão inválida. Atualize a página e tente novamente.';
        $tipoMensagem = 'danger';
    } else {

        $campos = [
            'nome' => trim($_POST['nome'] ?? ''),
            'cnpj' => trim($_POST['cnpj'] ?? ''),
            'endereco' => trim($_POST['endereco'] ?? ''),
            'cidade' => trim($_POST['cidade'] ?? ''),
            'estado' => strtoupper(trim($_POST['estado'] ?? '')),
            'cep' => trim($_POST['cep'] ?? ''),
            'telefone' => trim($_POST['telefone'] ?? ''),
            'email' => trim($_POST['email'] ?? '')
        ];

        if ($campos['nome'] === '') {
            $mensagem = 'Informe o nome da empresa.';
            $tipoMensagem = 'danger';
        } elseif ($campos['email'] !== '' && !filter_var($campos['email'], FILTER_VALIDATE_EMAIL)) {
            $mensagem = 'Informe um endereço de e-mail válido.';
            $tipoMensagem = 'danger';
        } else {
            try {
                if (!empty($empresaAtual['id'])) {
                    $sql = 'UPDATE empresa SET
                        nome = :nome,
                        cnpj = :cnpj,
                        endereco = :endereco,
                        cidade = :cidade,
                        estado = :estado,
                        cep = :cep,
                        telefone = :telefone,
                        email = :email
                        WHERE id = :id';

                    execute($sql, $campos + ['id' => $empresaAtual['id']]);
                } else {
                    $sql = 'INSERT INTO empresa
                        (nome, cnpj, endereco, cidade, estado, cep, telefone, email)
                        VALUES
                        (:nome, :cnpj, :endereco, :cidade, :estado, :cep, :telefone, :email)';

                    execute($sql, $campos);
                }

                flash('sucesso', 'Dados da empresa salvos com sucesso!');
                redirect('empresa.php');

            } catch (PDOException $e) {
                error_log($e->getMessage());
                $mensagem = 'Erro ao salvar os dados da empresa.';
                $tipoMensagem = 'danger';
            }
        }

        // Mantém no formulário o que foi digitado
        $empresaAtual = $campos + $empresaAtual;
    }
}

$aviso = get_flash('sucesso');

include __DIR__ . '/layout.php';
?>

<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="mb-1">Dados da Empresa</h4>
            <p class="text-muted mb-0">
                Cadastre e mantenha atualizadas as informações da empresa.
            </p>
        </div>
        <span class="badge text-bg-dark">
            <i class="bi bi-building"></i> Cadastro empresarial
        </span>
    </div>

    <?php if ($aviso): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="bi bi-check-circle"></i>
            <?= h($aviso) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($mensagem): ?>
        <div class="alert alert-<?= h($tipoMensagem) ?> alert-dismissible fade show">
            <?= h($mensagem) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <form method="POST" action="empresa.php">

        <input type="hidden" name="csrf_token"
               value="<?= h($_SESSION['csrf_empresa']) ?>">

        <div class="card">
            <div class="card-header">
                <i class="bi bi-card-text"></i> Identificação da Empresa
            </div>

            <div class="card-body">
                <div class="row g-3">

                    <div class="col-md-8">
                        <label class="form-label">Nome / Razão Social *</label>
                        <input type="text" name="nome" class="form-control"
                               value="<?= h($empresaAtual['nome'] ?? '') ?>"
                               maxlength="200" required>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">CNPJ</label>
                        <input type="text" name="cnpj" class="form-control"
                               value="<?= h($empresaAtual['cnpj'] ?? '') ?>"
                               maxlength="30">
                    </div>

                    <div class="col-md-8">
                        <label class="form-label">Endereço</label>
                        <input type="text" name="endereco" class="form-control"
                               value="<?= h($empresaAtual['endereco'] ?? '') ?>"
                               maxlength="255">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Cidade</label>
                        <input type="text" name="cidade" class="form-control"
                               value="<?= h($empresaAtual['cidade'] ?? '') ?>"
                               maxlength="100">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">Estado (UF)</label>
                        <input type="text" name="estado" class="form-control"
                               value="<?= h($empresaAtual['estado'] ?? '') ?>"
                               maxlength="2">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">CEP</label>
                        <input type="text" name="cep" class="form-control"
                               value="<?= h($empresaAtual['cep'] ?? '') ?>"
                               maxlength="15">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">Telefone</label>
                        <input type="text" name="telefone" class="form-control"
                               value="<?= h($empresaAtual['telefone'] ?? '') ?>"
                               maxlength="30">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">E-mail</label>
                        <input type="email" name="email" class="form-control"
                               value="<?= h($empresaAtual['email'] ?? '') ?>"
                               maxlength="150">
                    </div>

                </div>
            </div>
        </div>

        <div class="d-flex justify-content-end gap-2 mt-3">
            <a href="index.php" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Voltar
            </a>

            <button type="submit" class="btn btn-gold">
                <i class="bi bi-save"></i> Salvar Dados
            </button>
        </div>

    </form>

</div>

</div><!-- Fim do page-content -->

<footer>
    Sintony Music - Sistema de Gestão Financeira e Contábil
    | Apresentações Musicais
</footer>

</div><!-- Fim do main -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>