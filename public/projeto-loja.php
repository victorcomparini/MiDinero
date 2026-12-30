<?php
// Adiciona, edita ou exclui uma loja do projeto e corrige o histórico de preços dela.
require __DIR__ . '/../src/inicio.php';

$usuario = exigirLogin();
$uid = (int) $usuario['id'];
$p = buscarProjeto($uid, idDe($_GET, 'projeto')) ?? naoEncontrado();
$pid = (int) $p['id'];
$lojas = array_column($p['lojas'], null, 'id');
$id = idDe($_GET, 'id');
$atual = isset($_GET['id']) ? ($lojas[$id] ?? naoEncontrado()) : null;
$erros = [];

if (recebeuPost()) {
    if ($atual && campo('acao') === 'excluir') {
        executar('DELETE FROM projeto_links WHERE id = ? AND usuario_id = ?', [$id, $uid]);
        avisar($atual['loja'] . ' excluída do projeto.');
        redirecionar('projeto.php?id=' . $pid);
    }
    if ($atual && campo('acao') === 'excluir-preco') {
        executar('DELETE FROM projeto_precos WHERE id = ? AND link_id = ? AND usuario_id = ?', [idDe($_POST, 'preco_id'), $id, $uid]);
        avisar('Preço excluído do histórico.');
        redirecionar("projeto-loja.php?projeto=$pid&id=$id");
    }
    $link = lerLink(campo('link'));
    $loja = campo('loja') !== '' ? campo('loja') : ($link ? lojaDoLink($link) : '');
    $preco = campo('preco') === '' ? null : lerDinheiro(campo('preco'));
    if ($link === null) {
        $erros[] = 'Confira o link. Ele precisa ser o endereço de uma página, como https://www.loja.com.br/geladeira.';
    } elseif (!tamanhoEntre($loja, 1, 60)) {
        $erros[] = 'Informe o link ou o nome da loja, com até 60 letras.';
    }
    if (campo('preco') !== '' && ($preco === null || (float) $preco <= 0)) {
        $erros[] = 'Informe o preço, como 2.500,00, ou deixe vazio.';
    }
    if (!$atual && count($lojas) >= MAX_LOJAS) {
        $erros[] = 'O limite é de ' . MAX_LOJAS . ' lojas por projeto.';
    }
    if (!$erros) {
        transacao(fn (): int => salvarLoja($uid, $pid, $id, $loja, $link, $preco));
        avisar($loja . ($atual ? ' atualizada.' : ' adicionada.'));
        redirecionar('projeto.php?id=' . $pid);
    }
}
$v = fn (string $campo): string => isset($_POST[$campo]) ? campo($campo) : (string) ($atual[$campo] ?? '');

cabecalho($atual ? 'Editar loja' : 'Adicionar loja', $usuario, 'projetos.php');
?>
<h1><?= $atual ? 'Editar ' . e($atual['loja']) : 'Adicionar loja' ?></h1>
<?php mostrarErros($erros) ?>
<form method="post" class="formulario">
    <?= campoCsrf() ?>
    <label>Link <input name="link" type="text" inputmode="url" value="<?= e($v('link')) ?>" maxlength="1000" placeholder="https://www.loja.com.br/geladeira">
        <small>Deixe vazio se for uma loja física.</small></label>
    <label>Nome da loja <input name="loja" value="<?= e($v('loja')) ?>" maxlength="60" placeholder="loja.com.br">
        <small>Opcional quando há link.</small></label>
    <?php if (!$atual): ?>
    <label>Preço hoje <input name="preco" inputmode="decimal" data-dinheiro value="<?= e(campo('preco')) ?>" placeholder="2.899,00"></label>
    <?php endif ?>
    <button class="botao"><?= $atual ? 'Salvar loja' : 'Adicionar loja' ?></button>
</form>
<?php if ($atual): ?>
<?php if ($atual['precos']): ?>
<h2>Histórico de preços</h2>
<ul class="lista organizar">
<?php foreach ($atual['precos'] as $h): ?>
    <li><span class="lista-texto"><b><?= dinheiro($h['preco']) ?></b><span><?= dataBr($h['data']) ?></span></span>
        <form method="post"><?= campoCsrf() ?><input type="hidden" name="acao" value="excluir-preco"><input type="hidden" name="preco_id" value="<?= (int) $h['id'] ?>">
            <button class="link perigo" aria-label="Excluir o preço de <?= dataBr($h['data']) ?>">Excluir</button></form></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<form method="post" class="zona-excluir">
    <?= campoCsrf() ?><input type="hidden" name="acao" value="excluir">
    <button class="link perigo" data-confirmar="Excluir <?= e($atual['loja']) ?> e o histórico de preços dela?">Excluir loja</button>
</form>
<?php endif ?>
<p><a href="projeto.php?id=<?= $pid ?>">Voltar para o projeto</a></p>
<?php rodape();
