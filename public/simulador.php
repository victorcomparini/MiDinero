<?php
// Simula quanto o dinheiro rende. Não grava nada.
require __DIR__ . '/../src/inicio.php';

$usuario = exigirLogin();
$texto = fn (string $nome, string $padrao = ''): string => is_string($_GET[$nome] ?? null) ? trim($_GET[$nome]) : $padrao;
$enviado = isset($_GET['prazo']);
$erros = [];
$linhas = [];

if ($enviado) {
    $inicial = lerDinheiro($texto('inicial') === '' ? '0' : $texto('inicial'));
    $mensal = lerDinheiro($texto('mensal') === '' ? '0' : $texto('mensal'));
    $taxa = lerTaxa($texto('taxa'), $texto('unidade', 'dia'));
    $meses = idDe($_GET, 'prazo') * ($texto('medida') === 'anos' ? 12 : 1);
    if ($inicial === null || $mensal === null) {
        $erros[] = 'Informe os valores como 1.250,00.';
    } elseif ((float) $inicial + (float) $mensal <= 0) {
        $erros[] = 'Informe um valor inicial, um depósito mensal ou os dois.';
    }
    if ($taxa === null) {
        $erros[] = 'Informe o rendimento, como 0,04. O limite é ' . mostrarTaxa(TAXA_MAXIMA) . ' ao dia.';
    }
    if ($meses < 1 || $meses > 600) {
        $erros[] = 'O prazo vai de 1 mês a 50 anos.';
    }
    if (!$erros) {
        $linhas = simularRendimento((float) $inicial, (float) $mensal, $taxa, $meses);
        if (end($linhas)['total'] > 1e12) {
            $erros[] = 'O resultado ficou grande demais. Reduza a taxa ou o prazo.';
            $linhas = [];
        }
    }
}

cabecalho('Simulador de rendimento', $usuario, 'bancos.php');
?>
<h1>Simulador de rendimento</h1>
<?php mostrarErros($erros) ?>
<form method="get" class="formulario" data-taxa>
    <div class="lado-a-lado">
        <label>Valor inicial <input name="inicial" inputmode="decimal" data-dinheiro value="<?= e($texto('inicial')) ?>" placeholder="1.000,00"></label>
        <label>Depósito por mês <input name="mensal" inputmode="decimal" data-dinheiro value="<?= e($texto('mensal')) ?>" placeholder="200,00"></label>
    </div>
    <div>
        <div class="lado-a-lado">
            <label>Rendimento em % <input name="taxa" inputmode="decimal" value="<?= e($texto('taxa')) ?>" placeholder="0,04" required></label>
            <label>Por <select name="unidade"><?= opcoes(['dia' => 'dia', 'mes' => 'mês', 'ano' => 'ano'], $texto('unidade', 'dia')) ?></select></label>
        </div>
        <small data-equivale>Use a taxa que o banco informa.</small>
    </div>
    <div class="lado-a-lado">
        <label>Prazo <input type="number" name="prazo" min="1" max="600" value="<?= e($texto('prazo', '12')) ?>" required></label>
        <label>Em <select name="medida"><?= opcoes(['meses' => 'meses', 'anos' => 'anos'], $texto('medida', 'meses')) ?></select></label>
    </div>
    <button class="botao">Simular</button>
</form>

<?php if ($linhas):
    $fim = end($linhas);
    $topo = topoDaEscala(max($fim['total'], $fim['guardado'], $linhas[0]['total']));
    $ultimo = count($linhas) - 1;
    $traco = fn (string $campo): string => implode(' ', array_map(
        fn (int $i): string => sprintf('%.2F,%.2F', $i / $ultimo * 100, 100 - $linhas[$i][$campo] / $topo * 100), array_keys($linhas)));
    $pontos = array_map(fn (array $l): array => [$l['data']->format('d/m/Y'), $l['guardado'], $l['total']], $linhas); ?>
<section>
<h2>Em <?= $fim['data']->format('d/m/Y') ?> você teria <?= dinheiro($fim['total']) ?></h2>
<dl class="dados">
    <div><dt>Você guardaria</dt><dd><?= dinheiro($fim['guardado']) ?></dd></div>
    <div><dt>Renderia</dt><dd><?= dinheiro($fim['total'] - $fim['guardado']) ?></dd></div>
</dl>
<div class="grafico">
    <p class="legenda"><span class="chave entrou"></span>Total com rendimento <span class="chave guardado"></span>Só o que você guardou <small>em reais</small></p>
    <div class="linhas" data-pontos="<?= e(json_encode($pontos)) ?>" data-topo="<?= $topo ?>" aria-hidden="true">
        <div class="escala"><?php foreach ([1, 0.5] as $parte): ?><span style="top:<?= (1 - $parte) * 100 ?>%"><?= number_format($topo * $parte, $topo < 10 ? 2 : 0, ',', '.') ?></span><?php endforeach ?></div>
        <div class="area">
            <svg viewBox="0 0 100 100" preserveAspectRatio="none">
                <polyline class="traco-guardado" points="<?= $traco('guardado') ?>"/>
                <polyline class="traco-total" points="<?= $traco('total') ?>"/>
            </svg>
            <span class="cursor" hidden></span>
            <div class="dica" hidden><b></b><span><span class="chave entrou"></span>Total <span data-total></span></span><span><span class="chave guardado"></span>Guardado <span data-guardado></span></span></div>
        </div>
        <div class="datas"><span><?= $linhas[0]['data']->format('m/Y') ?></span><span><?= $fim['data']->format('m/Y') ?></span></div>
    </div>
    <details>
        <summary>Ver os valores em tabela</summary>
        <div class="rolagem"><table>
            <thead><tr><th scope="col">Data</th><th scope="col">Guardado</th><th scope="col">Rendimento</th><th scope="col">Total</th></tr></thead>
            <tbody>
            <?php foreach ($linhas as $i => $l): if ($ultimo <= 36 || $i % 12 === 0 || $i === $ultimo): ?>
                <tr><th scope="row"><?= $l['data']->format('d/m/Y') ?></th><td><?= dinheiro($l['guardado']) ?></td><td><?= dinheiro($l['total'] - $l['guardado']) ?></td><td><?= dinheiro($l['total']) ?></td></tr>
            <?php endif; endforeach ?>
            </tbody>
        </table></div>
    </details>
</div>
<p class="nota">Considera juros compostos por dia corrido, com a mesma taxa até o fim. O primeiro depósito mensal é daqui a um mês e o último, no fim do prazo. Não desconta imposto nem inflação.</p>
</section>
<?php endif ?>
<p><a href="bancos.php">Voltar para bancos</a></p>
<?php rodape();
