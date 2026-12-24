<?php
// Envia os lembretes do dia e o resumo semanal. Agende de hora em hora.
// Teste em outra data (só no modo 'arquivo'): php lembretes.php "2027-01-07 09:00"
// O teste guarda os e-mails em armazenamento/emails, mas não altera o banco de dados.
if (PHP_SAPI !== 'cli') {
    exit;
}
require __DIR__ . '/../src/inicio.php';

$teste = $argv[1] ?? null;
if ($teste !== null) {
    if (config('email.modo') !== 'arquivo') {
        exit("O teste com data só funciona com 'modo' => 'arquivo' em config.php.\n");
    }
    $data = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $teste);
    if (!$data) {
        exit("Use a data neste formato: \"2027-01-07 09:00\"\n");
    }
    agora($data);
}
try {
    // Impede duas execuções ao mesmo tempo.
    if (!(int) buscarUm("SELECT GET_LOCK(CONCAT(DATABASE(), '.lembretes'), 0) AS livre")['livre']) {
        exit("Outra execução está em andamento.\n");
    }
    if ($teste !== null) {
        conexao()->beginTransaction(); // No teste, nada fica gravado no banco.
    }
    $enviados = $falhas = 0;
    foreach (buscarTodos('SELECT * FROM usuarios WHERE email_confirmado_em IS NOT NULL') as $usuario) {
        try {
            foreach (processarLembretes($usuario) as [$situacao, $assunto]) {
                $situacao === 'enviado' ? $enviados++ : $falhas++;
                echo "$situacao: $assunto ({$usuario['email']})\n";
            }
        } catch (Throwable $erro) {
            registrarErro($erro); // Um usuário com problema não pode parar os outros.
            $falhas++;
        }
    }
    if ($teste !== null) {
        conexao()->rollBack();
    } else {
        executar('DELETE FROM tentativas WHERE criado_em < ?', [agora()->modify('-1 day')->format('Y-m-d H:i:s')]);
        file_put_contents(RAIZ . '/armazenamento/ultima-execucao.txt', agora()->format('Y-m-d H:i:s'));
    }
    echo agora()->format('d/m/Y H:i') . ": $enviados enviados, $falhas falhas.\n";
    exit($falhas ? 1 : 0);
} catch (Throwable $erro) {
    registrarErro($erro);
    echo 'Erro: ' . $erro->getMessage() . "\n";
    exit(1);
}
