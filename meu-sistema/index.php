<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

$titulo = 'Dashboard - Sintony Music';
$menu = 'dashboard';

$anos = array_column(query("SELECT DISTINCT substr(data_contratacao,1,4) a FROM receitas
    UNION SELECT DISTINCT substr(data_despesa,1,4) FROM despesas ORDER BY 1 DESC"), 'a');
$ano = (string) ($_GET['ano'] ?? date('Y'));
if (!preg_match('/^\d{4}$/', $ano)) $ano = date('Y');

$ativo = "COALESCE(situacao,'') <> 'cancelado'";
$porMes = function (string $sql) use ($ano): array {
    $meses = array_fill(0, 12, 0.0);
    foreach (query($sql, [$ano]) as $r) {
        $i = (int) $r['m'] - 1;
        if ($i >= 0 && $i < 12) $meses[$i] = round((float) $r['v'], 2);
    }
    return $meses;
};
$rec = $porMes("SELECT substr(data_contratacao,6,2) m, SUM(valor_liquido) v FROM receitas WHERE substr(data_contratacao,1,4) = ? AND $ativo GROUP BY 1");
$des = $porMes("SELECT substr(data_despesa,6,2) m, SUM(valor) v FROM despesas WHERE substr(data_despesa,1,4) = ? AND $ativo GROUP BY 1");

$receber = (float) query("SELECT COALESCE(SUM(valor_liquido - COALESCE(valor_recebido,0)),0) v FROM receitas WHERE substr(data_contratacao,1,4) = ? AND $ativo", [$ano])[0]['v'];
$pagar = (float) query("SELECT COALESCE(SUM(valor),0) v FROM despesas WHERE substr(data_despesa,1,4) = ? AND $ativo AND COALESCE(situacao,'') <> 'pago'", [$ano])[0]['v'];

$servicos = query("SELECT s.nome n, SUM(r.valor_liquido) v FROM receitas r JOIN servicos s ON s.id = r.servico_id
    WHERE substr(r.data_contratacao,1,4) = ? AND COALESCE(r.situacao,'') <> 'cancelado' GROUP BY s.id ORDER BY v DESC", [$ano]);
$categorias = query("SELECT COALESCE(categoria,'Sem categoria') n, SUM(valor) v FROM despesas
    WHERE substr(data_despesa,1,4) = ? AND $ativo GROUP BY 1 ORDER BY v DESC", [$ano]);

$totalRec = array_sum($rec);
$totalDes = array_sum($des);
$cartoes = [
    ['Receitas', $totalRec, 'text-success'],
    ['Despesas', $totalDes, 'text-danger'],
    ['Resultado', $totalRec - $totalDes, $totalRec >= $totalDes ? 'text-success' : 'text-danger'],
    ['A receber', $receber, 'text-dark'],
    ['A pagar', $pagar, 'text-dark'],
];

$patrimonio = query('SELECT COUNT(*) n, COALESCE(SUM(valor_aquisicao * quantidade),0) v FROM patrimonio')[0];
$cadastros = [];
foreach (['clientes' => 'Clientes', 'servicos' => 'Serviços', 'fornecedores' => 'Fornecedores'] as $tabela => $rotulo) {
    $cadastros[$rotulo] = (int) query("SELECT COUNT(*) n FROM $tabela")[0]['n'];
}

include __DIR__ . '/layout.php';
?>
<form class="d-flex align-items-center gap-2 mt-1">
    <label for="ano" class="fw-semibold">Ano</label>
    <select id="ano" name="ano" class="form-select w-auto" onchange="this.form.submit()">
        <?php foreach ($anos as $a): ?>
            <option <?= $a === $ano ? 'selected' : '' ?>><?= h((string) $a) ?></option>
        <?php endforeach ?>
    </select>
</form>
<?php
$linhasCartoes = [
    'col-xl-3' => [
        ['bi-cash-coin', 'Receitas Totais', formatMoney($totalRec), 'text-success', 'Total de serviços contratados'],
        ['bi-arrow-down-circle', 'Despesas Totais', formatMoney($totalDes), 'text-danger', 'Total de saídas financeiras'],
        ['bi-graph-up', 'Lucro / Prejuízo', formatMoney($totalRec - $totalDes), $totalRec >= $totalDes ? 'text-success' : 'text-danger', 'Receitas menos despesas'],
        ['bi-gem', 'Valor do Patrimônio', formatMoney((float) $patrimonio['v']), 'text-primary', $patrimonio['n'] . ' bens registrados'],
    ],
    'col-xl-4' => [
        ['bi-people', 'Clientes', $cadastros['Clientes'], '', 'Clientes cadastrados'],
        ['bi-music-note-beamed', 'Serviços', $cadastros['Serviços'], '', 'Modalidades de apresentação'],
        ['bi-truck', 'Fornecedores', $cadastros['Fornecedores'], '', 'Fornecedores parceiros'],
    ],
    'col-xl-6' => [
        ['bi-hourglass-split', 'A Receber', formatMoney($receber), '', 'Receitas ainda não recebidas'],
        ['bi-calendar-event', 'A Pagar', formatMoney($pagar), '', 'Despesas ainda não pagas'],
    ],
];
foreach ($linhasCartoes as $coluna => $cartoes): ?>
<div class="row g-3 mt-1">
    <?php foreach ($cartoes as [$icone, $nome, $valor, $cor, $legenda]): ?>
    <div class="<?= $coluna ?> col-md-6">
        <div class="card">
            <div class="card-header"><i class="bi <?= $icone ?>"></i> <?= $nome ?></div>
            <div class="card-body">
                <h4 class="mb-0 <?= $cor ?>"><?= $valor ?></h4>
                <small class="text-muted"><?= $legenda ?></small>
            </div>
        </div>
    </div>
    <?php endforeach ?>
</div>
<?php endforeach ?>

<div class="row g-3 mt-1">
    <?php foreach ([
        'servicos' => 'Receitas por Modalidade de Serviço',
        'geral' => 'Visão Geral Financeira',
        'mensal' => 'Receitas e Despesas por Mês',
        'categorias' => 'Despesas por Categoria',
    ] as $id => $nome): ?>
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header"><?= $nome ?></div>
            <div class="card-body"><canvas id="<?= $id ?>" height="220"></canvas></div>
        </div>
    </div>
    <?php endforeach ?>
</div>

</div><!-- Fim do page-content -->
<footer>Sintony Music - Sistema de Gestão Financeira e Contábil | Apresentações Musicais</footer>
</div><!-- Fim do main -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.2/dist/chart.umd.min.js"></script>
<script>
const moeda = v => v.toLocaleString('pt-BR', {style: 'currency', currency: 'BRL'});

function grafico(id, type, labels, datasets) {
    const rosca = type === 'doughnut';
    new Chart(document.getElementById(id), {
        type,
        data: {labels, datasets},
        options: {
            responsive: true,
            scales: rosca ? {} : {y: {ticks: {callback: v => moeda(v)}}},
            plugins: {
                legend: {display: rosca || datasets.length > 1, position: 'bottom'},
                tooltip: {callbacks: {label: c => moeda(rosca ? c.parsed : c.parsed.y)}}
            }
        }
    });
}

<?php foreach (['servicos' => $servicos, 'categorias' => $categorias] as $id => $dados): ?>
grafico('<?= $id ?>', 'bar',
    <?= json_encode(array_column($dados, 'n'), JSON_HEX_TAG) ?>,
    [{data: <?= json_encode(array_map('floatval', array_column($dados, 'v'))) ?>, backgroundColor: '#d4af37'}]);
<?php endforeach ?>

grafico('geral', 'doughnut', ['Receitas', 'Despesas'],
    [{data: <?= json_encode([$totalRec, $totalDes]) ?>, backgroundColor: ['#198754', '#dc3545']}]);

grafico('mensal', 'bar', ['Jan','Fev','Mar','Abr','Mai','Jun','Jul','Ago','Set','Out','Nov','Dez'], [
    {label: 'Receitas', data: <?= json_encode($rec) ?>, backgroundColor: '#198754'},
    {label: 'Despesas', data: <?= json_encode($des) ?>, backgroundColor: '#dc3545'}
]);
</script>

</body>
</html>