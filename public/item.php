<?php
// Um item do inventário, com garantia, arquivos e manutenções.
require __DIR__ . '/../src/inicio.php';

$usuario = exigirLogin();
$uid = (int) $usuario['id'];
$item = buscarItem($uid, idDe($_GET, 'id')) ?? naoEncontrado();
$id = (int) $item['id'];
$erros = ['arquivo' => [], 'manutencao' => []];

if (recebeuPost()) {
    switch (campo('acao')) {
        case 'enviar':
            $erro = guardarArquivo($uid, $id, campo('tipo'), $_FILES['arquivo'] ?? []);
            if ($erro === null) {
                avisar('Arquivo guardado.');
                redirecionar("item.php?id=$id#arquivos");
            }
            $erros['arquivo'][] = $erro;
            break;
        case 'excluir-arquivo':
            excluirArquivo($uid, $id, idDe($_POST, 'arquivo_id'));
            avisar('Arquivo excluído.');
            redirecionar("item.php?id=$id#arquivos");
            break;
        case 'manutencao':
            $data = lerData(campo('data'));
            $custo = campo('custo') === '' ? null : lerDinheiro(campo('custo'));
            if (!tamanhoEntre(campo('descricao'), 1, 200)) {
                $erros['manutencao'][] = 'Diga o que foi feito, com até 200 letras.';
            }
            if (!$data || $data > hoje()) {
                $erros['manutencao'][] = 'Informe a data. Ela não pode ser futura.';
            }
            if (campo('custo') !== '' && $custo === null) {
                $erros['manutencao'][] = 'Informe o custo, como 150,00, ou deixe vazio.';
            }
            if (!$erros['manutencao']) {
                gravarLinha('item_manutencoes', $uid, 0, ['item_id' => $id, 'data' => $data->format('Y-m-d'), 'descricao' => campo('descricao'), 'custo' => $custo]);
                avisar('Manutenção registrada.');
                redirecionar("item.php?id=$id#manutencoes");
            }
            break;
        case 'excluir-manutencao':
            executar('DELETE FROM item_manutencoes WHERE id = ? AND item_id = ? AND usuario_id = ?', [idDe($_POST, 'manutencao_id'), $id, $uid]);
            avisar('Manutenção excluída.');
            redirecionar("item.php?id=$id#manutencoes");
    }
}

$arquivos = arquivosDoItem($uid, $id);
$fotos = array_filter($arquivos, fn (array $a): bool => $a['tipo'] === 'foto');
$papeis = array_filter($arquivos, fn (array $a): bool => $a['tipo'] !== 'foto');
$manutencoes = manutencoesDoItem($uid, $id);
$gasto = array_sum(array_column($manutencoes, 'custo'));
[$estado, $garantia] = situacaoDaGarantia($item);

cabecalho($item['nome'], $usuario, 'inventario.php');
?>
<h1><?= e($item['nome']) ?></h1>
<p class="garantia-<?= $estado ?>"><?= e($garantia) ?>.<?php if ($item['garantia_aviso'] !== null && in_array($estado, ['dentro', 'perto'], true)): ?>
    <span class="nota">Aviso por e-mail <?= (int) $item['garantia_aviso'] === 0 ? 'no dia' : plural((int) $item['garantia_aviso'], 'dia', 'dias') . ' antes' ?>.</span><?php endif ?></p>
<dl class="dados">
    <?php
    $dados = ['Valor atual' => $item['valor_atual'] === null ? null : dinheiro($item['valor_atual']), 'Valor pago' => $item['valor_pago'] === null ? null : dinheiro($item['valor_pago']),
        'Comprado em' => $item['comprado_em'] ? dataBr($item['comprado_em']) : null, 'Loja' => $item['loja'], 'Cômodo' => $item['comodo'], 'Tipo' => TIPOS_ITEM[$item['tipo']],
        'Marca e modelo' => $item['modelo'], 'Número de série' => $item['numero_serie']];
    foreach (array_filter($dados, fn ($x): bool => $x !== null && $x !== '') as $nome => $valor): ?>
    <div><dt><?= $nome ?></dt><dd><?= e($valor) ?></dd></div>
    <?php endforeach ?>
</dl>
<?php if ($item['observacao'] !== ''): ?><p><?= nl2br(e($item['observacao'])) ?></p><?php endif ?>
<p class="acoes"><a class="botao secundario" href="item-editar.php?id=<?= $id ?>">Editar item</a>
    <?php if ($item['manual_link'] !== ''): ?><a href="<?= e($item['manual_link']) ?>" target="_blank" rel="noopener noreferrer">Abrir o manual na internet</a><?php endif ?></p>

