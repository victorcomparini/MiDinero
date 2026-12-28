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
    foreach (atualizarBanco() as $linha) {
        echo $linha . "\n";
    }
    echo 'Pronto. Abra ' . config('url_base') . " no navegador.\n";
} catch (Throwable $erro) {
    echo "Não foi possível preparar o banco de dados: {$erro->getMessage()}\n";
    echo "Confira se o MySQL está ligado no XAMPP e se os dados em config/config.php estão certos.\n";
    exit(1);
}
