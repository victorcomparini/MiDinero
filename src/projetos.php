<?php
// Projetos de compra: o que a pessoa quer comprar, em quais lojas e a que preço.
declare(strict_types=1);

const MAX_LOJAS = 20;

/** O projeto já virou despesa em outra aba ou clique. */
class ProjetoJaComprado extends RuntimeException
{
}

/**
 * Lê o endereço da loja. Aceita sem "https://" e recusa o que não for página da web.
 * Devolve null se for inválido e '' se estiver vazio.
 */
function lerLink(string $texto): ?string
{
    if ($texto === '') {
        return '';
    }
    if (!preg_match('~^[a-z][a-z0-9+.-]*:~i', $texto)) {
        $texto = 'https://' . $texto;
    }
    $partes = parse_url($texto);
    $valido = $partes && in_array(strtolower($partes['scheme'] ?? ''), ['http', 'https'], true)
        && strpos($partes['host'] ?? '', '.') !== false && !preg_match('/[\s"<>]/', $texto) && strlen($texto) <= 1000;
    return $valido ? $texto : null;
}

/** "https://www.loja.com.br/geladeira" vira "loja.com.br". */
function lojaDoLink(string $link): string
{
    return mb_substr((string) preg_replace('/^www\./i', '', (string) parse_url($link, PHP_URL_HOST)), 0, 60);
}

