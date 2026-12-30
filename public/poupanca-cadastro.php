<?php
// Cadastra ou edita uma poupança.
require __DIR__ . '/../src/inicio.php';

$usuario = exigirLogin();
$uid = (int) $usuario['id'];
$id = idDe($_GET, 'id');
$atual = isset($_GET['id']) ? (buscarPoupanca($uid, $id) ?? naoEncontrado()) : null;
$erros = [];

if (recebeuPost()) {
    if ($atual && campo('acao') === 'excluir') {
        if (excluirPoupanca($uid, $atual)) {
            avisar($atual['nome'] . ' excluída.');
            redirecionar('poupancas.php');
        }
        avisar($atual['nome'] . ' ainda tem ' . dinheiro($atual['saldo']) . '. Resgate o saldo antes de excluir.', 'erro');
        redirecionar('poupanca-cadastro.php?id=' . $id);
    }
    $nome = campo('nome');
    $banco = campo('banco');
    $taxa = lerTaxa(campo('taxa'), campo('unidade'));
    $data = lerData(campo('data'));
    $jaTem = lerDinheiro(campo('ja_tem') === '' ? '0' : campo('ja_tem'));
    if (!tamanhoEntre($nome, 1, 60) || !tamanhoEntre($banco, 0, 60)) {
        $erros[] = 'Informe o nome, com até 60 letras.';
    }
    if ($taxa === null) {
        $erros[] = 'Informe o rendimento, como 0,04. O limite é ' . mostrarTaxa(TAXA_MAXIMA) . ' ao dia.';
    }
    if ($jaTem === null) {
        $erros[] = 'Informe quanto já está guardado, como 1.250,00.';
    }
    if (!$data || $data > hoje()) {
        $erros[] = 'Informe a data. Ela não pode ser futura.';
    }
    foreach (poupancasDe($uid) as $outra) {
        if ((int) $outra['id'] !== $id && mb_strtolower($outra['nome']) === mb_strtolower($nome)) {
            $erros[] = 'Você já tem uma poupança com esse nome.';
        }
    }
    if (!$erros && !$atual) {
        $id = criarPoupanca($uid, $nome, $banco, $taxa, $jaTem, $data->format('Y-m-d'));
        avisar($nome . ' cadastrada.');
        redirecionar('poupanca.php?id=' . $id);
    }
    if (!$erros) {
        try {
            // A tela mostra a taxa com até 6 casas: diferença menor que isso não é mudança.
            if (abs($taxa - $atual['taxa']) > 0.000001) {
                mudarTaxa($uid, $id, $taxa, $data->format('Y-m-d'));
            }
            gravarLinha('poupancas', $uid, $id, ['nome' => $nome, 'banco' => $banco]);
            avisar($nome . ' atualizada.');
            redirecionar('poupanca.php?id=' . $id);
        } catch (SaldoInsuficiente $erro) {
            $erros[] = 'Com essa taxa, um resgate já registrado passaria do saldo. Confira a taxa e a data.';
        }
    }
}
$v = fn (string $campo, string $padrao): string => isset($_POST[$campo]) ? campo($campo) : $padrao;

cabecalho($atual ? 'Editar poupança' : 'Cadastrar poupança', $usuario, 'poupancas.php');
?>
<h1><?= $atual ? 'Editar ' . e($atual['nome']) : 'Cadastrar poupança' ?></h1>
<?php mostrarErros($erros) ?>
<form method="post" class="formulario" data-taxa>
    <?= campoCsrf() ?>
    <label>Nome <input name="nome" value="<?= e($v('nome', $atual['nome'] ?? '')) ?>" maxlength="60" placeholder="Reserva de emergência" required></label>
    <label>Banco onde está <input name="banco" value="<?= e($v('banco', $atual['banco'] ?? '')) ?>" maxlength="60" placeholder="Nubank"></label>
    <div>
        <div class="lado-a-lado">
            <label>Rendimento em % <input name="taxa" inputmode="decimal" value="<?= e($v('taxa', $atual ? rtrim(mostrarTaxa($atual['taxa'], 6), '%') : '')) ?>" placeholder="0,04" required></label>
            <label>Por <select name="unidade"><?= opcoes(['dia' => 'dia', 'mes' => 'mês', 'ano' => 'ano'], $v('unidade', 'dia')) ?></select></label>
        </div>
        <small data-equivale>Se só souber a taxa por mês ou por ano, troque ao lado. O sistema converte.</small>
    </div>
    <?php if ($atual): ?>
    <label>Se mudou o rendimento, vale a partir de <input type="date" name="data" max="<?= hoje()->format('Y-m-d') ?>" value="<?= e($v('data', hoje()->format('Y-m-d'))) ?>" required>
        <small>O que rendeu antes dessa data não muda.</small></label>
    <?php else: ?>
    <div class="lado-a-lado">
        <label>Quanto já tem guardado <input name="ja_tem" inputmode="decimal" data-dinheiro value="<?= e($v('ja_tem', '')) ?>" placeholder="0,00"></label>
        <label>Nesta data <input type="date" name="data" max="<?= hoje()->format('Y-m-d') ?>" value="<?= e($v('data', hoje()->format('Y-m-d'))) ?>" required></label>
    </div>
    <small>O que já está guardado não sai do saldo dos seus bancos.</small>
    <?php endif ?>
    <button class="botao"><?= $atual ? 'Salvar poupança' : 'Cadastrar poupança' ?></button>
</form>
<?php if ($atual): ?>
<form method="post" class="zona-excluir">
    <?= campoCsrf() ?><input type="hidden" name="acao" value="excluir">
    <button class="link perigo" data-confirmar="Excluir a poupança <?= e($atual['nome']) ?>?">Excluir poupança</button>
</form>
<p><a href="poupanca.php?id=<?= $id ?>">Voltar para a poupança</a></p>
<?php else: ?>
<p><a href="poupancas.php">Voltar para poupanças</a></p>
<?php endif ?>
<?php rodape();
