<?php
// Gráficos em HTML e SVG, sem biblioteca. Todos têm legenda, valores ao passar o mouse e tabela.
// Séries: [['nome' => 'Entrou', 'classe' => 'entrou'], ...]. A classe define a cor no estilo.css.
// Pontos: [['rotulo' => 'jul', 'titulo' => 'Julho de 2026', 'valores' => [10.0, 5.0]], ...].
declare(strict_types=1);

/** Tamanho de uma barra em relação ao maior valor. */
function altura(float $valor, float $maior): string
{
    return $maior > 0 ? number_format($valor / $maior * 100, 2, '.', '') . '%' : '0%';
}

/** Primeiro número redondo acima do maior valor, para a escala do gráfico. */
function topoDaEscala(float $maior): float
{
    if ($maior <= 0) {
        return 0.0;
    }
    $base = 10 ** floor(log10($maior));
    foreach ([1, 2, 4, 6, 8, 10] as $vezes) {
        if ($vezes * $base >= $maior) {
            return (float) ($vezes * $base);
        }
    }
    return $maior;
}

/**
 * Escala que não começa no zero, para preços que mudam pouco. Devolve [piso, topo] com o meio também redondo.
 */
function faixaDaEscala(float $menor, float $maior): array
{
    $diferenca = $maior > $menor ? $maior - $menor : max($maior / 5, 1);
    $base = 10 ** (floor(log10($diferenca)) - 1);
    foreach ([1, 2, 5, 10, 20, 50, 100, 200] as $vezes) {
        $passo = $vezes * $base;
        $piso = floor($menor / $passo) * $passo;
        if ($piso + 2 * $passo >= $maior) {
            return [$piso, $piso + 2 * $passo];
        }
    }
    return [0.0, topoDaEscala($maior)];
}

function topoDosPontos(array $pontos): float
{
    return topoDaEscala((float) max(array_merge([0], ...array_column($pontos, 'valores'))));
}

function legenda(array $series): void
{
    echo '<p class="legenda">';
    foreach (count($series) > 1 ? $series : [] as $s) {
        echo '<span class="item"><span class="chave ' . e($s['classe']) . '"></span>' . e($s['nome']) . '</span> ';
    }
    echo '<small>Valores em reais</small></p>';
}

function escala(float $topo, float $piso = 0.0): void
{
    echo '<div class="escala">';
    // Fora do zero, o valor da base também aparece.
    foreach ($piso > 0 ? [1, 0.5, 0] : [1, 0.5] as $parte) {
        $valor = $piso + ($topo - $piso) * $parte;
        echo '<span' . ($parte === 0 ? ' class="base"' : '') . ' style="top:' . (1 - $parte) * 100 . '%">' . number_format($valor, $topo - $piso < 10 ? 2 : 0, ',', '.') . '</span>';
    }
    echo '</div>';
}

/** Colunas lado a lado, uma por série em cada ponto. */
function graficoColunas(array $pontos, array $series): void
{
    $topo = topoDosPontos($pontos);
    $n = count($pontos);
    legenda($series);
    echo '<div class="colunas' . ($n > 6 ? ' muitas' : '') . '" style="grid-template-columns:repeat(' . $n . ',minmax(0,1fr))" aria-hidden="true">';
    escala($topo);
    foreach ($pontos as $i => $p) {
        // A dica das pontas abre para dentro, para não sair da tela.
        $lado = $i < $n / 3 ? ' dica-direita' : ($i >= $n * 2 / 3 ? ' dica-esquerda' : '');
        echo '<div class="coluna-mes' . $lado . '" tabindex="-1"><div class="par">';
        foreach ($series as $s => $serie) {
            echo '<span class="' . e($serie['classe']) . '" style="height:' . altura((float) $p['valores'][$s], $topo) . '"></span>';
        }
        echo '</div><span class="rotulo">' . e($p['rotulo']) . '</span><div class="dica"><b>' . e($p['titulo']) . '</b>';
        foreach ($series as $s => $serie) {
            echo '<span><span class="chave ' . e($serie['classe']) . '"></span>' . e($serie['nome']) . ' ' . dinheiro($p['valores'][$s]) . '</span>';
        }
        echo '</div></div>';
    }
    echo '</div>';
}

