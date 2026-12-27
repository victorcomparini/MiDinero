<?php
require __DIR__ . '/../src/inicio.php';

$usuario = exigirLogin();
$uid = (int) $usuario['id'];
$cartoes = cartoesDe($uid);

function linhaDeFatura(array $f): void
{
    $fechou = faturaFechou($f);
    $dias = diasAteVencer($f['vencimento']);
    if ($f['pago_em']) {
        $texto = 'Paga em ' . dataBr($f['pago_em']) . ', ' . $f['banco_pago'];
    } elseif ($fechou) {
        $texto = prazo($f) . ', em ' . dataBr($f['vencimento']);
    } else {
        $texto = 'Fecha em ' . dataBr($f['fechamento']) . ', vence em ' . dataBr($f['vencimento']);
    }
    ?>
    <li><a href="fatura.php?id=<?= (int) $f['id'] ?>">
        <span class="lista-texto"><b><?= primeiraMaiuscula(mesPorExtenso(new DateTimeImmutable($f['competencia']))) ?></b>
            <span<?= !$f['pago_em'] && $dias < 0 ? ' class="em-atraso"' : '' ?>><?= e($texto) ?></span></span>
        <span class="lista-valor"><?= dinheiro($f['pago_em'] ? $f['valor_pago'] : $f['total']) ?></span>
    </a></li>
    <?php
}

cabecalho('Cartões', $usuario, 'cartoes.php');
?>
<div class="titulo-acao">
    <h1>Cartões de crédito</h1>
    <a class="botao" href="cartao.php">Cadastrar cartão</a>
</div>
<?php if (!$cartoes): ?>
<p>Com o cartão cadastrado, as compras no crédito vão para a fatura e só saem do seu saldo quando você pagar. O MiDinero também avisa do vencimento.</p>
<?php endif ?>
<?php foreach ($cartoes as $cartao):
    $mesAberto = mesDaFatura($cartao, hoje());
    garantirFatura($cartao, $mesAberto);
    $grupos = ['Para pagar' => [], 'Aberta' => [], 'Próximas' => [], 'Pagas' => []];
    foreach (faturasDoCartao($uid, (int) $cartao['id']) as $f) {
        if ($f['pago_em']) {
            array_unshift($grupos['Pagas'], $f);
        } elseif ($f['competencia'] === $mesAberto->format('Y-m-d')) {
            $grupos['Aberta'][] = $f;
        } elseif ((float) $f['total'] > 0) {
            $grupos[faturaFechou($f) ? 'Para pagar' : 'Próximas'][] = $f;
        }
    }
    $pagas = array_pop($grupos); ?>
<section>
    <h2><?= e($cartao['nome']) ?></h2>
    <p class="nota">Fecha dia <?= (int) $cartao['dia_fechamento'] ?> e vence dia <?= (int) $cartao['dia_vencimento'] ?>. <a href="cartao.php?id=<?= (int) $cartao['id'] ?>">Editar cartão</a></p>
    <?php foreach ($grupos as $nome => $faturas): if ($faturas): ?>
    <h3><?= $nome ?></h3>
    <ul class="lista"><?php array_map('linhaDeFatura', $faturas) ?></ul>
    <?php endif; endforeach ?>
    <?php if ($pagas): ?>
    <details><summary>Ver faturas pagas</summary>
        <ul class="lista"><?php array_map('linhaDeFatura', $pagas) ?></ul>
    </details>
    <?php endif ?>
</section>
<?php endforeach ?>
<?php rodape();
