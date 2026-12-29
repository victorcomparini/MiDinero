<?php
// Itens da casa, separados por cômodo.
require __DIR__ . '/../src/inicio.php';

$usuario = exigirLogin();
$itens = itensDe((int) $usuario['id']);
$tipo = is_string($_GET['tipo'] ?? null) && isset(TIPOS_ITEM[$_GET['tipo']]) ? $_GET['tipo'] : '';
$mostrar = array_filter($itens, fn (array $i): bool => $tipo === '' || $i['tipo'] === $tipo);
$acabando = garantiasAcabando($mostrar);
$semValor = count(array_filter($mostrar, fn (array $i): bool => $i['valor'] === null));
$comodos = [];
foreach ($mostrar as $i) {
    $comodos[$i['comodo'] !== '' ? $i['comodo'] : 'Sem cômodo'][] = $i;
}

cabecalho('Inventário', $usuario, 'index.php');
?>
<div class="titulo-acao">
    <h1>Inventário</h1>
    <a class="botao" href="item-editar.php">Cadastrar item</a>
</div>
<?php if (!$itens): ?>
<p>Cadastre seus móveis e eletrodomésticos para saber quanto valem, até quando vai a garantia e o que já foi consertado.</p>
<?php else: ?>
<nav class="abas" aria-label="Filtrar por tipo">
    <a href="inventario.php"<?= $tipo === '' ? ' aria-current="page"' : '' ?>>Tudo</a>
    <?php foreach (TIPOS_ITEM as $chave => $nome): if (in_array($chave, array_column($itens, 'tipo'), true)): ?>
    <a href="?tipo=<?= $chave ?>"<?= $tipo === $chave ? ' aria-current="page"' : '' ?>><?= $nome ?></a>
    <?php endif; endforeach ?>
</nav>
<dl class="dados">
    <div><dt>Itens</dt><dd><?= count($mostrar) ?></dd></div>
    <div><dt>Valor total</dt><dd><?= dinheiro(array_sum(array_column($mostrar, 'valor'))) ?></dd></div>
</dl>
<?php if ($semValor): ?><p class="nota"><?= $semValor === 1 ? '1 item está sem valor e não entra' : "$semValor itens estão sem valor e não entram" ?> na soma.</p><?php endif ?>
<?php if ($acabando): ?>
<section>
<h2>Garantias acabando</h2>
<?php listaDeItens($acabando) ?>
</section>
<?php endif ?>
<?php foreach ($comodos as $comodo => $lista): ?>
<section>
<h2><?= e($comodo) ?></h2>
<p class="nota"><?= plural(count($lista), 'item', 'itens') ?><?php if ($soma = array_sum(array_column($lista, 'valor'))): ?>, <?= dinheiro($soma) ?><?php endif ?></p>
<?php listaDeItens($lista) ?>
</section>
<?php endforeach ?>
<?php endif ?>
<p><a href="index.php">Voltar para o início</a></p>
<?php rodape();
