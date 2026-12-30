<?php
// Cadastra ou edita um item do inventário. Com ?projeto=, já vem com os dados da compra.
require __DIR__ . '/../src/inicio.php';

$usuario = exigirLogin();
$uid = (int) $usuario['id'];
$id = idDe($_GET, 'id');
$atual = isset($_GET['id']) ? (buscarItem($uid, $id) ?? naoEncontrado()) : null;
$projeto = null;
if (!$atual && isset($_GET['projeto'])) {
    $projeto = buscarProjeto($uid, idDe($_GET, 'projeto'));
    if (!$projeto || !$projeto['despesa_id']) {
        naoEncontrado();
    }
    $existe = buscarUm('SELECT id FROM itens WHERE projeto_id = ? AND usuario_id = ?', [$projeto['id'], $uid]);
    if ($existe) {
        redirecionar('item.php?id=' . $existe['id']);
    }
}
$erros = [];

if (recebeuPost()) {
    if ($atual && campo('acao') === 'excluir') {
        excluirItem($uid, $id);
        avisar($atual['nome'] . ' saiu do inventário.');
        redirecionar('inventario.php');
    }
    $dinheiroOuVazio = fn (string $c): ?string => campo($c) === '' ? null : lerDinheiro(campo($c));
    $dataOuVazio = fn (string $c): ?DateTimeImmutable => campo($c) === '' ? null : lerData(campo($c));
    $comprado = $dataOuVazio('comprado_em');
    $garantia = $dataOuVazio('garantia_ate');
    $d = [
        'nome' => campo('nome'), 'tipo' => campo('tipo'), 'comodo' => primeiraMaiuscula(campo('comodo')), 'modelo' => campo('modelo'),
        'numero_serie' => campo('numero_serie'), 'loja' => campo('loja'), 'observacao' => campo('observacao'),
        'comprado_em' => $comprado ? $comprado->format('Y-m-d') : null, 'garantia_ate' => $garantia ? $garantia->format('Y-m-d') : null,
        'valor_pago' => $dinheiroOuVazio('valor_pago'), 'valor_atual' => $dinheiroOuVazio('valor_atual'),
        'garantia_aviso' => isset($_POST['avisar']) ? (campo('garantia_aviso') === '' ? 30 : idDe($_POST, 'garantia_aviso')) : null,
        'manual_link' => lerLink(campo('manual_link')),
    ];
    if (!tamanhoEntre($d['nome'], 1, 80)) {
        $erros[] = 'Informe o nome do item, com até 80 letras.';
    }
    if (!isset(TIPOS_ITEM[$d['tipo']])) {
        $erros[] = 'Escolha o tipo.';
    }
    foreach (['comodo' => ['O cômodo', 40], 'modelo' => ['A marca e o modelo', 80], 'numero_serie' => ['O número de série', 60],
        'loja' => ['A loja', 60], 'observacao' => ['A observação', 500]] as $campo => [$nome, $max]) {
        if (!tamanhoEntre($d[$campo], 0, $max)) {
            $erros[] = "$nome pode ter até $max letras.";
        }
    }
    foreach (['valor_pago' => 'valor pago', 'valor_atual' => 'valor atual'] as $campo => $nome) {
        if (campo($campo) !== '' && $d[$campo] === null) {
            $erros[] = "Informe o $nome, como 2.500,00, ou deixe vazio.";
        }
    }
    if (campo('comprado_em') !== '' && (!$comprado || $comprado > hoje())) {
        $erros[] = 'Confira a data da compra. Ela não pode ser futura.';
    }
    if (campo('garantia_ate') !== '' && !$garantia) {
        $erros[] = 'Confira a data da garantia.';
    } elseif ($garantia && $comprado && $garantia < $comprado) {
        $erros[] = 'A garantia não pode acabar antes da compra.';
    }
    if ($d['garantia_aviso'] !== null && $d['garantia_aviso'] > 365) {
        $erros[] = 'O aviso da garantia pode sair no máximo 365 dias antes.';
    }
    if ($d['manual_link'] === null) {
        $erros[] = 'Confira o link do manual. Ele precisa ser o endereço de uma página.';
    }
    if (!$erros) {
        $id = gravarLinha('itens', $uid, $id, $d + ($projeto ? ['projeto_id' => (int) $projeto['id']] : []));
        avisar($d['nome'] . ($atual ? ' atualizado no inventário.' : ' entrou no inventário. Agora você pode enviar a foto, a nota fiscal e o manual.'));
        redirecionar('item.php?id=' . $id);
    }
}

