<?php
// Cria o banco de dados e aplica os arquivos de banco/ que ainda não foram aplicados.
// Pode rodar quantas vezes quiser: não apaga dados.
if (PHP_SAPI !== 'cli') {
    exit;
}
require __DIR__ . '/../src/inicio.php';

if (PHP_VERSION_ID < 80000) {
    exit('O MiDinero precisa do PHP 8.0 ou mais novo. Este é o ' . PHP_VERSION . ".\n");
}
foreach (['pdo_mysql', 'mbstring', 'openssl'] as $extensao) {
    if (!extension_loaded($extensao)) {
        exit("Ative a extensão $extensao no php.ini e rode de novo.\n");
    }
}
try {
    $nome = config('banco.nome');
    if (!preg_match('/^\w+$/', $nome)) {
        exit("O nome do banco em config.php só pode ter letras, números e _.\n");
    }
    try {
        conexao();
    } catch (PDOException $erro) {
        if ((int) $erro->getCode() !== 1049) {
            throw $erro;
        }
        conexao(true)->exec("CREATE DATABASE `$nome` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        echo "Banco $nome criado.\n";
    }
    conexao()->exec('CREATE TABLE IF NOT EXISTS migracoes (arquivo VARCHAR(100) PRIMARY KEY, aplicado_em DATETIME NOT NULL) ENGINE=InnoDB');
    $feitas = array_column(buscarTodos('SELECT arquivo FROM migracoes'), 'arquivo');
    $arquivos = glob(RAIZ . '/banco/*.sql');
    sort($arquivos);
    foreach ($arquivos as $arquivo) {
        $base = basename($arquivo);
        if (in_array($base, $feitas, true)) {
            continue;
        }
        $sql = preg_replace('/^--.*$/m', '', (string) file_get_contents($arquivo));
        foreach (preg_split('/;\s*(\r?\n|$)/', $sql) as $comando) {
            if (trim($comando) !== '') {
                conexao()->exec($comando);
            }
        }
        executar('INSERT INTO migracoes VALUES (?, ?)', [$base, date('Y-m-d H:i:s')]);
        echo "Aplicado: $base\n";
    }
    echo 'Pronto. Abra ' . config('url_base') . " no navegador.\n";
} catch (PDOException $erro) {
    echo "Não foi possível preparar o banco de dados: {$erro->getMessage()}\n";
    echo "Confira se o MySQL está ligado no XAMPP e se os dados em config/config.php estão certos.\n";
    exit(1);
}
