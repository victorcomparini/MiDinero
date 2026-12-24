<?php
require __DIR__ . '/../src/inicio.php';

if (recebeuPost()) {
    sair();
}
redirecionar('login.php');
