<?php
require __DIR__ . '/../src/inicio.php';

$usuario = exigirLogin();
$contas = buscarTodos('SELECT m.*, k.nome AS categoria, k.cor FROM contas_mensais m JOIN categorias k ON k.id = m.categoria_id
    WHERE m.usuario_id = ? AND m.excluida_em IS NULL ORDER BY m.dia_vencimento, m.nome', [$usuario['id']]);
$total = array_sum(array_column($contas, 'valor'));

function textoLembrete(array $c): string
{
    if (!$c['lembrete_ativo']) {
        return 'Sem lembrete';
    }
    $dias = (int) $c['dias_antecedencia'];
    return $dias === 0 ? 'Avisa a partir do vencimento' : 'Avisa ' . plural($dias, 'dia', 'dias') . ' antes';
}

cabecalho('Contas mensais', $usuario, 'contas-do-mes.php');
?>
<div class="titulo-acao">
    <h1>Contas mensais</h1>
    <a class="botao" href="conta.php">Cadastrar conta mensal</a>
</div>
<?php if (!$contas): ?>
<p>Nenhuma conta mensal cadastrada. Comece pela que você mais esquece de pagar.</p>
<?php else: ?>
<p>Somam <?= dinheiro($total) ?> por mês.</p>
<ul class="lista">
<?php foreach ($contas as $c): ?>
    <li><a href="conta.php?id=<?= (int) $c['id'] ?>">
        <span class="cor" style="background:<?= e($c['cor']) ?>"></span>
        <span class="lista-texto"><b><?= e(primeiraMaiuscula($c['nome'])) ?></b>
            <span>Dia <?= (int) $c['dia_vencimento'] ?>, <?= e($c['categoria']) ?>. <?= textoLembrete($c) ?>.</span></span>
        <span class="lista-valor"><?= dinheiro($c['valor']) ?><?php if ($c['valor_variavel']): ?><small>estimado</small><?php endif ?></span>
    </a></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<p><a href="contas-do-mes.php">Voltar para o mês</a></p>
<?php rodape();
