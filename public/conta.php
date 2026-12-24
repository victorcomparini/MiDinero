<?php
require __DIR__ . '/../src/inicio.php';

$usuario = exigirLogin();
$uid = (int) $usuario['id'];
$id = idDe($_GET, 'id');
$conta = isset($_GET['id']) ? (buscarContaMensal($uid, $id) ?? naoEncontrado()) : null;
$categorias = array_column(categoriasDe($uid, 'despesa'), 'nome', 'id');
$erros = [];

if (recebeuPost()) {
    if ($conta && campo('acao') === 'excluir') {
        excluirContaMensal($uid, $id);
        avisar(primeiraMaiuscula($conta['nome']) . ' excluída. Os pagamentos já feitos continuam no histórico.');
        redirecionar('contas.php');
    }
    $d = [
        'nome' => campo('nome'),
        'genero' => campo('genero') === 'f' ? 'f' : 'm',
        'valor' => lerDinheiro(campo('valor')),
        'valor_variavel' => isset($_POST['valor_variavel']) ? 1 : 0,
        'dia_vencimento' => idDe($_POST, 'dia_vencimento'),
        'categoria_id' => idDe($_POST, 'categoria_id'),
        'lembrete_ativo' => isset($_POST['lembrete_ativo']) ? 1 : 0,
        'dias_antecedencia' => campo('dias_antecedencia') === '' ? 3 : idDe($_POST, 'dias_antecedencia'),
        'primeiro_mes' => mesAtual()->modify(campo('inicio') === 'proximo' ? '+1 month' : '+0 month')->format('Y-m-d'),
    ];
    if (!tamanhoEntre($d['nome'], 1, 60)) {
        $erros[] = 'Informe o nome da conta, com até 60 letras.';
    }
    if ($d['valor'] === null || (float) $d['valor'] <= 0) {
        $erros[] = 'Informe o valor, como 1.250,00.';
    }
    if ($d['dia_vencimento'] < 1 || $d['dia_vencimento'] > 31) {
        $erros[] = 'O dia do vencimento vai de 1 a 31.';
    }
    if ($d['dias_antecedencia'] > 30) {
        $erros[] = 'O lembrete pode começar no máximo 30 dias antes.';
    }
    if (!isset($categorias[$d['categoria_id']])) {
        $erros[] = 'Escolha uma categoria.';
    }
    if (!$erros) {
        salvarContaMensal($uid, $id, $d);
        gerarCobrancas($uid);
        avisar(primeiraMaiuscula($d['nome']) . ($conta ? ' atualizada.' : ' cadastrada.'));
        redirecionar('contas.php');
    }
    $v = ['valor' => campo('valor')] + $d;
} else {
    $v = $conta ? ['valor' => valorCampo($conta['valor'])] + $conta
        : ['nome' => '', 'genero' => 'm', 'valor' => '', 'valor_variavel' => 0, 'dia_vencimento' => '', 'categoria_id' => '', 'lembrete_ativo' => 1, 'dias_antecedencia' => 3];
}

cabecalho($conta ? 'Editar conta mensal' : 'Cadastrar conta mensal', $usuario, 'contas-do-mes.php');
?>
<h1><?= $conta ? 'Editar ' . e($conta['nome']) : 'Cadastrar conta mensal' ?></h1>
<?php mostrarErros($erros) ?>
<?php if (!$categorias): ?>
<p>Cadastre primeiro uma categoria de despesa.</p>
<p><a class="botao" href="categorias.php">Cadastrar categoria</a></p>
<?php else: ?>
<form method="post" class="formulario" id="form-conta" data-hoje="<?= (int) hoje()->format('j') ?>">
    <?= campoCsrf() ?>
    <label>Nome <input name="nome" value="<?= e($v['nome']) ?>" maxlength="60" placeholder="aluguel" required></label>
    <div class="lado-a-lado">
        <label>Valor <input name="valor" inputmode="decimal" data-dinheiro value="<?= e($v['valor']) ?>" placeholder="1.250,00" required></label>
        <label>Dia do vencimento <input type="number" name="dia_vencimento" min="1" max="31" value="<?= e($v['dia_vencimento']) ?>" required></label>
    </div>
    <label class="marcar"><input type="checkbox" name="valor_variavel"<?= $v['valor_variavel'] ? ' checked' : '' ?>>
        <span>O valor muda todo mês <small>Como luz e água. Você informa o valor certo ao pagar.</small></span></label>
    <label>Categoria <select name="categoria_id" required><?= opcoes(['' => 'Escolha'] + $categorias, $v['categoria_id']) ?></select></label>
    <?php if (!$conta): ?>
    <label>Primeira cobrança <select name="inicio">
        <?= opcoes(['atual' => primeiraMaiuscula(mesPorExtenso(mesAtual())), 'proximo' => primeiraMaiuscula(mesPorExtenso(mesAtual()->modify('+1 month')))], campo('inicio')) ?>
    </select></label>
    <?php endif ?>

    <fieldset>
        <legend>Lembrete por e-mail</legend>
        <label class="marcar"><input type="checkbox" name="lembrete_ativo"<?= $v['lembrete_ativo'] ? ' checked' : '' ?>>
            <span>Avisar por e-mail até eu pagar</span></label>
        <div id="opcoes-lembrete">
            <div class="lado-a-lado">
                <label>Começar quantos dias antes <input type="number" name="dias_antecedencia" min="0" max="30" value="<?= e($v['dias_antecedencia']) ?>"></label>
                <label>Escrever como <select name="genero"><?= opcoes(['m' => 'seu (seu aluguel)', 'f' => 'sua (sua internet)'], $v['genero']) ?></select></label>
            </div>
            <div class="previa" hidden>
                <p>Os títulos dos e-mails ficam assim:</p>
                <ul><li data-previa="antes"></li><li data-previa="atraso"></li></ul>
            </div>
        </div>
    </fieldset>
    <button class="botao"><?= $conta ? 'Salvar conta' : 'Cadastrar conta' ?></button>
</form>
<?php endif ?>
<?php if ($conta): ?>
<form method="post" class="zona-excluir">
    <?= campoCsrf() ?><input type="hidden" name="acao" value="excluir">
    <button class="link perigo" data-confirmar="Excluir <?= e($conta['nome']) ?>? As cobranças em aberto serão apagadas e os lembretes param.">Excluir conta mensal</button>
</form>
<?php endif ?>
<p><a href="contas.php">Voltar para contas mensais</a></p>
<?php rodape();
