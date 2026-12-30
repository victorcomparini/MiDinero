<?php
require __DIR__ . '/../src/inicio.php';

$usuario = exigirLogin();
$uid = (int) $usuario['id'];
$pedido = is_string($_GET['mes'] ?? null) ? lerData($_GET['mes'] . '-01') : null;
$limite = limiteFuturo();
$mes = $pedido && $pedido <= $limite ? $pedido : mesAtual();
gerarCobrancas($uid, $mes);

$escolhas = [$mes->format('Y-m') => ''];
for ($m = mesAtual()->modify('-12 months'); $m <= $limite; $m = $m->modify('+1 month')) {
    $escolhas[$m->format('Y-m')] = '';
}
ksort($escolhas);
foreach ($escolhas as $chave => $_) {
    $escolhas[$chave] = primeiraMaiuscula(mesPorExtenso(new DateTimeImmutable($chave . '-01')));
}

$grupos = ['atrasada' => [], 'aberta' => [], 'paga' => []];
$falta = 0.0;
foreach (contasDoMes($uid, $mes) as $c) {
    $grupo = $c['pago_em'] ? 'paga' : (diasAteVencer($c['vencimento']) < 0 ? 'atrasada' : 'aberta');
    $grupos[$grupo][] = $c;
    $falta += $c['pago_em'] ? 0 : (float) $c['valor'];
}
$emAberto = count($grupos['atrasada']) + count($grupos['aberta']);
$temAlgo = $emAberto + count($grupos['paga']) > 0;
$temConta = buscarUm('SELECT 1 FROM contas_mensais WHERE usuario_id = ? AND excluida_em IS NULL LIMIT 1', [$uid]);

cabecalho(primeiraMaiuscula(mesPorExtenso($mes)), $usuario, 'contas-do-mes.php');
?>
<p class="atalhos"><a href="contas.php">Cadastrar ou editar contas</a></p>
<nav class="meses" aria-label="Trocar de mês">
    <a href="?mes=<?= $mes->modify('-1 month')->format('Y-m') ?>"><?= primeiraMaiuscula(MESES[(int) $mes->modify('-1 month')->format('n')]) ?></a>
    <form method="get" data-ao-escolher>
        <select name="mes" aria-label="Mês"><?= opcoes($escolhas, $mes->format('Y-m')) ?></select>
        <noscript><button class="link">Ver</button></noscript>
    </form>
    <?php if ($mes < $limite): ?>
    <a href="?mes=<?= $mes->modify('+1 month')->format('Y-m') ?>"><?= primeiraMaiuscula(MESES[(int) $mes->modify('+1 month')->format('n')]) ?></a>
    <?php else: ?><span></span><?php endif ?>
</nav>

<?php if ($emAberto): ?>
<h1><?= $emAberto === 1 ? 'Falta 1 conta' : "Faltam $emAberto contas" ?>, <?= dinheiro($falta) ?></h1>
<?php elseif ($temAlgo): ?>
<h1>Tudo pago em <?= MESES[(int) $mes->format('n')] ?></h1>
<?php elseif ($temConta): ?>
<h1>Nenhuma conta neste mês</h1>
<?php else: ?>
<h1>Cadastre sua primeira conta</h1>
<p>Aluguel, internet, luz: tudo o que você paga de tempos em tempos. O MiDinero avisa por e-mail até você marcar como paga.</p>
<p><a class="botao" href="conta.php">Cadastrar conta</a></p>
<?php endif ?>

<?php foreach (['atrasada' => 'Atrasadas', 'aberta' => 'A vencer', 'paga' => 'Pagas'] as $grupo => $nomeGrupo): ?>
<?php if ($grupos[$grupo]): ?>
<section>
    <h2><?= $nomeGrupo ?></h2>
    <?php listaDeBoletos($grupos[$grupo]) ?>
</section>
<?php endif ?>
<?php endforeach ?>
<?php rodape();
