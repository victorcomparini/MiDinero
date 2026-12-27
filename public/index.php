<?php
require __DIR__ . '/../src/inicio.php';

$usuario = exigirLogin();
$uid = (int) $usuario['id'];
gerarCobrancas($uid);

$bancos = bancosComSaldo($uid);
$semana = contasDaSemana($uid);
$gastos = gastosPorCategoria($uid, mesAtual());
$totalGasto = array_sum(array_column($gastos, 'total'));
$meses = movimentoPorMes($uid, 6);
$topo = topoDaEscala(max(array_merge(array_column($meses, 'entrou'), array_column($meses, 'saiu'))));
$categorias = array_column(categoriasDe($uid, 'despesa'), 'nome', 'id');
$meios = meiosDePagamento($uid);
$meio = ultimoMeio($uid, $meios);
$abertas = [];
foreach (cartoesDe($uid) as $cartao) {
    $abertas[] = buscarFatura($uid, (int) garantirFatura($cartao, mesDaFatura($cartao, hoje()))['id']);
}

function altura(float $valor, float $maior): string
{
    return $maior > 0 ? number_format($valor / $maior * 100, 2, '.', '') . '%' : '0%';
}

/** Primeiro número redondo acima do maior valor, para a escala do gráfico. */
function topoDaEscala(float $maior): float
{
    if ($maior <= 0) {
        return 0.0;
    }
    $base = 10 ** floor(log10($maior));
    foreach ([1, 2, 4, 6, 8, 10] as $vezes) {
        if ($vezes * $base >= $maior) {
            return (float) ($vezes * $base);
        }
    }
    return $maior;
}

cabecalho('Início', $usuario, 'index.php');
?>
<?php if (!$bancos): ?>
<h1>Comece pelos seus bancos</h1>
<p>Cadastre onde seu dinheiro está. Depois, registre o que gasta e o que recebe para acompanhar o saldo.</p>
<p><a class="botao" href="bancos.php">Cadastrar banco</a></p>
<?php else: ?>
<h1 class="saldo-total"><small>Saldo em todos os bancos</small> <?= dinheiro(array_sum(array_column($bancos, 'saldo'))) ?></h1>
<?php if (count($bancos) > 1): ?>
<dl class="dados">
<?php foreach ($bancos as $b): ?>
    <div><dt><?= e($b['nome']) ?></dt><dd><?= dinheiro($b['saldo']) ?></dd></div>
<?php endforeach ?>
</dl>
<?php endif ?>

<section>
<h2>Quanto você gastou agora?</h2>
<?php if ($categorias): ?>
<form method="post" action="lancamento.php?tipo=despesa" class="rapido">
    <?= campoCsrf() ?>
    <input type="hidden" name="data" value="<?= hoje()->format('Y-m-d') ?>">
    <input type="hidden" name="voltar" value="inicio">
    <label>Valor <input name="valor" inputmode="decimal" data-dinheiro placeholder="5,00" required></label>
    <label>Categoria <select name="categoria_id" required><?= opcoes(['' => 'Escolha'] + $categorias, '') ?></select></label>
    <label>Sai de <select name="meio" required><?= opcoesEmGrupos($meios, $meio) ?></select></label>
    <button class="botao">Lançar</button>
</form>
<p class="nota">Entra com a data de hoje. <a href="lancamento.php?tipo=despesa">Informar data, descrição ou parcelas</a></p>
<?php endif ?>
<p><a href="lancamento.php?tipo=entrada">Registrar entrada</a></p>
</section>
<?php endif ?>

<?php if ($abertas): ?>
<section>
<h2><?= count($abertas) > 1 ? 'Faturas abertas' : 'Fatura aberta' ?></h2>
<ul class="lista">
<?php foreach ($abertas as $f): ?>
    <li><a href="fatura.php?id=<?= (int) $f['id'] ?>">
        <span class="lista-texto"><b><?= e($f['cartao']) ?></b><span>Fecha em <?= dataBr($f['fechamento']) ?></span></span>
        <span class="lista-valor"><?= dinheiro($f['total']) ?></span>
    </a></li>
<?php endforeach ?>
</ul>
</section>
<?php endif ?>

<section>
<h2>Contas da semana</h2>
<?php if ($semana): ?>
<?php listaDeBoletos($semana) ?>
<?php else: ?>
<p>Nada atrasado nem vencendo nos próximos 7 dias.</p>
<?php endif ?>
<p class="nota"><a href="contas-do-mes.php">Ver todas as contas do mês</a></p>
</section>

<?php if ($bancos): ?>
<section>
<h2>Gastos de <?= MESES[(int) mesAtual()->format('n')] ?></h2>
<?php if ($gastos): ?>
<p>Total de <b><?= dinheiro($totalGasto) ?></b>.</p>
<ul class="barras">
<?php foreach ($gastos as $g): ?>
    <li><a href="lancamentos.php?tipo=despesa&amp;categoria=<?= (int) $g['id'] ?>">
        <span class="barras-nome"><?= e($g['nome']) ?></span>
        <span class="barras-valor"><?= dinheiro($g['total']) ?></span>
        <span class="barras-trilho"><span style="width:<?= altura((float) $g['total'], (float) $gastos[0]['total']) ?>"></span></span>
    </a></li>
<?php endforeach ?>
</ul>
<?php else: ?>
<p>Nenhum gasto registrado neste mês.</p>
<?php endif ?>
</section>

<?php if ($topo > 0): ?>
<section>
<h2>Quanto entrou e quanto saiu</h2>
<div class="grafico">
    <p class="legenda"><span class="chave entrou"></span>Entrou <span class="chave saiu"></span>Saiu <small>em reais</small></p>
    <div class="colunas" aria-hidden="true">
        <div class="escala"><?php foreach ([1, 0.5] as $parte): ?><span style="top:<?= (1 - $parte) * 100 ?>%"><?= number_format($topo * $parte, $topo < 10 ? 2 : 0, ',', '.') ?></span><?php endforeach ?></div>
    <?php foreach ($meses as $m): $nomeMes = mb_substr(MESES[(int) $m['mes']->format('n')], 0, 3); ?>
        <div class="coluna-mes" tabindex="-1">
            <div class="par">
                <span class="entrou" style="height:<?= altura($m['entrou'], $topo) ?>"></span>
                <span class="saiu" style="height:<?= altura($m['saiu'], $topo) ?>"></span>
            </div>
            <span><?= $nomeMes ?></span>
            <div class="dica"><b><?= primeiraMaiuscula(mesPorExtenso($m['mes'])) ?></b>
                <span><span class="chave entrou"></span>Entrou <?= dinheiro($m['entrou']) ?></span>
                <span><span class="chave saiu"></span>Saiu <?= dinheiro($m['saiu']) ?></span></div>
        </div>
    <?php endforeach ?>
    </div>
    <details>
        <summary>Ver os valores em tabela</summary>
        <div class="rolagem"><table>
            <thead><tr><th scope="col">Mês</th><th scope="col">Entrou</th><th scope="col">Saiu</th><th scope="col">Sobrou</th></tr></thead>
            <tbody>
            <?php foreach (array_reverse($meses) as $m): ?>
                <tr><th scope="row"><?= $m['mes']->format('m/Y') ?></th><td><?= dinheiro($m['entrou']) ?></td><td><?= dinheiro($m['saiu']) ?></td><td><?= dinheiro($m['entrou'] - $m['saiu']) ?></td></tr>
            <?php endforeach ?>
            </tbody>
        </table></div>
    </details>
</div>
</section>
<?php endif ?>
<?php endif ?>
<?php rodape();
