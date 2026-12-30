<?php
// Adiciona, edita ou exclui um bloco de um dashboard.
require __DIR__ . '/../src/inicio.php';

$usuario = exigirLogin();
$uid = (int) $usuario['id'];
$d = buscarDashboard($uid, idDe($_GET, 'dashboard')) ?? naoEncontrado();
$did = (int) $d['id'];
$blocos = array_column(blocosDe($uid, $did), null, 'id');
$id = idDe($_GET, 'id');
$atual = isset($_GET['id']) ? ($blocos[$id] ?? naoEncontrado()) : null;
$categorias = ['gastos' => array_column(categoriasDe($uid, 'despesa'), 'nome', 'id'), 'ganhos' => array_column(categoriasDe($uid, 'entrada'), 'nome', 'id')];
$erros = [];
$v = $atual ?? ['titulo' => '', 'dado' => 'gastos', 'periodo' => 'este_mes', 'grafico' => 'numero', 'categorias' => []];

if (recebeuPost()) {
    if ($atual && campo('acao') === 'excluir') {
        executar('DELETE FROM dashboard_blocos WHERE id = ? AND usuario_id = ?', [$id, $uid]);
        avisar('Bloco excluído.');
        redirecionar('dashboard.php?id=' . $did);
    }
    $v = ['titulo' => campo('titulo'), 'dado' => campo('dado'), 'periodo' => campo('periodo'), 'grafico' => campo('grafico'), 'categorias' => []];
    // Só vale categoria do próprio usuário e do tipo do dado escolhido.
    $marcadas = is_array($_POST['categorias'] ?? null) ? $_POST['categorias'] : [];
    foreach ($categorias[$v['dado']] ?? [] as $k => $nome) {
        if (in_array((string) $k, $marcadas, true)) {
            $v['categorias'][$k] = $nome;
        }
    }
    if (!tamanhoEntre($v['titulo'], 0, 80)) {
        $erros[] = 'O título pode ter até 80 letras.';
    }
    if (!isset(DADOS_BLOCO[$v['dado']], PERIODOS_BLOCO[$v['periodo']], GRAFICOS_BLOCO[$v['grafico']])) {
        $erros[] = 'Escolha o que mostrar, o período e o gráfico.';
    } elseif ($v['dado'] === 'comparacao' && $v['grafico'] === 'categorias') {
        $erros[] = 'Barras por categoria só servem para gastos ou para ganhos. Escolha outro gráfico.';
    } elseif (in_array($v['grafico'], ['colunas', 'linha'], true) && in_array($v['periodo'], PERIODOS_DE_UM_MES, true)) {
        $erros[] = 'Para ver mês a mês, escolha um período maior que um mês.';
    }
    if (!$atual && count($blocos) >= MAX_BLOCOS) {
        $erros[] = 'O limite é de ' . MAX_BLOCOS . ' blocos por dashboard.';
    }
    if (!$erros) {
        transacao(fn (): int => gravarBloco($uid, $did, $id,
            ['titulo' => $v['titulo'], 'dado' => $v['dado'], 'periodo' => $v['periodo'], 'grafico' => $v['grafico']], array_keys($v['categorias'])));
        avisar($atual ? 'Bloco atualizado.' : 'Bloco adicionado.');
        redirecionar('dashboard.php?id=' . $did);
    }
}

cabecalho($atual ? 'Editar bloco' : 'Adicionar bloco', $usuario, 'dashboards.php');
?>
<h1><?= $atual ? 'Editar bloco' : 'Adicionar bloco' ?></h1>
<?php mostrarErros($erros) ?>
<form method="post" class="formulario" id="form-bloco">
    <?= campoCsrf() ?>
    <label>O que mostrar <select name="dado"><?= opcoes(DADOS_BLOCO, $v['dado']) ?></select></label>
    <?php foreach ($categorias as $dado => $lista): ?>
    <fieldset class="categorias" data-dado="<?= $dado ?>">
        <legend><?= $dado === 'gastos' ? 'Categorias de despesa' : 'Categorias de entrada' ?></legend>
        <small>Sem marcar nenhuma, entram todas.</small>
        <?php foreach ($lista as $k => $nome): ?>
        <label class="marcar"><input type="checkbox" name="categorias[]" value="<?= (int) $k ?>"<?= isset($v['categorias'][$k]) ? ' checked' : '' ?>> <span><?= e($nome) ?></span></label>
        <?php endforeach ?>
    </fieldset>
    <?php endforeach ?>
    <div class="lado-a-lado">
        <label>Período <select name="periodo"><?= opcoes(PERIODOS_BLOCO, $v['periodo']) ?></select></label>
        <label>Gráfico <select name="grafico"><?= opcoes(GRAFICOS_BLOCO, $v['grafico']) ?></select></label>
    </div>
    <label>Título <input name="titulo" value="<?= e($v['titulo']) ?>" maxlength="80" placeholder="Gastos com Mercado">
        <small>Opcional. Sem ele, o título é escrito conforme as escolhas.</small></label>
    <button class="botao"><?= $atual ? 'Salvar bloco' : 'Adicionar bloco' ?></button>
</form>
<?php if ($atual): ?>
<form method="post" class="zona-excluir">
    <?= campoCsrf() ?><input type="hidden" name="acao" value="excluir">
    <button class="link perigo" data-confirmar="Excluir este bloco? Seus lançamentos não são alterados.">Excluir bloco</button>
</form>
<?php endif ?>
<p><a href="dashboard.php?id=<?= $did ?>">Voltar para o dashboard</a></p>
<?php rodape();
