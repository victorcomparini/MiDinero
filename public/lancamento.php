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
// Vindo de um projeto de compra, a despesa já começa preenchida e marca o projeto como comprado.
$projeto = !$atual && $tipo === 'despesa' && isset($_GET['projeto']) ? (buscarProjeto($uid, idDe($_GET, 'projeto')) ?? naoEncontrado()) : null;
if (!empty($projeto['despesa_id'])) {
    redirecionar('projeto.php?id=' . $projeto['id']);
}
$serie = !empty($atual['recorrente_id']) ? buscarRecorrente($uid, (int) $atual['recorrente_id']) : null;
$bancos = array_column(bancosComSaldo($uid), 'nome', 'id');
$meios = $tipo === 'despesa' ? meiosDePagamento($uid) : [];
// Compra com parcela em fatura paga: só dá para mudar a descrição e a categoria.
$travada = $atual && $tipo === 'despesa' && compraTemFaturaPaga($uid, $id);
$categorias = $tipo === 'transferencia' ? [] : array_column(categoriasDe($uid, $tipo), 'nome', 'id');
$nome = TIPOS_LANCAMENTO[$tipo];
$erros = [];

if (recebeuPost()) {
    if ($serie && campo('acao') === 'parar') {
        pararDeRepetir($uid, $atual);
        avisar('Esta entrada e as seguintes foram excluídas.');
        redirecionar('lancamentos.php?mes=' . substr($atual['data'], 0, 7));
    }
    if ($atual && campo('acao') === 'excluir') {
        try {
            excluirLancamento($uid, $tipo, $id);
        } catch (FaturaPaga $erro) {
            avisar($erro->getMessage(), 'erro');
            redirecionar("lancamento.php?tipo=$tipo&id=$id");
        }
        avisar($nome . ' excluída.');
        redirecionar('lancamentos.php?mes=' . substr($atual['data'], 0, 7));
    }
    if ($travada) {
        $categoria = idDe($_POST, 'categoria_id');
        if (!isset($categorias[$categoria])) {
            $erros[] = 'Escolha uma categoria.';
        } elseif (!tamanhoEntre(campo('descricao'), 0, 120)) {
            $erros[] = 'A descrição pode ter até 120 letras.';
        } else {
            gravarLinha('despesas', $uid, $id, ['categoria_id' => $categoria, 'descricao' => campo('descricao') ?: $categorias[$categoria]]);
            avisar('Despesa atualizada.');
            redirecionar('lancamentos.php?mes=' . substr($atual['data'], 0, 7));
        }
    }
    [$d, $novos] = $travada ? [[], []] : lerLancamento($tipo, $bancos, $categorias, $meios);
    $erros = array_merge($erros, $novos);
    $repetir = $tipo === 'entrada' && !$serie && isset($_POST['repetir']);
    $meses = $repetir && campo('meses') !== '' ? idDe($_POST, 'meses') : null;
    $emDiante = $serie && campo('alcance') === 'seguintes';
    if ($meses !== null && ($meses < 2 || $meses > MAX_VEZES)) {
        $erros[] = 'Informe por quantos meses a entrada se repete, de 2 a ' . MAX_VEZES . ', ou deixe vazio.';
    }
    if ($emDiante && !$erros && substr($d['data'], 0, 7) !== substr($atual['data'], 0, 7)) {
        $erros[] = 'Para mudar esta e as seguintes, escolha um dia de ' . mesPorExtenso(new DateTimeImmutable($atual['data'])) . '. Para trocar o mês, mude só esta.';
    }
    if (!$erros && $emDiante) {
        alterarDaquiEmDiante($uid, $atual, $d);
    } elseif (!$erros && !$travada) {
        try {
            $projeto ? comprarProjeto($uid, (int) $projeto['id'], $d) : ($salvo = salvarLancamento($uid, $tipo, $id, $d));
            if ($repetir) {
                repetirEntrada($uid, $salvo, $meses);
            }
        } catch (FaturaPaga | ProjetoJaComprado $erro) {
            $erros[] = $erro->getMessage();
        }
    }
    if (!$erros && $projeto) {
        avisar($projeto['nome'] . ' comprado por ' . dinheiro($d['valor']) . '.');
        redirecionar('projeto.php?id=' . $projeto['id']);
    }
    if (!$erros && !$travada) {
        avisar("$nome de " . dinheiro($d['valor']) . ($atual ? ' atualizada.' : ' registrada.') . ($d['data'] > hoje()->format('Y-m-d') ? ' Ela conta no saldo a partir de ' . dataBr($d['data']) . '.' : ''));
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
$meioAtual = $atual && $tipo === 'despesa' ? ($atual['cartao_id'] ? 'c' . $atual['cartao_id'] : 'b' . $atual['conta_bancaria_id']) : '';
// Meses que podem receber a primeira parcela, além do que já estiver escolhido.
$mesesFatura = ['' => 'Pela data da compra'];
for ($i = -1; $i <= 3; $i++) {
    $m = mesAtual()->modify("$i months");
    $mesesFatura[$m->format('Y-m-d')] = 'A que vence em ' . mesPorExtenso($m);
}
if (!empty($atual['primeira_fatura'])) {
    $mesesFatura += [$atual['primeira_fatura'] => 'A que vence em ' . mesPorExtenso(new DateTimeImmutable($atual['primeira_fatura']))];
}
$titulo = $atual ? 'Editar ' . mb_strtolower($nome) : ($tipo === 'transferencia' ? 'Transferir entre bancos' : 'Registrar ' . mb_strtolower($nome));
if ($projeto) {
    $titulo = 'Registrar a compra: ' . $projeto['nome'];
}
cabecalho($titulo, $usuario, 'lancamentos.php');
?>
<h1><?= e($titulo) ?></h1>
<?php mostrarErros($erros) ?>
<?php if ($tipo === 'despesa' ? !$meios : count($bancos) < ($tipo === 'transferencia' ? 2 : 1)): ?>
<p><?= $tipo === 'transferencia' ? 'Para transferir, cadastre pelo menos dois bancos.' : 'Cadastre primeiro o banco de onde o dinheiro sai ou em que ele entra.' ?></p>
<p><a class="botao" href="bancos.php">Cadastrar banco</a></p>
<?php elseif ($tipo !== 'transferencia' && !$categorias): ?>
<p>Cadastre primeiro uma categoria de <?= mb_strtolower($nome) ?>.</p>
<p><a class="botao" href="categorias.php">Cadastrar categoria</a></p>
<?php else: ?>
<form method="post" class="formulario"<?= $tipo === 'despesa' ? ' data-meio' : '' ?>>
    <?= campoCsrf() ?>
    <?php if ($travada): ?>
    <p class="aviso"><?= dinheiro($atual['valor']) ?> em <?= dataBr($atual['data']) ?>. Uma parcela está em fatura já paga, então só a categoria e a descrição podem mudar.</p>
    <?php else: ?>
    <div class="lado-a-lado">
        <label>Valor <input name="valor" inputmode="decimal" data-dinheiro value="<?= e($v('valor', isset($projeto['melhor']) ? sprintf('%.2F', $projeto['melhor']) : '')) ?>" placeholder="5,00" required<?= $atual ? '' : ' autofocus' ?>></label>
        <label>Data <input type="date" name="data" max="<?= ($tipo === 'entrada' ? limiteFuturo()->modify('last day of this month') : hoje())->format('Y-m-d') ?>" value="<?= e($v('data', hoje()->format('Y-m-d'))) ?>" required></label>
    </div>
    <?php endif ?>
    <?php if ($tipo === 'transferencia'): ?>
    <label>Sai de <select name="origem_id" required><?= opcoes(['' => 'Escolha'] + $bancos, $v('origem_id')) ?></select></label>
    <label>Entra em <select name="destino_id" required><?= opcoes(['' => 'Escolha'] + $bancos, $v('destino_id')) ?></select></label>
    <label>Descrição <input name="descricao" value="<?= e($v('descricao')) ?>" maxlength="120"><small>Opcional.</small></label>
    <?php elseif ($tipo === 'entrada'): ?>
    <label>De quem veio <input name="origem" value="<?= e($v('origem')) ?>" maxlength="80" placeholder="Nome da empresa ou pessoa" required></label>
    <label>Motivo <input name="motivo" value="<?= e($v('motivo')) ?>" maxlength="120" placeholder="Salário de dezembro"><small>Opcional.</small></label>
    <label>Categoria <select name="categoria_id" required><?= opcoes(['' => 'Escolha'] + $categorias, $v('categoria_id')) ?></select></label>
    <label>Entra em <select name="conta_bancaria_id" required><?= opcoes($bancos, $v('conta_bancaria_id', ultimoBanco($uid))) ?></select></label>
    <?php if ($serie): ?>
    <label>Mudar <select name="alcance"><?= opcoes(['esta' => 'Só esta entrada', 'seguintes' => 'Esta e as seguintes'], campo('alcance')) ?></select>
        <small>Ela se repete todo mês<?= $serie['ultimo_mes'] ? ', até ' . mesPorExtenso(new DateTimeImmutable($serie['ultimo_mes'])) : '' ?>.</small></label>
    <?php else: ?>
    <label class="marcar"><input type="checkbox" name="repetir" data-mostra="repeticao"<?= isset($_POST['repetir']) ? ' checked' : '' ?>>
        <span>Repetir todo mês <small>Entra o mesmo valor, no mesmo dia.</small></span></label>
    <label id="repeticao">Por quantos meses <input name="meses" inputmode="numeric" pattern="[0-9]*" maxlength="3" value="<?= e(campo('meses')) ?>" placeholder="Sem data para acabar" autocomplete="off">
        <small>Conta com esta entrada. Se a data já passou, os meses até hoje também são lançados.</small></label>
    <?php endif ?>
    <?php else: ?>
    <label>Categoria <select name="categoria_id" required><?= opcoes(['' => 'Escolha'] + $categorias, $v('categoria_id')) ?></select></label>
    <label>Descrição <input name="descricao" value="<?= e($v('descricao', $projeto['nome'] ?? '')) ?>" maxlength="120" placeholder="Água"><small>Opcional. Sem ela, vale o nome da categoria.</small></label>
    <?php if (!$travada): ?>
    <div class="lado-a-lado">
        <label>Sai de <select name="meio" required><?= opcoesEmGrupos($meios, campo('meio') ?: ($meioAtual ?: ultimoMeio($uid, $meios))) ?></select></label>
        <label data-so="banco">Pago com <select name="forma"><?= opcoes(['' => 'Não informar'] + FORMAS_BANCO, $v('forma')) ?></select></label>
        <?php if (isset($meios['Cartões de crédito'])): ?>
        <label data-so="cartao">Parcelas <input type="number" name="parcelas" min="1" max="<?= MAX_PARCELAS ?>" value="<?= e($v('parcelas', '1')) ?>"></label>
        <?php endif ?>
    </div>
    <?php if (isset($meios['Cartões de crédito'])): ?>
    <div data-so="cartao">
        <label>Primeira fatura <select name="primeira_fatura"><?= opcoes($mesesFatura, $v('primeira_fatura')) ?></select>
            <small data-parcelas>O valor é o total da compra. Se já pagou parte das parcelas, lance só as que faltam.</small></label>
    </div>
    <?php endif ?>
    <?php endif ?>
    <?php endif ?>
    <button class="botao"><?= $atual ? 'Salvar ' . mb_strtolower($nome) : ($projeto ? 'Marcar como comprado' : ($tipo === 'transferencia' ? 'Transferir' : e($titulo))) ?></button>
</form>
<?php endif ?>
<?php if ($atual && !$travada): ?>
<form method="post" class="zona-excluir">
    <?= campoCsrf() ?>
    <button class="link perigo" name="acao" value="excluir" data-confirmar="Excluir <?= $serie ? 'só ' : '' ?>esta <?= mb_strtolower($nome) ?> de <?= dinheiro($atual['valor']) ?>?<?= $atual['data'] <= hoje()->format('Y-m-d') ? ' O saldo volta ao que era.' : '' ?>">Excluir <?= $serie ? 'só esta entrada' : mb_strtolower($nome) ?></button>
    <?php if ($serie): ?>
    <br><button class="link perigo" name="acao" value="parar" data-confirmar="Excluir esta entrada e todas as seguintes? As anteriores continuam.">Excluir esta e as seguintes</button>
    <?php endif ?>
</form>
<?php endif ?>
<p><?php if ($projeto): ?><a href="projeto.php?id=<?= (int) $projeto['id'] ?>">Voltar para o projeto</a><?php else: ?><a href="lancamentos.php">Voltar para lançamentos</a><?php endif ?></p>
<?php rodape();