<section id="arquivos">
<h2>Foto, nota fiscal e manual</h2>
<?php if ($fotos): ?>
<ul class="fotos">
<?php foreach ($fotos as $a): ?>
    <li><a href="arquivo.php?id=<?= (int) $a['id'] ?>"><img src="arquivo.php?id=<?= (int) $a['id'] ?>" alt="Foto de <?= e($item['nome']) ?>" loading="lazy"></a>
        <form method="post"><?= campoCsrf() ?><input type="hidden" name="acao" value="excluir-arquivo"><input type="hidden" name="arquivo_id" value="<?= (int) $a['id'] ?>">
            <button class="link perigo" data-confirmar="Excluir esta foto?">Excluir foto</button></form></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<?php if ($papeis): ?>
<ul class="lista organizar">
<?php foreach ($papeis as $a): ?>
    <li><span class="lista-texto"><b><?= TIPOS_ARQUIVO[$a['tipo']] ?></b><span><?= e($a['nome']) ?></span></span>
        <form method="post"><?= campoCsrf() ?><input type="hidden" name="acao" value="excluir-arquivo"><input type="hidden" name="arquivo_id" value="<?= (int) $a['id'] ?>">
            <a href="arquivo.php?id=<?= (int) $a['id'] ?>" aria-label="Abrir <?= e($a['nome']) ?>">Abrir</a>
            <button class="link perigo" aria-label="Excluir <?= e($a['nome']) ?>" data-confirmar="Excluir <?= e($a['nome']) ?>?">Excluir</button></form></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<?php mostrarErros($erros['arquivo']) ?>
<?php if (count($arquivos) < MAX_ARQUIVOS): ?>
<form method="post" enctype="multipart/form-data" class="formulario caixa" data-arquivo>
    <?= campoCsrf() ?><input type="hidden" name="acao" value="enviar">
    <div class="lado-a-lado">
        <label>O que é <select name="tipo"><?= opcoes(TIPOS_ARQUIVO, campo('tipo')) ?></select></label>
        <label>Arquivo <input type="file" name="arquivo" accept="image/jpeg,image/png,image/webp,application/pdf" required></label>
    </div>
    <small>PDF, JPG, PNG ou WebP, com até <?= textoDoLimite() ?>. Só você vê estes arquivos.</small>
    <button class="botao secundario">Enviar arquivo</button>
</form>
<?php endif ?>
</section>

<section id="manutencoes">
<h2>Manutenções</h2>
<?php if ($manutencoes): ?>
<?php if ($gasto > 0): ?><p>Já custaram <b><?= dinheiro($gasto) ?></b>.</p><?php endif ?>
<ul class="lista organizar">
<?php foreach ($manutencoes as $m): ?>
    <li><span class="lista-texto"><b><?= e($m['descricao']) ?></b><span><?= dataBr($m['data']) ?></span></span>
        <?php if ($m['custo'] !== null): ?><span class="lista-valor"><?= dinheiro($m['custo']) ?></span><?php endif ?>
        <form method="post"><?= campoCsrf() ?><input type="hidden" name="acao" value="excluir-manutencao"><input type="hidden" name="manutencao_id" value="<?= (int) $m['id'] ?>">
            <button class="link perigo" aria-label="Excluir <?= e($m['descricao']) ?>" data-confirmar="Excluir esta manutenção?">Excluir</button></form></li>
<?php endforeach ?>
</ul>
<?php else: ?>
<p>Nenhuma manutenção registrada.</p>
<?php endif ?>
<?php mostrarErros($erros['manutencao']) ?>
<form method="post" class="formulario caixa">
    <?= campoCsrf() ?><input type="hidden" name="acao" value="manutencao">
    <label>O que foi feito <input name="descricao" value="<?= e(campo('descricao')) ?>" maxlength="200" placeholder="Troca da borracha da porta" required></label>
    <div class="lado-a-lado">
        <label>Data <input type="date" name="data" max="<?= hoje()->format('Y-m-d') ?>" value="<?= e(campo('data') ?: hoje()->format('Y-m-d')) ?>" required></label>
        <label>Custo <input name="custo" inputmode="decimal" data-dinheiro value="<?= e(campo('custo')) ?>" placeholder="150,00"></label>
    </div>
    <small>O custo fica só no inventário. Para contar como gasto, <a href="lancamento.php?tipo=despesa">registre também a despesa</a>.</small>
    <button class="botao secundario">Registrar manutenção</button>
</form>
</section>
<p><a href="inventario.php">Voltar para o inventário</a></p>
<?php rodape();
