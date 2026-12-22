<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

// Já logado: vai direto para o painel
if (!empty($_SESSION['admin_id'])) {
    sintony_redirect('index.php');
}

$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usuario = trim((string) ($_POST['usuario'] ?? ''));
    $senha = (string) ($_POST['senha'] ?? '');

    if ($usuario === '' || $senha === '') {
        $erro = 'Informe usuário e senha.';
    } else {
        $linhas = query('SELECT id, usuario, senha FROM usuarios WHERE usuario = ?', [$usuario]);
        $u = $linhas[0] ?? null;

        if ($u === null || !password_verify($senha, (string) $u['senha'])) {
            $erro = 'Usuário ou senha inválidos.';
        } else {
            $_SESSION['admin_id'] = (int) $u['id'];
            $_SESSION['admin_usuario'] = (string) $u['usuario'];
            session_write_close();
            sintony_redirect('index.php');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Entrar - Sintony Music</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body { background: #1a1a1a; }
        .login-card { max-width: 380px; border-radius: 12px; }
        .brand { color: #d4af37; font-weight: 700; letter-spacing: 1px; }
        .btn-gold { background: #d4af37; color: #1a1a1a; font-weight: 600; border: none; }
        .btn-gold:hover { background: #c19b2e; color: #fff; }
    </style>
</head>
<body class="d-flex align-items-center min-vh-100">
<div class="container">
    <div class="card login-card shadow mx-auto">
        <div class="card-body p-4">
            <h4 class="brand text-center mb-1">Sintony Music</h4>
            <p class="text-center text-muted small mb-4">Acesso ao sistema de gestão</p>

            <?php if ($erro !== ''): ?>
                <div class="alert alert-danger py-2"><?= h($erro) ?></div>
            <?php endif; ?>

            <form method="post" autocomplete="off">
                <div class="mb-3">
                    <label for="usuario" class="form-label">Usuário</label>
                    <input type="text" class="form-control" id="usuario" name="usuario"
                           value="<?= h($_POST['usuario'] ?? '') ?>" required autofocus>
                </div>
                <div class="mb-3">
                    <label for="senha" class="form-label">Senha</label>
                    <div class="input-group">
                        <input type="password" class="form-control" id="senha" name="senha" required>
                        <button type="button" class="btn btn-outline-secondary" id="verSenha"
                                aria-label="Mostrar senha">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>
                <button type="submit" class="btn btn-gold w-100">Entrar</button>
            </form>
        </div>
    </div>
</div>
<script>
    const botao = document.getElementById('verSenha');
    const campo = document.getElementById('senha');

    botao.addEventListener('click', () => {
        const mostrar = campo.type === 'password';
        campo.type = mostrar ? 'text' : 'password';
        botao.innerHTML = mostrar ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>';
        botao.setAttribute('aria-label', mostrar ? 'Ocultar senha' : 'Mostrar senha');
    });
</script>
</body>
</html>
