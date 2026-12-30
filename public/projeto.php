<?php
// Preços de um projeto de compra: melhor preço, lojas e histórico.
require __DIR__ . '/../src/inicio.php';

$usuario = exigirLogin();
$uid = (int) $usuario['id'];
$p = buscarProjeto($uid, idDe($_GET, 'id')) ?? naoEncontrado();
$id = (int) $p['id'];
$lojas = array_column($p['lojas'], null, 'id');
$erros = [];

if (recebeuPost()) {
    $loja = $lojas[idDe($_POST, 'loja')] ?? naoEncontrado();
    $preco = lerDinheiro(campo('preco'));
    if ($preco === null || (float) $preco <= 0) {
        $erros[] = 'Informe o preço em ' . $loja['loja'] . ', como 2.500,00.';
    } else {
        registrarPreco($uid, (int) $loja['id'], $preco, hoje());
        avisar('Preço de hoje em ' . $loja['loja'] . ': ' . dinheiro($preco) . '.');
        redirecionar('projeto.php?id=' . $id);
    }
}

function haQuantosDias(string $data): string
{
    $dias = -diasAteVencer($data);
    return $dias === 0 ? 'hoje' : ($dias === 1 ? 'ontem' : "há $dias dias");
}

$comprado = (bool) $p['despesa_id'];
$ate = $comprado ? new DateTimeImmutable($p['comprado_em']) : hoje();
$porDia = menorPrecoPorDia($p['lojas'], $ate);
$registros = array_sum(array_map(fn (array $l): int => count($l['precos']), $p['lojas']));

$noInventario = buscarUm('SELECT id FROM itens WHERE projeto_id = ? AND usuario_id = ?', [$id, $uid]);

cabecalho($p['nome'], $usuario, 'projetos.php');
?>
<h1 class="saldo-total"><small><?= e($p['nome']) ?></small> <?= $comprado ? dinheiro($p['pago']) : ($p['melhor'] === null ? 'Sem preço ainda' : dinheiro($p['melhor'])) ?></h1>
<p<?= !$comprado && $p['falta'] !== null && $p['falta'] <= 0 ? ' class="chegou"' : '' ?>><?= e(situacaoDoProjeto($p)) ?>.</p>
<?php if ($p['menor_visto'] !== null || $p['preco_alvo'] !== null): ?>
<dl class="dados">
    <?php if ($p['preco_alvo'] !== null): ?><div><dt>Preço-alvo</dt><dd><?= dinheiro($p['preco_alvo']) ?></dd></div><?php endif ?>
    <?php if ($p['menor_visto'] !== null): ?><div><dt>Menor preço já visto</dt><dd><?= dinheiro($p['menor_visto']) ?></dd></div><?php endif ?>
</dl>
<?php endif ?>
<p class="acoes">
    <?php if ($noInventario): ?>
    <a class="botao" href="item.php?id=<?= (int) $noInventario['id'] ?>">Ver no inventário</a>
    <?php elseif ($comprado): ?>
    <a class="botao" href="item-editar.php?projeto=<?= $id ?>">Colocar no inventário</a>
    <?php endif ?>
    <?php if ($comprado): ?>
    <a class="botao secundario" href="lancamento.php?tipo=despesa&amp;id=<?= (int) $p['despesa_id'] ?>">Ver a despesa</a>
    <?php else: ?>
    <a class="botao" href="lancamento.php?tipo=despesa&amp;projeto=<?= $id ?>">Marcar como comprado</a>
    <?php endif ?>
    <a href="projeto-editar.php?id=<?= $id ?>">Editar projeto</a>
</p>

<section>
<h2>Lojas</h2>
<?php mostrarErros($erros) ?>
<?php if (!$lojas): ?><p>Nenhuma loja ainda. Adicione uma para começar a acompanhar o preço.</p><?php endif ?>
<ul class="lojas">
<?php foreach ($lojas as $l):
    $agora = $l['precos'][0] ?? null;
    $antes = $l['precos'][1] ?? null;
    $mudou = $agora && $antes ? round((float) $agora['preco'] - (float) $antes['preco'], 2) : 0.0; ?>
    <li>
        <div class="loja-nome"><b><?= e($l['loja']) ?></b>
            <span class="nota"><?php if ($l['link'] !== ''): ?><a href="<?= e($l['link']) ?>" target="_blank" rel="noopener noreferrer">Abrir na loja</a><?php endif ?>
            <a href="projeto-loja.php?projeto=<?= $id ?>&amp;id=<?= (int) $l['id'] ?>" aria-label="Editar <?= e($l['loja']) ?>">Editar</a></span></div>
        <div class="loja-preco"><?php if ($agora): ?><b><?= dinheiro($agora['preco']) ?></b>
            <span class="nota">Visto <?= haQuantosDias($agora['data']) ?><?php if ($mudou != 0.0): ?>, <?= $mudou < 0 ? 'caiu' : 'subiu' ?> <?= dinheiro(abs($mudou)) ?><?php endif ?></span>
            <?php else: ?><span class="nota">Sem preço</span><?php endif ?></div>
        <?php if (!$comprado): ?>
        <form method="post" class="rapido preco-novo">
            <?= campoCsrf() ?><input type="hidden" name="loja" value="<?= (int) $l['id'] ?>">
            <label>Preço hoje <input name="preco" inputmode="decimal" data-dinheiro placeholder="<?= $agora ? valorCampo($agora['preco']) : '2.899,00' ?>" required></label>
            <button class="botao secundario" aria-label="Salvar preço em <?= e($l['loja']) ?>">Salvar preço</button>
        </form>
        <?php endif ?>
    </li>
<?php endforeach ?>
</ul>
<?php if (!$comprado && count($lojas) < MAX_LOJAS): ?><p><a href="projeto-loja.php?projeto=<?= $id ?>">Adicionar loja</a></p><?php endif ?>
</section>

<?php if ($registros > 1 && count($porDia) > 1):
    $alvo = $p['preco_alvo'] !== null ? (float) $p['preco_alvo'] : null;
    $series = [['nome' => 'Menor preço entre as lojas', 'classe' => 'entrou']];
    if ($alvo !== null) {
        $series[] = ['nome' => 'Preço-alvo', 'classe' => 'guardado'];
    }
    $pontos = [];
    foreach ($porDia as $data => $menor) {
        $d = new DateTimeImmutable($data);
        $pontos[] = ['rotulo' => $d->format('d/m'), 'titulo' => $d->format('d/m/Y'), 'valores' => $alvo !== null ? [$menor, $alvo] : [$menor]];
    }
    $historico = [];
    foreach ($lojas as $l) {
        foreach ($l['precos'] as $h) {
            $historico[] = [$h['data'], $l['loja'], $h['preco']];
        }
    }
    rsort($historico); ?>
<section>
<h2>Histórico de preços</h2>
<div class="grafico">
<?php graficoLinhas($pontos, $series, true); ?>
<?php tabelaDeValores(['Data e loja', 'Preço'], array_map(fn (array $h): array => [dataBr($h[0]) . ', ' . $h[1], $h[2]], $historico)); ?>
</div>
</section>
<?php endif ?>
<p><a href="projetos.php">Voltar para projetos</a></p>
<?php rodape();
