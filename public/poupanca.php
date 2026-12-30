<?php
// Saldo, rendimento e movimentos de uma poupança.
require __DIR__ . '/../src/inicio.php';

$usuario = exigirLogin();
$uid = (int) $usuario['id'];
$p = buscarPoupanca($uid, idDe($_GET, 'id')) ?? naoEncontrado();
$id = (int) $p['id'];
$movimentos = movimentosDaPoupanca($uid, $id);
$link = "poupanca-movimento.php?poupanca=$id&tipo=";

cabecalho($p['nome'], $usuario, 'poupancas.php');
?>
<h1 class="saldo-total"><small><?= e($p['nome']) ?><?= $p['banco'] !== '' ? ', ' . e($p['banco']) : '' ?></small> <?= dinheiro($p['saldo']) ?></h1>
<dl class="dados">
    <div><dt>Você guardou</dt><dd><?= dinheiro($p['guardado']) ?></dd></div>
    <div><dt>Já rendeu</dt><dd><?= dinheiro($p['rendeu']) ?></dd></div>
    <div><dt>Rende por dia</dt><dd><?= mostrarTaxa($p['taxa'], 6) ?></dd></div>
</dl>
<p class="acoes">
    <a class="botao" href="<?= e($link) ?>deposito">Guardar</a>
    <a class="botao secundario" href="<?= e($link) ?>resgate">Resgatar</a>
    <a class="botao secundario" href="<?= e($link) ?>acerto">Acertar saldo</a>
</p>
<p class="nota">O saldo é uma estimativa, sem descontar imposto. Se o banco mostrar outro valor, use Acertar saldo.</p>
<p class="acoes"><a href="poupanca-cadastro.php?id=<?= $id ?>">Editar poupança</a>
    <a href="simulador.php?<?= e(http_build_query(['inicial' => valorCampo($p['saldo']), 'taxa' => rtrim(mostrarTaxa($p['taxa'], 6), '%'), 'unidade' => 'dia'])) ?>">Simular os próximos meses</a></p>

<h2>Movimentos</h2>
<?php if (!$movimentos): ?>
<p>Nada guardado ainda.</p>
<?php else: ?>
<ul class="lista">
<?php foreach ($movimentos as $m):
    $nome = ['inicial' => 'Saldo inicial', 'deposito' => 'Guardado', 'resgate' => 'Resgatado', 'acerto' => 'Saldo acertado'][$m['tipo']];
    $detalhe = $m['conta'] ? ($m['tipo'] === 'deposito' ? ', saiu de ' : ', entrou em ') . $m['conta'] : ''; ?>
    <li><a href="poupanca-movimento.php?poupanca=<?= $id ?>&amp;id=<?= (int) $m['id'] ?>">
        <span class="lista-texto"><b><?= $nome ?></b><span><?= dataBr($m['data']) ?><?= e($detalhe) ?></span></span>
        <span class="lista-valor"><?= ['deposito' => '+', 'resgate' => '−'][$m['tipo']] ?? '' ?><?= dinheiro($m['valor']) ?></span>
    </a></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<p><a href="poupancas.php">Voltar para poupanças</a></p>
<?php rodape();
