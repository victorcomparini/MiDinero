<?php
declare(strict_types=1);

/**
 * Envia um e-mail com parágrafos de texto e um botão. Lança exceção se falhar.
 * $linhas: lista de parágrafos. $tabela: linhas opcionais [texto, valor].
 */
function enviarEmail(string $para, string $nome, string $assunto, array $linhas, string $botao, string $link, array $tabela = []): void
{
    $html = corpoHtml($assunto, $linhas, $botao, $link, $tabela);
    $texto = implode("\n\n", $linhas) . "\n\n";
    foreach ($tabela as $linha) {
        $texto .= implode(': ', $linha) . "\n";
    }
    $texto .= "\n$botao: $link\n";

    if (config('email.modo') === 'arquivo') {
        guardarEmailLocal(['para' => $para, 'assunto' => $assunto, 'html' => $html, 'quando' => agora()->format('Y-m-d H:i:s')]);
        return;
    }

    require_once RAIZ . '/lib/PHPMailer/Exception.php';
    require_once RAIZ . '/lib/PHPMailer/PHPMailer.php';
    require_once RAIZ . '/lib/PHPMailer/SMTP.php';
    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = config('email.smtp.servidor');
    $mail->Port = (int) config('email.smtp.porta');
    $mail->SMTPSecure = config('email.smtp.seguranca');
    $mail->SMTPAuth = config('email.smtp.usuario') !== '';
    $mail->Username = config('email.smtp.usuario');
    $mail->Password = config('email.smtp.senha');
    $mail->Timeout = 15;
    $mail->CharSet = 'UTF-8';
    $mail->setFrom(config('email.remetente'), config('email.nome'));
    $mail->addAddress($para, $nome);
    $mail->isHTML(true);
    $mail->Subject = $assunto;
    $mail->Body = $html;
    $mail->AltBody = $texto;
    $mail->send();
}

function guardarEmailLocal(array $email): void
{
    $pasta = RAIZ . '/armazenamento/emails';
    if (!is_dir($pasta)) {
        mkdir($pasta, 0775, true);
    }
    $arquivo = $pasta . '/' . (new DateTimeImmutable())->format('YmdHisu') . '-' . bin2hex(random_bytes(3)) . '.json';
    if (file_put_contents($arquivo, json_encode($email, JSON_UNESCAPED_UNICODE)) === false) {
        throw new RuntimeException('Não foi possível gravar em armazenamento/emails.');
    }
}

function corpoHtml(string $assunto, array $linhas, string $botao, string $link, array $tabela): string
{
    $corpo = '';
    foreach ($linhas as $linha) {
        $corpo .= '<p style="margin:0 0 16px">' . e($linha) . '</p>';
    }
    if ($tabela) {
        $corpo .= '<table role="presentation" width="100%" style="border-collapse:collapse;margin:0 0 20px">';
        foreach ($tabela as [$texto, $valor]) {
            $corpo .= '<tr><td style="padding:10px 0;border-bottom:1px dashed #a9b7c0">' . e($texto)
                . '</td><td align="right" style="padding:10px 0;border-bottom:1px dashed #a9b7c0;white-space:nowrap"><b>' . e($valor) . '</b></td></tr>';
        }
        $corpo .= '</table>';
    }
    return '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head>'
        . '<body style="margin:0;padding:24px 12px;background:#e6ecef;font-family:Segoe UI,Arial,sans-serif;font-size:16px;line-height:1.5;color:#17252e">'
        . '<table role="presentation" align="center" width="100%" style="max-width:520px;background:#ffffff"><tr><td style="padding:28px">'
        . '<h1 style="font-size:22px;line-height:1.25;margin:0 0 18px">' . e($assunto) . '</h1>' . $corpo
        . '<p style="margin:24px 0 0"><a href="' . e($link) . '" style="display:inline-block;background:#0d5c63;color:#ffffff;text-decoration:none;padding:12px 20px;font-weight:600">'
        . e($botao) . '</a></p></td></tr></table></body></html>';
}
