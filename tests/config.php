<?php
// Configuração dos testes. O banco é apagado a cada execução.
return [
    'ambiente' => 'local',
    'url_base' => 'http://localhost/MiDinero',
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