/**
 * Uma linha por série. Com um ponto só não há linha: vira coluna.
 * Com $aproximar, a escala começa perto do menor valor em vez de no zero.
 */
function graficoLinhas(array $pontos, array $series, bool $aproximar = false): void
{
    $ultimo = count($pontos) - 1;
    if ($ultimo < 1) {
        graficoColunas($pontos, $series);
        return;
    }
    $topo = topoDosPontos($pontos) ?: 1.0;
    $piso = 0.0;
    if ($aproximar) {
        $todos = array_merge(...array_column($pontos, 'valores'));
        [$piso, $topo] = faixaDaEscala((float) min($todos), (float) max($todos));
    }
    $dados = array_map(fn (array $p): array => array_merge([$p['titulo']], array_map('floatval', $p['valores'])), $pontos);
    legenda($series);
    echo '<div class="linhas" data-pontos="' . e(json_encode($dados)) . '" aria-hidden="true">';
    escala($topo, $piso);
    echo '<div class="area"><svg viewBox="0 0 100 100" preserveAspectRatio="none">';
    foreach (array_reverse($series, true) as $s => $serie) {
        $traco = [];
        foreach ($pontos as $i => $p) {
            $traco[] = sprintf('%.2F,%.2F', $i / $ultimo * 100, 100 - ($p['valores'][$s] - $piso) / ($topo - $piso) * 100);
        }
        echo '<polyline class="traco-' . e($serie['classe']) . '" points="' . implode(' ', $traco) . '"/>';
    }
    echo '</svg><span class="cursor" hidden></span><div class="dica" hidden><b></b>';
    foreach ($series as $serie) {
        echo '<span><span class="chave ' . e($serie['classe']) . '"></span>' . e($serie['nome']) . ' <span data-valor></span></span>';
    }
    echo '</div></div><div class="datas' . ($ultimo > 6 && $ultimo < 12 ? ' muitas' : '') . '">';
    foreach ($pontos as $i => $p) {
        if ($ultimo < 12 || $i === 0 || $i === $ultimo) {
            $borda = $ultimo < 12 ? '' : ($i === 0 ? ' class="comeco"' : ' class="fim"');
            echo '<span' . $borda . ' style="left:' . sprintf('%.2F', $i / $ultimo * 100) . '%">' . e($p['rotulo']) . '</span>';
        }
    }
    echo '</div></div>';
}

/**
 * Barras deitadas, do maior para o menor.
 * $itens: [['nome' => 'Mercado', 'total' => 10.0, 'link' => 'lancamentos.php?...'], ...]
 */
function graficoBarras(array $itens, string $classe): void
{
    $maior = (float) max(array_merge([0], array_column($itens, 'total')));
    echo '<ul class="barras">';
    foreach ($itens as $i) {
        echo '<li><a href="' . e($i['link']) . '"><span class="barras-nome">' . e($i['nome']) . '</span>'
            . '<span class="barras-valor">' . dinheiro($i['total']) . '</span>'
            . '<span class="barras-trilho"><span class="' . e($classe) . '" style="width:' . altura((float) $i['total'], $maior) . '"></span></span></a></li>';
    }
    echo '</ul>';
}

/** Os mesmos valores do gráfico em tabela. A primeira coluna é o nome da linha. */
function tabelaDeValores(array $cabecalho, array $linhas): void
{
    echo '<details><summary>Ver os valores em tabela</summary><div class="rolagem"><table><thead><tr>';
    foreach ($cabecalho as $c) {
        echo '<th scope="col">' . e($c) . '</th>';
    }
    echo '</tr></thead><tbody>';
    foreach ($linhas as $linha) {
        echo '<tr><th scope="row">' . e(array_shift($linha)) . '</th>';
        foreach ($linha as $valor) {
            echo '<td>' . dinheiro($valor) . '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div></details>';
}
