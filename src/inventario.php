<?php
// Inventário: itens da casa, garantias, manutenções e arquivos.
// Os arquivos ficam fora da pasta pública e só saem por arquivo.php, que confere o dono.
declare(strict_types=1);

const TIPOS_ITEM = ['eletrodomestico' => 'Eletrodoméstico', 'movel' => 'Móvel', 'eletronico' => 'Eletrônico', 'outro' => 'Outro'];
const TIPOS_ARQUIVO = ['foto' => 'Foto do item', 'nota' => 'Nota fiscal', 'manual' => 'Manual'];
const FORMATOS_ARQUIVO = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'pdf' => 'application/pdf'];
const COMODOS_SUGERIDOS = ['Cozinha', 'Sala', 'Quarto', 'Banheiro', 'Lavanderia', 'Escritório', 'Área externa'];
const MAX_ARQUIVOS = 20;
const MAX_BYTES_ARQUIVO = 10 * 1024 * 1024;
const GARANTIA_PERTO = 30; // Dias para destacar na tela quando o item não tem aviso próprio.

const SQL_ITEM = "SELECT i.*, COALESCE(i.valor_atual, i.valor_pago) AS valor,
        (SELECT a.id FROM item_arquivos a WHERE a.item_id = i.id AND a.tipo = 'foto' ORDER BY a.id LIMIT 1) AS foto_id
    FROM itens i ";

function itensDe(int $usuarioId): array
{
    return buscarTodos(SQL_ITEM . "WHERE i.usuario_id = ? ORDER BY i.comodo = '', i.comodo, i.nome, i.id", [$usuarioId]);
}

function buscarItem(int $usuarioId, int $id): ?array
{
    return buscarUm(SQL_ITEM . 'WHERE i.id = ? AND i.usuario_id = ?', [$id, $usuarioId]);
}

/** ['sem' | 'fora' | 'perto' | 'dentro', texto para mostrar]. */
function situacaoDaGarantia(array $item): array
{
    if (!$item['garantia_ate']) {
        return ['sem', 'Garantia não informada'];
    }
    $dias = diasAteVencer($item['garantia_ate']);
    if ($dias < 0) {
        return ['fora', 'Garantia acabou em ' . dataBr($item['garantia_ate'])];
    }
    if ($dias <= (int) ($item['garantia_aviso'] ?? GARANTIA_PERTO)) {
        return ['perto', $dias === 0 ? 'Garantia acaba hoje' : 'Garantia acaba em ' . plural($dias, 'dia', 'dias')];
    }
    return ['dentro', 'Na garantia até ' . dataBr($item['garantia_ate'])];
}

/** Itens cuja garantia está para acabar, do mais urgente para o menos. */
function garantiasAcabando(array $itens): array
{
    $itens = array_filter($itens, fn (array $i): bool => situacaoDaGarantia($i)[0] === 'perto');
    usort($itens, fn (array $a, array $b): int => $a['garantia_ate'] <=> $b['garantia_ate']);
    return $itens;
}

function manutencoesDoItem(int $usuarioId, int $itemId): array
{
    return buscarTodos('SELECT * FROM item_manutencoes WHERE item_id = ? AND usuario_id = ? ORDER BY data DESC, id DESC', [$itemId, $usuarioId]);
}

function arquivosDoItem(int $usuarioId, int $itemId): array
{
    return buscarTodos('SELECT * FROM item_arquivos WHERE item_id = ? AND usuario_id = ? ORDER BY tipo, id', [$itemId, $usuarioId]);
}

/** Exclui o item com manutenções e arquivos, inclusive os do disco. */
function excluirItem(int $usuarioId, int $id): void
{
    $arquivos = arquivosDoItem($usuarioId, $id);
    executar('DELETE FROM itens WHERE id = ? AND usuario_id = ?', [$id, $usuarioId]);
    foreach ($arquivos as $a) {
        apagarDoDisco($usuarioId, $a['guardado']);
    }
}

function pastaDeArquivos(int $usuarioId): string
{
    return (config('pasta_arquivos') ?: RAIZ . '/armazenamento/arquivos') . '/' . $usuarioId;
}

function caminhoDoArquivo(array $arquivo): string
{
    return pastaDeArquivos((int) $arquivo['usuario_id']) . '/' . $arquivo['guardado'];
}

function apagarDoDisco(int $usuarioId, string $guardado): void
{
    $caminho = pastaDeArquivos($usuarioId) . '/' . $guardado;
    if (is_file($caminho)) {
        unlink($caminho);
    }
}

/** Apaga todos os arquivos do usuário. Usado ao excluir a conta. */
function apagarPastaDeArquivos(int $usuarioId): void
{
    $pasta = pastaDeArquivos($usuarioId);
    if (is_dir($pasta)) {
        array_map('unlink', glob($pasta . '/*') ?: []);
        rmdir($pasta);
    }
}

/** Maior arquivo aceito, em bytes: 10 MB ou o limite do PHP, se for menor. */
function limiteDeArquivo(): int
{
    $limites = [MAX_BYTES_ARQUIVO];
    foreach (['upload_max_filesize', 'post_max_size'] as $opcao) {
        $texto = trim((string) ini_get($opcao));
        $bytes = (int) $texto * (['K' => 1024, 'M' => 1024 ** 2, 'G' => 1024 ** 3][strtoupper(substr($texto, -1))] ?? 1);
        if ($bytes > 0) {
            $limites[] = $bytes;
        }
    }
    return min($limites);
}

