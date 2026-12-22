<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

$pdo = db();

$sql = <<<SQL
CREATE TABLE IF NOT EXISTS empresa (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  nome TEXT NOT NULL,
  endereco TEXT,
  cidade TEXT,
  estado TEXT,
  cep TEXT,
  telefone TEXT,
  email TEXT,
  cnpj TEXT,
  ativo INTEGER DEFAULT 1,
  atualizado_em TEXT
);

CREATE TABLE IF NOT EXISTS servicos (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  nome TEXT NOT NULL,
  descricao TEXT,
  preco REAL DEFAULT 0,
  status TEXT DEFAULT 'ativo',
  criado_em TEXT,
  atualizado_em TEXT
);

CREATE TABLE IF NOT EXISTS clientes (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  nome_razao_social TEXT NOT NULL,
  cpf_cnpj TEXT,
  telefone TEXT,
  email TEXT,
  endereco TEXT,
  cidade TEXT,
  origem TEXT,
  id_origem INTEGER,
  data_cadastro TEXT,
  observacoes TEXT,
  ativo INTEGER DEFAULT 1
);

CREATE UNIQUE INDEX IF NOT EXISTS idx_clientes_id_origem ON clientes(id_origem);

CREATE TABLE IF NOT EXISTS fornecedores (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  razao_social TEXT NOT NULL,
  nome_fantasia TEXT,
  cnpj TEXT,
  telefone TEXT,
  email TEXT,
  endereco TEXT,
  categoria TEXT,
  observacoes TEXT,
  ativo INTEGER DEFAULT 1
);

CREATE TABLE IF NOT EXISTS receitas (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  cliente_id INTEGER NOT NULL REFERENCES clientes(id),
  servico_id INTEGER NOT NULL REFERENCES servicos(id),
  data_contratacao TEXT NOT NULL,
  data_recebimento TEXT,
  valor_bruto REAL DEFAULT 0,
  desconto REAL DEFAULT 0,
  valor_liquido REAL DEFAULT 0,
  forma_pagamento TEXT,
  numero_documento TEXT,
  situacao TEXT DEFAULT 'pendente',
  valor_recebido REAL DEFAULT 0,
  criado_em TEXT,
  atualizado_em TEXT
);

CREATE TABLE IF NOT EXISTS despesas (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  fornecedor_id INTEGER REFERENCES fornecedores(id),
  categoria TEXT,
  descricao TEXT,
  data_despesa TEXT NOT NULL,
  data_vencimento TEXT,
  data_pagamento TEXT,
  valor REAL DEFAULT 0,
  forma_pagamento TEXT,
  situacao TEXT DEFAULT 'pendente',
  criado_em TEXT,
  atualizado_em TEXT
);

CREATE TABLE IF NOT EXISTS nf_entrada (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  numero TEXT,
  serie TEXT,
  data_emissao TEXT NOT NULL,
  data_entrada TEXT,
  fornecedor_id INTEGER REFERENCES fornecedores(id),
  cnpj_fornecedor TEXT,
  valor_total REAL DEFAULT 0,
  forma_pagamento TEXT,
  observacoes TEXT,
  simulada INTEGER DEFAULT 1,
  criado_em TEXT,
  atualizado_em TEXT
);

