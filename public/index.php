<?php
require __DIR__ . '/../src/inicio.php';

$usuario = exigirLogin();
$uid = (int) $usuario['id'];
gerarCobrancas($uid);

$pedido = is_string($_GET['mes'] ?? null) ? lerData($_GET['mes'] . '-01') : null;
$limite = mesAtual()->modify('+1 month');
$mes = $pedido && $pedido <= $limite ? $pedido : mesAtual();

$grupos = ['atrasada' => [], 'aberta' => [], 'paga' => []];
$falta = 0.0;
foreach (cobrancasDoMes($uid, $mes) as $c) {
    $c['dias'] = diasAteVencer($c['vencimento']);
    $grupo = $c['pago_em'] ? 'paga' : ($c['dias'] < 0 ? 'atrasada' : 'aberta');
    $grupos[$grupo][] = $c;
    $falta += $c['pago_em'] ? 0 : (float) $c['valor'];
}
$emAberto = count($grupos['atrasada']) + count($grupos['aberta']);
$temAlgo = $emAberto + count($grupos['paga']) > 0;
$temConta = buscarUm('SELECT 1 FROM contas_mensais WHERE usuario_id = ? AND excluida_em IS NULL LIMIT 1', [$uid]);

function prazo(array $c): string
{
    if ($c['pago_em']) {
        return 'Paga em ' . dataBr($c['pago_em']) . ', ' . $c['banco_pago'];
    }
    if ($c['dias'] < 0) {
        return 'Atrasada em ' . plural(-$c['dias'], 'dia', 'dias');
    }
    return $c['dias'] === 0 ? 'Vence hoje' : ($c['dias'] === 1 ? 'Vence amanhã' : 'Vence em ' . $c['dias'] . ' dias');
}

cabecalho(primeiraMaiuscula(mesPorExtenso($mes)), $usuario, 'index.php');
?>
<nav class="meses" aria-label="Trocar de mês">
    <a href="?mes=<?= $mes->modify('-1 month')->format('Y-m') ?>"><?= primeiraMaiuscula(MESES[(int) $mes->modify('-1 month')->format('n')]) ?></a>
    <span aria-current="date"><?= primeiraMaiuscula(mesPorExtenso($mes)) ?></span>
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
<h1>Cadastre sua primeira conta mensal</h1>
<p>Aluguel, internet, luz: tudo o que vence todo mês. O MiDinero avisa por e-mail até você marcar como paga.</p>
<p><a class="botao" href="conta.php">Cadastrar conta mensal</a></p>
<?php endif ?>

<?php foreach (['atrasada' => 'Atrasadas', 'aberta' => 'A vencer', 'paga' => 'Pagas'] as $grupo => $nomeGrupo): ?>
<?php if ($grupos[$grupo]): ?>
<section>
    <h2><?= $nomeGrupo ?></h2>
    <ul class="boletos">
    <?php foreach ($grupos[$grupo] as $c): $venc = new DateTimeImmutable($c['vencimento']); ?>
        <li class="boleto <?= $grupo ?><?= $grupo === 'aberta' && $c['dias'] <= 3 ? ' perto' : '' ?>">
            <a class="boleto-link" href="cobranca.php?id=<?= (int) $c['id'] ?>">
                <span class="dia"><b><?= $venc->format('d') ?></b> <?= mb_substr(MESES[(int) $venc->format('n')], 0, 3) ?></span>
                <span class="quem"><b><?= e(primeiraMaiuscula($c['nome'])) ?></b>
                    <span><?= e(prazo($c)) ?></span></span>
                <span class="quanto"><?= dinheiro($c['valor_pago'] ?? $c['valor']) ?>
                    <?php if ($c['valor_variavel'] && !$c['pago_em']): ?><small>estimado</small><?php endif ?></span>
                <span class="acao"><?= $c['pago_em'] ? 'Pago' : 'Pagar' ?></span>
            </a>
        </li>
    <?php endforeach ?>
    </ul>
</section>
<?php endif ?>
<?php endforeach ?>
<?php rodape();
