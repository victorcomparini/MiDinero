<?php
require __DIR__ . '/../src/inicio.php';

$usuario = exigirLogin();
$uid = (int) $usuario['id'];
$categorias = array_column(categoriasDe($uid), null, 'id');
$id = idDe($_GET, 'editar');
$atual = isset($_GET['editar']) ? ($categorias[$id] ?? naoEncontrado()) : null;
$outras = [];
foreach ($atual ? $categorias : [] as $k) {
    if ($k['tipo'] === $atual['tipo'] && $k['id'] !== $atual['id']) {
        $outras[$k['id']] = $k['nome'];
    }
}
$erros = [];

if (recebeuPost()) {
    if ($atual && campo('acao') === 'excluir') {
        $destino = idDe($_POST, 'destino');
        if ((int) $atual['usos'] > 0 && !isset($outras[$destino])) {
            avisar('Escolha para qual categoria mover o que está em ' . $atual['nome'] . '.', 'erro');
            redirecionar('categorias.php?editar=' . $id . '#excluir');
        }
        transacao(function () use ($uid, $id, $destino, $outras): void {
            if (isset($outras[$destino])) {
                executar('INSERT IGNORE INTO dashboard_bloco_categorias (bloco_id, categoria_id, usuario_id)
                    SELECT bloco_id, ?, usuario_id FROM dashboard_bloco_categorias WHERE categoria_id = ? AND usuario_id = ?', [$destino, $id, $uid]);
                executar('DELETE FROM dashboard_bloco_categorias WHERE categoria_id = ? AND usuario_id = ?', [$id, $uid]);
                executar('UPDATE contas_mensais SET categoria_id = ? WHERE categoria_id = ? AND usuario_id = ?', [$destino, $id, $uid]);
                executar('UPDATE entradas_recorrentes SET categoria_id = ? WHERE categoria_id = ? AND usuario_id = ?', [$destino, $id, $uid]);
                executar('UPDATE entradas SET categoria_id = ? WHERE categoria_id = ? AND usuario_id = ?', [$destino, $id, $uid]);
                executar('UPDATE despesas SET categoria_id = ? WHERE categoria_id = ? AND usuario_id = ?', [$destino, $id, $uid]);
            }
            executar('DELETE FROM categorias WHERE id = ? AND usuario_id = ?', [$id, $uid]);
        });
        avisar($atual['nome'] . ' excluída.');
        redirecionar('categorias.php');
    }
    $nome = campo('nome');
    $cor = campo('cor');
    $tipo = $atual['tipo'] ?? (campo('tipo') === 'entrada' ? 'entrada' : 'despesa');
    if (!tamanhoEntre($nome, 1, 60)) {
        $erros[] = 'Informe o nome, com até 60 letras.';
    }
    if (!preg_match('/^#[0-9a-f]{6}$/i', $cor)) {
        $erros[] = 'Escolha uma cor.';
    }
    if (!$erros) {
        try {
            if ($atual) {
                executar('UPDATE categorias SET nome = ?, cor = ? WHERE id = ? AND usuario_id = ?', [$nome, $cor, $id, $uid]);
            } else {
                executar('INSERT INTO categorias (usuario_id, nome, tipo, cor) VALUES (?, ?, ?, ?)', [$uid, $nome, $tipo, $cor]);
            }
            avisar($nome . ($atual ? ' atualizada.' : ' cadastrada.'));
            redirecionar('categorias.php');
        } catch (PDOException $erro) {
            if (!nomeRepetido($erro)) {
                throw $erro;
            }
            $erros[] = 'Você já tem uma categoria com esse nome.';
        }
    }
}
$v = $erros ? ['nome' => campo('nome'), 'cor' => campo('cor'), 'tipo' => campo('tipo')] : ($atual ?? ['nome' => '', 'cor' => '#0d5c63', 'tipo' => 'despesa']);

cabecalho('Categorias', $usuario, 'categorias.php');
?>
<h1>Categorias</h1>
<?php foreach (['despesa' => 'De despesa', 'entrada' => 'De entrada'] as $tipo => $titulo): ?>
<h2><?= $titulo ?></h2>
<ul class="etiquetas">
<?php foreach ($categorias as $k): if ($k['tipo'] === $tipo): ?>
    <li><a href="?editar=<?= (int) $k['id'] ?>#formulario"><span class="cor" style="background:<?= e($k['cor']) ?>"></span><?= e($k['nome']) ?></a></li>
<?php endif; endforeach ?>
</ul>
<?php endforeach ?>

<h2 id="formulario"><?= $atual ? 'Editar ' . e($atual['nome']) : 'Cadastrar categoria' ?></h2>
<?php mostrarErros($erros) ?>
<form method="post" class="formulario">
    <?= campoCsrf() ?>
    <label>Nome <input name="nome" value="<?= e($v['nome']) ?>" maxlength="60" required></label>
    <?php if (!$atual): ?>
    <label>Tipo <select name="tipo"><?= opcoes(['despesa' => 'Despesa', 'entrada' => 'Entrada'], $v['tipo']) ?></select></label>
    <?php endif ?>
    <label>Cor <input type="color" name="cor" value="<?= e($v['cor']) ?>"></label>
    <button class="botao"><?= $atual ? 'Salvar categoria' : 'Cadastrar categoria' ?></button>
</form>
<?php if ($atual): ?>
<form method="post" class="zona-excluir formulario" id="excluir">
    <?= campoCsrf() ?><input type="hidden" name="acao" value="excluir">
    <?php if ((int) $atual['usos'] > 0): ?>
    <label>Esta categoria está em uso. Mover tudo para <select name="destino" required><?= opcoes(['' => 'Escolha'] + $outras, '') ?></select></label>
    <?php endif ?>
    <button class="link perigo" data-confirmar="Excluir a categoria <?= e($atual['nome']) ?>?">Excluir categoria</button>
</form>
<p><a href="categorias.php">Cancelar edição</a></p>
<?php endif ?>
<?php rodape();
