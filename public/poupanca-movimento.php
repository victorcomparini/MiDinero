<?php
// Guarda, resgata ou acerta o saldo de uma poupança. Também edita e exclui um movimento.
require __DIR__ . '/../src/inicio.php';

$usuario = exigirLogin();
$uid = (int) $usuario['id'];
$p = buscarPoupanca($uid, idDe($_GET, 'poupanca')) ?? naoEncontrado();
$pid = (int) $p['id'];
$id = idDe($_GET, 'id');
$atual = isset($_GET['id'])
    ? (buscarUm('SELECT * FROM poupanca_movimentos WHERE id = ? AND poupanca_id = ? AND usuario_id = ?', [$id, $pid, $uid]) ?? naoEncontrado())
    : null;
$tipo = $atual['tipo'] ?? (is_string($_GET['tipo'] ?? null) ? $_GET['tipo'] : '');
if (!isset(TIPOS_MOVIMENTO[$tipo]) || (!$atual && $tipo === 'inicial')) {
    naoEncontrado();
}
$usaBanco = in_array($tipo, ['deposito', 'resgate'], true);
$bancos = array_column(bancosComSaldo($uid), 'nome', 'id');
$erros = [];

if (recebeuPost()) {
    try {
        if ($atual && campo('acao') === 'excluir') {
            excluirMovimento($uid, $pid, $id);
            avisar('Movimento excluído.');
            redirecionar('poupanca.php?id=' . $pid);
        }
        $valor = lerDinheiro(campo('valor'));
        $data = lerData(campo('data'));
        $banco = idDe($_POST, 'banco');
        if ($valor === null || ((float) $valor <= 0 && $tipo !== 'acerto')) {
            $erros[] = 'Informe o valor, como 200,00.';
        }
        if (!$data || $data > hoje()) {
            $erros[] = 'Informe a data. Ela não pode ser futura.';
        }
        if ($usaBanco && !isset($bancos[$banco])) {
            $erros[] = 'Escolha um banco.';
        }
        if (!$erros) {
            salvarMovimento($uid, $pid, $id, ['tipo' => $tipo, 'valor' => $valor, 'data' => $data->format('Y-m-d'), 'conta_bancaria_id' => $usaBanco ? $banco : null]);
            avisar(['deposito' => dinheiro($valor) . ' guardados em ' . $p['nome'] . '.', 'resgate' => dinheiro($valor) . ' resgatados de ' . $p['nome'] . '.',
                'acerto' => 'Saldo acertado.', 'inicial' => 'Saldo inicial atualizado.'][$tipo]);
            redirecionar('poupanca.php?id=' . $pid);
        }
    } catch (SaldoInsuficiente $erro) {
        $erros[] = $tipo === 'resgate' && campo('acao') !== 'excluir'
            ? 'Não há saldo para esse resgate na data informada. Hoje a poupança tem ' . dinheiro($p['saldo']) . '.'
            : 'Um resgate já registrado depende deste valor. Mude ou exclua o resgate antes.';
    }
}
$v = fn (string $campo, string $padrao): string => isset($_POST[$campo]) ? campo($campo) : $padrao;
$titulo = $atual ? 'Editar ' . ['deposito' => 'depósito', 'resgate' => 'resgate', 'acerto' => 'acerto', 'inicial' => 'saldo inicial'][$tipo] : TIPOS_MOVIMENTO[$tipo];
cabecalho($titulo, $usuario, 'poupancas.php');
?>
<h1><?= $titulo ?></h1>
<p><?= e($p['nome']) ?> tem <?= dinheiro($p['saldo']) ?> hoje.</p>
<?php mostrarErros($erros) ?>
<?php if ($usaBanco && !$bancos): ?>
<p>Cadastre primeiro o banco <?= $tipo === 'deposito' ? 'de onde o dinheiro sai' : 'em que o dinheiro entra' ?>.</p>
<p><a class="botao" href="bancos.php">Cadastrar banco</a></p>
<?php else: ?>
<form method="post" class="formulario">
    <?= campoCsrf() ?>
    <div class="lado-a-lado">
        <label><?= $tipo === 'acerto' ? 'Saldo no banco' : 'Valor' ?> <input name="valor" inputmode="decimal" data-dinheiro value="<?= e($v('valor', $atual ? valorCampo($atual['valor']) : '')) ?>" placeholder="200,00" required<?= $atual ? '' : ' autofocus' ?>></label>
        <label>Data <input type="date" name="data" max="<?= hoje()->format('Y-m-d') ?>" value="<?= e($v('data', $atual['data'] ?? hoje()->format('Y-m-d'))) ?>" required></label>
    </div>
    <?php if ($tipo === 'acerto'): ?>
    <small>Informe quanto o aplicativo do banco mostra nessa data. A diferença entra como rendimento, e o cálculo continua a partir daí.</small>
    <?php elseif ($usaBanco): ?>
    <label><?= $tipo === 'deposito' ? 'Sai de' : 'Entra em' ?> <select name="banco" required><?= opcoes($bancos, $v('banco', (string) ($atual['conta_bancaria_id'] ?? ultimoBanco($uid)))) ?></select></label>
    <?php endif ?>
    <button class="botao"><?= $atual ? 'Salvar' : ['deposito' => 'Guardar', 'resgate' => 'Resgatar', 'acerto' => 'Acertar saldo'][$tipo] ?></button>
</form>
<?php endif ?>
<?php if ($atual): ?>
<form method="post" class="zona-excluir">
    <?= campoCsrf() ?><input type="hidden" name="acao" value="excluir">
    <button class="link perigo" data-confirmar="Excluir este movimento de <?= dinheiro($atual['valor']) ?>?">Excluir movimento</button>
</form>
<?php endif ?>
<p><a href="poupanca.php?id=<?= $pid ?>">Voltar para a poupança</a></p>
<?php rodape();
