<?php
$titulo = $titulo ?? 'Sintony Music - Gestão';
$menu = $menu ?? '';
$usuarioLogado = $_SESSION['admin_usuario'] ?? 'Administrador';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8') ?></title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

<style>
:root {
    --sintony-black: #1a1a1a;
    --sintony-gold: #d4af37;
}

body {
    background: #f4f4f4;
    font-family: 'Segoe UI', sans-serif;
    color: #212529;
}

.sidebar {
    position: fixed;
    top: 0;
    left: 0;
    height: 100vh;
    width: 250px;
    background: linear-gradient(180deg, #1a1a1a, #000);
    color: #fff;
    overflow-y: auto;
    transition: all .3s;
    z-index: 1000;
}

.sidebar .brand {
    padding: 1.5rem 1rem;
    border-bottom: 1px solid #333;
    text-align: center;
}

.sidebar .brand h5 {
    color: var(--sintony-gold);
    margin: 0;
    font-weight: 700;
    letter-spacing: 1px;
}

.sidebar .nav-link {
    color: #ccc;
    padding: .65rem 1rem;
    font-size: .9rem;
    display: flex;
    align-items: center;
    gap: .6rem;
}

.sidebar .nav-link:hover,
.sidebar .nav-link.active {
    background: var(--sintony-gold);
    color: #1a1a1a;
    font-weight: 600;
}

.sidebar .menu-title {
    padding: .6rem 1rem;
    font-size: .75rem;
    text-transform: uppercase;
    letter-spacing: 1px;
    color: #888;
}

.main {
    margin-left: 250px;
    min-height: 100vh;
    display: flex;
    flex-direction: column;
}

.navbar-top {
    background: #fff;
    border-bottom: 2px solid var(--sintony-gold);
    padding: .75rem 1.5rem;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.page-content {
    padding: 1.5rem;
    flex: 1;
}

.card {
    border: none;
    border-radius: 10px;
    box-shadow: 0 2px 8px rgba(0,0,0,.08);
    margin-bottom: 1rem;
}

.card-header {
    background: #fff;
    border-bottom: 1px solid #eee;
    font-weight: 600;
}

.btn-gold {
    background: var(--sintony-gold);
    color: #1a1a1a;
    font-weight: 600;
    border: none;
}

.btn-gold:hover {
    background: #c19b2e;
    color: #fff;
}

footer {
    padding: .75rem 1.5rem;
    font-size: .8rem;
    color: #888;
    background: #fff;
    border-top: 1px solid #eee;
    text-align: center;
}

@media (max-width: 768px) {
    .sidebar {
        width: 0;
        overflow: hidden;
    }

    .sidebar.show {
        width: 250px;
    }

    .main {
        margin-left: 0;
    }

    .page-content {
        padding: 1rem;
    }
}
</style>
</head>

<body>

<div class="sidebar" id="sidebar">
    <div class="brand">
        <h5>Sintony Music</h5>
        <small style="color:#d4af37">Apresentações Musicais</small>
    </div>

    <div class="menu-title">Principal</div>
    <a class="nav-link <?= $menu === 'dashboard' ? 'active' : '' ?>" href="index.php">
        <i class="bi bi-speedometer2"></i> Dashboard
    </a>

    <div class="menu-title">Cadastros</div>
    <a class="nav-link <?= $menu === 'empresa' ? 'active' : '' ?>" href="empresa.php">
        <i class="bi bi-building"></i> Dados da Empresa
    </a>
    <a class="nav-link <?= $menu === 'servicos' ? 'active' : '' ?>" href="crud.php?t=servicos">
        <i class="bi bi-music-note-beamed"></i> Serviços
    </a>
    <a class="nav-link <?= $menu === 'clientes' ? 'active' : '' ?>" href="clientes.php">
        <i class="bi bi-people"></i> Clientes
    </a>
    <a class="nav-link <?= $menu === 'funcionarios' ? 'active' : '' ?>" href="crud.php?t=funcionarios">
        <i class="bi bi-person-badge"></i> Funcionários
    </a>
    <a class="nav-link <?= $menu === 'fornecedores' ? 'active' : '' ?>" href="crud.php?t=fornecedores">
        <i class="bi bi-truck"></i> Fornecedores
    </a>

    <div class="menu-title">Financeiro</div>
    <a class="nav-link <?= $menu === 'receitas' ? 'active' : '' ?>" href="receitas.php">
        <i class="bi bi-cash-coin"></i> Receitas
    </a>
    <a class="nav-link <?= $menu === 'despesas' ? 'active' : '' ?>" href="crud.php?t=despesas">
        <i class="bi bi-arrow-down-circle"></i> Despesas
    </a>
    <a class="nav-link <?= $menu === 'nf_entrada' ? 'active' : '' ?>" href="nf_entrada.php">
        <i class="bi bi-file-earmark-text"></i> Notas Fiscais de Entrada
    </a>

    <div class="menu-title">Patrimônio</div>
    <a class="nav-link <?= $menu === 'patrimonio' ? 'active' : '' ?>" href="crud.php?t=patrimonio">
        <i class="bi bi-gem"></i> Controle Patrimonial
    </a>

    <div class="menu-title">Contábil</div>
    <a class="nav-link <?= $menu === 'plano_contas' ? 'active' : '' ?>" href="crud.php?t=plano_contas">
        <i class="bi bi-layout-text-window-reverse"></i> Plano de Contas
    </a>
    <a class="nav-link <?= $menu === 'lancamentos' ? 'active' : '' ?>" href="lancamentos.php">
        <i class="bi bi-journal-text"></i> Lançamentos
    </a>

    <div class="menu-title">Relatórios</div>
    <a class="nav-link <?= $menu === 'balancete' ? 'active' : '' ?>" href="balancete.php">
        <i class="bi bi-bar-chart-steps"></i> Balancete
    </a>
    <a class="nav-link <?= $menu === 'dre' ? 'active' : '' ?>" href="dre.php">
        <i class="bi bi-graph-up"></i> DRE
    </a>
    <a class="nav-link <?= $menu === 'relatorios' ? 'active' : '' ?>" href="relatorios.php">
        <i class="bi bi-file-earmark-bar-graph"></i> Relatórios
    </a>
</div>

<div class="main">

    <div class="navbar-top">
        <div class="d-flex align-items-center gap-3">
            <button class="btn btn-sm btn-outline-dark d-md-none"
                    onclick="document.getElementById('sidebar').classList.toggle('show')">
                <i class="bi bi-list"></i>
            </button>

            <span class="fw-bold"><?= htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8') ?></span>
        </div>

        <div class="d-flex align-items-center gap-3">
            <span class="text-muted small">
                <i class="bi bi-person-circle"></i>
                <?= htmlspecialchars($usuarioLogado, ENT_QUOTES, 'UTF-8') ?>
            </span>
            <a href="logout.php" class="btn btn-sm btn-outline-danger">
                <i class="bi bi-box-arrow-right"></i> Sair
            </a>
        </div>
    </div>

    <div class="page-content">
<script>
// Campos de valor: aceitam vírgula na tela e enviam com ponto para o PHP
document.addEventListener('DOMContentLoaded', () => {
    const campos = document.querySelectorAll('input[type="number"][step="0.01"]');
    campos.forEach(c => {
        const inicial = c.value;
        c.type = 'text';
        c.inputMode = 'decimal';
        c.pattern = '[0-9.,]*';
        c.title = 'Use apenas números. Exemplo: 1.500,50';
        c.value = inicial.replace('.', ',');
    });
    document.addEventListener('submit', e => {
        campos.forEach(c => {
            if (c.form !== e.target) return;
            let v = c.value.trim();
            if (v.includes(',')) v = v.replace(/\./g, '').replace(',', '.');
            else if (/^\d{1,3}(\.\d{3})+$/.test(v)) v = v.replace(/\./g, '');
            c.value = v;
        });
    });
});
</script>
<script>
// Datas: mostra DD/MM/AAAA na tela e envia AAAA-MM-DD para o PHP
document.addEventListener('DOMContentLoaded', () => {
    const datas = document.querySelectorAll('input[type="date"]');
    datas.forEach(c => {
        const [a, m, d] = c.value.split('-');
        c.type = 'text';
        c.inputMode = 'numeric';
        c.maxLength = 10;
        c.placeholder = 'DD/MM/AAAA';
        c.pattern = '(0[1-9]|[12][0-9]|3[01])/(0[1-9]|1[0-2])/[0-9]{4}';
        c.title = 'Use o formato DD/MM/AAAA';
        c.value = d ? `${d}/${m}/${a}` : '';
        c.addEventListener('input', e => {
            if (e.inputType && e.inputType.startsWith('delete')) return;
            const n = c.value.replace(/\D/g, '').slice(0, 8);
            c.value = [n.slice(0, 2), n.slice(2, 4), n.slice(4)].filter(Boolean).join('/');
        });
    });
    document.addEventListener('submit', e => {
        datas.forEach(c => {
            const p = c.value.split('/');
            if (c.form === e.target && p.length === 3) c.value = `${p[2]}-${p[1]}-${p[0]}`;
        });
    });
});
</script>