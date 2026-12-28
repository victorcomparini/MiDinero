<?php
require __DIR__ . '/../src/inicio.php';

$usuario = exigirLogin();
$uid = (int) $usuario['id'];
$bancos = array_column(bancosComSaldo($uid), null, 'id');
$id = idDe($_GET, 'editar');
$atual = isset($_GET['editar']) ? ($bancos[$id] ?? naoEncontrado()) : null;
$poupancas = poupancasDe($uid);
$erros = [];

if (recebeuPost()) {
    if ($atual && campo('acao') === 'excluir') {
        if ((int) $atual['movimentos'] > 0) {
            avisar($atual['nome'] . ' tem lançamentos registrados e não pode ser excluído.', 'erro');
        } else {
            executar('DELETE FROM contas_bancarias WHERE id = ? AND usuario_id = ?', [$id, $uid]);
            avisar($atual['nome'] . ' excluído.');
        }
        redirecionar('bancos.php');
    }
    $nome = campo('nome');
    $banco = campo('banco');
    $saldo = lerDinheiro(campo('saldo_inicial') === '' ? '0' : campo('saldo_inicial'), true);
    if (!tamanhoEntre($nome, 1, 60) || !tamanhoEntre($banco, 0, 60)) {
        $erros[] = 'Informe o nome, com até 60 letras.';
    }
    if ($saldo === null) {
        $erros[] = 'Informe o saldo inicial, como 1.250,00.';
    }
    if (!$erros) {
        try {
            if ($atual) {
                executar('UPDATE contas_bancarias SET nome = ?, banco = ?, saldo_inicial = ? WHERE id = ? AND usuario_id = ?', [$nome, $banco, $saldo, $id, $uid]);
            } else {
                executar('INSERT INTO contas_bancarias (nome, banco, saldo_inicial, usuario_id) VALUES (?, ?, ?, ?)', [$nome, $banco, $saldo, $uid]);
            }
            avisar($nome . ($atual ? ' atualizado.' : ' cadastrado.'));
            redirecionar('bancos.php');
        } catch (PDOException $erro) {
            if (!nomeRepetido($erro)) {
                throw $erro;
            }
            $erros[] = 'Você já tem uma conta bancária com esse nome.';
        }
    }
}
$v = $erros ? ['nome' => campo('nome'), 'banco' => campo('banco'), 'saldo_inicial' => campo('saldo_inicial')]
    : ($atual ? ['nome' => $atual['nome'], 'banco' => $atual['banco'], 'saldo_inicial' => valorCampo($atual['saldo_inicial'])] : ['nome' => '', 'banco' => '', 'saldo_inicial' => '']);

cabecalho('Bancos', $usuario, 'bancos.php');
?>
<h1>Bancos e poupanças</h1>
<?php if ($bancos): ?>
<p>Saldo de todos: <b><?= dinheiro(array_sum(array_column($bancos, 'saldo'))) ?></b></p>
<?php if (count($bancos) > 1): ?><p><a href="lancamento.php?tipo=transferencia">Transferir entre bancos</a></p><?php endif ?>
<ul class="lista">
<?php foreach ($bancos as $b): ?>
    <li><a href="?editar=<?= (int) $b['id'] ?>#formulario">
        <span class="lista-texto"><b><?= e($b['nome']) ?></b><span><?= e($b['banco']) ?></span></span>
        <span class="lista-valor"><?= dinheiro($b['saldo']) ?></span>
    </a></li>
<?php endforeach ?>
</ul>
<?php else: ?>
<p>Cadastre de onde sai o dinheiro das suas contas. Pode ser um banco ou a carteira.</p>
<?php endif ?>

<?php if (!$atual): ?>
<section>
<h2>Poupanças</h2>
<?php if ($poupancas): ?>
<p>Total guardado: <b><?= dinheiro(array_sum(array_column($poupancas, 'saldo'))) ?></b></p>
<ul class="lista">
<?php foreach ($poupancas as $p): ?>
    <li><a href="poupanca.php?id=<?= (int) $p['id'] ?>">
        <span class="lista-texto"><b><?= e($p['nome']) ?></b><span>Rendeu <?= dinheiro($p['rendeu']) ?> até hoje</span></span>
        <span class="lista-valor"><?= dinheiro($p['saldo']) ?></span>
    </a></li>
<?php endforeach ?>
</ul>
<?php else: ?>
<p>Acompanhe quanto você guardou e quanto já rendeu.</p>
<?php endif ?>
<p class="acoes"><a href="poupanca-cadastro.php">Cadastrar poupança</a> <a href="simulador.php">Simular rendimento</a></p>
</section>
<?php endif ?>

<h2 id="formulario"><?= $atual ? 'Editar ' . e($atual['nome']) : 'Cadastrar banco' ?></h2>
<?php mostrarErros($erros) ?>
<form method="post" class="formulario">
    <?= campoCsrf() ?>
    <label>Nome <input name="nome" value="<?= e($v['nome']) ?>" maxlength="60" placeholder="Conta corrente" required></label>
    <label>Banco <input name="banco" value="<?= e($v['banco']) ?>" maxlength="60" placeholder="Itaú"></label>
    <label>Saldo inicial <input name="saldo_inicial" inputmode="decimal" data-dinheiro value="<?= e($v['saldo_inicial']) ?>" placeholder="0,00">
        <small>Quanto havia na conta antes de começar a usar o MiDinero.</small></label>
    <button class="botao"><?= $atual ? 'Salvar banco' : 'Cadastrar banco' ?></button>
</form>
<?php if ($atual): ?>
<form method="post" class="zona-excluir">
    <?= campoCsrf() ?><input type="hidden" name="acao" value="excluir">
    <button class="link perigo" data-confirmar="Excluir <?= e($atual['nome']) ?>?">Excluir banco</button>
</form>
<p><a href="bancos.php">Cancelar edição</a></p>
<?php endif ?>
<?php rodape();
