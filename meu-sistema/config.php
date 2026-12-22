<?php
declare(strict_types=1);

// ----------------------------------------------------------------------------
// Diretórios e URL base
// ----------------------------------------------------------------------------
define('APP_ROOT', __DIR__);
define('APP_URL', '');
define('UPLOAD_DIR', APP_ROOT . '/uploads');
define('DB_PATH', APP_ROOT . '/database/sintony.sqlite');

if (!is_dir(APP_ROOT . '/database')) {
    mkdir(APP_ROOT . '/database', 0777, true);
}

if (!is_dir(UPLOAD_DIR)) {
    mkdir(UPLOAD_DIR, 0777, true);
}

// ----------------------------------------------------------------------------
// Sessão: mantém os parâmetros definidos pela hospedagem.
// ----------------------------------------------------------------------------
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// ----------------------------------------------------------------------------
// Conexão PDO
// ----------------------------------------------------------------------------
try {
    $pdo = new PDO('sqlite:' . DB_PATH);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON;');
    $pdo->exec('PRAGMA journal_mode = WAL;');
} catch (PDOException $e) {
    http_response_code(500);
    die('Erro ao conectar ao banco de dados: ' . $e->getMessage());
}

// ----------------------------------------------------------------------------
// Tabela de autenticação
// ----------------------------------------------------------------------------
$pdo->exec("
    CREATE TABLE IF NOT EXISTS usuarios (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        usuario TEXT NOT NULL UNIQUE,
        senha TEXT NOT NULL,
        criado_em TEXT
    )");

// Criar administrador inicial somente se ainda não existir
$stmt = $pdo->prepare('SELECT id FROM usuarios WHERE usuario = ?');
$stmt->execute(['admin']);

if (!$stmt->fetch()) {
    $senhaHash = password_hash('Sintony@2026!', PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("INSERT INTO usuarios (usuario, senha, criado_em) VALUES (?, ?, ?)");
    $stmt->execute(['admin', $senhaHash, date('Y-m-d H:i:s')]);
}

// ----------------------------------------------------------------------------
// Função de redirecionamento exclusiva da Sintony Music
// ----------------------------------------------------------------------------
if (!function_exists('sintony_redirect')) {
    function sintony_redirect(string $url): void
    {
        $url = ltrim($url, '/');
        header('Location: ' . APP_URL . $url, true, 302);
        exit;
    }
}

// ----------------------------------------------------------------------------
// Funções auxiliares
// ----------------------------------------------------------------------------
if (!function_exists('dd')) {
    function dd($var): void
    {
        echo '<pre>';
        var_dump($var);
        echo '</pre>';
        die;
    }
}

if (!function_exists('flash')) {
    function flash(string $key, $value): void
    {
        $_SESSION['flash'][$key] = $value;
    }
}

if (!function_exists('get_flash')) {
    function get_flash(string $key)
    {
        $v = $_SESSION['flash'][$key] ?? null;
        unset($_SESSION['flash'][$key]);
        return $v;
    }
}

if (!function_exists('formatMoney')) {
    function formatMoney(float $v): string
    {
        return 'R$ ' . number_format($v, 2, ',', '.');
    }
}

if (!function_exists('parseMoney')) {
    function parseMoney(string $v): float
    {
        $v = str_replace(['R$', ' ', '.'], ['', '', ''], $v);
        $v = str_replace(',', '.', $v);
        return (float) $v;
    }
}

if (!function_exists('formatDate')) {
    function formatDate(?string $d): string
    {
        if (!$d) {
            return '';
        }
        try {
            return (new DateTime($d))->format('d/m/Y');
        } catch (Exception $e) {
            return $d;
        }
    }
}

if (!function_exists('parseDate')) {
    function parseDate(?string $d): ?string
    {
        if (!$d) {
            return null;
        }
        $dt = DateTime::createFromFormat('d/m/Y', $d);
        return $dt ? $dt->format('Y-m-d') : null;
    }
}

if (!function_exists('h')) {
    function h(?string $s): string
    {
        return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('db')) {
    function db(): PDO
    {
        global $pdo;
        return $pdo;
    }
}

if (!function_exists('query')) {
    function query(string $sql, array $params = []): array
    {
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}

if (!function_exists('execute')) {
    function execute(string $sql, array $params = []): bool
    {
        $stmt = db()->prepare($sql);
        return $stmt->execute($params);
    }
}

if (!function_exists('lastId')) {
    function lastId(string $table, string $column = 'id'): int
    {
        return (int) db()->lastInsertId();
    }
}

if (!function_exists('empresa')) {
    function empresa(): array
    {
        $row = query('SELECT * FROM empresa LIMIT 1');
        return $row[0] ?? [];
    }
}

// ----------------------------------------------------------------------------
// Proteção das páginas internas
// ----------------------------------------------------------------------------
$paginaAtual = basename($_SERVER['SCRIPT_NAME'] ?? '');
$paginasPublicas = ['login.php', 'logout.php'];

if (
    PHP_SAPI !== 'cli' &&
    !in_array($paginaAtual, $paginasPublicas, true) &&
    empty($_SESSION['admin_id'])
) {
    sintony_redirect('login.php');
}
