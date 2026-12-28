<?php
// Mantém o banco de dados em dia com os arquivos da pasta banco/.
declare(strict_types=1);

/** Arquivos de banco/ que ainda não foram aplicados, em ordem. */
function migracoesPendentes(): array
{
    try {
        $feitas = array_column(buscarTodos('SELECT arquivo FROM migracoes'), 'arquivo');
    } catch (PDOException $erro) {
        if ($erro->getCode() !== '42S02') {
            throw $erro;
        }
        $feitas = [];
    }
    $todas = array_map('basename', glob(RAIZ . '/banco/*.sql') ?: []);
    sort($todas);
    return array_values(array_diff($todas, $feitas));
}

/** Cria o banco, se preciso, e aplica o que falta. Não apaga dados. Devolve o que foi feito. */
function atualizarBanco(): array
{
    $feito = [];
    $nome = (string) config('banco.nome');
    if (!preg_match('/^\w+$/', $nome)) {
        throw new RuntimeException('O nome do banco em config.php só pode ter letras, números e _.');
    }
    try {
        conexao();
    } catch (PDOException $erro) {
        if ((int) $erro->getCode() !== 1049) {
            throw $erro;
        }
        conexao(true)->exec("CREATE DATABASE IF NOT EXISTS `$nome` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $feito[] = "Banco $nome criado.";
    }
    if (!migracoesPendentes()) {
        return $feito;
    }
    // Se duas páginas abrirem juntas, a segunda espera a primeira terminar.
    buscarUm("SELECT GET_LOCK(CONCAT(DATABASE(), '.migracoes'), 60) AS livre");
    try {
        conexao()->exec('CREATE TABLE IF NOT EXISTS migracoes (arquivo VARCHAR(100) PRIMARY KEY, aplicado_em DATETIME NOT NULL) ENGINE=InnoDB');
        foreach (migracoesPendentes() as $arquivo) {
            $sql = preg_replace('/^--.*$/m', '', (string) file_get_contents(RAIZ . '/banco/' . $arquivo));
            foreach (preg_split('/;\s*(\r?\n|$)/', $sql) as $comando) {
                if (trim($comando) !== '') {
                    conexao()->exec($comando);
                }
            }
            executar('INSERT INTO migracoes VALUES (?, ?)', [$arquivo, date('Y-m-d H:i:s')]);
            $feito[] = "Aplicado: $arquivo";
        }
    } finally {
        buscarUm("SELECT RELEASE_LOCK(CONCAT(DATABASE(), '.migracoes')) AS livre");
    }
    return $feito;
}
