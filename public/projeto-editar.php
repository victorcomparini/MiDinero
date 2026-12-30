<?php
// Cria ou edita um projeto de compra.
require __DIR__ . '/../src/inicio.php';

$usuario = exigirLogin();
$uid = (int) $usuario['id'];
$id = idDe($_GET, 'id');
$atual = isset($_GET['id']) ? (buscarProjeto($uid, $id) ?? naoEncontrado()) : null;
$erros = [];

if (recebeuPost()) {
    if ($atual && campo('acao') === 'excluir') {
        transacao(function () use ($id, $uid): void {
            executar('UPDATE itens SET projeto_id = NULL WHERE projeto_id = ? AND usuario_id = ?', [$id, $uid]);
            executar('DELETE FROM projetos WHERE id = ? AND usuario_id = ?', [$id, $uid]);
        });
        avisar($atual['nome'] . ' excluído.' . ($atual['despesa_id'] ? ' A despesa da compra continua nos lançamentos.' : ''));
        redirecionar('projetos.php');
    }
    $nome = campo('nome');
    $alvo = campo('preco_alvo') === '' ? null : lerDinheiro(campo('preco_alvo'));
    $link = lerLink(campo('link'));
    $preco = campo('preco') === '' ? null : lerDinheiro(campo('preco'));
    if (!tamanhoEntre($nome, 1, 80)) {
        $erros[] = 'Informe o que você quer comprar, com até 80 letras.';
    }
    if (campo('preco_alvo') !== '' && ($alvo === null || (float) $alvo <= 0)) {
        $erros[] = 'Informe o preço-alvo, como 2.500,00, ou deixe vazio.';
    }
    if (!$atual && $link === null) {
        $erros[] = 'Confira o link. Ele precisa ser o endereço de uma página, como https://www.loja.com.br/geladeira.';
    }
    if (!$atual && campo('preco') !== '' && ($preco === null || (float) $preco <= 0)) {
        $erros[] = 'Informe o preço atual, como 2.500,00, ou deixe vazio.';
    }
    if (!$erros) {
        $id = transacao(function () use ($uid, $id, $atual, $nome, $alvo, $link, $preco): int {
            $id = gravarLinha('projetos', $uid, $id, ['nome' => $nome, 'preco_alvo' => $alvo]);
            if (!$atual && ($link !== '' || $preco !== null)) {
                salvarLoja($uid, $id, 0, $link !== '' ? lojaDoLink($link) : 'Loja', $link, $preco);
            }
            return $id;
        });
        avisar($nome . ($atual ? ' atualizado.' : ' criado.'));
        redirecionar('projeto.php?id=' . $id);
    }
}
$v = fn (string $campo, string $padrao = ''): string => isset($_POST[$campo]) ? campo($campo) : $padrao;

cabecalho($atual ? 'Editar projeto' : 'Criar projeto', $usuario, 'projetos.php');
?>
<h1><?= $atual ? 'Editar ' . e($atual['nome']) : 'Criar projeto de compra' ?></h1>
<?php mostrarErros($erros) ?>
<form method="post" class="formulario">
    <?= campoCsrf() ?>
    <label>O que você quer comprar <input name="nome" value="<?= e($v('nome', $atual['nome'] ?? '')) ?>" maxlength="80" placeholder="Geladeira" required></label>
    <?php if (!$atual): ?>
    <label>Link da loja <input name="link" type="text" inputmode="url" value="<?= e($v('link')) ?>" maxlength="1000" placeholder="https://www.loja.com.br/geladeira">
        <small>Opcional. Depois dá para adicionar outras lojas.</small></label>
    <?php endif ?>
    <div class="lado-a-lado">
        <?php if (!$atual): ?>
        <label>Preço atual <input name="preco" inputmode="decimal" data-dinheiro value="<?= e($v('preco')) ?>" placeholder="2.899,00"></label>
        <?php endif ?>
        <label>Preço-alvo <input name="preco_alvo" inputmode="decimal" data-dinheiro value="<?= e($v('preco_alvo', isset($atual['preco_alvo']) ? valorCampo($atual['preco_alvo']) : '')) ?>" placeholder="2.500,00"></label>
    </div>
    <small>O preço-alvo é quanto você aceita pagar. É opcional.</small>
    <button class="botao"><?= $atual ? 'Salvar projeto' : 'Criar projeto' ?></button>
</form>
<?php if ($atual): ?>
<form method="post" class="zona-excluir">
    <?= campoCsrf() ?><input type="hidden" name="acao" value="excluir">
    <button class="link perigo" data-confirmar="Excluir o projeto <?= e($atual['nome']) ?> e o histórico de preços?">Excluir projeto</button>
</form>
<p><a href="projeto.php?id=<?= $id ?>">Voltar para o projeto</a></p>
<?php else: ?>
<p><a href="projetos.php">Voltar para projetos</a></p>
<?php endif ?>
<?php rodape();
