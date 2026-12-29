<?php
// Entrega um arquivo do inventário, só para o dono.
require __DIR__ . '/../src/inicio.php';

$usuario = exigirLogin();
$a = buscarUm('SELECT * FROM item_arquivos WHERE id = ? AND usuario_id = ?', [idDe($_GET, 'id'), $usuario['id']]) ?? naoEncontrado();
$caminho = caminhoDoArquivo($a);
if (!is_file($caminho)) {
    paginaDeErro(404, 'Arquivo não encontrado', 'O registro existe, mas o arquivo não está mais no computador. Exclua e envie de novo.');
}
session_write_close(); // Deixa as outras fotos da página carregarem ao mesmo tempo.

$nome = preg_replace('/\.[a-z0-9]{1,5}$/i', '', $a['nome']) . '.' . $a['formato'];
header('Content-Type: ' . FORMATOS_ARQUIVO[$a['formato']]);
header('Content-Length: ' . filesize($caminho));
header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode($nome));
header('Cache-Control: private, max-age=3600');
if ($a['formato'] === 'pdf') {
    header_remove('Content-Security-Policy'); // O leitor de PDF do navegador não abre com ela.
}
readfile($caminho);
