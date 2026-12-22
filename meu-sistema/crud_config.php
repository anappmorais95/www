<?php
declare(strict_types=1);

/**
 * Definição dos cadastros atendidos pelo crud.php.
 *
 * Tipos: text, textarea, email, date, number, money, select, ref
 */

// O crud.php chama redirect() depois de salvar ou excluir.
if (!function_exists('redirect')) {
    function redirect(string $url): void
    {
        sintony_redirect($url);
    }
}

// Cria a coluna "ativo" em bancos antigos; quem já tem data de demissão fica inativo.
$colunasFunc = array_column(db()->query('PRAGMA table_info(funcionarios)')->fetchAll(), 'name');
if ($colunasFunc && !in_array('ativo', $colunasFunc, true)) {
    db()->exec('ALTER TABLE funcionarios ADD COLUMN ativo INTEGER DEFAULT 1');
    db()->exec("UPDATE funcionarios SET ativo = 0 WHERE COALESCE(data_demissao, '') <> ''");
}

$simNao = ['1' => 'Sim', '0' => 'Não'];

$categoriasDespesa = [
    'Aluguel', 'Água / Luz / Internet', 'Salários e encargos',
    'Equipamentos', 'Manutenção', 'Marketing e divulgação',
    'Material de escritório', 'Transporte', 'Serviços de terceiros',
    'Impostos e taxas', 'Outros',
];

$opcoesCategoria = array_combine($categoriasDespesa, $categoriasDespesa);

$anos = array_combine(
    range(2017, 2026),
    range(2017, 2026)
);

$meses = [
    '01' => 'Janeiro',
    '02' => 'Fevereiro',
    '03' => 'Março',
    '04' => 'Abril',
    '05' => 'Maio',
    '06' => 'Junho',
    '07' => 'Julho',
    '08' => 'Agosto',
    '09' => 'Setembro',
    '10' => 'Outubro',
    '11' => 'Novembro',
    '12' => 'Dezembro',
];