/** Lojas do projeto, cada uma com seus preços do mais novo para o mais antigo. */
function lojasDoProjeto(int $usuarioId, int $projetoId): array
{
    $lojas = buscarTodos('SELECT * FROM projeto_links WHERE projeto_id = ? AND usuario_id = ? ORDER BY loja, id', [$projetoId, $usuarioId]);
    $precos = buscarTodos('SELECT p.* FROM projeto_precos p JOIN projeto_links l ON l.id = p.link_id
        WHERE l.projeto_id = ? AND p.usuario_id = ? ORDER BY p.data DESC', [$projetoId, $usuarioId]);
    foreach ($lojas as &$loja) {
        $loja['precos'] = array_values(array_filter($precos, fn (array $p): bool => $p['link_id'] === $loja['id']));
    }
    return $lojas;
}

/** Junta ao projeto as lojas, o melhor preço de hoje e quanto falta para o preço-alvo. */
function completarProjeto(array $p): array
{
    $p['lojas'] = lojasDoProjeto((int) $p['usuario_id'], (int) $p['id']);
    $p += ['melhor' => null, 'melhor_loja' => null, 'menor_visto' => null];
    foreach ($p['lojas'] as $loja) {
        foreach ($loja['precos'] as $i => $preco) {
            $valor = (float) $preco['preco'];
            if ($i === 0 && ($p['melhor'] === null || $valor < $p['melhor'])) {
                $p['melhor'] = $valor;
                $p['melhor_loja'] = $loja['loja'];
            }
            $p['menor_visto'] = $p['menor_visto'] === null ? $valor : min($p['menor_visto'], $valor);
        }
    }
    $p['falta'] = $p['preco_alvo'] !== null && $p['melhor'] !== null ? round($p['melhor'] - (float) $p['preco_alvo'], 2) : null;
    return $p;
}

const SQL_PROJETO = 'SELECT p.*, d.valor AS pago, d.data AS comprado_em FROM projetos p LEFT JOIN despesas d ON d.id = p.despesa_id ';

/** Projetos em aberto ou já comprados. */
function projetosDe(int $usuarioId, bool $comprados = false): array
{
    return array_map('completarProjeto', buscarTodos(SQL_PROJETO . 'WHERE p.usuario_id = ? AND p.despesa_id IS '
        . ($comprados ? 'NOT NULL ORDER BY d.data DESC, p.id DESC' : 'NULL ORDER BY p.nome'), [$usuarioId]));
}

function buscarProjeto(int $usuarioId, int $id): ?array
{
    $p = buscarUm(SQL_PROJETO . 'WHERE p.id = ? AND p.usuario_id = ?', [$id, $usuarioId]);
    return $p ? completarProjeto($p) : null;
}

/** Guarda o preço do dia. Um segundo preço no mesmo dia corrige o primeiro. */
function registrarPreco(int $usuarioId, int $linkId, string $preco, DateTimeImmutable $data): void
{
    executar('INSERT INTO projeto_precos (usuario_id, link_id, preco, data) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE preco = VALUES(preco)',
        [$usuarioId, $linkId, $preco, $data->format('Y-m-d')]);
}

/** Cria ou altera a loja e, se houver preço, registra o de hoje. */
function salvarLoja(int $usuarioId, int $projetoId, int $id, string $loja, string $link, ?string $preco): int
{
    $id = gravarLinha('projeto_links', $usuarioId, $id, ['projeto_id' => $projetoId, 'loja' => $loja, 'link' => $link]);
    if ($preco !== null) {
        registrarPreco($usuarioId, $id, $preco, hoje());
    }
    return $id;
}

/**
 * Menor preço entre as lojas em cada dia. Um preço vale até a loja ter outro.
 * Mostra no máximo o último ano.
 */
function menorPrecoPorDia(array $lojas, DateTimeImmutable $ate): array
{
    $datas = array_merge([], ...array_map(fn (array $l): array => array_column($l['precos'], 'data'), $lojas));
    if (!$datas) {
        return [];
    }
    $dia = max(new DateTimeImmutable(min($datas)), $ate->modify('-1 year'));
    $dias = [];
    for (; $dia <= $ate; $dia = $dia->modify('+1 day')) {
        $menor = null;
        foreach ($lojas as $loja) {
            foreach ($loja['precos'] as $p) { // Do mais novo para o mais antigo.
                if ($p['data'] <= $dia->format('Y-m-d')) {
                    $menor = $menor === null ? (float) $p['preco'] : min($menor, (float) $p['preco']);
                    break;
                }
            }
        }
        $dias[$dia->format('Y-m-d')] = $menor;
    }
    return $dias;
}

/** Grava a despesa e marca o projeto como comprado, tudo junto. */
function comprarProjeto(int $usuarioId, int $projetoId, array $despesa): int
{
    return transacao(function () use ($usuarioId, $projetoId, $despesa): int {
        $id = gravarDespesa($usuarioId, 0, $despesa);
        $marcou = executar('UPDATE projetos SET despesa_id = ? WHERE id = ? AND usuario_id = ? AND despesa_id IS NULL', [$id, $projetoId, $usuarioId]);
        if ($marcou->rowCount() === 0) {
            throw new ProjetoJaComprado('Este projeto já foi marcado como comprado.');
        }
        return $id;
    });
}

/** Situação do projeto em relação ao preço-alvo, em uma frase curta. */
function situacaoDoProjeto(array $p): string
{
    if ($p['despesa_id']) {
        return 'Comprado em ' . dataBr($p['comprado_em']);
    }
    if ($p['melhor'] === null) {
        return 'Sem preço registrado';
    }
    if ($p['falta'] === null) {
        return 'Melhor preço em ' . $p['melhor_loja'];
    }
    return $p['falta'] > 0 ? 'Falta cair ' . dinheiro($p['falta']) . ' para o preço-alvo' : 'Chegou ao preço-alvo em ' . $p['melhor_loja'];
}

function listaDeProjetos(array $projetos): void
{
    echo '<ul class="lista">';
    foreach ($projetos as $p) {
        $chegou = !$p['despesa_id'] && $p['falta'] !== null && $p['falta'] <= 0;
        $valor = $p['despesa_id'] ? $p['pago'] : $p['melhor'];
        echo '<li><a href="projeto.php?id=' . (int) $p['id'] . '"><span class="lista-texto"><b>' . e($p['nome']) . '</b><span' . ($chegou ? ' class="chegou"' : '') . '>'
            . e(situacaoDoProjeto($p)) . '</span></span><span class="lista-valor">' . ($valor === null ? '' : dinheiro($valor)) . '</span></a></li>';
    }
    echo '</ul>';
}