$inicial = $atual ?? ['garantia_aviso' => 30] + ($projeto ? ['nome' => $projeto['nome'], 'valor_pago' => $projeto['pago'], 'comprado_em' => $projeto['comprado_em']] : []);
$v = function (string $campo) use ($inicial): string {
    if (isset($_POST[$campo])) {
        return campo($campo);
    }
    $valor = (string) ($inicial[$campo] ?? '');
    return $valor !== '' && strpos($campo, 'valor_') === 0 ? valorCampo($valor) : $valor;
};
$avisar = $_SERVER['REQUEST_METHOD'] === 'POST' ? isset($_POST['avisar']) : $inicial['garantia_aviso'] !== null;
$comodos = array_unique(array_merge(array_filter(array_column(itensDe($uid), 'comodo')), COMODOS_SUGERIDOS));

cabecalho($atual ? 'Editar item' : 'Cadastrar item', $usuario, 'inventario.php');
?>
<h1><?= $atual ? 'Editar ' . e($atual['nome']) : 'Cadastrar item' ?></h1>
<?php mostrarErros($erros) ?>
<form method="post" class="formulario" id="form-item">
    <?= campoCsrf() ?>
    <label>Nome <input name="nome" value="<?= e($v('nome')) ?>" maxlength="80" placeholder="Geladeira" required></label>
    <div class="lado-a-lado">
        <label>Tipo <select name="tipo"><?= opcoes(TIPOS_ITEM, $v('tipo')) ?></select></label>
        <label>Cômodo <input name="comodo" value="<?= e($v('comodo')) ?>" maxlength="40" placeholder="Cozinha" list="comodos" autocomplete="off"></label>
        <datalist id="comodos"><?php foreach ($comodos as $c): ?><option value="<?= e($c) ?>"></option><?php endforeach ?></datalist>
    </div>
    <label>Marca e modelo <input name="modelo" value="<?= e($v('modelo')) ?>" maxlength="80"></label>
    <label>Número de série <input name="numero_serie" value="<?= e($v('numero_serie')) ?>" maxlength="60" autocomplete="off">
        <small>A assistência técnica costuma pedir.</small></label>

    <fieldset>
        <legend>Compra</legend>
        <div class="lado-a-lado">
            <label>Data da compra <input type="date" name="comprado_em" max="<?= hoje()->format('Y-m-d') ?>" value="<?= e($v('comprado_em')) ?>"></label>
            <label>Valor pago <input name="valor_pago" inputmode="decimal" data-dinheiro value="<?= e($v('valor_pago')) ?>" placeholder="2.749,00"></label>
        </div>
        <label>Loja <input name="loja" value="<?= e($v('loja')) ?>" maxlength="60"></label>
        <label>Valor atual <input name="valor_atual" inputmode="decimal" data-dinheiro value="<?= e($v('valor_atual')) ?>">
            <small>Preencha só se hoje vale outra coisa. Vazio, conta o valor pago.</small></label>
        <?php if (!$atual): ?><small>Cadastrar aqui não cria despesa nem mexe no saldo dos bancos.</small><?php endif ?>
    </fieldset>

    <fieldset>
        <legend>Garantia</legend>
        <label>Vai até <input type="date" name="garantia_ate" value="<?= e($v('garantia_ate')) ?>"></label>
        <p class="acoes atalho-garantia" hidden>Contar da compra: <?php foreach ([3 => '3 meses', 12 => '1 ano', 24 => '2 anos', 36 => '3 anos'] as $meses => $texto): ?><button type="button" class="link" data-meses="<?= $meses ?>"><?= $texto ?></button> <?php endforeach ?></p>
        <label class="marcar"><input type="checkbox" name="avisar"<?= $avisar ? ' checked' : '' ?>> <span>Avisar por e-mail antes de acabar</span></label>
        <label>Quantos dias antes <input type="number" name="garantia_aviso" min="0" max="365" value="<?= e($v('garantia_aviso') !== '' ? $v('garantia_aviso') : '30') ?>"></label>
    </fieldset>

    <fieldset>
        <legend>Outros dados</legend>
        <label>Link do manual <input name="manual_link" inputmode="url" value="<?= e($v('manual_link')) ?>" maxlength="1000">
            <small>Se você tem o manual em PDF, envie na página do item.</small></label>
        <label>Observação <textarea name="observacao" rows="3" maxlength="500"><?= e($v('observacao')) ?></textarea></label>
    </fieldset>
    <button class="botao"><?= $atual ? 'Salvar item' : 'Cadastrar item' ?></button>
</form>
<?php if ($atual): ?>
<form method="post" class="zona-excluir">
    <?= campoCsrf() ?><input type="hidden" name="acao" value="excluir">
    <button class="link perigo" data-confirmar="Excluir <?= e($atual['nome']) ?> do inventário, com manutenções e arquivos? Não dá para desfazer.">Excluir item</button>
</form>
<p><a href="item.php?id=<?= $id ?>">Voltar para o item</a></p>
<?php else: ?>
<p><a href="inventario.php">Voltar para o inventário</a></p>
<?php endif ?>
<?php rodape();