return [

    // --------------------------------------------------
    // SERVIÇOS
    // --------------------------------------------------

    'servicos' => [
        'titulo' => 'Serviços',
        'menu'   => 'servicos',
        'busca'  => ['nome', 'descricao'],
        'campos' => [
            'nome'      => ['label' => 'Nome do serviço', 'tipo' => 'text', 'obrigatorio' => true],
            'descricao' => ['label' => 'Descrição', 'tipo' => 'textarea', 'largura' => 12],
            'preco'     => ['label' => 'Valor (R$)', 'tipo' => 'money', 'obrigatorio' => true],
            'status'    => [
                'label' => 'Status',
                'tipo' => 'select',
                'opcoes' => ['ativo' => 'Ativo', 'inativo' => 'Inativo'],
                'padrao' => 'ativo'
            ],
            'valor' => ['label' => 'Valor (R$)', 'tipo' => 'money', 'obrigatorio' => true],
            'ativo' => ['label' => 'Ativo', 'tipo' => 'select', 'opcoes' => $simNao, 'padrao' => '1'],
        ],
        'colunas' => ['nome', 'descricao', 'preco', 'valor', 'status', 'ativo'],
    ],

    // --------------------------------------------------
    // FORNECEDORES
    // --------------------------------------------------

    'fornecedores' => [
        'titulo' => 'Fornecedores',
        'menu'   => 'fornecedores',
        'busca'  => ['razao_social', 'nome_fantasia', 'cnpj', 'email'],
        'campos' => [
            'razao_social'  => ['label' => 'Razão Social', 'tipo' => 'text', 'obrigatorio' => true],
            'nome_fantasia' => ['label' => 'Nome Fantasia', 'tipo' => 'text'],
            'cnpj'          => ['label' => 'CNPJ', 'tipo' => 'text'],
            'telefone'      => ['label' => 'Telefone', 'tipo' => 'text'],
            'email'         => ['label' => 'E-mail', 'tipo' => 'email'],
            'endereco'      => ['label' => 'Endereço', 'tipo' => 'text', 'largura' => 12],
            'categoria'     => ['label' => 'Categoria', 'tipo' => 'text'],
            'observacoes'   => ['label' => 'Observações', 'tipo' => 'textarea', 'largura' => 12],
            'ativo'         => ['label' => 'Ativo', 'tipo' => 'select', 'opcoes' => $simNao, 'padrao' => '1'],
        ],
        'colunas' => ['razao_social', 'nome_fantasia', 'cnpj', 'telefone', 'email', 'categoria', 'ativo'],
    ],

    // --------------------------------------------------
    // DESPESAS GERAIS
    // --------------------------------------------------

    'despesas' => [
        'titulo' => 'Despesas',
        'menu'   => 'despesas',
        'busca'  => ['descricao', 'categoria'],
        'campos' => [
            'descricao' => ['label' => 'Descrição', 'tipo' => 'text', 'obrigatorio' => true],
            'categoria' => [
                'label' => 'Categoria',
                'tipo' => 'select',
                'opcoes' => $opcoesCategoria,
                'padrao' => 'Outros'
            ],
            'valor' => ['label' => 'Valor (R$)', 'tipo' => 'money', 'obrigatorio' => true],
            'data_despesa' => [
                'label' => 'Data',
                'tipo' => 'date',
                'obrigatorio' => true
            ],
            'data' => [
                'label' => 'Data',
                'tipo' => 'date',
                'obrigatorio' => true
            ],
            'fornecedor_id' => [
                'label' => 'Fornecedor',
                'tipo' => 'ref',
                'ref_sql' => 'SELECT id, razao_social AS rotulo FROM fornecedores ORDER BY razao_social'
            ],
            'funcionario_id' => [
                'label' => 'Funcionário (opcional)',
                'tipo' => 'ref',
                'ref_sql' => 'SELECT id, nome AS rotulo FROM funcionarios ORDER BY nome'
            ],
            'conta_id' => [
                'label' => 'Conta contábil',
                'tipo' => 'ref',
                'ref_sql' => "SELECT id, codigo || ' - ' || nome AS rotulo FROM plano_contas
                              WHERE tipo IN ('Despesas','Custos') ORDER BY codigo"
            ],
        ],
        'colunas' => ['descricao', 'categoria', 'valor', 'data_despesa', 'data', 'fornecedor_id', 'funcionario_id', 'conta_id'],
    ],

    // --------------------------------------------------
    // CONTROLE PATRIMONIAL
    // --------------------------------------------------

    'patrimonio' => [
        'titulo' => 'Controle Patrimonial',
        'menu'   => 'patrimonio',
        'busca'  => ['codigo_patrimonio', 'descricao', 'categoria', 'marca', 'modelo', 'numero_serie'],
        'campos' => [
            'codigo_patrimonio'  => ['label' => 'Código do patrimônio', 'tipo' => 'text'],
            'descricao'          => ['label' => 'Descrição do bem', 'tipo' => 'text', 'obrigatorio' => true],
            'categoria'          => ['label' => 'Categoria', 'tipo' => 'text'],
            'marca'              => ['label' => 'Marca', 'tipo' => 'text'],
            'modelo'             => ['label' => 'Modelo', 'tipo' => 'text'],
            'numero_serie'       => ['label' => 'Nº de série', 'tipo' => 'text'],
            'fornecedor_id'      => [
                'label' => 'Fornecedor',
                'tipo' => 'ref',
                'ref_sql' => 'SELECT id, razao_social AS rotulo FROM fornecedores ORDER BY razao_social'
            ],
            'quantidade'         => ['label' => 'Quantidade', 'tipo' => 'number', 'step' => '1'],
            'valor_aquisicao'    => ['label' => 'Valor de aquisição', 'tipo' => 'money'],
            'data_aquisicao'     => ['label' => 'Data de aquisição', 'tipo' => 'date'],
            'estado_conservacao' => ['label' => 'Estado de conservação', 'tipo' => 'text'],
            'localizacao'        => ['label' => 'Localização', 'tipo' => 'text'],
            'situacao'           => ['label' => 'Situação', 'tipo' => 'text'],
            'vida_util_anos'     => ['label' => 'Vida útil (anos)', 'tipo' => 'number', 'step' => '1'],
            'valor_residual'     => ['label' => 'Valor residual', 'tipo' => 'money'],
        ],
        'colunas' => ['codigo_patrimonio', 'descricao', 'categoria', 'quantidade', 'valor_aquisicao', 'data_aquisicao', 'situacao'],
    ],

    // --------------------------------------------------
    // PLANO DE CONTAS
    // --------------------------------------------------

    'plano_contas' => [
        'titulo' => 'Plano de Contas',
        'menu'   => 'plano_contas',
        'busca'  => ['codigo', 'nome', 'tipo'],
        'campos' => [
            'codigo' => ['label' => 'Código', 'tipo' => 'text', 'obrigatorio' => true],
            'nome'   => ['label' => 'Nome da conta', 'tipo' => 'text', 'obrigatorio' => true],
            'tipo'   => [
                'label' => 'Tipo',
                'tipo' => 'select',
                'opcoes' => [
                    'Ativo' => 'Ativo',
                    'Passivo' => 'Passivo',
                    'Patrimônio Líquido' => 'Patrimônio Líquido',
                    'Receitas' => 'Receitas',
                    'Custos' => 'Custos',
                    'Despesas' => 'Despesas',
                ]
            ],
            'natureza' => [
                'label' => 'Natureza',
                'tipo' => 'select',
                'opcoes' => ['devedor' => 'Devedora', 'credor' => 'Credora']
            ],
        ],
        'colunas' => ['codigo', 'nome', 'tipo', 'natureza'],
        'ordem' => 'codigo ASC',
    ],

    // --------------------------------------------------
    // FUNCIONÁRIOS
    // --------------------------------------------------

    'funcionarios' => [
        'titulo' => 'Funcionários',
        'menu'   => 'funcionarios',
        'busca'  => ['nome', 'cargo'],
        'campos' => [
            'nome' => [
                'label' => 'Nome do funcionário',
                'tipo' => 'text',
                'obrigatorio' => true,
                'largura' => 6
            ],
            'cargo' => [
                'label' => 'Cargo',
                'tipo' => 'select',
                'obrigatorio' => true,
                'opcoes' => [
                    'Técnico de Som' => 'Técnico de Som',
                    'Operador de Som' => 'Operador de Som',
                    'Produtor Artístico' => 'Produtor Artístico',
                    'Maestro' => 'Maestro'
                ],
                'largura' => 6
            ],
            'data_admissao' => [
                'label' => 'Data de admissão',
                'tipo' => 'date',
                'largura' => 6
            ],
            'data_demissao' => [
                'label' => 'Data de demissão',
                'tipo' => 'date',
                'largura' => 6
            ],
            'ativo' => [
                'label' => 'Situação',
                'tipo' => 'select',
                'opcoes' => ['1' => 'Ativo', '0' => 'Inativo'],
                'padrao' => '1',
                'largura' => 6
            ],
        ],
        'colunas' => ['nome', 'cargo', 'data_admissao', 'data_demissao', 'ativo'],
    ]
];