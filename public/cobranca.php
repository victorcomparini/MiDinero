<?php
require __DIR__ . '/../src/inicio.php';

$usuario = exigirLogin();
$uid = (int) $usuario['id'];
$c = buscarCobranca($uid, idDe($_GET, 'id')) ?? naoEncontrado();
$id = (int) $c['id'];
$nome = primeiraMaiuscula($c['nome']);
$meios = meiosDePagamento($uid);
$erros = [];
$voltar = 'contas-do-mes.php?mes=' . (diasAteVencer($c['vencimento']) < 0 && !$c['pago_em'] ? mesAtual()->format('Y-m') : substr($c['vencimento'], 0, 7));

if (recebeuPost()) {
    if (campo('acao') === 'desfazer') {
        try {
            desfazerPagamento($uid, $id);
        } catch (FaturaPaga $erro) {
            avisar($erro->getMessage(), 'erro');
            redirecionar('cobranca.php?id=' . $id);
        }
        avisar("Pagamento desfeito. Os lembretes de $nome voltam a valer.");
        redirecionar('cobranca.php?id=' . $id);
    }
    $valor = lerDinheiro(campo('valor'));
    $data = lerData(campo('data'));
    $meio = lerMeio(campo('meio'), $meios);
    if ($valor === null || (float) $valor <= 0) {
        $erros[] = 'Informe o valor pago, como 1.250,00.';
    }
    if (!$data || $data > hoje()) {
        $erros[] = 'Informe a data do pagamento. Ela não pode ser futura.';
    }
    if (!$meio) {
        $erros[] = 'Escolha de onde o dinheiro sai.';
    }
    if (!$erros) {
        try {
            pagarCobranca($uid, $id, $meio[0], $data, $valor, isset(FORMAS_BANCO[campo('forma')]) ? campo('forma') : null, $meio[1])
                ? avisar("$nome paga. Os lembretes deste mês pararam.")
                : avisar("$nome já estava marcada como paga.");
            redirecionar($voltar);
        } catch (FaturaPaga $erro) {
            $erros[] = $erro->getMessage();
        }
    }
}

cabecalho($nome, $usuario, 'contas-do-mes.php');
?>
<h1><?= e($nome) ?></h1>
<dl class="dados">
    <div><dt>Vencimento</dt><dd><?= dataBr($c['vencimento']) ?></dd></div>
    <div><dt><?= $c['valor_variavel'] ? 'Valor estimado' : 'Valor' ?></dt><dd><?= dinheiro($c['valor']) ?></dd></div>
    <div><dt>Categoria</dt><dd><?= e($c['categoria']) ?></dd></div>
</dl>
<?php mostrarErros($erros) ?>
<?php if ($c['pago_em']): ?>
<p>Paga em <?= dataBr($c['pago_em']) ?> com <?= e($c['banco_pago']) ?>, no valor de <?= dinheiro($c['valor_pago']) ?>.</p>
<form method="post" class="formulario">
    <?= campoCsrf() ?><input type="hidden" name="acao" value="desfazer">
    <button class="botao secundario" data-confirmar="Desfazer o pagamento de <?= e($nome) ?>? A despesa também será removida.">Desfazer pagamento</button>
</form>
<?php elseif (!$meios): ?>
<p>Para registrar o pagamento, cadastre primeiro o banco de onde o dinheiro sai.</p>
<p><a class="botao" href="bancos.php">Cadastrar banco</a></p>
<?php else: ?>
<form method="post" class="formulario" data-meio>
    <?= campoCsrf() ?><input type="hidden" name="acao" value="pagar">
    <label>Valor pago <input name="valor" inputmode="decimal" data-dinheiro value="<?= e(campo('valor') ?: valorCampo($c['valor'])) ?>" required></label>
    <label>Data do pagamento <input type="date" name="data" max="<?= hoje()->format('Y-m-d') ?>" value="<?= e(campo('data') ?: hoje()->format('Y-m-d')) ?>" required></label>
    <label>Sai de <select name="meio" required><?= opcoesEmGrupos($meios, campo('meio') ?: ultimoMeio($uid, $meios)) ?></select></label>
    <label data-so="banco">Forma de pagamento <select name="forma"><?= opcoes(['' => 'Não informar'] + FORMAS_BANCO, campo('forma')) ?></select></label>
    <button class="botao">Marcar como paga</button>
</form>
<?php endif ?>
<p><a href="<?= e($voltar) ?>">Voltar para o mês</a></p>
<?php rodape();
