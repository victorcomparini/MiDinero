<?php
require __DIR__ . '/../src/inicio.php';

$usuario = exigirLogin();
$poupancas = poupancasDe((int) $usuario['id']);

cabecalho('Poupanças', $usuario, 'poupancas.php');
?>
<div class="titulo-acao">
    <h1>Poupanças</h1>
    <a class="botao" href="poupanca-cadastro.php">Cadastrar poupança</a>
</div>
<?php if ($poupancas): ?>
<p>Total guardado: <b><?= dinheiro(array_sum(array_column($poupancas, 'saldo'))) ?></b></p>
<ul class="lista">
<?php foreach ($poupancas as $p): ?>
    <li><a href="poupanca.php?id=<?= (int) $p['id'] ?>">
        <span class="lista-texto"><b><?= e($p['nome']) ?></b><span>Rendeu <?= dinheiro($p['rendeu']) ?> até hoje</span></span>
        <span class="lista-valor"><?= dinheiro($p['saldo']) ?></span>
    </a></li>
<?php endforeach ?>
</ul>
<?php else: ?>
<p>Acompanhe quanto você guardou e quanto já rendeu.</p>
<?php endif ?>
<p><a href="simulador.php">Simular rendimento</a></p>
<?php rodape();
