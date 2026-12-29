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
$temMovimento = array_sum(array_column($meses, 'entrou')) + array_sum(array_column($meses, 'saiu')) > 0;
$categorias = array_column(categoriasDe($uid, 'despesa'), 'nome', 'id');
$poupancas = poupancasDe($uid);
$projetos = projetosDe($uid);
$itens = itensDe($uid);
$meios = meiosDePagamento($uid);
$meio = ultimoMeio($uid, $meios);
$abertas = [];
foreach (cartoesDe($uid) as $cartao) {
    $abertas[] = buscarFatura($uid, (int) garantirFatura($cartao, mesDaFatura($cartao, hoje()))['id']);
}

cabecalho('Início', $usuario, 'index.php');
if ($bancos) {
    abasDeDashboards($uid);
}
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

<?php if ($poupancas): ?>
<section>
<h2>Guardado</h2>
<ul class="lista">
<?php foreach ($poupancas as $p): ?>
    <li><a href="poupanca.php?id=<?= (int) $p['id'] ?>">
        <span class="lista-texto"><b><?= e($p['nome']) ?></b><span>Rendeu <?= dinheiro($p['rendeu']) ?> até hoje</span></span>
        <span class="lista-valor"><?= dinheiro($p['saldo']) ?></span>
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
<h2>Inventário</h2>
<?php if ($itens): ?>
<p><?= plural(count($itens), 'item', 'itens') ?>, no valor de <b><?= dinheiro(array_sum(array_column($itens, 'valor'))) ?></b>. <a href="inventario.php">Ver inventário</a></p>
<?php if ($garantias = garantiasAcabando($itens)) { listaDeItens($garantias); } ?>
<?php else: ?>
<p>Controle a garantia e as manutenções dos seus móveis e eletrodomésticos. <a href="inventario.php">Abrir inventário</a></p>
<?php endif ?>
</section>
<section>
<h2>Projetos de compra</h2>
<?php if ($projetos): ?>
<?php listaDeProjetos($projetos) ?>
<p class="nota"><a href="projetos.php">Ver todos os projetos</a></p>
<?php else: ?>
<p>Acompanhe o preço do que você quer comprar. <a href="projetos.php">Abrir projetos de compra</a></p>
<?php endif ?>
</section>
<?php endif ?>

<?php if ($bancos): ?>
<section>
<h2>Gastos de <?= MESES[(int) mesAtual()->format('n')] ?></h2>
<?php if ($gastos): ?>
<p>Total de <b><?= dinheiro($totalGasto) ?></b>.</p>
<?php graficoBarras(array_map(fn (array $g): array => $g + ['link' => 'lancamentos.php?tipo=despesa&categoria=' . $g['id']], $gastos), 'saiu') ?>
<?php else: ?>
<p>Nenhum gasto registrado neste mês.</p>
<?php endif ?>
</section>

<?php if ($temMovimento): ?>
<section>
<h2>Quanto entrou e quanto saiu</h2>
<div class="grafico">
<?php
graficoColunas(array_map(fn (array $m): array => ['rotulo' => mb_substr(MESES[(int) $m['mes']->format('n')], 0, 3),
    'titulo' => primeiraMaiuscula(mesPorExtenso($m['mes'])), 'valores' => [$m['entrou'], $m['saiu']]], $meses), [SERIE_GANHOS, SERIE_GASTOS]);
tabelaDeValores(['Mês', 'Entrou', 'Saiu', 'Sobrou'],
    array_map(fn (array $m): array => [$m['mes']->format('m/Y'), $m['entrou'], $m['saiu'], $m['entrou'] - $m['saiu']], array_reverse($meses)));
?>
</div>
</section>
<?php endif ?>
<?php endif ?>
<?php rodape();
