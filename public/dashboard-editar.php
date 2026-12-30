<?php
// Cria, renomeia ou exclui um dashboard e organiza seus blocos.
require __DIR__ . '/../src/inicio.php';

$usuario = exigirLogin();
$uid = (int) $usuario['id'];
$id = idDe($_GET, 'id');
$atual = isset($_GET['id']) ? (buscarDashboard($uid, $id) ?? naoEncontrado()) : null;
$blocos = $atual ? blocosDe($uid, $id) : [];
$categorias = array_column(categoriasDe($uid, 'despesa'), 'nome', 'id');
$erros = [];

if (recebeuPost()) {
    $acao = campo('acao');
    if ($atual && $acao === 'excluir') {
        executar('DELETE FROM dashboards WHERE id = ? AND usuario_id = ?', [$id, $uid]);
        avisar($atual['nome'] . ' excluído.');
        redirecionar('dashboards.php');
    }
    if ($atual && in_array($acao, ['subir', 'descer'], true)) {
        moverBloco($uid, $id, idDe($_POST, 'bloco'), $acao === 'subir' ? -1 : 1);
        redirecionar('dashboard-editar.php?id=' . $id . '#blocos');
    }
    $nome = campo('nome');
    if (!tamanhoEntre($nome, 1, 40)) {
        $erros[] = 'Informe o nome, com até 40 letras.';
    }
    if (!$atual && count(dashboardsDe($uid)) >= MAX_DASHBOARDS) {
        $erros[] = 'Você já tem ' . MAX_DASHBOARDS . ' dashboards, que é o limite. Exclua um para criar outro.';
    }
    if (!$erros && $atual) {
        gravarLinha('dashboards', $uid, $id, ['nome' => $nome]);
        avisar('Nome salvo.');
        redirecionar('dashboard.php?id=' . $id);
    }
    if (!$erros) {
        $modelo = idDe($_POST, 'modelo');
        $id = criarDashboard($uid, $nome, isset($categorias[$modelo]) ? $modelo : null);
        avisar($nome . ' criado.');
        redirecionar('dashboard.php?id=' . $id);
    }
}

cabecalho($atual ? 'Editar dashboard' : 'Criar dashboard', $usuario, 'dashboards.php');
?>
<h1><?= $atual ? 'Editar ' . e($atual['nome']) : 'Criar dashboard' ?></h1>
<?php mostrarErros($erros) ?>
<form method="post" class="formulario">
    <?= campoCsrf() ?>
    <label>Nome <input name="nome" value="<?= e(isset($_POST['nome']) ? campo('nome') : ($atual['nome'] ?? '')) ?>" maxlength="40" placeholder="Carro" required></label>
    <?php if (!$atual): ?>
    <label>Começar com <select name="modelo"><?= opcoesEmGrupos(['Sem blocos' => ['' => 'Vazio'], 'Gastos de uma categoria' => $categorias], campo('modelo')) ?></select>
        <small>Escolhendo uma categoria, ele já vem com os gastos deste mês, deste ano e dos últimos 6 meses. Dá para mudar tudo depois.</small></label>
    <?php endif ?>
    <button class="botao"><?= $atual ? 'Salvar nome' : 'Criar dashboard' ?></button>
</form>
<?php if ($atual): ?>
<section id="blocos">
<h2>Blocos</h2>
<?php if ($blocos): ?>
<ul class="lista organizar">
<?php foreach ($blocos as $i => $b): ?>
    <li>
        <span class="lista-texto"><b><?= e(tituloDoBloco($b)) ?></b><span><?= e(PERIODOS_BLOCO[$b['periodo']] . ', ' . mb_strtolower(GRAFICOS_BLOCO[$b['grafico']])) ?></span></span>
        <form method="post">
            <?= campoCsrf() ?><input type="hidden" name="bloco" value="<?= (int) $b['id'] ?>">
            <?php if ($i > 0): ?><button class="link" name="acao" value="subir" aria-label="Subir <?= e(tituloDoBloco($b)) ?>">Subir</button><?php endif ?>
            <?php if ($i < count($blocos) - 1): ?><button class="link" name="acao" value="descer" aria-label="Descer <?= e(tituloDoBloco($b)) ?>">Descer</button><?php endif ?>
            <a href="dashboard-bloco.php?dashboard=<?= $id ?>&amp;id=<?= (int) $b['id'] ?>" aria-label="Editar <?= e(tituloDoBloco($b)) ?>">Editar</a>
        </form>
    </li>
<?php endforeach ?>
</ul>
<?php else: ?>
<p>Nenhum bloco ainda.</p>
<?php endif ?>
<?php if (count($blocos) < MAX_BLOCOS): ?>
<p><a class="botao secundario" href="dashboard-bloco.php?dashboard=<?= $id ?>">Adicionar bloco</a></p>
<?php endif ?>
</section>
<form method="post" class="zona-excluir">
    <?= campoCsrf() ?><input type="hidden" name="acao" value="excluir">
    <button class="link perigo" data-confirmar="Excluir o dashboard <?= e($atual['nome']) ?>? Seus lançamentos não são alterados.">Excluir dashboard</button>
</form>
<p><a href="dashboard.php?id=<?= $id ?>">Voltar para o dashboard</a></p>
<?php else: ?>
<p><a href="dashboards.php">Voltar para dashboards</a></p>
<?php endif ?>
<?php rodape();
