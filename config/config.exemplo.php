<?php
// Modelo de configuração. Copie para config.php e ajuste os valores.
// O config.php guarda senhas: não o envie para o GitHub.
return [
    // 'local' no XAMPP, 'producao' na hospedagem.
    'ambiente' => 'local',

    // Endereço usado nos links dos e-mails, sem barra no final.
    'url_base' => 'http://localhost/MiDinero',

    // Onde ficam as fotos, notas e manuais do inventário. Vazio: armazenamento/arquivos.
    'pasta_arquivos' => '',

    'fuso' => 'America/Sao_Paulo',

    'banco' => [
        'servidor' => '127.0.0.1',
        'porta'    => 3306,
        'nome'     => 'midinero',
        'usuario'  => 'root',
        'senha'    => '',
    ],

    'email' => [
        // 'arquivo': não envia nada, guarda o e-mail para leitura em emails-locais.php.
        // 'smtp':    envia de verdade usando os dados abaixo.
        'modo'      => 'arquivo',
        'remetente' => 'lembretes@seudominio.com',
        'nome'      => 'MiDinero',
        'smtp' => [
            'servidor'  => 'smtp.seudominio.com',
            'porta'     => 587,
            'seguranca' => 'tls', // 'tls' na porta 587, 'ssl' na porta 465
            'usuario'   => 'lembretes@seudominio.com',
            'senha'     => '',
        ],
    ],
];