CREATE TABLE IF NOT EXISTS nf_itens (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  nf_entrada_id INTEGER NOT NULL REFERENCES nf_entrada(id) ON DELETE CASCADE,
  produto TEXT NOT NULL,
  quantidade INTEGER DEFAULT 1,
  valor_unitario REAL DEFAULT 0,
  desconto REAL DEFAULT 0,
  imposto REAL DEFAULT 0,
  valor_total REAL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS patrimonio (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  codigo_patrimonio TEXT NOT NULL UNIQUE,
  descricao TEXT NOT NULL,
  categoria TEXT,
  marca TEXT,
  modelo TEXT,
  numero_serie TEXT,
  fornecedor_id INTEGER REFERENCES fornecedores(id),
  nf_entrada_id INTEGER REFERENCES nf_entrada(id),
  data_aquisicao TEXT,
  valor_aquisicao REAL DEFAULT 0,
  quantidade REAL DEFAULT 1,
  estado_conservacao TEXT DEFAULT 'novo',
  localizacao TEXT,
  situacao TEXT DEFAULT 'ativo',
  vida_util_anos INTEGER,
  valor_residual REAL DEFAULT 0,
  metodo_depreciacao TEXT DEFAULT 'contivo',
  depreciacao_acumulada REAL DEFAULT 0,
  criado_em TEXT,
  atualizado_em TEXT
);

CREATE TABLE IF NOT EXISTS patrimonio_movimentacao (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  patrimonio_id INTEGER NOT NULL REFERENCES patrimonio(id) ON DELETE CASCADE,
  tipo TEXT NOT NULL,
  data TEXT,
  descricao TEXT,
  localizacao TEXT,
  observacoes TEXT,
  criado_em TEXT
);

CREATE TABLE IF NOT EXISTS plano_contas (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  codigo TEXT NOT NULL,
  nome TEXT NOT NULL,
  tipo TEXT NOT NULL,
  natureza TEXT NOT NULL,
  pai_id INTEGER,
  status TEXT DEFAULT 'ativo'
);

CREATE TABLE IF NOT EXISTS lancamentos_contabeis (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  data TEXT NOT NULL,
  historico TEXT,
  referencia_tabela TEXT,
  referencia_id INTEGER,
  documento TEXT,
  status TEXT,
  usuario TEXT,
  criado_em TEXT
);

CREATE TABLE IF NOT EXISTS lancamento_itens (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  lancamento_id INTEGER NOT NULL REFERENCES lancamentos_contabeis(id) ON DELETE CASCADE,
  conta_id INTEGER NOT NULL REFERENCES plano_contas(id),
  debito REAL DEFAULT 0,
  credito REAL DEFAULT 0,
  historico TEXT
);

-- Tabela de funcionários usada pelo cadastro funcionarios.
CREATE TABLE IF NOT EXISTS funcionarios (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  nome TEXT NOT NULL,
  cargo TEXT NOT NULL,
  data_admissao TEXT,
  data_demissao TEXT,
  ativo INTEGER DEFAULT 1
);

-- Despesas e custos vinculados a cada funcionário por ano e mês.
CREATE TABLE IF NOT EXISTS despesas_funcionarios (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  funcionario_id INTEGER NOT NULL REFERENCES funcionarios(id),
  ano INTEGER NOT NULL,
  mes TEXT NOT NULL,
  salario REAL DEFAULT 0,
  encargos REAL DEFAULT 0,
  vale_transporte REAL DEFAULT 0,
  alimentacao REAL DEFAULT 0,
  horas_extras REAL DEFAULT 0,
  diarias REAL DEFAULT 0,
  outros_custos REAL DEFAULT 0,
  total REAL DEFAULT 0,
  observacoes TEXT
);

CREATE INDEX IF NOT EXISTS idx_receita_cliente ON receitas(cliente_id);
CREATE INDEX IF NOT EXISTS idx_receita_servico ON receitas(servico_id);
CREATE INDEX IF NOT EXISTS idx_despesa_fornecedor ON despesas(fornecedor_id);
CREATE INDEX IF NOT EXISTS idx_patrimonio_codigo ON patrimonio(codigo_patrimonio);
CREATE INDEX IF NOT EXISTS idx_mov_patrimonio ON patrimonio_movimentacao(patrimonio_id);
CREATE INDEX IF NOT EXISTS idx_despesas_funcionario_ano_mes ON despesas_funcionarios(funcionario_id, ano, mes);
SQL;

$statements = explode(';', $sql);
foreach ($statements as $stmt) {
    $stmt = trim($stmt);
    if ($stmt !== '') {
        $pdo->exec($stmt);
    }
}

// Migração para bancos já existentes: o vínculo com funcionário é opcional.
$colunasDespesas = $pdo->query('PRAGMA table_info(despesas)')->fetchAll(PDO::FETCH_ASSOC);
$nomesColunasDespesas = array_column($colunasDespesas, 'name');

if (!in_array('funcionario_id', $nomesColunasDespesas, true)) {
    $pdo->exec('ALTER TABLE despesas ADD COLUMN funcionario_id INTEGER REFERENCES funcionarios(id)');
}

$pdo->exec('CREATE INDEX IF NOT EXISTS idx_despesa_funcionario ON despesas(funcionario_id)');

// Carga demonstrativa idempotente: folha mensal dentro da tabela geral despesas.
// Só cria lançamentos para funcionários existentes e não duplica registros já criados.
$funcionarios = $pdo->query(
    'SELECT id, nome, cargo, data_admissao, data_demissao FROM funcionarios ORDER BY id'
)->fetchAll(PDO::FETCH_ASSOC);

$salariosBase = [
    'Operador de Som' => 2200.00,
    'Técnico de Som' => 2800.00,
    'Produtor Artístico' => 3500.00,
    'Maestro' => 4500.00,
];

$inserirDespesa = $pdo->prepare(
    'INSERT INTO despesas (fornecedor_id, funcionario_id, categoria, descricao, data_despesa, valor, situacao)
     VALUES (NULL, ?, ?, ?, ?, ?, ?)'
);

$despesasFuncionariosCriadas = 0;
$pdo->beginTransaction();

try {
    foreach ($funcionarios as $funcionario) {
        $admissao = new DateTimeImmutable($funcionario['data_admissao'] ?: '2017-01-01');
        $demissao = !empty($funcionario['data_demissao'])
            ? new DateTimeImmutable($funcionario['data_demissao'])
            : new DateTimeImmutable('2026-12-31');

        $inicio = $admissao > new DateTimeImmutable('2017-01-01')
            ? $admissao->modify('first day of this month')
            : new DateTimeImmutable('2017-01-01');
        $fim = $demissao < new DateTimeImmutable('2026-12-31')
            ? $demissao->modify('first day of this month')
            : new DateTimeImmutable('2026-12-01');

        if ($inicio > $fim) {
            continue;
        }

        $salarioBase = $salariosBase[$funcionario['cargo']] ?? 2400.00;
        $mesAtual = $inicio;

        while ($mesAtual <= $fim) {
            $ano = (int) $mesAtual->format('Y');
            $mes = $mesAtual->format('m');
            $dataDespesa = $mesAtual->format('Y-m-t');
            $salario = round($salarioBase * (1.05 ** ($ano - 2017)), 2);
            $encargosBeneficios = round($salario * 0.65, 2);

            $itens = [
                [
                    'Salários e encargos',
                    'Salário mensal - ' . $funcionario['nome'] . ' - ' . $mes . '/' . $ano,
                    $salario,
                ],
                [
                    'Salários e encargos',
                    'Encargos e benefícios - ' . $funcionario['nome'] . ' - ' . $mes . '/' . $ano,
                    $encargosBeneficios,
                ],
            ];

            foreach ($itens as [$categoria, $descricao, $valor]) {
                $verificar = $pdo->prepare(
                    'SELECT COUNT(*) FROM despesas
                     WHERE funcionario_id = ? AND data_despesa = ? AND descricao = ?'
                );
                $verificar->execute([$funcionario['id'], $dataDespesa, $descricao]);

                if ((int) $verificar->fetchColumn() === 0) {
                    $inserirDespesa->execute([
                        $funcionario['id'],
                        $categoria,
                        $descricao,
                        $dataDespesa,
                        $valor,
                        'pago',
                    ]);
                    $despesasFuncionariosCriadas++;
                }
            }

            $mesAtual = $mesAtual->modify('first day of next month');
        }
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}

echo "Schema verificado. Funcionários integrados à aba geral de despesas.\\n";
