<?php
// Configuração dos testes. O banco é apagado a cada execução.
return [
    'ambiente' => 'local',
    'url_base' => 'http://localhost/MiDinero',
    // Pasta separada: os testes nunca tocam nos arquivos de verdade.
    'pasta_arquivos' => sys_get_temp_dir() . '/midinero_teste_arquivos',
    'fuso' => 'America/Sao_Paulo',
    'banco' => [
        'servidor' => getenv('TESTE_DB_SERVIDOR') ?: '127.0.0.1',
        'porta' => (int) (getenv('TESTE_DB_PORTA') ?: 3306),
        'nome' => 'midinero_teste',
        'usuario' => getenv('TESTE_DB_USUARIO') ?: 'root',
        'senha' => getenv('TESTE_DB_SENHA') ?: '',
    ],
    'email' => ['modo' => 'arquivo', 'remetente' => 'teste@example.com', 'nome' => 'MiDinero'],
];
