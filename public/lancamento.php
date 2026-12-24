<?php
// Cadastra e edita despesa, entrada ou transferência, conforme ?tipo=
require __DIR__ . '/../src/inicio.php';

$usuario = exigirLogin();
$uid = (int) $usuario['id'];
$tipo = is_string($_GET['tipo'] ?? null) && isset(TIPOS_LANCAMENTO[$_GET['tipo']]) ? $_GET['tipo'] : naoEncontrado();
$id = idDe($_GET, 'id');
$atual = isset($_GET['id']) ? (buscarLancamento($uid, $tipo, $id) ?? naoEncontrado()) : null;
if (!empty($atual['cobranca_id'])) {
    // Despesa de conta mensal se altera pela própria conta, para os lembretes acompanharem.
    redirecionar('cobranca.php?id=' . $atual['cobranca_id']);
}
$bancos = array_column(bancosComSaldo($uid), 'nome', 'id');
$categorias = $tipo === 'transferencia' ? [] : array_column(categoriasDe($uid, $tipo), 'nome', 'id');
$nome = TIPOS_LANCAMENTO[$tipo];
$erros = [];

if (recebeuPost()) {
    if ($atual && campo('acao') === 'excluir') {
        excluirLancamento($uid, $tipo, $id);
        avisar($nome . ' excluída.');
        redirecionar('lancamentos.php?mes=' . substr($atual['data'], 0, 7));
    }
    [$d, $erros] = lerLancamento($tipo, $bancos, $categorias);
    if (!$erros) {
        salvarLancamento($uid, $tipo, $id, $d);
        avisar("$nome de " . dinheiro($d['valor']) . ($atual ? ' atualizada.' : ' registrada.'));
        redirecionar(campo('voltar') === 'inicio' ? 'index.php' : 'lancamentos.php?mes=' . substr($d['data'], 0, 7));
    }
}

$v = function (string $campo, string $padrao = '') use ($atual): string {
    if (isset($_POST[$campo])) {
        return campo($campo);
    }
    $valor = (string) ($atual[$campo] ?? $padrao);
    return $campo === 'valor' && $valor !== '' ? valorCampo($valor) : $valor;
};
$titulo = $atual ? 'Editar ' . mb_strtolower($nome) : ($tipo === 'transferencia' ? 'Transferir entre bancos' : 'Registrar ' . mb_strtolower($nome));
cabecalho($titulo, $usuario, 'lancamentos.php');
?>
<h1><?= e($titulo) ?></h1>
<?php mostrarErros($erros) ?>
<?php if (count($bancos) < ($tipo === 'transferencia' ? 2 : 1)): ?>
<p><?= $tipo === 'transferencia' ? 'Para transferir, cadastre pelo menos dois bancos.' : 'Cadastre primeiro o banco de onde o dinheiro sai ou em que ele entra.' ?></p>
<p><a class="botao" href="bancos.php">Cadastrar banco</a></p>
<?php elseif ($tipo !== 'transferencia' && !$categorias): ?>
<p>Cadastre primeiro uma categoria de <?= mb_strtolower($nome) ?>.</p>
<p><a class="botao" href="categorias.php">Cadastrar categoria</a></p>
<?php else: ?>
<form method="post" class="formulario">
    <?= campoCsrf() ?>
    <div class="lado-a-lado">
        <label>Valor <input name="valor" inputmode="decimal" data-dinheiro value="<?= e($v('valor')) ?>" placeholder="5,00" required<?= $atual ? '' : ' autofocus' ?>></label>
        <label>Data <input type="date" name="data" max="<?= hoje()->format('Y-m-d') ?>" value="<?= e($v('data', hoje()->format('Y-m-d'))) ?>" required></label>
    </div>
    <?php if ($tipo === 'transferencia'): ?>
    <label>Sai de <select name="origem_id" required><?= opcoes(['' => 'Escolha'] + $bancos, $v('origem_id')) ?></select></label>
    <label>Entra em <select name="destino_id" required><?= opcoes(['' => 'Escolha'] + $bancos, $v('destino_id')) ?></select></label>
    <label>Descrição <input name="descricao" value="<?= e($v('descricao')) ?>" maxlength="120"><small>Opcional.</small></label>
    <?php elseif ($tipo === 'entrada'): ?>
    <label>De quem veio <input name="origem" value="<?= e($v('origem')) ?>" maxlength="80" placeholder="Nome da empresa ou pessoa" required></label>
    <label>Motivo <input name="motivo" value="<?= e($v('motivo')) ?>" maxlength="120" placeholder="Salário de dezembro"><small>Opcional.</small></label>
    <label>Categoria <select name="categoria_id" required><?= opcoes(['' => 'Escolha'] + $categorias, $v('categoria_id')) ?></select></label>
    <label>Entra em <select name="conta_bancaria_id" required><?= opcoes($bancos, $v('conta_bancaria_id', ultimoBanco($uid))) ?></select></label>
    <?php else: ?>
    <label>Categoria <select name="categoria_id" required><?= opcoes(['' => 'Escolha'] + $categorias, $v('categoria_id')) ?></select></label>
    <label>Descrição <input name="descricao" value="<?= e($v('descricao')) ?>" maxlength="120" placeholder="Água"><small>Opcional. Sem ela, vale o nome da categoria.</small></label>
    <div class="lado-a-lado">
        <label>Sai de <select name="conta_bancaria_id" required><?= opcoes($bancos, $v('conta_bancaria_id', ultimoBanco($uid))) ?></select></label>
        <label>Pago com <select name="forma"><?= opcoes(['' => 'Não informar'] + FORMAS, $v('forma')) ?></select></label>
    </div>
    <?php endif ?>
    <button class="botao"><?= $atual ? 'Salvar ' . mb_strtolower($nome) : ($tipo === 'transferencia' ? 'Transferir' : $titulo) ?></button>
</form>
<?php endif ?>
<?php if ($atual): ?>
<form method="post" class="zona-excluir">
    <?= campoCsrf() ?><input type="hidden" name="acao" value="excluir">
    <button class="link perigo" data-confirmar="Excluir esta <?= mb_strtolower($nome) ?> de <?= dinheiro($atual['valor']) ?>? O saldo volta ao que era.">Excluir <?= mb_strtolower($nome) ?></button>
</form>
<?php endif ?>
<p><a href="lancamentos.php">Voltar para lançamentos</a></p>
<?php rodape();
