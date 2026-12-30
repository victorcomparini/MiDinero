-- Contas que se repetem em qualquer intervalo de meses, com ou sem fim.
-- As que já existem continuam todo mês, sem data para acabar.

ALTER TABLE contas_mensais
    DROP COLUMN genero,
    MODIFY primeiro_mes DATE NOT NULL COMMENT 'Dia 1 do mês de onde a repetição é contada',
    MODIFY dias_antecedencia TINYINT UNSIGNED NOT NULL DEFAULT 5,
    ADD COLUMN intervalo_meses TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT '1 é todo mês, 3 é a cada 3 meses, 12 é todo ano',
    ADD COLUMN vezes SMALLINT UNSIGNED NULL COMMENT 'Quantas cobranças a partir de primeiro_mes. Vazio: sem data para acabar';

ALTER TABLE cartoes MODIFY dias_antecedencia TINYINT UNSIGNED NOT NULL DEFAULT 5;
