<?php
require __DIR__ . '/../src/inicio.php';

$usuario = exigirLogin();
$uid = (int) $usuario['id'];
$id = idDe($_GET, 'id');
$cartao = isset($_GET['id']) ? (buscarCartao($uid, $id) ?? naoEncontrado()) : null;
$erros = [];

if (recebeuPost()) {
    if ($cartao && campo('acao') === 'excluir') {
        if (excluirCartao($uid, $id)) {
            avisar($cartao['nome'] . ' excluído. As compras já pagas continuam no histórico.');
            redirecionar('cartoes.php');
        }
        avisar($cartao['nome'] . ' tem fatura a pagar. Pague ou exclua as compras antes de excluir o cartão.', 'erro');
        redirecionar('cartao.php?id=' . $id);
    }
    $v = [
        'nome' => campo('nome'),
        'dia_fechamento' => idDe($_POST, 'dia_fechamento'),
        'dia_vencimento' => idDe($_POST, 'dia_vencimento'),
        'lembrete_ativo' => isset($_POST['lembrete_ativo']) ? 1 : 0,
        'dias_antecedencia' => campo('dias_antecedencia') === '' ? 3 : idDe($_POST, 'dias_antecedencia'),
    ];
    if (!tamanhoEntre($v['nome'], 1, 60)) {
        $erros[] = 'Informe o nome do cartão, com até 60 letras.';
    }
    foreach (['dia_fechamento' => 'fechamento', 'dia_vencimento' => 'vencimento'] as $campo => $nome) {
        if ($v[$campo] < 1 || $v[$campo] > 31) {
            $erros[] = "O dia do $nome vai de 1 a 31.";
        }
    }
    if ($v['dias_antecedencia'] > 30) {
        $erros[] = 'O lembrete pode começar no máximo 30 dias antes.';
    }
    foreach (cartoesDe($uid) as $outro) {
        if ((int) $outro['id'] !== $id && mb_strtolower($outro['nome']) === mb_strtolower($v['nome'])) {
            $erros[] = 'Você já tem um cartão com esse nome.';
        }
    }
    if (!$erros) {
        salvarCartao($uid, $id, $v);
        avisar($v['nome'] . ($cartao ? ' atualizado.' : ' cadastrado.'));
        redirecionar('cartoes.php');
    }
} else {
    $v = $cartao ?? ['nome' => '', 'dia_fechamento' => '', 'dia_vencimento' => '', 'lembrete_ativo' => 1, 'dias_antecedencia' => 3];
}

cabecalho($cartao ? 'Editar cartão' : 'Cadastrar cartão', $usuario, 'cartoes.php');
?>
<h1><?= $cartao ? 'Editar ' . e($cartao['nome']) : 'Cadastrar cartão' ?></h1>
<?php mostrarErros($erros) ?>
<form method="post" class="formulario">
    <?= campoCsrf() ?>
    <label>Nome <input name="nome" value="<?= e($v['nome']) ?>" maxlength="60" placeholder="Nubank" required>
        <small>Não informe o número do cartão. O MiDinero não precisa dele.</small></label>
    <div class="lado-a-lado">
        <label>Dia do fechamento <input type="number" name="dia_fechamento" min="1" max="31" value="<?= e($v['dia_fechamento']) ?>" required></label>
        <label>Dia do vencimento <input type="number" name="dia_vencimento" min="1" max="31" value="<?= e($v['dia_vencimento']) ?>" required></label>
    </div>
    <p class="nota">Compras feitas no dia do fechamento ou depois entram na fatura seguinte. Os dois dias aparecem na fatura do banco.<?php if ($cartao): ?>
        Se mudar os dias, vale para as faturas que ainda não fecharam. As compras já lançadas ficam na fatura em que estão.<?php endif ?></p>
    <fieldset>
        <legend>Lembrete por e-mail</legend>
        <label class="marcar"><input type="checkbox" name="lembrete_ativo"<?= $v['lembrete_ativo'] ? ' checked' : '' ?>>
            <span>Avisar da fatura até eu pagar</span></label>
        <label>Começar quantos dias antes <input type="number" name="dias_antecedencia" min="0" max="30" value="<?= e($v['dias_antecedencia']) ?>"></label>
    </fieldset>
    <button class="botao"><?= $cartao ? 'Salvar cartão' : 'Cadastrar cartão' ?></button>
</form>
<?php if ($cartao): ?>
<form method="post" class="zona-excluir">
    <?= campoCsrf() ?><input type="hidden" name="acao" value="excluir">
    <button class="link perigo" data-confirmar="Excluir o cartão <?= e($cartao['nome']) ?>?">Excluir cartão</button>
</form>
<?php endif ?>
<p><a href="cartoes.php">Voltar para cartões</a></p>
<?php rodape();
