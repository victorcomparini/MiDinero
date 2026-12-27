<?php
require __DIR__ . '/../src/inicio.php';

$usuario = exigirLogin();
$uid = (int) $usuario['id'];
$f = buscarFatura($uid, idDe($_GET, 'id')) ?? naoEncontrado();
$id = (int) $f['id'];
$itens = itensDaFatura($uid, $id);
$bancos = array_column(bancosComSaldo($uid), 'nome', 'id');
$mes = new DateTimeImmutable($f['competencia']);
$fechou = faturaFechou($f);
$erros = [];

if (recebeuPost()) {
    if (campo('acao') === 'desfazer') {
        desfazerPagamentoFatura($uid, $id);
        avisar('Pagamento desfeito. Os lembretes desta fatura voltam a valer.');
        redirecionar('fatura.php?id=' . $id);
    }
    $valor = lerDinheiro(campo('valor'));
    $data = lerData(campo('data'));
    $banco = idDe($_POST, 'banco');
    if (!$fechou || !$itens) {
        $erros[] = 'Só dá para pagar uma fatura fechada e com compras.';
    }
    if ($valor === null || (float) $valor <= 0) {
        $erros[] = 'Informe o valor pago, como 1.250,00.';
    }
    if (!$data || $data > hoje()) {
        $erros[] = 'Informe a data do pagamento. Ela não pode ser futura.';
    }
    if (!isset($bancos[$banco])) {
        $erros[] = 'Escolha o banco usado no pagamento.';
    }
    if (!$erros) {
        pagarFatura($uid, $id, $banco, $data, $valor)
            ? avisar('Fatura paga. ' . dinheiro($valor) . ' saíram de ' . $bancos[$banco] . '.')
            : avisar('Esta fatura já estava marcada como paga.');
        redirecionar('fatura.php?id=' . $id);
    }
}

$titulo = 'Fatura de ' . mesPorExtenso($mes);
cabecalho($titulo, $usuario, 'cartoes.php');
?>
<h1><?= e($f['cartao']) ?>, fatura de <?= mesPorExtenso($mes) ?></h1>
<dl class="dados">
    <div><dt><?= $fechou ? 'Total' : 'Total até agora' ?></dt><dd><?= dinheiro($f['total']) ?></dd></div>
    <div><dt><?= $fechou ? 'Fechou em' : 'Fecha em' ?></dt><dd><?= dataBr($f['fechamento']) ?></dd></div>
    <div><dt>Vencimento</dt><dd><?= dataBr($f['vencimento']) ?></dd></div>
</dl>
<?php mostrarErros($erros) ?>
<?php if ($f['pago_em']): ?>
<p>Paga em <?= dataBr($f['pago_em']) ?> com <?= e($f['banco_pago']) ?>, no valor de <?= dinheiro($f['valor_pago']) ?>.</p>
<form method="post" class="formulario">
    <?= campoCsrf() ?><input type="hidden" name="acao" value="desfazer">
    <button class="botao secundario" data-confirmar="Desfazer o pagamento desta fatura? O valor volta para o saldo.">Desfazer pagamento</button>
</form>
<?php elseif (!$fechou): ?>
<p>Esta fatura ainda recebe compras. O pagamento fica disponível quando ela fechar.</p>
<?php elseif ($itens && !$bancos): ?>
<p>Para registrar o pagamento, cadastre primeiro o banco de onde o dinheiro sai.</p>
<p><a class="botao" href="bancos.php">Cadastrar banco</a></p>
<?php elseif ($itens): ?>
<section>
<h2>Pagar fatura</h2>
<form method="post" class="formulario">
    <?= campoCsrf() ?>
    <label>Valor pago <input name="valor" inputmode="decimal" data-dinheiro value="<?= e(campo('valor') ?: valorCampo($f['total'])) ?>" required>
        <small>Se o banco cobra outro valor, confira na lista abaixo se falta alguma compra.</small></label>
    <div class="lado-a-lado">
        <label>Data do pagamento <input type="date" name="data" max="<?= hoje()->format('Y-m-d') ?>" value="<?= e(campo('data') ?: hoje()->format('Y-m-d')) ?>" required></label>
        <label>Banco usado <select name="banco" required><?= opcoes($bancos, campo('banco') ?: ultimoBanco($uid)) ?></select></label>
    </div>
    <button class="botao">Marcar como paga</button>
</form>
</section>
<?php endif ?>

<section>
<h2>Compras</h2>
<?php if (!$itens): ?>
<p>Nenhuma compra nesta fatura.</p>
<?php else: ?>
<ul class="lista">
<?php foreach ($itens as $i): ?>
    <li><a href="<?= $i['cobranca_id'] ? 'cobranca.php?id=' . (int) $i['cobranca_id'] : 'lancamento.php?tipo=despesa&amp;id=' . (int) $i['id'] ?>">
        <span class="cor" style="background:<?= e($i['cor']) ?>"></span>
        <span class="lista-texto"><b><?= e($i['descricao']) ?></b>
            <span><?= dataBr($i['data']) ?>, <?= e($i['categoria']) ?><?= $i['parcelas'] > 1 ? ', parcela ' . (int) $i['numero'] . ' de ' . (int) $i['parcelas'] : '' ?></span></span>
        <span class="lista-valor"><?= dinheiro($i['valor']) ?></span>
    </a></li>
<?php endforeach ?>
</ul>
<?php endif ?>
</section>
<p><a href="cartoes.php">Voltar para cartões</a></p>
<?php rodape();
