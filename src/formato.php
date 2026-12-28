<?php
declare(strict_types=1);

const MESES = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
const DIAS_SEMANA = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];

/** Escapa texto para HTML. Use em tudo que vier do usuário ou do banco. */
function e($texto): string
{
    return htmlspecialchars((string) $texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function dinheiro($valor): string
{
    $valor = (float) $valor;
    // Espaço que não quebra: o R$ nunca fica separado do número.
    return ($valor < 0 ? '−' : '') . "R$\u{A0}" . number_format(abs($valor), 2, ',', '.');
}

/** Valor do banco (1234.50) no formato dos campos (1.234,50). */
function valorCampo($valor): string
{
    return number_format((float) $valor, 2, ',', '.');
}

/**
 * Lê "1.234,56", "1234,56", "1234.56" ou "R$ 50" e devolve "1234.56".
 * Devolve null quando não é um valor válido.
 */
function lerDinheiro($texto, bool $aceitaNegativo = false): ?string
{
    $texto = preg_replace('/[R$\s\x{00A0}]/u', '', is_string($texto) ? $texto : '');
    $texto = str_replace('−', '-', (string) $texto);
    $sinal = '';
    if ($aceitaNegativo && substr($texto, 0, 1) === '-') {
        $sinal = '-';
        $texto = substr($texto, 1);
    }
    if (preg_match('/^(\d{1,3}(\.\d{3})+|\d+)(,\d{1,2})?$/', $texto)) {
        $texto = str_replace(['.', ','], ['', '.'], $texto);
    } elseif (!preg_match('/^\d+\.\d{1,2}$/', $texto)) {
        return null;
    }
    [$inteiro, $centavos] = array_pad(explode('.', $texto), 2, '');
    $inteiro = ltrim($inteiro, '0') ?: '0';
    if (strlen($inteiro) > 9) {
        return null;
    }
    return $sinal . $inteiro . '.' . str_pad($centavos, 2, '0');
}

function lerData($texto): ?DateTimeImmutable
{
    if (!is_string($texto)) {
        return null;
    }
    $data = DateTimeImmutable::createFromFormat('!Y-m-d', $texto);
    return $data && $data->format('Y-m-d') === $texto ? $data : null;
}

function dataBr(string $data): string
{
    return (new DateTimeImmutable($data))->format('d/m/Y');
}

function mesPorExtenso(DateTimeImmutable $mes): string
{
    return MESES[(int) $mes->format('n')] . ' de ' . $mes->format('Y');
}

function primeiraMaiuscula(string $texto): string
{
    return mb_strtoupper(mb_substr($texto, 0, 1)) . mb_substr($texto, 1);
}

function plural(int $n, string $um, string $varios): string
{
    return $n . ' ' . ($n === 1 ? $um : $varios);
}

/** Texto de um campo do formulário, sem espaços nas pontas. */
function campo(string $nome): string
{
    $valor = $_POST[$nome] ?? '';
    return is_string($valor) ? trim($valor) : '';
}

function idDe(array $origem, string $nome): int
{
    $valor = $origem[$nome] ?? '';
    return is_string($valor) && ctype_digit($valor) && strlen($valor) < 10 ? (int) $valor : 0;
}

function tamanhoEntre(string $texto, int $min, int $max): bool
{
    $n = mb_strlen($texto);
    return $n >= $min && $n <= $max;
}
