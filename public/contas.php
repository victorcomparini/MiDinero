<?php
require __DIR__ . '/../src/inicio.php';

$usuario = exigirLogin();
$contas = buscarTodos('SELECT m.*, k.nome AS categoria, k.cor FROM contas_mensais m JOIN categorias k ON k.id = m.categoria_id
    WHERE m.usuario_id = ? AND m.excluida_em IS NULL ORDER BY m.dia_vencimento, m.nome', [$usuario['id']]);
$pagos = mesesPagos((int) $usuario['id']);
$ativas = $terminadas = [];
$total = 0.0;
foreach ($contas as $c) {
    $c['proximo'] = proximoMesDaConta($c, $pagos[(int) $c['id']] ?? []);
    if ($c['proximo']) {
        $ativas[] = $c;
        $total += (float) $c['valor'] / (int) $c['intervalo_meses'];
    } else {
        $terminadas[] = $c;
    }
}
$soMensais = !array_filter($ativas, fn (array $c): bool => (int) $c['intervalo_meses'] !== 1);

function textoLembrete(array $c): string
{
    if (!$c['lembrete_ativo']) {
        return 'Sem lembrete';
    }
    $dias = (int) $c['dias_antecedencia'];
    return $dias === 0 ? 'Avisa a partir do vencimento' : 'Avisa ' . plural($dias, 'dia', 'dias') . ' antes';
}

function textoRepeticao(array $c): string
{
    $fim = ultimoMesDaConta($c);
    if (!$c['proximo']) {
        return 'Terminou em ' . mesPorExtenso($fim);
    }
    $texto = (int) $c['intervalo_meses'] === 1 ? 'Todo dia ' . (int) $c['dia_vencimento']
        : nomeDoIntervalo((int) $c['intervalo_meses']) . ', próxima em ' . vencimentoNoMes($c['proximo'], (int) $c['dia_vencimento'])->format('d/m/Y');
    return $texto . ($fim ? ', até ' . mesPorExtenso($fim) : '');
}

function listaDeContas(array $contas): void
{
    ?>
<ul class="lista">
<?php foreach ($contas as $c): ?>
    <li><a href="conta.php?id=<?= (int) $c['id'] ?>">
        <span class="cor" style="background:<?= e($c['cor']) ?>"></span>
        <span class="lista-texto"><b><?= e(primeiraMaiuscula($c['nome'])) ?></b>
            <span><?= textoRepeticao($c) ?>. <?= e($c['categoria']) ?>.<?php if ($c['proximo']): ?> <?= textoLembrete($c) ?>.<?php endif ?></span></span>
        <span class="lista-valor"><?= dinheiro($c['valor']) ?><?php if ($c['valor_variavel']): ?><small>estimado</small><?php endif ?></span>
    </a></li>
<?php endforeach ?>
</ul>
    <?php
}

cabecalho('Contas recorrentes', $usuario, 'contas-do-mes.php');
?>
<div class="titulo-acao">
    <h1>Contas recorrentes</h1>
    <a class="botao" href="conta.php">Cadastrar conta</a>
</div>
<?php if (!$contas): ?>
<p>Nenhuma conta cadastrada. Comece pela que você mais esquece de pagar.</p>
<?php else: ?>
<?php if ($ativas): ?>
<p><?= $soMensais ? 'Somam ' . dinheiro($total) . ' por mês.' : 'Em média, somam ' . dinheiro($total) . ' por mês.' ?></p>
<?php listaDeContas($ativas) ?>
<?php endif ?>
<?php if ($terminadas): ?>
<section>
<h2>Terminadas</h2>
<?php listaDeContas($terminadas) ?>
</section>
<?php endif ?>
<?php endif ?>
<p><a href="contas-do-mes.php">Voltar para o mês</a></p>
<?php rodape();
