<?php
require __DIR__ . '/../src/inicio.php';

$usuario = exigirLogin();
$uid = (int) $usuario['id'];
$dashboards = dashboardsDe($uid);

cabecalho('Dashboards', $usuario, 'dashboards.php');
?>
<div class="titulo-acao">
    <h1>Dashboards</h1>
    <?php if (count($dashboards) < MAX_DASHBOARDS): ?><a class="botao" href="dashboard-editar.php">Criar dashboard</a><?php endif ?>
</div>
<?php if ($dashboards): ?>
<ul class="lista">
<?php foreach ($dashboards as $d): ?>
    <li><a href="dashboard.php?id=<?= (int) $d['id'] ?>">
        <span class="lista-texto"><b><?= e($d['nome']) ?></b><span><?= plural(count(blocosDe($uid, (int) $d['id'])), 'bloco', 'blocos') ?></span></span>
    </a></li>
<?php endforeach ?>
</ul>
<?php else: ?>
<p>Monte uma tela só com os gráficos que interessam a você, como os gastos com o carro neste mês e neste ano.</p>
<?php endif ?>
<?php rodape();
