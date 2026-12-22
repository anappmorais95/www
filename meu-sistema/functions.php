<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

// ----------------------------------------------------------------------------
// Helpers gerais (SQLite, CSRF, números)
// ----------------------------------------------------------------------------

if (!function_exists('esc')) {
    /** Escapa qualquer valor (int, null, string...) para HTML. */
    function esc(mixed $v): string
    {
        return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('tabela_existe')) {
    function tabela_existe(string $tabela): bool
    {
        $stmt = db()->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = ?");
        $stmt->execute([$tabela]);
        return (bool) $stmt->fetchColumn();
    }
}

if (!function_exists('colunas_tabela')) {
    /** Nomes das colunas de uma tabela. Use apenas com nomes de tabela confiáveis (lista fixa). */
    function colunas_tabela(string $tabela): array
    {
        if (!preg_match('/^[a-z_][a-z0-9_]*$/i', $tabela)) {
            return [];
        }
        return array_column(db()->query("PRAGMA table_info(\"$tabela\")")->fetchAll(), 'name');
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'];
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . esc(csrf_token()) . '">';
    }
}

if (!function_exists('csrf_check')) {
    function csrf_check(?string $token): bool
    {
        return is_string($token)
            && !empty($_SESSION['_csrf'])
            && hash_equals($_SESSION['_csrf'], $token);
    }
}

if (!function_exists('numero_ou_null')) {
    /** Aceita "1234.56", "1.234,56" ou "R$ 1.234,56". Retorna null se inválido. */
    function numero_ou_null(string $v): ?float
    {
        $v = trim(str_replace(['R$', ' '], '', $v));

        if ($v === '') {
            return null;
        }

        if (str_contains($v, ',')) {
            $v = str_replace('.', '', $v);
            $v = str_replace(',', '.', $v);
        }

        return is_numeric($v) ? (float) $v : null;
    }
}

// ----------------------------------------------------------------------------
// Lançamentos contábeis (partida dobrada)
// ----------------------------------------------------------------------------

/**
 * Registra um lançamento contábil equilibrado e devolve o ID do lançamento.
 * Valida em centavos (sem erro de ponto flutuante) e funciona dentro ou fora
 * de uma transação já aberta.
 */
function lancamentoContabil(array $data): int
{
    if (empty($data['itens']) || !is_array($data['itens'])) {
        throw new InvalidArgumentException('O lançamento precisa conter itens.');
    }

    $dataLanc = DateTime::createFromFormat('Y-m-d', (string) ($data['data'] ?? ''));
    if (!$dataLanc || $dataLanc->format('Y-m-d') !== $data['data']) {
        throw new InvalidArgumentException('Data do lançamento inválida.');
    }

    $totalDebito  = 0;
    $totalCredito = 0;

    foreach ($data['itens'] as $item) {
        if ((int) ($item['conta_id'] ?? 0) <= 0) {
            throw new InvalidArgumentException('Todos os itens precisam de uma conta.');
        }

        $deb  = (int) round(((float) ($item['debito'] ?? 0)) * 100);
        $cred = (int) round(((float) ($item['credito'] ?? 0)) * 100);

        if ($deb < 0 || $cred < 0) {
            throw new InvalidArgumentException('Valores negativos não são permitidos.');
        }
        if (($deb > 0) === ($cred > 0)) {
            throw new InvalidArgumentException('Cada item deve ter débito OU crédito (não ambos, nem zero).');
        }

        $totalDebito  += $deb;
        $totalCredito += $cred;
    }

    if ($totalDebito !== $totalCredito) {
        throw new Exception(
            'Lançamento contábil desequilibrado: Débitos R$ ' .
            number_format($totalDebito / 100, 2, ',', '.') .
            ' ≠ Créditos R$ ' .
            number_format($totalCredito / 100, 2, ',', '.')
        );
    }

    $pdo      = db();
    $iniciou  = !$pdo->inTransaction();

    if ($iniciou) {
        $pdo->beginTransaction();
    }

    try {
        $stmt = $pdo->prepare("
            INSERT INTO lancamentos_contabeis
            (data, historico, referencia_tabela, referencia_id, documento, usuario, criado_em)
            VALUES
            (:data, :historico, :referencia_tabela, :referencia_id, :documento, :usuario, :criado_em)
        ");

        $stmt->execute([
            ':data'              => $data['data'],
            ':historico'         => $data['historico'] ?? '',
            ':referencia_tabela' => $data['referencia_tabela'] ?? null,
            ':referencia_id'     => $data['referencia_id'] ?? null,
            ':documento'         => $data['documento'] ?? null,
            ':usuario'           => $_SESSION['admin_usuario'] ?? $_SESSION['usuario_nome'] ?? 'Sistema',
            ':criado_em'         => date('Y-m-d H:i:s'),
        ]);

        $lancamentoId = (int) $pdo->lastInsertId();

        $stmtItem = $pdo->prepare("
            INSERT INTO lancamento_itens
            (lancamento_id, conta_id, debito, credito, historico)
            VALUES
            (:lancamento_id, :conta_id, :debito, :credito, :historico)
        ");

        foreach ($data['itens'] as $item) {
            $stmtItem->execute([
                ':lancamento_id' => $lancamentoId,
                ':conta_id'      => (int) $item['conta_id'],
                ':debito'        => (float) ($item['debito'] ?? 0),
                ':credito'       => (float) ($item['credito'] ?? 0),
                ':historico'     => $item['historico'] ?? '',
            ]);
        }

        if ($iniciou) {
            $pdo->commit();
        }

        return $lancamentoId;

    } catch (Throwable $e) {
        if ($iniciou && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Estorna um lançamento existente (uma única vez; estornos não são estornáveis).
 */
function estornarLancamento(int $lancamentoId, string $justificativa, string $dataEstorno): int
{
    $origem = query('SELECT * FROM lancamentos_contabeis WHERE id = ?', [$lancamentoId])[0] ?? null;

    if (!$origem) {
        throw new Exception('Lançamento não encontrado.');
    }

    if (str_starts_with((string) ($origem['documento'] ?? ''), 'ESTORNO-')) {
        throw new Exception('Um estorno não pode ser estornado.');
    }

    if (query('SELECT id FROM lancamentos_contabeis WHERE documento = ?', ['ESTORNO-' . $lancamentoId])) {
        throw new Exception('Este lançamento já foi estornado.');
    }

    $itens = query('SELECT * FROM lancamento_itens WHERE lancamento_id = ?', [$lancamentoId]);

    if (!$itens) {
        throw new Exception('O lançamento não possui itens para estornar.');
    }

    $itensInversos = [];

    foreach ($itens as $i) {
        $itensInversos[] = [
            'conta_id'  => $i['conta_id'],
            'debito'    => (float) $i['credito'],
            'credito'   => (float) $i['debito'],
            'historico' => 'ESTORNO do lançamento #' . $lancamentoId .
                           ' - ' . $justificativa . ' | ' . ($i['historico'] ?? ''),
        ];
    }

    return lancamentoContabil([
        'data'              => $dataEstorno,
        'historico'         => 'Estorno de lançamento #' . $lancamentoId . ' - Justificativa: ' . $justificativa,
        'referencia_tabela' => 'lancamentos_contabeis',
        'referencia_id'     => $lancamentoId,
        'documento'         => 'ESTORNO-' . $lancamentoId,
        'itens'             => $itensInversos,
    ]);
}

// ----------------------------------------------------------------------------
// Saldo de conta contábil
// ----------------------------------------------------------------------------

function _saldoDeLinha(array $row): array
{
    $debito  = (float) $row['total_debito'];
    $credito = (float) $row['total_credito'];

    return [
        'total_debito'  => $debito,
        'total_credito' => $credito,
        'saldo_devedor' => max(0, $debito - $credito),
        'saldo_credor'  => max(0, $credito - $debito),
    ];
}

function saldoConta(int $contaId, ?string $ate = null): array
{
    $sql = "
        SELECT COALESCE(SUM(debito), 0) AS total_debito,
               COALESCE(SUM(credito), 0) AS total_credito
        FROM lancamento_itens li
        JOIN lancamentos_contabeis lc ON lc.id = li.lancamento_id
        WHERE li.conta_id = ?
    ";
    $params = [$contaId];

    if ($ate !== null) {
        $sql .= ' AND lc.data <= ?';
        $params[] = $ate;
    }

    return _saldoDeLinha(query($sql, $params)[0]);
}

function saldoContaPeriodo(int $contaId, string $de, string $ate): array
{
    $sql = "
        SELECT COALESCE(SUM(debito), 0) AS total_debito,
               COALESCE(SUM(credito), 0) AS total_credito
        FROM lancamento_itens li
        JOIN lancamentos_contabeis lc ON lc.id = li.lancamento_id
        WHERE li.conta_id = ?
          AND lc.data BETWEEN ? AND ?
    ";

    return _saldoDeLinha(query($sql, [$contaId, $de, $ate])[0]);
}

function contaNatureza(int $contaId): string
{
    $row = query('SELECT natureza FROM plano_contas WHERE id = ?', [$contaId])[0] ?? [];
    return $row['natureza'] ?? 'devedor';
}

// ----------------------------------------------------------------------------
// Plano de contas (estrutural: carregado automaticamente se a tabela estiver vazia)
// ----------------------------------------------------------------------------

function carregar_plano_contas(): void
{
    if (!tabela_existe('plano_contas')) {
        return;
    }

    if ((int) (query('SELECT COUNT(*) AS c FROM plano_contas')[0]['c'] ?? 0) > 0) {
        return;
    }

    $contas = [
        ['1.1.01', 'Caixa', 'Ativo', 'devedor'],
        ['1.1.02', 'Bancos', 'Ativo', 'devedor'],
        ['1.2.01', 'Contas a receber', 'Ativo', 'devedor'],
        ['1.3.01', 'Equipamentos e instrumentos musicais', 'Ativo', 'devedor'],
        ['1.3.02', 'Depreciação acumulada', 'Ativo', 'credor'],
        ['2.1.01', 'Fornecedores a pagar', 'Passivo', 'credor'],
        ['2.2.01', 'Obrigações tributárias', 'Passivo', 'credor'],
        ['3.1.01', 'Capital social', 'Patrimônio Líquido', 'credor'],
        ['3.2.01', 'Resultados acumulados', 'Patrimônio Líquido', 'credor'],
        ['4.1.01', 'Receitas com apresentações musicais', 'Receitas', 'credor'],
        ['5.1.01', 'Custos com músicos contratados', 'Custos', 'devedor'],
        ['6.1.01', 'Despesas operacionais', 'Despesas', 'devedor'],
        ['6.1.02', 'Despesas administrativas', 'Despesas', 'devedor'],
        ['6.1.03', 'Despesas comerciais', 'Despesas', 'devedor'],
        ['6.1.04', 'Despesas financeiras', 'Despesas', 'devedor'],
        ['6.1.05', 'Despesas tributárias', 'Despesas', 'devedor'],
    ];

    foreach ($contas as $c) {
        execute('INSERT INTO plano_contas (codigo, nome, tipo, natureza) VALUES (?,?,?,?)', $c);
    }
}

carregar_plano_contas();

// ----------------------------------------------------------------------------
// DADOS DE DEMONSTRAÇÃO (NÃO rodam sozinhos)
//
// Antes, tudo isto executava a cada página aberta, inserindo clientes,
// notas e receitas fictícias na contabilidade real. Agora só roda se você
// chamar carregar_demo_completo() (ex.: em popular_demo_fornecedores.php)
// ou definir CARREGAR_DEMO = true no config.php (somente em ambiente de teste).
// ----------------------------------------------------------------------------

function carregar_dados_demonstracao(): void
{
    $servicos = [
        ['Voz e Violão', 'Apresentação musical com voz e violão', 2000.00, 'ativo'],
        ['Voz, Piano e Violão', 'Apresentação completa com voz, piano e violão', 3200.00, 'ativo'],
        ['Voz, Piano, Cajon e Violino', 'Formação especial para eventos', 4500.00, 'ativo'],
        ['Formação Completa', 'Voz, Piano, Cajon, Quarteto de Cordas e Metais', 10000.00, 'ativo'],
    ];

    foreach ($servicos as $s) {
        if (!query('SELECT id FROM servicos WHERE nome = ?', [$s[0]])) {
            execute('INSERT INTO servicos (nome, descricao, preco, status) VALUES (?,?,?,?)', $s);
        }
    }

    $clientes = [
        ['João Silva', '123.456.789-00', '27 98888-8888', 'joao@email.com', 'Rua A, 10 - Centro, Vitória/ES', 'Cliente corporativo'],
        ['Maria Oliveira', '987.654.321-00', '27 97777-7777', 'maria@email.com', 'Av. B, 25 - Vitória/ES', ''],
        ['Empresa XYZ Ltda', '04.252.247/0001-10', '27 96666-6666', 'contato@xyz.com', 'Rua C, 50 - Goiabeiras, Vitória/ES', 'Empresa de eventos'],
    ];

    foreach ($clientes as $c) {
        if (!query('SELECT id FROM clientes WHERE cpf_cnpj = ?', [$c[1]])) {
            execute(
                'INSERT INTO clientes
                 (nome_razao_social, cpf_cnpj, telefone, email, endereco, data_cadastro, observacoes)
                 VALUES (?,?,?,?,?,?,?)',
                [$c[0], $c[1], $c[2], $c[3], $c[4], date('Y-m-d'), $c[5]]
            );
        }
    }

    $fornecedores = [
        ['Loja de Instrumentais Vitória', 'Loja Vi', '29.214.734/0001-00', '27 95555-5555', 'lojavit@email.com', 'Rua D, 100 - Vitória/ES', 'Instrumentos musicais'],
        ['Fornecedor Áudio Pro', 'Áudio Pro', '15.942.786/0001-00', '27 94444-4444', 'suporte@audiopro.com', 'Av. E, 200 - Vitória/ES', 'Sonorização'],
        ['Som & Luz Ltda', 'Som & Luz', '07.214.492/0001-00', '27 93333-3333', 'contato@someluz.com', 'Rua F, 300 - Vitória/ES', 'Iluminação'],
    ];

    foreach ($fornecedores as $f) {
        if (!query('SELECT id FROM fornecedores WHERE cnpj = ?', [$f[2]])) {
            execute(
                'INSERT INTO fornecedores
                 (razao_social, nome_fantasia, cnpj, telefone, email, endereco, categoria, observacoes)
                 VALUES (?,?,?,?,?,?,?,?)',
                [$f[0], $f[1], $f[2], $f[3], $f[4], $f[5], $f[6], '']
            );
        }
    }
}

function carregar_nf_patrimonio_demo(): void
{
    if ((int) (query('SELECT COUNT(*) AS c FROM nf_entrada')[0]['c'] ?? 0) > 0) {
        return;
    }

    $pdo = db();
    $pdo->beginTransaction();

    try {
        $idPorCnpj = function (string $cnpj): int {
            $id = query('SELECT id FROM fornecedores WHERE cnpj = ?', [$cnpj])[0]['id'] ?? null;
            if (!$id) {
                throw new Exception('Fornecedor de demonstração não encontrado: ' . $cnpj);
            }
            return (int) $id;
        };

        $f1 = $idPorCnpj('29.214.734/0001-00');
        $f2 = $idPorCnpj('15.942.786/0001-00');
        $f3 = $idPorCnpj('07.214.492/0001-00');

        $notas = [
            ['NF-001', $f1, '29.214.734/0001-00', 925.00, 'À vista', 'Equipamentos para evento',
                [['Microfone profissional', 2, 350.00, 700.00], ['Cabos XLR', 5, 45.00, 225.00]]],
            ['NF-002', $f2, '15.942.786/0001-00', 5200.00, 'Cartão', 'Caixas e mesa de som',
                [['Caixa de som amplificada', 2, 1200.00, 2400.00], ['Mesa de som digital', 1, 2800.00, 2800.00]]],
            // total corrigido: 450 + 250 = 700 (antes constava 1800)
            ['NF-003', $f3, '07.214.492/0001-00', 700.00, 'Boleto', 'Pedestais e suportes',
                [['Pedestal', 3, 150.00, 450.00], ['Cabo de energia', 10, 25.00, 250.00]]],
        ];

        $nfIds = [];

        foreach ($notas as $n) {
            execute(
                'INSERT INTO nf_entrada
                 (numero, serie, data_emissao, data_entrada, fornecedor_id, cnpj_fornecedor, valor_total, forma_pagamento, observacoes, simulada)
                 VALUES (?,?,?,?,?,?,?,?,?,?)',
                [$n[0], '001', date('Y-m-d'), date('Y-m-d'), $n[1], $n[2], $n[3], $n[4], $n[5], 1]
            );

            $nfId = (int) $pdo->lastInsertId();
            $nfIds[$n[0]] = $nfId;

            foreach ($n[6] as $i) {
                execute(
                    'INSERT INTO nf_itens
                     (nf_entrada_id, produto, quantidade, valor_unitario, desconto, imposto, valor_total)
                     VALUES (?,?,?,?,?,?,?)',
                    [$nfId, $i[0], $i[1], $i[2], 0, 0, $i[3]]
                );
            }
        }

        $bens = [
            ['MIC-001', 'Microfone profissional', 'Microfones', 'Shure', 'SM58', 'SN123456', $f1, $nfIds['NF-001'],
                date('Y-m-d'), 800.00, 1, 'novo', 'Estúdio', 'ativo', 5, 0, 'contivo'],
            ['SPK-001', 'Caixa de som amplificada', 'Sonorização', 'JBL', 'EON610', 'SN789012', $f2, $nfIds['NF-002'],
                date('Y-m-d'), 2500.00, 1, 'novo', 'Palco', 'ativo', 7, 0, 'contivo'],
            ['MIX-001', 'Mesa de som digital', 'Sonorização', 'Behringer', 'X32', 'SN345678', $f2, $nfIds['NF-002'],
                date('Y-m-d'), 4000.00, 1, 'novo', 'Estúdio', 'ativo', 7, 0, 'contivo'],
        ];

        foreach ($bens as $b) {
            execute(
                'INSERT INTO patrimonio
                 (codigo_patrimonio, descricao, categoria, marca, modelo, numero_serie, fornecedor_id, nf_entrada_id,
                  data_aquisicao, valor_aquisicao, quantidade, estado_conservacao, localizacao, situacao,
                  vida_util_anos, valor_residual, metodo_depreciacao)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                $b
            );
        }

        $pdo->commit();

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function carregar_lancamentos_demo(): void
{
    if ((int) (query('SELECT COUNT(*) AS c FROM lancamentos_contabeis')[0]['c'] ?? 0) > 0) {
        return;
    }

    $conta = fn(string $nome): int => (int) (query('SELECT id FROM plano_contas WHERE nome = ?', [$nome])[0]['id'] ?? 0);

    $patrimonio = $conta('Equipamentos e instrumentos musicais');
    $caixa      = $conta('Caixa');
    $receber    = $conta('Contas a receber');
    $receita    = $conta('Receitas com apresentações musicais');

    if ($patrimonio && $caixa) {
        // 7.300 = soma dos bens de demonstração (800 + 2.500 + 4.000)
        lancamentoContabil([
            'data'      => date('Y-m-d'),
            'historico' => 'Aquisição de patrimônio (demonstração)',
            'documento' => 'CAP-INICIAL-001',
            'itens'     => [
                ['conta_id' => $patrimonio, 'debito' => 7300.00, 'credito' => 0.00, 'historico' => 'Aquisição de patrimônio'],
                ['conta_id' => $caixa, 'debito' => 0.00, 'credito' => 7300.00, 'historico' => 'Saída de caixa para patrimônio'],
            ],
        ]);
    }

    if ($receber && $receita) {
        foreach ([
            ['CONTRATO-001', 'João Silva (Voz e Violão)', 2000.00],
            ['CONTRATO-002', 'Empresa XYZ Ltda (Voz, Piano e Violão)', 3200.00],
            ['CONTRATO-003', 'Maria Oliveira (Formação Completa)', 10000.00],
        ] as $r) {
            lancamentoContabil([
                'data'      => date('Y-m-d'),
                'historico' => 'Receita serviço - ' . $r[1],
                'documento' => $r[0],
                'itens'     => [
                    ['conta_id' => $receber, 'debito' => $r[2], 'credito' => 0.00, 'historico' => 'Valor a receber do serviço'],
                    ['conta_id' => $receita, 'debito' => 0.00, 'credito' => $r[2], 'historico' => 'Receita de serviço'],
                ],
            ]);
        }
    }
}

function carregar_demo_completo(): void
{
    carregar_plano_contas();
    carregar_dados_demonstracao();
    carregar_nf_patrimonio_demo();
    carregar_lancamentos_demo();
}

if (defined('CARREGAR_DEMO') && CARREGAR_DEMO === true) {
    carregar_demo_completo();
}