function textoDoLimite(): string
{
    return rtrim(rtrim(number_format(limiteDeArquivo() / 1024 ** 2, 1, ',', ''), '0'), ',') . ' MB';
}

/** Descobre o formato pelo conteúdo. O nome e o tipo enviados pelo navegador não são confiáveis. */
function formatoDoConteudo(string $caminho): ?string
{
    $inicio = (string) file_get_contents($caminho, false, null, 0, 12);
    if (strncmp($inicio, "\xFF\xD8\xFF", 3) === 0) {
        return 'jpg';
    }
    if (strncmp($inicio, "\x89PNG\r\n\x1A\n", 8) === 0) {
        return 'png';
    }
    if (strncmp($inicio, 'RIFF', 4) === 0 && substr($inicio, 8, 4) === 'WEBP') {
        return 'webp';
    }
    return strncmp($inicio, '%PDF-', 5) === 0 ? 'pdf' : null;
}

/**
 * Confere e guarda um arquivo recebido pelo formulário ($_FILES['arquivo']).
 * Devolve o texto do erro ou null se deu certo.
 */
function guardarArquivo(int $usuarioId, int $itemId, string $tipo, array $enviado): ?string
{
    $falha = $enviado['error'] ?? UPLOAD_ERR_NO_FILE;
    if (!isset(TIPOS_ARQUIVO[$tipo]) || is_array($falha) || $falha === UPLOAD_ERR_NO_FILE) {
        return 'Escolha o arquivo e diga o que ele é.';
    }
    if ($falha === UPLOAD_ERR_INI_SIZE || $falha === UPLOAD_ERR_FORM_SIZE || ($falha === UPLOAD_ERR_OK && $enviado['size'] > limiteDeArquivo())) {
        return 'O arquivo é grande demais. O limite é de ' . textoDoLimite() . '.';
    }
    if ($falha !== UPLOAD_ERR_OK) {
        return 'O arquivo não chegou inteiro. Envie de novo.';
    }
    $formato = formatoDoConteudo($enviado['tmp_name']);
    if ($formato === null || ($tipo === 'foto' && $formato === 'pdf')) {
        return $tipo === 'foto' ? 'A foto precisa ser JPG, PNG ou WebP.' : 'Envie um PDF ou uma imagem JPG, PNG ou WebP.';
    }
    if (count(arquivosDoItem($usuarioId, $itemId)) >= MAX_ARQUIVOS) {
        return 'O limite é de ' . MAX_ARQUIVOS . ' arquivos por item.';
    }
    $pasta = pastaDeArquivos($usuarioId);
    if (!is_dir($pasta) && !mkdir($pasta, 0775, true) && !is_dir($pasta)) {
        throw new RuntimeException('Não foi possível criar a pasta de arquivos.');
    }
    $guardado = bin2hex(random_bytes(16));
    $moveu = PHP_SAPI === 'cli' ? copy($enviado['tmp_name'], "$pasta/$guardado") : move_uploaded_file($enviado['tmp_name'], "$pasta/$guardado");
    if (!$moveu) {
        throw new RuntimeException('Não foi possível gravar o arquivo.');
    }
    // Nome só para mostrar: sem caminho e sem caracteres de controle.
    $nome = trim((string) preg_replace('/[\x00-\x1F\x7F]/u', '', basename(str_replace('\\', '/', (string) $enviado['name']))));
    try {
        gravarLinha('item_arquivos', $usuarioId, 0, ['item_id' => $itemId, 'tipo' => $tipo, 'nome' => mb_substr($nome, 0, 150) ?: TIPOS_ARQUIVO[$tipo],
            'formato' => $formato, 'guardado' => $guardado]);
    } catch (Throwable $erro) {
        apagarDoDisco($usuarioId, $guardado);
        throw $erro;
    }
    return null;
}

function excluirArquivo(int $usuarioId, int $itemId, int $id): void
{
    $a = buscarUm('SELECT * FROM item_arquivos WHERE id = ? AND item_id = ? AND usuario_id = ?', [$id, $itemId, $usuarioId]);
    if ($a) {
        executar('DELETE FROM item_arquivos WHERE id = ? AND usuario_id = ?', [$id, $usuarioId]);
        apagarDoDisco($usuarioId, $a['guardado']);
    }
}

function listaDeItens(array $itens): void
{
    echo '<ul class="lista itens">';
    foreach ($itens as $i) {
        [$estado, $garantia] = situacaoDaGarantia($i);
        echo '<li><a href="item.php?id=' . (int) $i['id'] . '">';
        echo $i['foto_id'] ? '<img class="miniatura" src="arquivo.php?id=' . (int) $i['foto_id'] . '" alt="" loading="lazy">' : '<span class="miniatura"></span>';
        echo '<span class="lista-texto"><b>' . e($i['nome']) . '</b>' . ($i['modelo'] !== '' ? '<span>' . e($i['modelo']) . '</span>' : '')
            . '<span class="garantia-' . $estado . '">' . e($garantia) . '</span></span>'
            . '<span class="lista-valor">' . ($i['valor'] === null ? '' : dinheiro($i['valor'])) . '</span></a></li>';
    }
    echo '</ul>';
}
