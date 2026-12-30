<?php
require __DIR__ . '/../src/inicio.php';

$usuario = exigirLogin();
$uid = (int) $usuario['id'];
$id = idDe($_GET, 'id');
$conta = isset($_GET['id']) ? (buscarContaMensal($uid, $id) ?? naoEncontrado()) : null;
$categorias = array_column(categoriasDe($uid, 'despesa'), 'nome', 'id');
$erros = [];

// Meses que podem receber a próxima cobrança: os 24 seguintes, menos os já pagos.
$pagos = $conta ? (mesesPagos($uid)[$id] ?? []) : [];
$inicios = [];
for ($i = 0; $i < 24; $i++) {
    $mes = mesAtual()->modify("+$i months");
    if (!in_array($mes->format('Y-m-d'), $pagos, true)) {
        $inicios[$mes->format('Y-m')] = primeiraMaiuscula(mesPorExtenso($mes));
    }
}
$proximo = $conta ? proximoMesDaConta($conta, $pagos) : mesAtual();
if ($proximo) {
    $inicios[$proximo->format('Y-m')] ??= primeiraMaiuscula(mesPorExtenso($proximo));
} else {
    $inicios = ['' => 'Nenhuma, a conta terminou'] + $inicios;
}

if (recebeuPost()) {
    if ($conta && campo('acao') === 'excluir') {
        excluirContaMensal($uid, $id);
        avisar(primeiraMaiuscula($conta['nome']) . ' excluída. Os pagamentos já feitos continuam no histórico.');
        redirecionar('contas.php');
    }
    $d = [
        'nome' => campo('nome'),
        'valor' => lerDinheiro(campo('valor')),
        'valor_variavel' => isset($_POST['valor_variavel']) ? 1 : 0,
        'dia_vencimento' => idDe($_POST, 'dia_vencimento'),
        'categoria_id' => idDe($_POST, 'categoria_id'),
        'lembrete_ativo' => isset($_POST['lembrete_ativo']) ? 1 : 0,
        'dias_antecedencia' => lerDiasDeAviso(),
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
    if ($d['dias_antecedencia'] === null) {
        $erros[] = 'Os dias de aviso vão de 0 a 30.';
    }
    if (!isset($categorias[$d['categoria_id']])) {
        $erros[] = 'Escolha uma categoria.';
    }
    $inicio = campo('inicio');
    $intervalo = campo('repete') === 'outro' ? idDe($_POST, 'intervalo') : idDe($_POST, 'repete');
    $vezes = campo('duracao') === 'vezes' ? idDe($_POST, 'vezes') : null;
    if (!isset($inicios[$inicio])) {
        $erros[] = 'Escolha o mês da ' . ($conta ? 'próxima' : 'primeira') . ' cobrança.';
    } elseif ($inicio !== '') {
        if ($intervalo < 1 || $intervalo > MAX_INTERVALO) {
            $erros[] = 'Informe de quantos em quantos meses a conta se repete, de 1 a ' . MAX_INTERVALO . '.';
        }
        if ($vezes !== null && ($vezes < 1 || $vezes > MAX_VEZES)) {
            $erros[] = 'Informe por quanto tempo a conta se repete, de 1 a ' . MAX_VEZES . '.';
        }
        $d += ['primeiro_mes' => $inicio . '-01', 'intervalo_meses' => $intervalo, 'vezes' => $vezes];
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
        : ['nome' => '', 'valor' => '', 'valor_variavel' => 0, 'dia_vencimento' => '', 'categoria_id' => '', 'lembrete_ativo' => 1, 'dias_antecedencia' => DIAS_DE_AVISO];
}
// Ao editar, a repetição é contada a partir da próxima cobrança.
if ($erros) {
    $rep = ['inicio' => campo('inicio'), 'repete' => campo('repete'), 'intervalo' => campo('intervalo'), 'duracao' => campo('duracao'), 'vezes' => campo('vezes')];
} else {
    $cada = $conta ? (int) $conta['intervalo_meses'] : 1;
    $faltam = $conta && $conta['vezes'] !== null && $proximo ? (int) $conta['vezes'] - posicaoNaRepeticao($conta, $proximo) : '';
    $rep = ['inicio' => $proximo ? $proximo->format('Y-m') : '', 'repete' => isset(INTERVALOS[$cada]) ? $cada : 'outro',
        'intervalo' => isset(INTERVALOS[$cada]) ? '' : $cada, 'duracao' => $faltam === '' ? 'sempre' : 'vezes', 'vezes' => $faltam];
}

cabecalho($conta ? 'Editar conta' : 'Cadastrar conta', $usuario, 'contas-do-mes.php');
?>
<h1><?= $conta ? 'Editar ' . e($conta['nome']) : 'Cadastrar conta' ?></h1>
<?php mostrarErros($erros) ?>
<?php if (!$categorias): ?>
<p>Cadastre primeiro uma categoria de despesa.</p>
<p><a class="botao" href="categorias.php">Cadastrar categoria</a></p>
<?php else: ?>
<form method="post" class="formulario" id="form-conta"<?php if (!$conta && !$erros): ?> data-hoje="<?= (int) hoje()->format('j') ?>"<?php endif ?>>
    <?= campoCsrf() ?>
    <label>Nome <input name="nome" value="<?= e($v['nome']) ?>" maxlength="60" placeholder="aluguel" required></label>
    <div class="lado-a-lado">
        <label>Valor <input name="valor" inputmode="decimal" data-dinheiro value="<?= e($v['valor']) ?>" placeholder="1.250,00" required></label>
        <label>Dia do vencimento <input type="number" name="dia_vencimento" min="1" max="31" value="<?= e($v['dia_vencimento']) ?>" required></label>
    </div>
    <label class="marcar"><input type="checkbox" name="valor_variavel"<?= $v['valor_variavel'] ? ' checked' : '' ?>>
        <span>O valor muda a cada cobrança <small>Como luz e água. Você informa o valor certo ao pagar.</small></span></label>
    <label>Categoria <select name="categoria_id" required><?= opcoes(['' => 'Escolha'] + $categorias, $v['categoria_id']) ?></select></label>

    <fieldset>
        <legend>Repetição</legend>
        <div class="lado-a-lado">
            <label>Repetir <select name="repete"><?= opcoes(INTERVALOS + ['outro' => 'Outro período'], $rep['repete']) ?></select></label>
            <label data-se="repete=outro">A cada quantos meses <input name="intervalo" inputmode="numeric" pattern="[0-9]*" maxlength="2" value="<?= e($rep['intervalo']) ?>" placeholder="4" autocomplete="off"></label>
        </div>
        <label><?= $conta ? 'Próxima cobrança' : 'Primeira cobrança' ?> <select name="inicio"><?= opcoes($inicios, $rep['inicio']) ?></select></label>
        <div class="lado-a-lado">
            <label>Até quando <select name="duracao"><?= opcoes(['sempre' => 'Sem data para acabar', 'vezes' => 'Por um tempo'], $rep['duracao']) ?></select></label>
            <label data-se="duracao=vezes"><span data-unidade>Quantas cobranças</span> <input name="vezes" inputmode="numeric" pattern="[0-9]*" maxlength="3" value="<?= e($rep['vezes']) ?>" placeholder="12" autocomplete="off"></label>
        </div>
        <p class="nota" data-ultima hidden></p>
    </fieldset>

    <fieldset>
        <legend>Lembrete por e-mail</legend>
        <label class="marcar"><input type="checkbox" name="lembrete_ativo"<?= $v['lembrete_ativo'] ? ' checked' : '' ?>>
            <span>Avisar por e-mail até eu pagar</span></label>
        <div id="opcoes-lembrete">
            <?php campoDiasDeAviso($v['dias_antecedencia'] ?? campo('dias_antecedencia')) ?>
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
    <button class="link perigo" data-confirmar="Excluir <?= e($conta['nome']) ?>? As cobranças em aberto serão apagadas e os lembretes param.">Excluir conta</button>
</form>
<?php endif ?>
<p><a href="contas.php">Voltar para contas recorrentes</a></p>
<?php rodape();
